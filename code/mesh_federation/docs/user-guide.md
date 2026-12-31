---
created: 2026-11-29
status: done
tags: [federation, nextcloud_app, user_guide, onlyoffice, documentation]
---

# `Mesh Federation` User & Admin Guide

> [!NOTE] Documentation Currency
> This guide covers `mesh_federation` **`0.6.9`** on **Nextcloud 31**, **PHP 8.2/8.3**, **PostgreSQL 14+**, **Nginx**, and **OnlyOffice DocumentServer** (including `onlyoffice-documentserver-unlimited`). Keep this guide updated in lockstep with changes in `/code`.
> Both the Nextcloud web UI and the built-in Documentation tab support instant **RU / EN** language switching in the top-right header.

---

## 1. Purpose & Core Principle

Standard Nextcloud federation paired with multiple independent OnlyOffice DocumentServer instances suffers from lost edits and version rollbacks, because each DocumentServer runs an isolated in-memory session and overwrites the upstream file when the last local user closes their tab.

**`Mesh Federation`** solves this by separating **backup replica storage** from **active editing session coordination**:

```mermaid
flowchart LR
    U1["User on Node-1"] -->|Local DS| DS1["OnlyOffice DS-1 (Active Master)"]
    U2["User on Node-2"] -->|"Nginx /mf-ds-proxy/ (proxy)"| DS1
    U3["User on Node-3"] -->|"Nginx /mf-ds-proxy/ (proxy)"| DS1
    DS1 -->|"Callback status 2 / 6"| NC1["Nextcloud Node-1 (Epoch 1, Rev N)"]
    NC1 -->|"S2S Replication (epoch, rev, sha256)"| NC2["Nextcloud Node-2 (Replica)"]
    NC1 -->|"S2S Replication (epoch, rev, sha256)"| NC3["Nextcloud Node-3 (Replica)"]
```

- **Normal Operation:** Every shared document has one `Active Master` (initially the node where it was published). Users from all sites connect to **one shared session** on that Master's DocumentServer (either directly or via their local Nginx reverse proxy), seeing cursors and changes in real time.
- **Saving / `autoAssembly` (`status = 6` and `status = 2`):** The Master node saves the file to disk, increments `revision`, and pushes replicas to all participating nodes. Any stale packet with a lower `(epoch, revision)` is rejected, preventing rollbacks.
- **Master Failure:** Surviving nodes run a quorum- or priority-based failover to a healthy peer, increment `epoch`, and continue editing from the latest local replica on their own local DocumentServer.

---

## 2. Node Network Setup (Administrators Only)

> [!IMPORTANT] Access Control
> The **Mesh Federation** dashboard (top navigation graph icon and `/apps/mesh_federation/`) is visible and accessible **exclusively to members of the `admin` group**. Regular users work solely through the standard Nextcloud **Files** app.

Open **Mesh Federation** in the Nextcloud top navigation bar and switch to **Nodes & Links**.

![Nodes & Links Tab](assets/02-nodes-topology.png)

### 2.1. Initialize Local Node
Fill in **Local Node Initialization / Settings** on each server:
- **Node Name** — human-readable site label (e.g., `Node-1` or `Office-HQ`).
- **Local Nextcloud Base URL** — URL used by peer Nextcloud servers and your local DocumentServer to reach this Nextcloud over S2S (e.g., `https://nc1.corp.local`).
- **Local OnlyOffice DS Public URL** — browser-facing URL for your DocumentServer (used locally and in `direct` mode).
- **Local DS Internal URL** — backend URL used for `forcesave` calls and Nginx proxy generation. When DS runs in Docker on a **separate VM** (standard production layout), enter that VM's address and published port (e.g., `http://ds1-vm.corp.local:8080`), never `127.0.0.1`.
- **Local DS JWT Secret** — JWT secret configured in this site's DocumentServer (leave empty when updating other fields to retain the stored secret).
- **Enable JWT signing for OnlyOffice DocumentServer** — toggles JWT signing. If JWT is disabled in your DS container, uncheck this option (or pass `--ds-jwt-enabled=0`), and `mesh_federation` will omit JWT signatures from editor config, `ForceSave`, and callback validation.
- **Allow self-signed HTTPS certificates (S2S / DS)** — relaxes TLS verification (`verify => false`) for **server-side** PHP requests (S2S, DS file fetch, and `ForceSave`). Does not affect end-user browsers: for HTTPS `direct` mode with an internal CA, install `ca.crt` on workstations/browsers and run `occ security:certificates:import` on the Nextcloud VM (see [deployment-and-testing.md](deployment-and-testing.md#5-air-gapped-deployment-no-internet-access)).
- **Large-file pull temp directory (optional)** — custom directory for streaming large-file pulls (`pull_temp_dir`; defaults to `<datadirectory>/mf-tmp` instead of `/tmp`).
- **CA certificate path for Nginx `proxy_ssl_verify` (optional)** — absolute path to your corporate root `ca.crt` (e.g., `/etc/ssl/certs/corp-root-ca.crt`). When set and self-signed relaxation is **off**, generated Nginx `proxy` blocks enable strict `proxy_ssl_verify on;`.
- **Audit log retention (days)** — retention window for `mf_audit_log` pruning (default **`180`** days, range `1–3650`).
- **Node Bootstrap Token** — temporary token shared with peers during linking. Click **Copy** to copy it, or **Regenerate** to issue a fresh token with a **1-hour TTL** (`bootstrap_token_expires_at`); legacy tokens have no expiry until regenerated. Failed handshake attempts are rate-limited (**10 failures per 5 min -> HTTP `429`**).
- **Rotate Keys** — generates a new Ed25519 keypair and broadcasts a signed key-rotation notice (`/s2s/v1/key-rotate`) to connected peers. Only needed if a server is compromised or during scheduled security key rotation.

If any registered node uses plaintext `http://`, a warning banner reminds admins to switch to `https://` in production.

Click **Save Local Node**. The header badge updates with `JWT: ON/OFF` and `TLS: strict/relaxed`.

> [!TIP] Initializing & Toggling JWT/TLS via CLI (`occ`)
> ```bash
> # With JWT enabled, strict HTTPS, custom pull temp dir, CA verify, and retention:
> php occ mesh:node:init \
>   --name="Node-1" \
>   --base-url="https://nc1.corp.local" \
>   --ds-public-url="https://ds1.corp.local" \
>   --ds-internal-url="http://ds1-vm.corp.local:8080" \
>   --ds-jwt-secret="YOUR_SECRET" \
>   --ds-jwt-enabled=1 \
>   --allow-insecure-tls=0 \
>   --temp-dir="/var/cache/mf-tmp" \
>   --proxy-ssl-ca="/etc/ssl/certs/corp-root-ca.crt" \
>   --audit-retention-days=180
>
> # Disable JWT on this node:
> php occ mesh:node:init \
>   --name="Node-1" \
>   --base-url="http://nc1.corp.local" \
>   --ds-public-url="http://ds1.corp.local" \
>   --ds-jwt-enabled=0
> ```

### 2.2. Connecting Peers (Arbitrary Link Graph)
Under **Connect Peer (Arbitrary Graph Link)** you can link any pair of servers without forcing a full mesh or star:
1. Enter **Remote Nextcloud Base URL** and its **Bootstrap Token**.
2. Choose **Peer DocumentServer Access Mode**:
   - **`proxy` (recommended for isolated/VPN sites):** user browsers talk exclusively to their local Nextcloud (`/mf-ds-proxy/<peer_uid>/...`), while local Nginx proxies HTTP and WebSocket frames to the remote DS.
   - **`direct`:** user browsers connect straight to the remote node's `Public URL`.
3. Optionally restrict **Allowed Groups** (comma-separated) so remote discovery exposes only users in those groups instead of the full directory.
4. Click **Perform Handshake & Connect** — both nodes exchange **Ed25519** public keys.

In **Connected Nodes**, you can anytime:
- copy the full `Node UID` using the inline copy button next to the shortened ID;
- toggle `proxy` / `direct` mode for any link;
- click **Discovery** to enable/disable principal listing (`allow_discovery`) and edit `allowed_groups` for that peer without re-linking (see Section 8 for full details);
- click **Probe** to test signed S2S reachability and measure round-trip latency (ms);
- click **Delete** to remove a link (returns `409 Conflict` when active resources still reference that peer, with a confirmation prompt to force removal and recalculate quorum).

In partial-mesh graphs where two participants are not directly linked (or a direct transport hop fails), signed S2S calls relay transparently via an intermediate linked peer (`/s2s/v1/relay`, preserving end-to-end Ed25519 headers, up to **3 hops**).

### 2.3. HTTP/HTTPS Mixing & Manual Nginx Snippet Setup
Both **HTTP** and **HTTPS** are supported across any mix of Nextcloud and DS servers:
- If Nextcloud is loaded over `https://` while the local DS `Public URL` uses `http://`, the editor frontend automatically routes the local DS through `/mf-ds-proxy/<local_uid>/` to prevent Mixed Content browser errors.
- If a target DocumentServer uses `https://`, `NginxConfigService.php` automatically adds `proxy_ssl_server_name on;`. When `proxy_ssl_ca_path` is configured and **Allow self-signed HTTPS certificates** is off, it emits strict `proxy_ssl_verify on;`, `proxy_ssl_trusted_certificate <path>;`, and `proxy_ssl_verify_depth 2;`; otherwise it emits `proxy_ssl_verify off;`.

You can copy the generated config from the **Nginx Proxy** tab or deploy it via commands on **each Nextcloud VM using `proxy` links**:

```bash
# 1. Generate both split config files directly
sudo -u www-data php /var/www/nextcloud/occ mesh:nginx:config --maps | sudo tee /etc/nginx/conf.d/mf-maps.conf > /dev/null
sudo -u www-data php /var/www/nextcloud/occ mesh:nginx:config --locations | sudo tee /etc/nginx/conf.d/mf-locations.inc > /dev/null

# 2. ONE-TIME: locate your Nextcloud vhost file
sudo grep -rl 'nc1.example.com' /etc/nginx/sites-enabled/ /etc/nginx/conf.d/

# 3. ONE-TIME: include mf-locations.inc inside its HTTPS / fastcgi_pass server{} block
sudo grep -q 'mf-locations.inc' /etc/nginx/sites-enabled/nextcloud || \
  sudo sed -i '/server_name .*nc1\.example\.com/a\    include /etc/nginx/conf.d/mf-locations.inc;' /etc/nginx/sites-enabled/nextcloud

# 4. Test and reload Nginx
sudo nginx -t && sudo systemctl reload nginx
```

> [!IMPORTANT] `.inc` Extension & `^~` Modifier
> Keeping `.inc` prevents `include /etc/nginx/conf.d/*.conf;` at `http{}` level from loading `location` blocks. The `^~` modifier ensures `.js` / `.css` requests for OnlyOffice are never captured by Nextcloud's static-asset regex rules.

### Automatic Nginx Config Application (UI Button & Auto-Apply)

The app can apply generated proxy rules directly to the local server's Nginx via the **Apply to Nginx** button in **Nginx Proxy**, `occ mesh:nginx:apply` (`--status` to inspect), and **auto-apply** whenever local settings, `direct` ↔ `proxy` link modes, or peer links change.

How it works: PHP (`www-data`) writes staged snippets and invokes `/usr/local/sbin/mf-nginx-apply` via `sudo -n`. The helper verifies no staging or destination path is a symlink, backs up existing configs to `/var/backups/mf-nginx/<timestamp>/` (automatically retaining the latest **20** backup directories), installs updated files, validates `nginx -t`, and runs `nginx -s reload` — rolling back automatically on any syntax error. `install-nginx-helper.sh` automatically selects the HTTPS / `fastcgi_pass` `server{}` block instead of a port-80 redirect block.

**One-time setup on each Nextcloud VM (pick either option):**

- **Option A — Directly from the Web UI (with OS password prompt):**
  1. Open **Nginx Proxy** and click **Apply to Nginx**.
  2. If the helper is not yet installed, an authorization form asks once for an **OS administrator (sudo) username and password**.
  3. Using an isolated PTY (`bin/mf-elevate.py`), the app runs `bin/install-nginx-helper.sh`, installs `mf-nginx-apply`, wires `include mf-locations.inc;` into your Nextcloud vhost, and reloads Nginx.
  4. **Credentials are never stored or logged** — once installed, all future topology switches apply automatically with no password required.

- **Option B — One SSH command:**
  ```bash
  sudo bash /var/www/nextcloud/custom_apps/mesh_federation/bin/install-nginx-helper.sh
  ```

> [!NOTE] Security & Docker Dev Cluster
> - The `sudoers` rule permits only `/usr/local/sbin/mf-nginx-apply` with no arguments; paths are locked inside root-owned `/etc/mf-nginx-apply.conf`.
> - In `code/dev-cluster`, where `nc*-app` (PHP) and `nc*-web` (Nginx) live in separate containers, Nginx is applied by `bootstrap_cluster.py` rather than inside the PHP container.

---

## 3. Working with Shared Documents

Switch to **Documents & Sharing**.

![Documents & Sharing Tab](assets/01-resources-tab.png)

### 3.1. Publishing a File to Mesh Federation
1. Under **Publish Local File to Mesh Federation**, select any local file across your root folder or subfolders (use the filter box above the dropdown to narrow by folder path or filename). Both **OnlyOffice formats** (`.xlsx`, `.docx`, `.pptx`, `.csv`, `.ods`, `.odt`, `.odp`, etc.) and **arbitrary files** (`.zip`, `.pdf`, `.txt`, `.png`, `.tar.gz`, etc. up to 5 GB via streaming transfer) are supported.
2. Choose a **Failover Policy**:
   - **`priority_quorum` (recommended for 3+ nodes):** switches Master only with majority quorum among reachable participants, preventing split-brain.
   - **`priority_auto`:** highest-priority reachable node takes over Master without strict quorum (best for 2 nodes; divergence creates conflict copies without overwriting).
   - **`manual_branch`:** disables automatic failover; users on isolated nodes see `Read-Only Fallback` until manually creating an autonomous local branch.
3. Click **Publish to Mesh**.

### 3.2. Granting Access to Users & Groups (Local or Remote)
Use the search box above **Available Federated Documents** (`#mf-resources-filter`) to filter resources by filename or path.

1. Click **Share** next to a document in **Available Federated Documents**.
2. Select:
   - **Target Node (Peer)** (`Node-2`, or `(This server — local sharing)`);
   - **Principal Type:** `User (user)` or `Group (group)`;
   - **Username or Group ID** — automatically populated as a searchable dropdown list of users or groups from the selected server (both for `(This server — local sharing)` and for connected peers with S2S discovery enabled; includes a refresh `↻` button and manual-entry fallback if a remote peer is offline or discovery is disabled);
   - **Permissions:** **`Read & Write (R/W)`** or **`Read Only (R)`**;
   - **Expiration Date (optional):** set an expiry timestamp (`expires_at`); expired shares are automatically revoked by `ReconcileSharesJob` (every 15 min) and `occ mesh:sync`;
   - **Node Failover Priority** (smaller integer = higher priority; origin defaults to `10`, peers commonly `20`, `30`, ...).
3. Click **Send Invite & Replica**. The remote node receives a replica in `/Federation/`, and matching users see a **`Federation`** folder in Nextcloud **Files**.

### 3.3. Local Resharing, Updating Origin Files, Sync Status, Audit & Deletion
- **Automatic update sync from Origin (`NodeWrittenEvent`):** When you overwrite or update a published file on its `Origin` server in Nextcloud **Files** or via WebDAV (for example uploading a newer `archive.zip`, `manual.pdf`, or editing `notes.txt`), `mesh_federation` verifies SHA-256, bumps `revision + 1`, and automatically distributes the update to all peers. Files **`> 16 MiB`** are hashed asynchronously in the background so large 5 GB WebDAV PUT requests do not block. Transfers **`> 4 MiB`** stream via zero-RAM S2S pull into `pull_temp_dir` with HTTP **`Range` (`206`) resume** (up to 3 attempts) and a `disk_free_space()` preflight check.
- **Per-peer sync status & actions in the table:** Status badges show each participant's synced revision and pending queue attempts. Primary inline actions keep each row compact (**Open** / **Download** + **Files**, **Share**, plus contextual **Resolve Conflict** / **Retry**); rare and destructive operations (**Handoff**, **Branch**, **Audit Log**, **Failover**, and **Delete**) live inside the **`⋯`** row menu (with custom confirmation modals and busy spinners). **Copy** buttons sit next to the Bootstrap Token, each peer's Node UID, and the Nginx Proxy snippet.
- **Local resharing on a peer node:** An admin on `Node-2` can share a received federated file with additional local users/groups either via **Share** in Mesh Federation or via Nextcloud's built-in **Files** Share dialog (`NextcloudShareListener` automatically syncs standard shares into `mf_shares` and pushes authorization to Active Master).
- **Revoking individual shares (`×`):** Click `×` next to any user/group in **Access (Shares)** (or remove a standard share in Files). Access is revoked cluster-wide and the file disappears from that recipient's `/Federation/`; if zero shares remain on a recipient node, its local replica and resource row are removed completely.
- **Removing a document from Mesh Federation:** Clicking **Delete** in Actions unpublishes the resource, revokes all shares, and removes peer replicas while preserving the original file on `Origin`. Deleting the original file inside **Files** on `Origin` automatically triggers `BeforeNodeDeletedEvent` to clean up all peer replicas.

### 3.4. Mesh Folder Sync (Auto-Publishing Subfolders)
Under **Mesh Folder Sync (Auto-Publish Subfolder)** you can register a dedicated local subfolder (for example `/TeamShared`, never `/` or `/Federation` / `/MeshFederation`) with target node/user/group shares, permissions, failover mode, and optional expiry:
- Click **Add Folder** to register the folder in `mf_folders` and immediately publish existing files (up to depth 8, 500 files per scan).
- Any new file uploaded into that folder triggers `NodeCreatedEvent` and is published and shared automatically.
- `ReconcileSharesJob` rescans watched folders every 15 minutes as a safety net.

---

## 4. Real-Time Co-Editing

- **Regular Users:** Open **Files -> `Federation`** and click any document to enter the live OnlyOffice co-editing session directly (header displays title, `Master / Epoch / Mode / State` badges, refresh icon **↻**, and **Files** button; admin-only buttons are hidden).
- **Administrators:** Can open documents from `Federation` or click **Open** in Mesh Federation (additionally accessing **`ForceSave`**, **`Failover`**, **`Branch`**, **↻**, and **`Mesh`**).

### How the App Chooses Which DocumentServer Opens a File

Short version: **standard personal files open on the site's local OnlyOffice; federated files always open on Active Master's OnlyOffice** (every site joins one shared DS session). A peer's local DS only serves federated files during read-only fallback or autonomous branching.

1. **Standard (non-federated) files** continue using Nextcloud's built-in `onlyoffice` app as usual.
2. **Federated files (`/Federation/`):**
   - **OnlyOffice-editable formats** (`.xlsx`, `.docx`, `.pptx`, `.csv`, `.odt`, etc., flagged with badge `OnlyOffice`) are intercepted in Files UI by `js/files-action.js`, redirecting to `/apps/mesh_federation/editor/{resourceUid}` backed by `OnlyofficeService::resolveSessionForUser`.
   - **Other formats (`File Sync` mode — `.pdf`, `.txt`, `.zip`, `.png`, etc.)** are **not intercepted**: clicking them in Nextcloud **Files -> `Federation`** opens Nextcloud's built-in PDF viewer, Text editor, image viewer, or file download directly. In the Mesh Federation dashboard, these rows provide **Download** (streamed zero-RAM `/api/v1/resources/{uid}/download`) and **Open in Files** actions.
3. **`resolveSessionForUser` flow:**
   - **User on Master:** builds local config (`connection_mode = local`) pointing directly to Master's DS.
   - **User on Peer:** queries Master over Ed25519 S2S (`POST /s2s/v1/resources/{uid}/session`, relayed via `/s2s/v1/relay` in partial meshes when needed) as `node_uid:user_id`. Master passes `editorConfig.lang` (`ru` / `en`, from `?lang=` -> `viewer_lang`) **before JWT signing**, and issues the shared `document.key`, Master download URL, Master `callbackUrl`, and Master DS JWT. Browser connects in `direct` or `proxy` mode.
4. **Saving:** Master DS posts `status = 2/6` callbacks to Master -> `handleCallback` verifies SHA-256, bumps `revision + 1` on change, and enqueues replication to peers. Clicking ForceSave on a peer proxies to Master over S2S.
5. **Read-Only Fallback (`manual_branch` / no quorum):** If Master is unreachable and automatic promotion does not apply, peers serve local replicas on their local DS in read-only mode (`mode: view`, `edit: false`, key suffix `_ro`). Editing resumes once Master returns or when an autonomous branch is explicitly created.

### `direct` vs `proxy` Traffic Modes (3-Node Example)

Example: **Server-1 = Master** (`nc1` + `ds1`), **Server-2** (`nc2` + `ds2`), **Server-3** (`nc3` + `ds3`).

> [!IMPORTANT] Key Takeaway
> In **both** modes, editing executes on **`ds1`**. Setting a link to `direct` vs `proxy` changes **only** the network path the browser uses to reach `ds1`. Local `ds2` and `ds3` do not participate during normal collaborative editing.

#### `direct` Mode — Browser Connects Straight to Master DS
Browser on Site 2 can resolve and reach `ds1` directly (HTTPS + WebSocket allowed):

```text
SITE 2                              SITE 1 (Master)
──────                              ───────────────
Admin-2 Browser
   │
   │ 1. Click file in Files
   ▼
NC-2 ──── 2. S2S session request ─────► NC-1
   ◄────── 3. Config: "connect to ds1" ─┘
   │
   │ 4. Browser loads editor & WebSocket directly:
   └──────────────────────────────────► DS-1
                                          │ 5. Fetches file from NC-1
                                          │ 6. Posts save callbacks to NC-1
                                          ▼
                                         NC-1 ── 7. Replicates file ──► NC-2, NC-3
```

#### `proxy` Mode — Local Nginx Proxies to Master DS
Browser on Site 2 can reach **only its own server (`nc2`)**, while `nc2` can reach `ds1` server-to-server:

```text
SITE 2                                     SITE 1 (Master)
──────                                     ───────────────
Admin-2 Browser
   │
   │ 1. https://nc2.corp.local/mf-ds-proxy/UID1/web-apps/...
   │ 2. wss://nc2.corp.local/mf-ds-proxy/UID1/doc/...  (WebSocket)
   ▼
Nginx on NC-2
   │  Strips /mf-ds-proxy/UID1/ prefix and proxies:
   └──── 3. http://ds1/web-apps/... ───────► DS-1
         http://ds1/doc/... (WebSocket)       │
                                              │ 4. Fetches file from NC-1
                                              │ 5. Posts callbacks to NC-1
                                              ▼
                                             NC-1 ── 6. Replicates file ──► NC-2, NC-3
```

#### Choosing Between Modes
- **`direct`:** Browsers across all sites can reach every DS (flat corporate network + internal root CA installed on endpoints). Less Nginx proxy load.
- **`proxy`:** Segmented networks / NAT / firewalls where workstations access only their local Nextcloud.

Modes are configured **per link** (`nc2 <-> nc1` can use `proxy` while `nc3 <-> nc1` uses `direct`).

### Master Node vs Peer Proxy Screenshots

On `Active Master` (`Node-1`), the session opens locally (`Mode: local`):

![OnlyOffice Editor on Node-1](assets/03-editor-node1.png)

On `Node-2` at the exact same moment, the **same session** on `DS-1` opens transparently through local Nginx (`Mode: proxy`):

![OnlyOffice Editor on Node-2 in proxy mode](assets/04-editor-node2-proxy.png)

### Editor Top Status Bar

| Element | Purpose |
| --- | --- |
| `Master: Node-X` | Displays which server currently hosts the live editing session |
| `Epoch: E / Rev: R` | Current ownership epoch and monotonic saved file revision |
| `Mode: local / proxy / direct` | Browser-to-DocumentServer connection mode |
| State (`synced` / `editing` / `readonly` / `conflict`) | Current resource state on this node |
| **ForceSave** | Flushes in-memory DS edits to Master disk (`status = 6`) and triggers immediate peer replication |
| **Failover** | Probes Master reachability and runs Failover if Master is down |
| **Branch** | Forks an isolated local copy (`(autonomous YYYYMMDD_HHMMSS)`) on local DS when disconnected |
| **↻** (Refresh) | Reloads the editor session and refreshes document status |
| **← Mesh** / **← Files** | Returns admins to the Mesh Federation dashboard or regular users to Nextcloud **Files** |

---

## 5. Failure Handling, Conflicts & Node Recovery

```mermaid
stateDiagram-v2
    [*] --> Synced: Publish / Replication
    Synced --> Editing: Open Session on Master DS
    Editing --> Synced: Close (status 2) + Replicate Rev+1
    Synced --> FailoverCheck: Master Unreachable
    FailoverCheck --> NewMaster: Quorum Reached (Epoch+1)
    FailoverCheck --> ReadOnly: No Quorum (Minority)
    ReadOnly --> AutonomousBranch: Click "Autonomous Branch"
    NewMaster --> Conflict: Split-brain (Different SHA-256 in same Epoch)
```

- **Standard Master Failure (`priority_quorum`):** `Node-2` detects `Node-1` unreachable, polls live participants, achieves majority quorum ($\lfloor K/2 \rfloor + 1$), promotes `epoch` (`e1 -> e2`), becomes `Active Master`, and re-opens the latest replica on `DS-2`. Replicas still in **`syncing`** state cannot be promoted.
- **Graceful Manual Handoff:** Before planned maintenance on the Active Master, click **Handoff** in the table (`POST /api/v1/resources/{uid}/handoff`) to transfer Active Master cleanly to a chosen synced participant node without waiting for failover timeouts.
- **Isolated Minority:** Transitions safely to `readonly` (or user explicitly creates an **Autonomous Branch**).
- **Node Recovery & Conflict Resolution:** Stale nodes cannot overwrite higher `(epoch, revision)`, and conflicting same-epoch `master-announce` packets are rejected (`epoch_conflict`). If divergent content arrives at identical `(epoch, revision)` with different `SHA-256`, a conflict copy `<name> (conflict <node> <time>).<ext>` is saved side-by-side and the resource enters `conflict` state. Click **Resolve Conflict** to download either version and choose **Keep Primary** (`keep_local`), **Accept Conflict Copy** (`accept_conflict`), or **Dismiss Flag** (`dismiss`).

---

## 6. Local Editing via Built-in `onlyoffice`
When Nextcloud's standard **`onlyoffice`** connector is installed alongside `mesh_federation`, regular non-federated files open on each server's local DS as normal, while federated multi-site files route through `Mesh Federation`.

---

## 7. CLI (`occ`), Metrics & Background Jobs Reference

| Command / Endpoint / Job | Purpose |
| --- | --- |
| `php occ mesh:node:init` | Initialize or update node settings (`--ds-jwt-enabled`, `--allow-insecure-tls`, `--temp-dir`, `--proxy-ssl-ca`, `--audit-retention-days`, keys) |
| `php occ mesh:peer:add` | Connect a peer node by URL and bootstrap token |
| `php occ mesh:status [--json]` | Output local node status, links, resources, and queue metrics (`--json` emits compact single-line JSON) |
| `php occ mesh:sync` | Remove expired shares (`expired_shares_removed`), drain `mf_sync_queue`, and refresh local group shares |
| `php occ mesh:failover <resourceUid> [--force-local]` | Probe Master or force promotion of current node |
| `php occ mesh:nginx:config [--maps\|--locations]` | Print full Nginx snippet, `mf-maps.conf` (`--maps`), or `mf-locations.inc` (`--locations`) |
| `php occ mesh:nginx:apply [--status]` | Apply Nginx config via privileged helper (or check helper & last apply status) |
| `GET /api/v1/metrics[?format=prometheus]` | Admin metrics endpoint (JSON or Prometheus text format: resource counts, queue depth/max attempts, peers online/offline) |
| `HealthCheckJob` (every 2 min) | Periodic peer reachability probe and latency measurement |
| `SyncQueueJob` (every 1 min) | Retry pending replica deliveries, run async hashing, and execute **hourly** `mf_nonces` + `mf_audit_log` retention cleanup |
| `AutoForceSaveJob` (every 3 min) | Safety-net `forcesave` for open active sessions on Master nodes |
| `ReconcileSharesJob` (every 15 min) | Remove expired shares (`expires_at`), reconcile group shares, and rescan watched Mesh Folders (`mf_folders`) |
| `GroupMembershipListener` (event-driven) | Immediately syncs `/Federation/` shares on Nextcloud `UserAddedEvent` / `UserRemovedEvent` |

> [!TIP] High-Load & Air-Gapped Deployments
> Use the `upstream keepalive` layout (`mf-maps.conf` in `http{}` + `mf-locations.inc` in `server{}`) tuned per [deployment-and-testing.md](deployment-and-testing.md#4-high-load-tuning-100-concurrent-editors-per-node), and follow [deployment-and-testing.md](deployment-and-testing.md#5-air-gapped-deployment-no-internet-access) for offline environments and internal `ca.crt` setup.

---

## 8. Plain-Language Reference: Buttons, Checkboxes & Statuses

Written for administrators who may not be deep Nextcloud specialists — a quick "what it does, why it matters, and when to touch it" guide to every non-obvious control.

### 8.1. Nodes & Links — Local Node & `config.php`

| Control | What it does in plain terms | When to enable / change |
| --- | --- | --- |
| **Enable JWT signing for OnlyOffice DocumentServer** | Signs requests between Nextcloud and OnlyOffice with a shared secret so unauthorized clients cannot open or spoof documents. | **Leave enabled** (recommended). Turn off **only** if JWT is explicitly disabled in your DocumentServer container. |
| **Allow self-signed HTTPS certificates (S2S / DS)** | Relaxes TLS certificate checks for **server-side** PHP requests to peer Nextcloud and DS instances. | Use only temporarily in test labs. In production with an internal root `ca.crt`, import `ca.crt` into the OS/Nextcloud (`occ security:certificates:import`) and keep this **unchecked**. It does **not** affect user browsers — workstations need `ca.crt` installed separately. |
| **Large-file pull temp directory (optional)** | Staging folder for streaming files > 4 MiB before committing them to Nextcloud (defaults to `<datadirectory>/mf-tmp`). | Change only if your `data/` disk is low on space and you want to point buffering at another volume. |
| **CA certificate path for Nginx `proxy_ssl_verify` (optional)** | Path to your root `ca.crt` on the Nextcloud VM (e.g., `/etc/ssl/certs/ca.crt`) so Nginx verifies remote OnlyOffice DS certificates in `proxy` mode. | Set when servers use internal HTTPS certificates and **Allow self-signed HTTPS certificates** is **off**. |
| **Audit log retention (days)** | How long file history events (publish/share/save/failover/delete) are kept before automatic cleanup (default `180`). | Lower to save DB space or raise to meet compliance requirements. |
| **Bootstrap Token** + **Copy** / **Regenerate** | Temporary pairing code (**1-hour TTL** after clicking **Regenerate**) given to the admin of **another** server to link the two nodes. | Click **Regenerate**, copy, and paste into the peer's **Remote Node Bootstrap Token** field. Not needed again after linking. |
| **Rotate Keys** | Generates a new Ed25519 signing keypair and broadcasts the updated public key to all linked peers. | **Do not click routinely.** Use only after suspected server compromise or scheduled security key rotation. |
| **Air-gapped / offline network (`has_internet_connection = false`)** | Tells Nextcloud itself that this server has no internet access, preventing slow outbound checks to app stores/update servers. | **Enable** on isolated/offline networks. |
| **Check & Fix `config.php`** | Checks `allow_local_remote_servers` (allows Nextcloud to talk to internal/private IP servers — **required for federation!**) and `has_internet_connection`, adding any missing value to `config.php`. | Run once after installation on every node, or when moving networks. |

### 8.2. Nodes & Links — Discovery & Peer Actions

**What is Discovery (`Discovery` button / "Peer Discovery Settings")?**

It lets one Nextcloud server fetch a peer's **list of users and groups** over signed S2S (`GET /s2s/v1/discovery/principals`) to populate the **recipient dropdown** in the Share form — so admins don't have to memorize exact usernames or group IDs.

Each peer row has two settings:

| Setting | Behavior | Important nuance |
| --- | --- | --- |
| **Allow principal discovery (users/groups)** (`allow_discovery`) | Enables/disables exchanging user and group lists for this peer pair. | Takes effect **both ways** on the server where you toggle it: if unchecked on `Node-1` for `Node-2`, then (1) `Node-1` refuses to expose its directory to `Node-2`, and (2) `Node-1` skips querying `Node-2` (switching the Share form straight to manual ID entry). |
| **Allowed Groups** (`allowed_groups`, comma-separated) | Filters which groups/users your server exposes to this peer. Empty = all (up to 500). Example: `editors, finance` = peer sees **only** those groups and their members. | Useful when linking servers across departments or partner organizations where exposing the full directory is undesirable. |

> [!IMPORTANT] Discovery controls dropdown visibility, not access enforcement
> Disabling discovery hides the dropdown list, but **sharing still works**: an admin can always type a known username or group ID manually and grant access.

Other controls in **Connected Nodes**:
- **DS Mode (`proxy` / `direct`)** — chooses how user **browsers** reach a remote OnlyOffice DS: via your local Nginx (`proxy`, recommended for segmented networks/VPN) or straight to the remote DS (`direct`, when every workstation can reach it and trusts its TLS cert).
- **Probe** — sends a safe signed health ping to the peer and reports `online` / `offline` plus latency in ms.
- **Copy** (next to `Node UID`) — copies the peer's full UID (useful for troubleshooting, `/mf-ds-proxy/<UID>/` paths, or CLI commands).
- **Delete** — unlinks the peer. If active resources still reference that peer, a confirmation dialog warns before force-removing and recalculating quorum.

### 8.3. Documents & Sharing — Publishing, Row Menu (`⋯`) & Statuses

**Publishing & Sharing options:**
- **Failover Policy** (what happens if `Active Master` goes down):
  - `priority_quorum` — **default for 3+ nodes**: promotes a new Master only with a majority of live participants (prevents split-brain edits).
  - `priority_auto` — for **2 nodes**: surviving peer takes over automatically by priority (possible conflict copies if the link splits).
  - `manual_branch` — never switches automatically; peers stay read-only until an admin manually clicks **Branch**.
- **Node Failover Priority** — takeover order: **lower number = higher priority** (origin defaults to `10`, backups typically `20`, `30`).
- **Permissions `R/W` vs `R`** — `Read & Write` (co-editing) vs `Read Only` (view only).
- **Expiration Date (optional)** — auto-revokes the share after the chosen date/time (checked every 15 minutes).
- **`(This server — local sharing)`** — grants access to users or groups on **the same** server (in addition to remote peers).
- **Mesh Folder Sync (`Add Folder`)** — registers a local subfolder (e.g., `/TeamShared`) whose existing and future files auto-publish and share. Never register `/` or `/Federation` / `/MeshFederation`.

**Row buttons & `⋯` menu actions:**

| Action | Location | Plain-language meaning |
| --- | --- | --- |
| **Open** / **Download** + **Files** | Inline | Opens OnlyOffice collaborative editor (`Open`) for office formats, or streams/downloads (`Download`) and jumps to Nextcloud Files (`Files`) for non-office formats (`File Sync`). |
| **Share** | Inline | Opens the form to grant access to a user or group on this or another server. |
| **Retry** | Inline (on failed sync) | Re-runs replica delivery to a peer after transient network errors. |
| **Resolve Conflict** | Inline (on `conflict`) | Shows both versions for download and lets you choose which one to keep. Nothing is overwritten silently. |
| **Handoff** | `⋯` menu | **Gracefully** moves the live Master session to another synced peer before planned maintenance or server reboot. |
| **Branch** | `⋯` menu & editor | Creates an **independent local copy** (`autonomous` timestamp suffix) so you can keep editing offline without overwriting the original file. |
| **Audit Log** | `⋯` menu | Shows who published, shared, saved, failed over, or revoked access for this file. |
| **Failover** | `⋯` menu & editor | **Emergency** check: verifies whether `Active Master` is alive, and promotes a healthy peer if it is down. |
| **Delete** | `⋯` menu | Unpublishes the file from Mesh Federation and deletes peer replicas. **The original file on `Origin` is preserved.** |
| **`×` on a share pill** | Access column | Revokes access for that user/group (removes the local replica on the peer if zero shares remain there). |

**Badges & statuses:**
- **`OnlyOffice`** — supports live real-time collaborative editing.
- **`File Sync`** — non-office file (PDF, archive, image, text): synced across servers and opened with Nextcloud's built-in viewer/download.
- **`synced`** — latest saved version is replicated and consistent.
- **`editing`** — currently open in an active OnlyOffice session.
- **`syncing`** — large file transfer in progress (cannot be promoted to Master until finished).
- **`readonly`** — read-only fallback (Master unreachable and no automatic promotion/quorum).
- **`conflict`** — divergent content arrived at identical `(Epoch / Rev)`; click **Resolve Conflict** to choose which copy wins.
- **`Epoch / Rev`** (`e1 / r3`) — `Epoch` increments when Master changes; `Rev` increments on every saved change.
- **`Node-2 ✓ r3`** / **`Node-2 ... r2`** — green means peer has the latest revision `r3`; amber means replication is queued or catching up.

### 8.4. Nginx Proxy Tab

| Button | What it does |
| --- | --- |
| **Refresh Snippet** | Regenerates the preview config text on screen from the current peer list. **Does not modify Nginx.** |
| **Copy** | Copies the generated snippet to clipboard for manual deployment. |
| **Apply to Nginx** | Writes config, tests `nginx -t`, backs up previous files (`/var/backups/mf-nginx/`), and reloads Nginx. May ask once for an OS `sudo` password (never stored). Disabled on Docker clusters where Nginx runs in a separate container. |

### 8.5. S2S Diagnostics & Debug Log (`Nodes & Links` Tab, `v0.6.9`)

If a peer flaps between `online` and `offline` or returns `HTTP 403` / `HTTP 503`, check the clickable badge right under **Status / Ping** in **Connected Nodes**, or scroll down to **S2S Diagnostics & Debug Log** (admins only):

- **Always-on error capture:** All S2S failures (`HTTP >= 400`, transport errors `NET`, and clock drift warnings `> 15s`) are always written to `<datadirectory>/mf-s2s-debug.log` (JSON lines, automatically capped at `512 KiB` / last `200` events). Because it is file-backed, diagnostics keep working even if PostgreSQL fails.
- **Verbose S2S Debug toggle:** Off by default. Enable it during live troubleshooting to also record successful `200 OK` incoming (`IN`) and outgoing (`OUT`) S2S calls with latency and clock offset.
- **Environment snapshot cards:** Shows app/PHP version, server UTC clock, `memory_limit` / `max_execution_time`, free space on `datadirectory` and `pull_temp_dir`, `allow_local_remote_servers` / `has_internet_connection`, `trusted_domains` / `trusted_proxies` counts, cron mode/age, queue depth, and log file size.
- **Copy Report:** Copies a sanitized JSON snapshot (`env`, `peer_diagnostics`, and recent events — no private keys, JWT secrets, bootstrap tokens, or full signatures) to the clipboard.
- **Clear Log:** Truncates `mf-s2s-debug.log` after confirmation.

**Common reason codes:**

| Reason | HTTP | Meaning & what to check |
| --- | --- | --- |
| `missing_headers` | `403` | A reverse proxy stripped one or more `X-MF-*` headers (see `Detail` for which header was missing). |
| `unknown_node` | `403` | Caller `X-MF-Node-Id` is not registered locally — re-run Handshake on both nodes. |
| `timestamp_skew` | `403` | Server clocks differ by more than `±120s` — synchronize NTP / `chrony` immediately. |
| `clock_drift` | `200` | Warning only: clocks differ by `> 15s` (still accepted, sync NTP before it crosses `120s`). |
| `signature_mismatch` | `403` | Peer `public_key` changed (re-link/rotate), a proxy rewrote the request URI path, or the body was altered. |
| `replay_nonce` | `403` | Duplicate `X-MF-Nonce` inside the `180s` replay window (retry storm or duplicate forwarding). `sendViaRelay()` always re-signs with a fresh nonce as of `0.6.9`. |
| `nonce_db_error` | `503` | PostgreSQL error while recording nonce (check DB connections/locks/disk — no longer disguised as `403`). |
| `timeout` / `connection_reset` | `NET` | Peer PHP-FPM/Nginx timed out or closed the TLS connection early (`probePeer()` waits `8s` and retries once before marking `offline`). |
| `tls_error` | `NET` | Untrusted/expired certificate or hostname mismatch — install internal `ca.crt` or enable self-signed TLS override. |
| `dns_error` / `connect_refused` | `NET` | DNS lookup failed or target port/firewall blocked connection. |

---

## Related Notes
- [architecture-spec.md](architecture-spec.md) — internal architecture, DB schema, and S2S protocol.
- [deployment-and-testing.md](deployment-and-testing.md) — Ubuntu deployment, Docker test cluster, tuning, and air-gapped CA guide.
- [onlyoffice-federation-problem-analysis.md](onlyoffice-federation-problem-analysis.md) — root-cause analysis of stock federation data loss.
- [nextcloud-ubuntu-22.04-setup.md](nextcloud-ubuntu-22.04-setup.md) — Nextcloud + Nginx + PHP-FPM + PostgreSQL setup.
