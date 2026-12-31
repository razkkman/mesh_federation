---
created: 2026-12-02
updated: 2026-12-31
status: done
tags: [federation, infrastructure, checklist, chrony, nginx, php-fpm, postgresql, onlyoffice, nextcloud]
---

# Production Setup & Troubleshooting Checklist for `Mesh Federation`

> [!NOTE] Purpose
> Self-contained, copy-paste-ready runbook covering all three production layers for `mesh_federation` (**`0.6.9`**):
> 1. **Nextcloud VM** (Ubuntu, `chrony`, network/proxy, Nginx, PHP-FPM, PostgreSQL, Redis)
> 2. **Nextcloud Application** (`config.php`, `ca.crt`, brute-force protection, cron, `mesh_federation` upgrade & built-in S2S Debug panel)
> 3. **OnlyOffice DocumentServer VM** (Ubuntu 22.04 + Docker, `chrony`, TLS/`ca.crt`, JWT, `autoAssembly`, reverse reachability)
>
> Designed so site administrators can deploy, verify, and diagnose `403`, `429`, `499`, `502`, `503`, `504`, and flapping peers **independently** without guesswork.

---

## 1. Nextcloud Virtual Machine (Ubuntu)

Target stack: **Ubuntu**, native **Nextcloud 31**, **PHP 8.2/8.3 (PHP-FPM)**, **PostgreSQL 14+**, **Nginx**, **Redis**, and **`chrony`**.

### 1.1. Time Synchronization with `chrony` (Critical!)
Ed25519 S2S signatures reject requests past **`±120s`** clock skew (`timestamp_skew`, HTTP `403`), and `mesh_federation 0.6.9` warns proactively when drift exceeds **`±15s`**. OnlyOffice JWT tokens (`iat` / `nbf` / `exp`) also fail on drifted clocks.

1. Configure `/etc/chrony/chrony.conf` to point **all** Nextcloud and OnlyOffice DS VMs at the same internal NTP server(s):
   ```bash
   # Use internal NTP server(s) in air-gapped networks (works on Ubuntu 20.04/22.04/24.04):
   sudo sed -i 's/^\(pool\|server\) .*/# &/' /etc/chrony/chrony.conf
   echo "server ntp.corp.local iburst" | sudo tee -a /etc/chrony/chrony.conf
   grep -q '^makestep ' /etc/chrony/chrony.conf || echo "makestep 1.0 3" | sudo tee -a /etc/chrony/chrony.conf
   sudo systemctl enable --now chrony
   sudo systemctl restart chrony
   ```
   *(If `/etc/chrony/sources.d/*.sources` exists with public pools, comment or remove them too so `chrony` uses only your internal NTP server.)*
2. **Disable competing hypervisor time sync** (VMware Tools / Hyper-V Time Sync / QEMU Guest Agent time sync) so two clocks do not fight each other and jump backwards.
3. Verify synchronization on **every** VM simultaneously:
   ```bash
   timedatectl status
   chronyc tracking
   chronyc sources -v
   date -u +%s
   ```
   - **Pass criteria:** `System clock synchronized: yes`, `chronyc sources -v` shows `^*` next to your NTP server, and `date -u +%s` differs by **`< 1–2s`** across all VMs.
   - If the clock is stuck far off during initial setup, force one step:
     ```bash
     sudo chronyc makestep
     ```

### 1.2. Split-DNS, Firewall & VPN MTU
Every VM must resolve the hostnames of **all** peer Nextcloud and DocumentServer VMs without falling back to unreachable IPv6 (`AAAA`) addresses (which add 2–3s delays per request).

```bash
# Check DNS resolution (all hosts must resolve fast to internal/gateway IPs)
getent hosts nc1.corp.local ds1.corp.local nc2.corp.local ds2.corp.local

# Check S2S reachability from Node-1 to Node-2 (expect fast HTTP 403 JSON in < 0.3s)
curl -sk -o /tmp/mf_health.out \
  -w "code=%{http_code} connect=%{time_connect}s total=%{time_total}s\n" \
  https://nc2.corp.local/index.php/apps/mesh_federation/s2s/v1/health
cat /tmp/mf_health.out; echo

# Check VPN/IPsec MTU (prevents small health checks passing while large POSTs hang)
ping -M do -s 1400 -c 3 nc2.corp.local
```
- **Required firewall ports:**
  - Bidirectional TCP **`443`** between all Nextcloud VMs (S2S API).
  - TCP **`8080`** / **`443`** from each Nextcloud VM to its local OnlyOffice DS VM (and to peer DS VMs when using `proxy` mode).
  - Client workstations → local Nextcloud TCP **`443`** (and peer DS VMs only if using `direct` mode).
- **Pass criteria:** `curl` returns JSON `{"error":"Invalid S2S signature","reason":"missing_headers",...}` with `code=403` in `< 0.3s` (NOT an HTML Nginx/WAF `403` page, NOT `502`/`504`, NOT a timeout).

### 1.3. OS Limits, Disk Space & VM Uniqueness
```bash
ulimit -n          # Target: 65536 for Nginx / PHP-FPM / DS
free -h
nproc
df -h /var/www/nextcloud/data /tmp
```
- Ensure free disk space in `pull_temp_dir` (default `<datadirectory>/mf-tmp`) is at least **`1.1×`** the largest replicated file (e.g., `>= 6 GB` for 5 GB archives). Do not point `pull_temp_dir` at a tiny RAM-backed `/tmp`.
- **After cloning a VM template:** always wipe/re-initialize the local node (`node_uid` and Ed25519 keypair must be **unique** per server — duplicate UIDs or keys cause intermittent `403 signature_mismatch`).

### 1.4. Install Corporate Root CA (`ca.crt`) on the OS
```bash
sudo cp ca.crt /usr/local/share/ca-certificates/corp-ca.crt
sudo update-ca-certificates
# Verify trust without -k:
curl -sI https://nc2.corp.local/status.php | head -n 1
```
*(Also import `ca.crt` into Nextcloud in Section 2.2, into the OnlyOffice DS container in Section 3.3, and onto user workstations for HTTPS `direct` mode.)*

### 1.5. Upstream Reverse Proxy / Gateway (e.g., pfSense / HAProxy / External Nginx)
> [!WARNING] Common Production Outage Cause
> If an upstream proxy forwards traffic over **`HTTP/1.0`** without passing the real client IP (`X-Forwarded-For` / `X-Real-IP`), two severe outages happen under load:
> 1. Thousands of `SSL_read unexpected eof` errors and broken keepalive connections.
> 2. **All** users and **all** peer Nextcloud servers appear to come from the **single proxy IP** — a few wrong user passwords trigger Nextcloud Brute-Force Protection (**HTTP `429`**) and throttle **every** S2S peer behind that proxy (delays up to ~25s per request → `499` / `offline` flapping).

Verify and configure on the upstream reverse proxy / load balancer:
- Use **`HTTP/1.1`** with upstream keepalive (never `HTTP/1.0`).
- Forward original headers: `Host`, `X-Forwarded-For`, `X-Real-IP`, `X-Forwarded-Proto: https`, `X-Forwarded-Host`.
- **Do NOT strip** custom headers `X-MF-Node-Id`, `X-MF-Timestamp`, `X-MF-Nonce`, `X-MF-Signature` (otherwise peers fail with `403 missing_headers`).
- **Do NOT rewrite** `/index.php/apps/mesh_federation/s2s/v1/...` paths or inject double slashes `//index.php` (otherwise peers fail with `403 signature_mismatch`).
- Exclude `/index.php/apps/mesh_federation/s2s/` from caching, WAF/ModSecurity blocks, and strict `limit_req`, and allowlist peer Nextcloud IPs in Fail2ban.
- For OnlyOffice WebSockets: allow `Upgrade: websocket` and `Connection: Upgrade`, and set tunnel/backend timeouts to **`>= 3600s`**.

### 1.6. Local Nginx on the Nextcloud VM
1. Restore real client IP behind your reverse proxy (replace `10.0.0.10` with your proxy IP), raise upload size, and raise `worker_connections`:
   ```nginx
   # Inside http{} or server{} of your Nextcloud vhost:
   set_real_ip_from 10.0.0.10;
   real_ip_header X-Forwarded-For;
   real_ip_recursive on;

   client_max_body_size 10G;
   ```
   Check `/etc/nginx/nginx.conf`:
   ```bash
   grep -n 'worker_connections' /etc/nginx/nginx.conf   # Target: 4096 or higher
   ```
2. Verify `Mesh Federation` proxy snippet placement (`mf-maps.conf` in `http{}`, `mf-locations.inc` included **inside the HTTPS `server{}` block**, not in the port-80 redirect block):
   ```bash
   sudo -u www-data php /var/www/nextcloud/occ mesh:nginx:config
   ls -l /etc/nginx/conf.d/mf-maps.conf /etc/nginx/conf.d/mf-locations.inc
   sudo grep -Rn 'mf-locations.inc' /etc/nginx/sites-enabled/ /etc/nginx/conf.d/
   sudo nginx -t
   ```
   - When using an internal root `ca.crt` with `allow_insecure_tls = false`, set `proxy_ssl_ca_path` (`--proxy-ssl-ca`) so Nginx emits `proxy_ssl_verify on;`.
   - Test proxied reachability to each peer DS:
     ```bash
     curl -s https://nc1.corp.local/mf-ds-proxy/<NODE2_UID>/healthcheck
     # Expected: true (HTTP 200)
     ```
   - Note: `mf-nginx-apply` rejects symlinks and retains the latest **20** backups in `/var/backups/mf-nginx/`.

### 1.7. PHP-FPM & OPcache Tuning
Overloaded PHP-FPM causes `upstream timed out`, `504`, `499`, and even false `failover-vote` storms when peers time out polling `/s2s/v1/health`.

```bash
# Check current limits & pool size
php -i | grep -E "opcache\.enable|memory_limit|max_execution_time"
grep -E "^(pm |pm\.|request_terminate_timeout)" /etc/php/*/fpm/pool.d/www.conf
```
Recommended settings in `/etc/php/8.2/fpm/pool.d/www.conf` (or `8.3` — adjust `pm.max_children` to your RAM; ~100–150 MB per worker):
```ini
pm = dynamic
pm.max_children = 40          ; 40–80+ for busy sites / 8–16 GB RAM
pm.start_servers = 10
pm.min_spare_servers = 8
pm.max_spare_servers = 20
pm.max_requests = 1000
request_terminate_timeout = 3600s
```
Apply and verify:
```bash
sudo php-fpm8.2 -t            # or php-fpm8.3 -t
sudo systemctl reload php8.2-fpm
```
> [!IMPORTANT] Always Reload PHP-FPM After Upgrading `mesh_federation`
> With OPcache enabled, CLI (`occ`) immediately runs new PHP code while HTTP requests may keep executing stale cached bytecode until you run `sudo systemctl reload php8.2-fpm` (or `php8.3-fpm`).

### 1.8. PostgreSQL 14+ & Redis
```bash
# Check max_connections (target >= 150–200 so PHP-FPM + cron never exhaust slots)
sudo -u postgres psql -c "SHOW max_connections;"
sudo -u postgres psql -c "SELECT state, count(*) FROM pg_stat_activity GROUP BY state;"

# Check PostgreSQL error log for exhausted connections or deadlocks
sudo grep -iE 'too many clients|deadlock|lock timeout|fatal' \
  /var/log/postgresql/postgresql-*.log | tail -n 25

# Verify Redis is running
redis-cli ping   # Expected: PONG
```
If `max_connections` is too low (default `100`), raise it in `/etc/postgresql/*/main/postgresql.conf` (`max_connections = 200`) and restart PostgreSQL during a maintenance window.

---

## 2. Nextcloud Application & `mesh_federation` (`v0.6.9`)

### 2.1. Required Settings in `config.php`
Run the built-in config checker first:
```bash
sudo -u www-data php /var/www/nextcloud/occ mesh:config:check --offline
```
Verify `/var/www/nextcloud/config/config.php` contains the equivalent settings on **every** node:
```php
// Required for S2S connections to internal/private IPs (10.x / 172.16.x / 192.168.x):
'allow_local_remote_servers' => true,
// Required in air-gapped networks (prevents outbound internet timeouts):
'has_internet_connection' => false,
// Exact hostnames from Base URL (no trailing slash or subdir):
'trusted_domains' => [
    0 => 'nc1.corp.local',
],
// IP of your upstream reverse proxy / load balancer (critical for real IP & brute-force):
'trusted_proxies' => ['10.0.0.10'],
'overwriteprotocol' => 'https',
'overwrite.cli.url' => 'https://nc1.corp.local',

// APCu + Redis greatly reduce PostgreSQL load and speed up S2S responses:
'memcache.local' => '\OC\Memcache\APCu',
'memcache.distributed' => '\OC\Memcache\Redis',
'memcache.locking' => '\OC\Memcache\Redis',
'redis' => [
    'host' => '127.0.0.1',
    'port' => 6379,
],

// Prevent heavy xlsx/office thumbnail conversion from causing 504 PHP-FPM storms:
'enable_previews' => true,
'enabledPreviewProviders' => [
    'OC\Preview\PNG',
    'OC\Preview\JPEG',
    'OC\Preview\GIF',
    'OC\Preview\BMP',
    'OC\Preview\TXT',
    'OC\Preview\MarkDown',
],
```
*(In a production incident, OnlyOffice `/converter` `xlsx -> jpeg` previews triggered 53 `504` timeouts and crashed PHP-FPM — keep office preview providers disabled during large collaborative spreadsheet trainings.)*

### 2.2. Trust Corporate `ca.crt` Inside Nextcloud
```bash
sudo -u www-data php /var/www/nextcloud/occ security:certificates:import \
  /usr/local/share/ca-certificates/corp-ca.crt
sudo -u www-data php /var/www/nextcloud/occ security:certificates
```
*(When `ca.crt` is properly trusted on the OS, inside Nextcloud, and inside the DS container, keep **Allow self-signed HTTPS certificates** disabled.)*

### 2.3. Brute-Force Protection & Fixing `HTTP 429` Throttling
If a reverse proxy IP (e.g., `10.0.0.10`) was hit by failed logins before `trusted_proxies` / `set_real_ip_from` was configured, Nextcloud slows down **all** traffic from that IP (including S2S!).

```bash
# Inspect current brute-force blocks
sudo -u postgres psql -d nextcloud -c "
  SELECT id, ip, occurred, subnet, action
  FROM oc_bruteforce_attempts
  ORDER BY occurred DESC
  LIMIT 20;
"

# Reset accumulated block for your reverse proxy / peer IP if needed
sudo -u www-data php /var/www/nextcloud/occ security:bruteforce:reset 10.0.0.10

# Optionally allowlist internal proxy/peer subnets in Nextcloud (verify app is enabled)
sudo -u www-data php /var/www/nextcloud/occ app:enable bruteforcesettings
```
After enabling `bruteforcesettings`, open **Administration settings → Security → Brute-force IP whitelist** and add internal peer Nextcloud CIDRs / IPs (after properly configuring `trusted_proxies` and `set_real_ip_from`!).

### 2.4. System Cron (`cron.php`)
Background jobs (`HealthCheckJob` every 2 min, `SyncQueueJob` every 1 min incl. hourly `mf_nonces`/`mf_audit_log` cleanup, `AutoForceSaveJob` every 3 min, `ReconcileSharesJob` every 15 min) require **Cron** mode (never `AJAX`):

```bash
sudo crontab -u www-data -l
# If missing, add cron.php every 5 minutes and switch mode:
(sudo crontab -u www-data -l 2>/dev/null; echo '*/5 * * * * php -f /var/www/nextcloud/cron.php') | sudo crontab -u www-data -
sudo -u www-data php /var/www/nextcloud/occ background:cron

# Confirm lastcron is recent (< 300–600s old)
sudo -u www-data php /var/www/nextcloud/occ config:app:get core lastcron
```

### 2.5. Installing or Upgrading `mesh_federation` to `v0.6.9`
```bash
sudo tar -xzf mesh_federation-0.6.9.tar.gz -C /var/www/nextcloud/custom_apps/
sudo chown -R www-data:www-data /var/www/nextcloud/custom_apps/mesh_federation
sudo -u www-data php /var/www/nextcloud/occ app:enable mesh_federation
sudo -u www-data php /var/www/nextcloud/occ upgrade
# CRITICAL: flush OPcache so HTTP requests immediately use the new version
sudo systemctl reload php8.2-fpm   # or php8.3-fpm
sudo -u www-data php /var/www/nextcloud/occ app:list | grep mesh_federation
```
*(Note: If you previously installed `mesh_federation` under `/var/www/nextcloud/apps/`, extract there instead of `custom_apps/` so two copies do not conflict.)*

### 2.6. Diagnostics, Built-In Debug Panel (`v0.6.9`) & Log Inspection
1. **In the Web UI (fastest):** open **Mesh Federation → Nodes & Links**:
   - Check for a clickable red/amber chip under **Status / Ping** in **Connected Nodes** (e.g., `HTTP 403 · timestamp_skew`, `HTTP 503 · nonce_db_error`, `timeout`, or `drift +42s`).
   - Scroll to **S2S Diagnostics & Debug Log**:
     - All S2S failures (`HTTP >= 400`, `NET` errors) and clock drift (`> 15s`) are **always** recorded in `<datadirectory>/mf-s2s-debug.log` (512 KiB ring log, works even if PostgreSQL fails).
     - Toggle **Verbose S2S Debug** on during live troubleshooting to also capture `200 OK` calls.
     - Click **Copy Report** to copy a sanitized JSON snapshot (no private keys, JWT secrets, bootstrap tokens, or full signatures).
2. **CLI status & Prometheus metrics:**
   ```bash
   sudo -u www-data php /var/www/nextcloud/occ mesh:status --json
   # Admin HTTP endpoint: GET /index.php/apps/mesh_federation/api/v1/metrics?format=prometheus
   ```
3. **Verify `node_uid` uniqueness and matching Ed25519 `public_key` in PostgreSQL:**
   ```bash
   sudo -u postgres psql -d nextcloud -c "
     SELECT display_name, node_uid, is_local, status,
            left(public_key, 24) AS pub_prefix, base_url
     FROM oc_mf_nodes
     ORDER BY is_local DESC, display_name;
   "
   ```
   - Every node must have a **unique** `node_uid`.
   - `pub_prefix` of `Node-2` stored on `Node-1` must match `Node-2`'s own `is_local = t` row.
   - `base_url` must have **no trailing slash** and **no subdirectory**.
4. **Quick log inspection commands:**
   ```bash
   # Mesh Federation ring debug log (v0.6.9+)
   sudo tail -n 30 /var/www/nextcloud/data/mf-s2s-debug.log

   # Nginx access & error logs (403, 429, 499, 502, 504)
   sudo grep -E 's2s/v1/' /var/log/nginx/access.log | tail -n 40
   sudo grep -E '" (403|429|499|502|503|504) ' /var/log/nginx/access.log | tail -n 40
   sudo grep -iE 'mesh_federation|timed out|failed|unexpected eof|fpm\.sock' \
     /var/log/nginx/error.log | tail -n 30

   # Nextcloud application log
   sudo grep -iE 'mesh_federation|PDOException|deadlock|too many|Could not resolve' \
     /var/www/nextcloud/data/nextcloud.log | tail -n 30
   ```
5. **Reason-code quick lookup:**

| Reason | HTTP | Meaning & Fix |
| --- | --- | --- |
| `missing_headers` | `403` | Upstream proxy stripped one or more `X-MF-*` headers (check `Detail`). |
| `unknown_node` | `403` | Caller `node_uid` is not registered locally — re-link peers via Handshake. |
| `timestamp_skew` | `403` | Clock skew `> ±120s` — check `chronyc tracking` and disable hypervisor time sync. |
| `clock_drift` | `200` | Warning only (`> ±15s` drift) — sync `chrony` before it hits `±120s`. |
| `signature_mismatch` | `403` | Mismatched `public_key`, proxy rewrote URI path, or body was altered. |
| `replay_nonce` | `403` | Duplicate `X-MF-Nonce` inside 180s window (fixed in `0.6.9` for `sendViaRelay()`). |
| `nonce_db_error` | `503` | PostgreSQL error while inserting nonce — check DB connections/locks/disk. |
| `timeout` / `connection_reset` | `NET` | Peer PHP-FPM/Nginx timed out or closed TLS early (tune `pm.max_children` & HTTP/1.1 keepalive). |
| `tls_error` | `NET` | Untrusted/expired certificate — install `ca.crt` or check hostname SANs. |
| `dns_error` / `connect_refused` | `NET` | Split-DNS failure or firewall/port closed. |

---

## 3. OnlyOffice DocumentServer VM (Ubuntu 22.04 + Docker)

OnlyOffice DocumentServer runs on a **separate Ubuntu 22.04 VM with Docker**.

### 3.1. Time Synchronization with `chrony` (Host & Container)
Apply the same `chrony` configuration from Section 1.1 on the DS VM and verify host and container UTC clocks match the Nextcloud VMs (`< 1–2s` difference):

```bash
timedatectl status
chronyc tracking
chronyc sources -v
echo "host=$(date -u +%s)"
echo "ds=$(docker exec onlyoffice-documentserver date -u +%s)"
```
*(Replace `onlyoffice-documentserver` with your actual container name from `docker ps --format '{{.Names}}'`. Drifted DS clocks trigger JWT errors `Cannot handle token with iat prior to ...`.)*

### 3.2. Separation, Sizing & Host Limits
- In `mesh_federation`, **`--ds-internal-url`** must point to the **DS VM network address** (e.g., `http://ds1-vm.corp.local:8080`), **never** `127.0.0.1`.
- Recommended sizing for **~300 concurrent editors** in one spreadsheet: **8–16+ GB RAM**, **4–8+ vCPU**, `NODE_OPTIONS="--max-old-space-size=8192"`, and container `ulimit` `nofile=65536:65536`.
- Check live container health and resources:
  ```bash
  docker ps --format "table {{.Names}}\t{{.Status}}\t{{.Ports}}"
  docker stats --no-stream
  ```

### 3.3. Internal Root CA (`ca.crt`) & Certificates in the DS Container
- Mount both the DS TLS certificate/key **and** your internal root **`ca.crt`** into the DS container (e.g., `/var/www/onlyoffice/Data/certs/` and OS trust store inside the container so Node/DS trusts HTTPS callbacks to Nextcloud without `NODE_TLS_REJECT_UNAUTHORIZED=0`).
- Test DS healthcheck from the **Nextcloud VM** (and from peer Nextcloud VMs for `direct` / `proxy`):
  ```bash
  curl -sS https://ds1.corp.local/healthcheck     # Expected: true
  curl -sS http://ds1-vm.corp.local:8080/healthcheck
  ```

### 3.4. `local-production-linux.json` Checklist (`JWT`, `autoAssembly`, Private IP)
Inspect `/etc/onlyoffice/documentserver/local-production-linux.json` inside the container:
```bash
docker exec onlyoffice-documentserver cat /etc/onlyoffice/documentserver/local-production-linux.json
```
Verify:
1. **JWT matches `mesh_federation`:**
   - Either enabled on both sides with the **exact same secret** (`--ds-jwt-enabled=1`);
   - Or disabled on both sides (`--ds-jwt-enabled=0`).
2. **`autoAssembly` is enabled** (periodic saves, `status = 6`):
   ```json
   "autoAssembly": { "enable": true, "interval": "2m", "step": "1m" }
   ```
3. **Private IP access is allowed** (required for LAN/air-gapped Nextcloud callback/download):
   ```json
   "services": {
     "CoAuthoring": {
       "request-filtering-agent": {
         "allowPrivateIPAddress": true,
         "allowMetaIPAddress": true
       }
     }
   }
   ```
   *(If you edit `local-production-linux.json`, restart the DS services: `docker exec onlyoffice-documentserver supervisorctl restart all`.)*

### 3.5. Reverse Reachability (DS Container → Nextcloud VM) & DS Logs
The DS container **must** reach its local Nextcloud `base_url` to fetch files (`/onlyoffice/download/...`) and deliver saves (`/onlyoffice/callback/...`):
```bash
# Test from inside the DS container to its local Nextcloud
docker exec onlyoffice-documentserver curl -sI -m 5 \
  https://nc1.corp.local/index.php/apps/mesh_federation/s2s/v1/health | head -n 5

# Inspect recent DS errors (converter 504s, callback failures, JWT errors)
docker exec onlyoffice-documentserver tail -n 30 /var/log/onlyoffice/documentserver/docservice/out.log
docker exec onlyoffice-documentserver tail -n 30 /var/log/onlyoffice/documentserver/converter/out.log
docker exec onlyoffice-documentserver tail -n 30 /var/log/onlyoffice/documentserver/nginx.error.log
```
- **Pass criteria:** `curl` from inside the DS container connects cleanly (`HTTP 403` JSON without signature proves network, DNS, and TLS all succeed), and DS logs show no `JWT` `iat` drift errors or `ECONNREFUSED`/`ETIMEDOUT` on callback/download.

---

## 4. Final End-to-End Verification (`mesh_federation`)

1. **All peers `online` with zero drift warnings:** check `occ mesh:status --json` and **Nodes & Links → S2S Diagnostics & Debug Log** on every node.
2. **Access isolation:** a regular (non-admin) user does **not** see the `Mesh Federation` top-bar icon and receives `403` on `/apps/mesh_federation/`.
3. **Co-editing & replication test:** publish a test `.xlsx` on Node-1, share with a group on Node-2..N, confirm the **`Federation`** folder appears on peers, open simultaneously from 2+ servers, verify live cursors, close or trigger ForceSave, and confirm `Rev` increments and matches across all nodes.
4. **Network-split check (per chosen policy):** under `manual_branch`, briefly block S2S to Master → peers enter read-only fallback without seizing Master → restore link → shared session resumes.

---

## Related Notes
- [user-guide.md](user-guide.md) — Web UI, Discovery, and Section 8.5 Debug Log guide.
- [deployment-and-testing.md](deployment-and-testing.md) — Installation, Docker test cluster, and air-gapped CA setup.
- [architecture-spec.md](architecture-spec.md) — Internal architecture, DB schema, and S2S protocol.
