#!/bin/sh
# One-time root installer for Mesh Federation automatic Nginx apply helper.
# Usage: sudo bash install-nginx-helper.sh [staging_dir] [server_domain]
set -eu

SCRIPT_DIR=$(cd "$(dirname "$0")" && pwd)
APP_DIR=$(cd "$SCRIPT_DIR/.." && pwd)
NC_ROOT=$(cd "$APP_DIR/../.." && pwd)

fail() {
    printf '{"ok":false,"error":"%s","message":"%s"}\n' "$1" "$2"
    exit 1
}

[ "$(id -u)" -eq 0 ] || fail "root_required" "Script must be run as root (sudo)."
command -v nginx >/dev/null 2>&1 || fail "nginx_not_found" "Nginx binary not found on this host."

STAGING_DIR=${1:-}
DOMAIN=${2:-}

if [ -z "$STAGING_DIR" ] && command -v php >/dev/null 2>&1 && [ -f "$NC_ROOT/config/config.php" ]; then
    STAGING_DIR=$(php -r '
        $c = @include $argv[1];
        if (is_array($c) && !empty($c["datadirectory"])) {
            echo rtrim($c["datadirectory"], "/") . "/mf-nginx-staging";
        }
    ' "$NC_ROOT/config/config.php" 2>/dev/null || true)
fi

if [ -z "$STAGING_DIR" ]; then
    STAGING_DIR="$NC_ROOT/data/mf-nginx-staging"
fi

mkdir -p "$STAGING_DIR"
chown www-data:www-data "$STAGING_DIR"
chmod 0770 "$STAGING_DIR"

install -o root -g root -m 0755 "$SCRIPT_DIR/mf-nginx-apply" /usr/local/sbin/mf-nginx-apply
printf 'staging_dir=%s\n' "$STAGING_DIR" > /etc/mf-nginx-apply.conf
chmod 0644 /etc/mf-nginx-apply.conf

printf 'www-data ALL=(root) NOPASSWD: /usr/local/sbin/mf-nginx-apply\n' > /etc/sudoers.d/mf-nginx-apply
chmod 0440 /etc/sudoers.d/mf-nginx-apply
if command -v visudo >/dev/null 2>&1; then
    if ! visudo -cf /etc/sudoers.d/mf-nginx-apply >/dev/null 2>&1; then
        rm -f /etc/sudoers.d/mf-nginx-apply
        fail "visudo_failed" "Validation failed for /etc/sudoers.d/mf-nginx-apply"
    fi
fi

# Ensure placeholder mf-locations.inc exists so nginx -t succeeds
mkdir -p /etc/nginx/conf.d
if [ ! -f /etc/nginx/conf.d/mf-locations.inc ]; then
    printf '# Mesh Federation DS proxy locations (populated automatically)\n' > /etc/nginx/conf.d/mf-locations.inc
    chmod 0644 /etc/nginx/conf.d/mf-locations.inc
fi

VHOST=""
if ! grep -Rqs 'mf-locations\.inc' /etc/nginx 2>/dev/null; then
    if [ -n "$DOMAIN" ]; then
        SAFE_DOMAIN=$(printf '%s' "$DOMAIN" | tr -cd 'a-zA-Z0-9._-')
        if [ -n "$SAFE_DOMAIN" ]; then
            SAFE_DOMAIN_RE=$(printf '%s' "$SAFE_DOMAIN" | sed 's/\./\\./g')
            VHOST=$(grep -rE "^[^#]*${SAFE_DOMAIN_RE}" /etc/nginx/sites-enabled/ /etc/nginx/conf.d/ 2>/dev/null | cut -d: -f1 | grep -v 'mf-maps\.conf' | head -n 1 || true)
        fi
    fi
    if [ -z "$VHOST" ]; then
        VHOST=$(grep -rE '^[^#]*(nextcloud|index\.php)' /etc/nginx/sites-enabled/ /etc/nginx/conf.d/ 2>/dev/null | cut -d: -f1 | grep -v 'mf-maps\.conf' | head -n 1 || true)
    fi
    if [ -z "$VHOST" ]; then
        fail "vhost_not_found" "Nextcloud vhost not found in /etc/nginx. Add 'include /etc/nginx/conf.d/mf-locations.inc;' inside server{} manually."
    fi

    mkdir -p /var/backups/mf-nginx
    BK_VHOST="/var/backups/mf-nginx/vhost-$(date +%Y%m%d%H%M%S)-$$.bak"
    cp -a "$VHOST" "$BK_VHOST"

    # Prefer the HTTPS/application server{} block (ssl, fastcgi_pass, root, proxy_pass)
    # over an HTTP port-80 redirect server{} block (return 301 ...).
    TARGET_LINE=$(awk '
        {
            raw = $0
            clean = raw
            sub(/#.*/, "", clean)

            if (!in_srv && clean ~ /(^|[[:space:]])server[[:space:]]*\{/) {
                in_srv = 1
                srv_idx++
                srv_start[srv_idx] = NR
                srv_sname[srv_idx] = 0
                srv_score[srv_idx] = 0
                depth = 0
            }

            if (in_srv) {
                tmp = clean
                n_open = gsub(/\{/, "{", tmp)
                tmp = clean
                n_close = gsub(/\}/, "}", tmp)
                if (clean ~ /^[[:space:]]*server_name[[:space:]]/ && srv_sname[srv_idx] == 0) {
                    srv_sname[srv_idx] = NR
                }
                if (clean ~ /[[:space:]]ssl([[:space:];]|$)/ || clean ~ /ssl_certificate[[:space:]]/) {
                    srv_score[srv_idx] += 10
                }
                if (clean ~ /fastcgi_pass[[:space:]]|index\.php|proxy_pass[[:space:]]/) {
                    srv_score[srv_idx] += 5
                }
                if (clean ~ /^[[:space:]]*root[[:space:]]/) {
                    srv_score[srv_idx] += 3
                }
                if (clean ~ /return[[:space:]]+30[1278][[:space:]]+https:/) {
                    srv_score[srv_idx] -= 10
                }
                depth += n_open - n_close
                if (depth <= 0) {
                    in_srv = 0
                }
            }
        }
        END {
            best = 0
            best_score = -9999
            for (i = 1; i <= srv_idx; i++) {
                if (srv_score[i] > best_score) {
                    best_score = srv_score[i]
                    best = i
                }
            }
            if (best > 0) {
                print (srv_sname[best] > 0 ? srv_sname[best] : srv_start[best])
            }
        }
    ' "$VHOST")

    if [ -n "$TARGET_LINE" ] && [ "$TARGET_LINE" -gt 0 ] 2>/dev/null; then
        awk -v target="$TARGET_LINE" '
            { print }
            NR == target { print "    include /etc/nginx/conf.d/mf-locations.inc;" }
        ' "$VHOST" > "${VHOST}.mf-tmp"
    else
        awk '
            !done && /^[[:space:]]*server[[:space:]]*\{/ {
                print
                print "    include /etc/nginx/conf.d/mf-locations.inc;"
                done=1
                next
            }
            { print }
        ' "$VHOST" > "${VHOST}.mf-tmp"
    fi
    mv "${VHOST}.mf-tmp" "$VHOST"

    if ! nginx -t >/dev/null 2>&1; then
        cp -a "$BK_VHOST" "$VHOST"
        fail "vhost_nginx_test_failed" "Failed to auto-insert include into $VHOST (rolled back)."
    fi
    nginx -s reload >/dev/null 2>&1 || true
fi

printf '{"ok":true,"message":"helper_installed","staging_dir":"%s","vhost":"%s"}\n' "$STAGING_DIR" "$VHOST"
exit 0
