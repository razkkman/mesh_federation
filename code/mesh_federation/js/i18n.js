/**
 * SPDX-FileCopyrightText: 2026 razkkman (https://github.com/razkkman/mesh_federation)
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

(() => {
    'use strict';

    const STORAGE_KEY = 'mf_lang';

    const DICT = {
        en: {
            // Header & Tabs
            app_title: 'Mesh Federation — Collaborative Documents (N-Node Network)',
            lang_en_tip: 'Switch interface and documentation to English',
            lang_ru_tip: 'Switch interface and documentation to Russian',
            modal_close_tip: 'Close',
            loading_node_status: 'Loading node status...',
            user_mode: 'User mode',
            node_not_initialized: 'Local node is not initialized — open the "Nodes & Links" tab',
            node_summary: 'Node: {name} ({uid}) | DS: {ds} | {jwt} | {tls}',
            topology_load_err: 'Failed to load topology: {err}',
            tab_resources: 'Documents & Sharing',
            tab_resources_tip: 'Publish files to the mesh network, grant access to peers/groups, and open the editor',
            tab_topology: 'Nodes & Links',
            tab_topology_tip: 'Configure the local server, link peer servers, and verify config.php',
            tab_nginx: 'Nginx Proxy',
            tab_nginx_tip: 'Generated Nginx reverse-proxy configuration for peer OnlyOffice DocumentServers',
            tab_docs: 'Documentation',
            tab_docs_tip: 'Built-in guides, infrastructure checklist, and manuals (read online or download)',

            // Publish card
            publish_title: 'Publish Local File to Mesh Federation',
            publish_file_label: 'File from your storage',
            publish_file_filter_ph: 'Filter by folder or filename...',
            publish_filter_tip: 'Filter local files in the dropdown by folder path or filename',
            publish_failover_label: 'Failover Policy',
            publish_failover_tip: 'Defines behavior when the Active Master server goes down or becomes unreachable',
            failover_opt_quorum: 'priority_quorum (majority quorum, split-brain safe)',
            failover_opt_auto: 'priority_auto (automatic takeover by priority)',
            failover_opt_manual: 'manual_branch (manual autonomous branch only)',
            failover_hint_quorum: 'Recommended for 3+ servers: on Master failure a new leader is elected only with majority quorum of live nodes. Isolated minority falls back to read-only, preventing split-brain.',
            failover_hint_auto: 'Suitable for 2 servers: when Master is unreachable, the highest-priority live node takes over immediately without quorum. Network partitions may create conflict copies.',
            failover_hint_manual: 'Automatic failover disabled: when Master is unreachable, the file stays in read-only mode until a user or admin manually creates an autonomous branch.',
            publish_btn: 'Publish to Mesh',
            publish_btn_tip: 'Registers the selected file in Mesh Federation and makes this server its Active Master for co-editing',
            no_root_files: 'No files found in storage',
            select_file_err: 'Please select a file',
            file_published_ok: 'File published to Mesh Federation',
            local_files_err: 'Failed to load local files: {err}',

            // Resources table
            resources_title: 'Available Federated Documents',
            resources_filter_ph: 'Filter federated files...',
            resources_filter_tip: 'Filter federated documents in the table by filename or path',
            col_file: 'File',
            col_master: 'Active Master',
            col_epoch_rev: 'Epoch / Rev',
            col_status: 'Status',
            col_shares: 'Access (Shares)',
            col_actions: 'Actions',
            no_shares: 'No shares',
            del_share_title: 'Remove share',
            no_resources: 'No published or shared resources',
            btn_open_oo: 'Open',
            btn_open_oo_tip: 'Opens the unified federated OnlyOffice session on the current Active Master server',
            btn_download: 'Download',
            btn_download_tip: 'Download the synced local replica directly (streamed)',
            btn_open_files: 'Files',
            btn_open_files_tip: 'Open this folder in Nextcloud Files (built-in PDF/image/text viewer)',
            mode_onlyoffice: 'OnlyOffice',
            mode_file_sync: 'File Sync',
            btn_share: 'Share',
            btn_share_tip: 'Sends a replica and access permissions to a user or group on the target server (into /Federation)',
            btn_more_tip: 'More actions (Handoff, Branch, Audit Log, Failover, Delete)',
            btn_copy: 'Copy',
            btn_copied: 'Copied',
            btn_copy_token_tip: 'Copy bootstrap token to clipboard',
            btn_copy_uid_tip: 'Copy full Node UID to clipboard',
            btn_copy_nginx_tip: 'Copy generated Nginx snippet to clipboard',
            confirm_title_danger: 'Confirm Action',
            confirm_ok: 'Confirm',
            btn_failover: 'Failover',
            btn_failover_tip: 'Checks Active Master availability and promotes a standby node by quorum if needed',
            btn_delete: 'Delete',
            btn_delete_tip: 'Unpublishes the resource from Mesh Federation and revokes all peer shares (source file on Origin is preserved)',
            confirm_delete_resource: 'Remove "{name}" from Mesh Federation and revoke all shares on recipient nodes?',
            resource_deleted: 'Resource "{name}" removed from Mesh Federation',
            share_deleted: 'Share removed',
            resources_load_err: 'Failed to load resources: {err}',

            // Share panel
            share_panel_title: 'Share Resource:',
            share_peer_label: 'Target Node (Peer)',
            share_local_suffix: '(This server — local sharing)',
            share_principal_type: 'Principal Type',
            share_type_user: 'User (user)',
            share_type_group: 'Group (group)',
            share_principal_id: 'Username or Group ID on target node',
            share_principal_ph: 'e.g. admin or editors',
            share_refresh_tip: 'Refresh users and groups list from target server',
            share_principals_loading: 'Loading users and groups...',
            share_manual_option: '— Enter manually —',
            share_principal_required: 'Please select or enter a username or group ID',
            share_hint_local_users: 'Local server users ({count})',
            share_hint_local_groups: 'Local server groups ({count})',
            share_hint_remote_users: 'Remote server users ({count})',
            share_hint_remote_groups: 'Remote server groups ({count})',
            share_hint_remote_scoped: 'Scoped discovery by allowed_groups ({count})',
            share_hint_discovery_disabled: 'Remote discovery is disabled on peer — enter ID manually',
            share_hint_remote_unreachable: 'Could not fetch list from remote server — enter ID manually',
            share_hint_no_users: 'No users found — enter ID manually',
            share_hint_no_groups: 'No groups found — enter ID manually',
            share_priority: 'Node Failover Priority (lower = higher)',
            share_permissions: 'Permissions',
            share_perm_rw: 'Read & Write (R/W)',
            share_perm_r: 'Read Only (R)',
            share_expires: 'Expiration Date (optional)',
            folders_title: 'Mesh Folder Sync (Auto-Publish Subfolder)',
            folders_path_label: 'Folder path (e.g. /TeamShared)',
            folders_publish_btn: 'Add Folder',
            folders_publish_tip: 'Register this subfolder to auto-publish existing and new files to the selected peer/principal',
            del_folder_tip: 'Stop watching this folder (already published files stay in Mesh)',
            folder_deleted: 'Folder removed from Mesh Folder Sync',
            folder_shares_count: '{count} target(s)',
            folders_empty: 'No watched folders yet.',
            folders_required_err: 'Enter folder path, target node, and user/group ID',
            folders_published_ok: 'Folder registered ({count} new files synced)',
            btn_resolve_conflict: 'Resolve Conflict',
            btn_resolve_conflict_tip: 'Inspect the conflicting copy, download either version, and choose which one to keep',
            btn_retry_sync: 'Retry',
            btn_retry_sync_tip: 'Immediately retry pending replication queue items for this file',
            btn_handoff: 'Handoff',
            btn_handoff_tip: 'Gracefully transfer Active Master role to another synced participant before maintenance',
            btn_handoff_confirm_tip: 'Transfer Active Master to the selected participant node and rotate epoch',
            handoff_no_peers: 'No other participant nodes available for handoff yet.',
            btn_branch: 'Branch',
            btn_branch_tip: 'Fork an independent editable local copy on this server without affecting other nodes',
            btn_audit: 'Audit Log',
            btn_audit_tip: 'View history of publishes, shares, saves, failovers, and conflicts for this file',
            audit_col_time: 'Time',
            audit_col_event: 'Event',
            audit_col_node: 'Node',
            audit_col_user: 'User',
            audit_col_details: 'Details',
            btn_discovery: 'Discovery',
            btn_discovery_tip: 'Configure whether this peer can list local users/groups (allow_discovery & allowed_groups)',
            btn_save: 'Save',
            btn_save_tip: 'Save changes',
            btn_cancel_tip: 'Cancel without saving',
            btn_regen_token: 'Regenerate',
            btn_regen_token_tip: 'Generate a new bootstrap token with a 1-hour TTL (invalidates the previous token)',
            btn_rotate_key: 'Rotate Keys',
            btn_rotate_key_tip: 'Generate a new Ed25519 keypair and send a signed rotation notice to all linked peers',
            peer_mode_tip: 'Choose how user browsers reach this peer\'s DocumentServer (proxy via local Nginx or direct)',
            conflict_keep_local_tip: 'Keep the current primary replica and clear the conflict flag',
            conflict_accept_copy_tip: 'Replace the primary replica with the conflict copy and bump revision',
            conflict_dismiss_tip: 'Dismiss the conflict status without modifying files',
            nginx_elevate_submit_tip: 'Install mf-nginx-apply once using your OS sudo password (not stored) and apply Nginx config',
            sync_retried_ok: 'Sync dispatched (sent: {sent}, failed: {failed})',
            branch_created_ok: 'Autonomous branch created: {path}',
            audit_modal_title: 'Audit Log: {name}',
            audit_empty: 'No audit events recorded.',
            handoff_modal_title: 'Transfer Active Master: {name}',
            handoff_target_label: 'Target participant node',
            conflict_modal_title: 'Conflict Resolution: {name}',
            conflict_local_label: 'Primary replica',
            conflict_copy_label: 'Conflict copy',
            conflict_keep_local: 'Keep Primary',
            conflict_accept_copy: 'Accept Conflict Copy',
            conflict_dismiss: 'Dismiss Flag',
            conflict_resolved_ok: 'Conflict resolved',
            failover_switched: 'Master switched to {master} (epoch {epoch})',
            failover_no_quorum: 'No quorum ({votes}/{needed}) — read-only fallback active',
            failover_master_online: 'Current Active Master is online — no switch needed',
            failover_kept: 'Failover result: {reason}',
            token_expires_at: 'Token expires: {time}',
            token_no_expiry: 'Legacy token (no expiry) — click Regenerate to set 1h TTL',
            token_regenerated_ok: 'Bootstrap token regenerated (valid for 1 hour)',
            confirm_rotate_key: 'Rotate this node\'s Ed25519 keypair and notify connected peers?',
            key_rotated_ok: 'Keys rotated (notified: {ok}, failed: {fail})',
            local_node_temp_dir: 'Large-file pull temp directory (optional)',
            local_node_proxy_ca: 'CA certificate path for Nginx proxy_ssl_verify (optional)',
            local_node_retention: 'Audit log retention (days)',
            warn_plaintext_http: 'Warning: {count} node(s) use plaintext http:// — use https:// in production.',
            warn_plaintext_http_one: 'Warning: {count} node uses plaintext http:// — use https:// in production.',
            warn_plaintext_http_few: 'Warning: {count} nodes use plaintext http:// — use https:// in production.',
            warn_plaintext_http_many: 'Warning: {count} nodes use plaintext http:// — use https:// in production.',
            peer_edit_title: 'Peer Discovery Settings:',
            peer_edit_allow_discovery: 'Allow principal discovery (users/groups)',
            peer_discovery_saved: 'Peer discovery settings saved',
            confirm_force_delete_peer: 'This peer participates in {count} active resource(s). Remove anyway and recalculate quorum?',
            share_submit: 'Send Invite & Replica',
            share_submit_tip: 'Creates access permissions, sends the file to the target server, and places it in recipients\' /Federation folder',
            share_cancel: 'Cancel',
            share_cancel_tip: 'Close share form without sending',
            share_sent: 'Invite and replica sent to node {uid}',

            // Topology tab
            local_node_title: 'Local Node Initialization & Settings',
            local_node_name: 'Node Name',
            local_node_base_url: 'Base URL of this Nextcloud',
            local_node_ds_public: 'Public URL of local OnlyOffice DS',
            local_node_ds_internal: 'Internal URL of local DS (optional)',
            local_node_ds_jwt: 'JWT Secret of local OnlyOffice DS (leave blank to keep)',
            local_node_jwt_set_ph: 'Secret is set (leave blank to keep current)',
            local_node_jwt_unset_ph: 'Enter JWT secret (if JWT is enabled)',
            local_node_token: 'Bootstrap Token (for peer pairing)',
            local_node_jwt_chk: 'Enable JWT signing for OnlyOffice DocumentServer',
            local_node_tls_chk: 'Allow self-signed HTTPS certificates (S2S / DS)',
            save_local_node: 'Save Local Node',
            save_local_node_tip: 'Saves URLs, keys, and OnlyOffice/TLS settings for this node and enables allow_local_remote_servers in config.php',
            local_node_saved: 'Local node saved',

            add_peer_title: 'Connect Peer (Arbitrary Graph Link)',
            add_peer_url: 'Remote Nextcloud Base URL',
            add_peer_token: 'Remote Node Bootstrap Token',
            add_peer_token_ph: 'peer token',
            add_peer_mode: 'Access Mode to Peer DocumentServer',
            mode_proxy_opt: 'proxy (via local site Nginx)',
            mode_direct_opt: 'direct (browser connects directly to peer DS)',
            add_peer_groups: 'Allowed Groups (comma-separated, empty = all)',
            add_peer_btn: 'Handshake & Link',
            add_peer_btn_tip: 'Exchanges Ed25519 public keys with the remote server and adds it to the peer registry',
            peer_linked_ok: 'Peer connected via Ed25519 handshake',

            syscfg_title: 'Nextcloud config.php Verification',
            syscfg_loading: 'Loading status...',
            syscfg_offline: 'Air-gapped / offline network (has_internet_connection = false)',
            syscfg_btn: 'Check & Fix config.php',
            syscfg_btn_tip: 'Checks allow_local_remote_servers and has_internet_connection in config.php and writes missing settings',
            syscfg_updated: 'config.php updated: {keys}',
            syscfg_already_ok: 'config.php already has all required settings.',
            syscfg_allow_ok: 'OK (true)',
            syscfg_allow_fix: 'NEEDS FIX (not true)',
            syscfg_inet_false: 'false (air-gapped)',
            syscfg_inet_true: 'true (online)',
            syscfg_inet_unset: 'unset (defaults to true)',

            peers_title: 'Connected Nodes',
            col_peer_name: 'Name',
            col_peer_uid: 'Node UID',
            col_peer_url: 'Base URL',
            col_peer_mode: 'DS Mode',
            col_peer_status: 'Status / Ping',
            no_peers: 'No connected peers yet',
            btn_probe: 'Probe',
            probe_btn_tip: 'Checks remote node availability via signed S2S request and measures latency',
            del_peer_btn_tip: 'Removes this server link from the peer table',
            peer_mode_updated: 'Peer connection mode updated: {mode}',
            peer_online: 'Peer is online ({ms} ms)',
            peer_online_skew: 'Peer is online ({ms} ms) — clock drift detected: {skew} (sync NTP!)',
            peer_offline: 'Peer unreachable: {err}',
            peer_deleted: 'Peer removed',

            // Diagnostics / Debug S2S
            debug_title: 'S2S Diagnostics & Debug Log',
            debug_desc: 'Errors, HTTP 403/503 reasons, and clock drift (>15s) are always captured in a 512 KiB ring log. Enable verbose mode to also record successful 200 OK S2S requests.',
            debug_toggle_label: 'Verbose S2S Debug',
            debug_toggle_tip: 'Log successful 200 OK S2S calls in addition to errors and clock drift warnings',
            debug_refresh: 'Refresh',
            debug_refresh_tip: 'Reload server environment diagnostics and recent S2S events',
            debug_copy: 'Copy Report',
            debug_copy_tip: 'Copy sanitized JSON diagnostics report (no secrets or private keys) to clipboard',
            debug_clear: 'Clear Log',
            debug_clear_tip: 'Truncate the S2S debug log file (mf-s2s-debug.log)',
            debug_clear_confirm: 'Clear all recorded events in mf-s2s-debug.log?',
            debug_cleared_ok: 'S2S debug log cleared',
            debug_enabled_ok: 'Verbose S2S debug logging enabled',
            debug_disabled_ok: 'Verbose S2S debug logging disabled (errors and clock drift are still recorded)',
            debug_loading: 'Loading diagnostics...',
            debug_empty: 'No S2S errors or debug events recorded yet.',
            debug_load_err: 'Failed to load diagnostics: {err}',
            debug_retried: 'after 1 retry',
            debug_skew_badge: 'drift {skew}',
            debug_skew_tip: 'Clock drift between this node and peer is {skew}. S2S rejects requests past ±120s — synchronize NTP/chrony.',
            debug_col_time: 'UTC',
            debug_col_dir: 'Dir',
            debug_col_peer: 'Peer',
            debug_col_request: 'Request',
            debug_col_status: 'Status',
            debug_col_reason: 'Reason',
            debug_col_detail: 'Detail',
            debug_env_version: 'App & PHP',
            debug_env_time: 'Server Clock (UTC)',
            debug_env_memory: 'Memory / Max Exec',
            debug_env_disk: 'Free Disk Space',
            debug_env_net: 'Nextcloud Network Flags',
            debug_env_proxies: 'Domains & Proxies',
            debug_env_cron: 'Cron & Sync Queue',
            debug_env_log: 'Debug Log Size',

            // Nginx tab
            nginx_title: 'Generated Nginx Reverse-Proxy for Peer DS Routing',
            nginx_desc: 'Include this snippet in your local site Nginx when using proxy mode.',
            nginx_refresh: 'Refresh Snippet',
            nginx_refresh_tip: 'Regenerates map, upstream (keepalive), and location blocks for the current peer list',
            nginx_apply: 'Apply to Nginx',
            nginx_apply_tip: 'Stages the snippet and applies it to this server\'s Nginx via privileged helper (nginx -t + reload, with rollback on failure)',
            nginx_status_applied: 'Nginx: applied at {time}',
            nginx_status_err: 'Nginx: apply error — {err}',
            nginx_status_ready: 'Nginx: helper installed, not applied yet',
            nginx_status_elevate: 'Helper not installed — click "Apply to Nginx" for one-time OS password setup',
            nginx_status_docker: 'Nginx is in a separate container (Docker) — apply via bootstrap_cluster.py',
            nginx_status_manual: 'Helper not installed — apply manually (see Documentation)',
            nginx_auto_ok: 'Nginx applied automatically (nginx -t + reload)',
            nginx_auto_fail: 'Nginx config NOT applied: {err}',
            nginx_apply_ok: 'Nginx config applied and reloaded',
            nginx_elevate_title: 'One-Time Nginx Helper Setup (OS Admin Confirmation Required)',
            nginx_elevate_desc: 'Enter Linux sudo username and password. The app will install mf-nginx-apply once, include mf-locations.inc in the Nginx vhost, and apply the config. Credentials are never stored — future updates will apply automatically.',
            nginx_os_user: 'OS Admin Username (sudo)',
            nginx_os_user_ph: 'e.g. ubuntu, admin or root',
            nginx_os_pass: 'OS Admin Password',
            nginx_os_pass_ph: 'password for su / sudo',
            nginx_elevate_submit: 'Install Helper & Apply to Nginx',
            nginx_elevate_ssh_alt: 'One-command SSH alternative:',
            nginx_elevate_need_creds: 'Please enter OS admin username and password.',
            nginx_elevate_ok: 'Helper installed and Nginx config applied! Future changes will apply automatically.',
            nginx_elevate_err: 'Nginx setup error: {err}',

            // Docs tab
            docs_select_label: 'Select a guide or manual',
            docs_download: 'Download .md',
            docs_download_tip: 'Download the selected guide in Markdown (.md) format',
            docs_loading: 'Loading documentation...',
            docs_doc_loading: 'Loading document...',
            docs_empty: 'No built-in documentation found.',
            docs_load_err: 'Failed to load document: {err}',
            docs_list_err: 'Failed to load document list: {err}',

            // Editor page
            ed_loading: 'Loading document...',
            ed_forcesave: 'ForceSave',
            ed_forcesave_tip: 'Forces DocumentServer to flush in-memory edits to disk and replicate to peers immediately',
            ed_failover: 'Failover',
            ed_failover_tip: 'Checks current Master availability and promotes a standby Master by quorum if needed',
            ed_branch: 'Branch',
            ed_branch_tip: 'Creates an independent local copy of the document to edit without quorum during network split',
            ed_refresh: 'Refresh',
            ed_refresh_tip: 'Reloads editor session and refreshes document status',
            ed_back_mesh: 'Mesh',
            ed_back_mesh_tip: 'Return to Mesh Federation control panel',
            ed_back_files: 'Files',
            ed_back_files_tip: 'Return to Nextcloud Files',
            ed_admin_only_tip: 'Administrators only',
            ed_master_unreachable_admin: 'Active Master unreachable ({err}). Use "Check / Take Over Master" or "Autonomous Branch".',
            ed_master_unreachable_user: 'Collaborative editor is temporarily unavailable. Try refreshing the page or contact your administrator.',
            ed_readonly_admin: 'Active Master unreachable — document opened in read-only mode (local replica). Use "Check / Take Over Master" or "Autonomous Branch" to edit.',
            ed_readonly_user: 'Active Master is temporarily unavailable — document opened in read-only mode.',
            ed_init_err: 'Editor initialization error: {err}',
            ed_forcesave_sent: 'ForceSave sent to Active Master DS: {res}',
            ed_forcesave_err: 'ForceSave error: {err}',
            ed_failover_res: 'Failover result: {res}',
            ed_failover_err: 'Failover error: {err}',
            ed_branch_err: 'Autonomous branch error: {err}',
            ed_filesync_title: 'File Sync Resource (Non-OnlyOffice Format)',
            ed_filesync_desc: 'This format is replicated across servers without OnlyOffice co-editing. Open it directly in Nextcloud Files (built-in viewer for PDF, images, and text) or download it below.',
            ed_filesync_download: 'Download File',
            ed_filesync_download_tip: 'Download the synced local replica directly (streamed)',
            ed_filesync_files_tip: 'Open this folder in Nextcloud Files (built-in PDF, image, and text viewer)',
            ed_filesync_size: 'Size',
            ed_filesync_hash: 'SHA-256',
            ed_filesync_syncing: 'File transfer in progress — please try again in a moment.',
        },
        ru: {
            // Header & Tabs
            app_title: 'Mesh Federation — Совместные документы (N-узловая сеть)',
            lang_en_tip: 'Переключить интерфейс и документацию на английский язык',
            lang_ru_tip: 'Переключить интерфейс и документацию на русский язык',
            modal_close_tip: 'Закрыть',
            loading_node_status: 'Загрузка статуса узла...',
            user_mode: 'Пользовательский режим',
            node_not_initialized: 'Локальный узел не инициализирован — перейдите во вкладку «Узлы и связи»',
            node_summary: 'Узел: {name} ({uid}) | DS: {ds} | {jwt} | {tls}',
            topology_load_err: 'Ошибка загрузки топологии: {err}',
            tab_resources: 'Документы и шаринг',
            tab_resources_tip: 'Публикация файлов в общую сеть, выдача доступа серверам/группам и открытие редактора',
            tab_topology: 'Узлы и связи',
            tab_topology_tip: 'Настройка текущего сервера, подключение других серверов (пиров) и проверка config.php',
            tab_nginx: 'Nginx Proxy',
            tab_nginx_tip: 'Готовый конфиг Nginx для проксирования OnlyOffice других серверов через этот узел',
            tab_docs: 'Документация',
            tab_docs_tip: 'Встроенные инструкции, чеклист проверки инфраструктуры и руководства (чтение в браузере и скачивание)',

            // Publish card
            publish_title: 'Опубликовать локальный файл в Mesh Federation',
            publish_file_label: 'Файл из вашего хранилища',
            publish_file_filter_ph: 'Фильтр по папке или имени файла...',
            publish_filter_tip: 'Фильтрация локальных файлов в списке по пути папки или имени',
            publish_failover_label: 'Политика Failover',
            publish_failover_tip: 'Определяет поведение при падении или недоступности Active Master-сервера',
            failover_opt_quorum: 'priority_quorum (кворум большинства без split-brain)',
            failover_opt_auto: 'priority_auto (авто-переключение по приоритету)',
            failover_opt_manual: 'manual_branch (только ручная автономная ветка)',
            failover_hint_quorum: 'Рекомендуется для 3+ серверов: при отказе Master новый лидер выбирается только при голосовании большинства живых узлов. Изолированное меньшинство уходит в readonly, что защищает от split-brain.',
            failover_hint_auto: 'Подходит для 2 серверов: при недоступности Master следующий по приоритету узел сразу перехватывает редактирование без кворума. При обрыве связи между живыми узлами возможны конфликтные копии.',
            failover_hint_manual: 'Автоматическое переключение отключено: при недоступности Master файл остаётся в readonly, пока пользователь или админ вручную не создаст отдельную автономную ветку.',
            publish_btn: 'Опубликовать в Mesh',
            publish_btn_tip: 'Регистрирует выбранный файл в Mesh Federation и делает этот сервер его Active Master для совместного редактирования',
            no_root_files: 'В хранилище не найдено файлов',
            select_file_err: 'Выберите файл',
            file_published_ok: 'Файл опубликован в Mesh Federation',
            local_files_err: 'Не удалось загрузить локальные файлы: {err}',

            // Resources table
            resources_title: 'Доступные федеративные документы',
            resources_filter_ph: 'Фильтр федеративных файлов...',
            resources_filter_tip: 'Фильтрация федеративных документов в таблице по имени или пути',
            col_file: 'Файл',
            col_master: 'Active Master',
            col_epoch_rev: 'Epoch / Rev',
            col_status: 'Статус',
            col_shares: 'Доступ (Шары)',
            col_actions: 'Действия',
            no_shares: 'Нет шар',
            del_share_title: 'Удалить шару',
            no_resources: 'Нет опубликованных или расшаренных ресурсов',
            btn_open_oo: 'Открыть',
            btn_open_oo_tip: 'Открывает единую федеративную сессию OnlyOffice на текущем Active Master-сервере',
            btn_download: 'Скачать',
            btn_download_tip: 'Скачать локальную синхронизированную копию файла (потоково)',
            btn_open_files: 'Файлы',
            btn_open_files_tip: 'Открыть папку в Nextcloud Files (встроенный просмотрщик PDF, изображений и текста)',
            mode_onlyoffice: 'OnlyOffice',
            mode_file_sync: 'File Sync',
            btn_share: 'Поделиться',
            btn_share_tip: 'Отправляет копию документа и права доступа пользователю или группе на выбранном сервере (в папку Federation)',
            btn_more_tip: 'Другие действия (передача Master, ветка, история, перехват, удаление)',
            btn_copy: 'Копировать',
            btn_copied: 'Скопировано',
            btn_copy_token_tip: 'Скопировать bootstrap-токен в буфер обмена',
            btn_copy_uid_tip: 'Скопировать полный Node UID в буфер обмена',
            btn_copy_nginx_tip: 'Скопировать сгенерированный конфиг Nginx в буфер обмена',
            confirm_title_danger: 'Подтверждение действия',
            confirm_ok: 'Подтвердить',
            btn_failover: 'Перехват',
            btn_failover_tip: 'Проверяет доступность Active Master и при сбое переключает роль Master на резервный узел по кворуму',
            btn_delete: 'Удалить',
            btn_delete_tip: 'Удаляет ресурс из Mesh Federation и отзывает все шары (исходный файл на Origin сохраняется)',
            confirm_delete_resource: 'Удалить «{name}» из Mesh Federation и отозвать все шары на узлах-получателях?',
            resource_deleted: 'Ресурс «{name}» удалён из Mesh Federation',
            share_deleted: 'Шара удалена',
            resources_load_err: 'Ошибка загрузки ресурсов: {err}',

            // Share panel
            share_panel_title: 'Поделиться ресурсом:',
            share_peer_label: 'Целевой узел (Peer)',
            share_local_suffix: '(Этот сервер — локальный шаринг)',
            share_principal_type: 'Тип субъекта',
            share_type_user: 'Пользователь (user)',
            share_type_group: 'Группа (group)',
            share_principal_id: 'Логин пользователя или ID группы на целевом узле',
            share_principal_ph: 'например: admin или editors',
            share_refresh_tip: 'Обновить список пользователей и групп с целевого сервера',
            share_principals_loading: 'Загрузка списка пользователей и групп...',
            share_manual_option: '— Ввести вручную —',
            share_principal_required: 'Выберите или введите логин пользователя или ID группы',
            share_hint_local_users: 'Пользователи этого сервера ({count})',
            share_hint_local_groups: 'Группы этого сервера ({count})',
            share_hint_remote_users: 'Пользователи удалённого сервера ({count})',
            share_hint_remote_groups: 'Группы удалённого сервера ({count})',
            share_hint_remote_scoped: 'Список ограничен allowed_groups пира ({count})',
            share_hint_discovery_disabled: 'На удалённом сервере отключён discovery — введите ID вручную',
            share_hint_remote_unreachable: 'Не удалось получить список с удалённого сервера — введите ID вручную',
            share_hint_no_users: 'Пользователи не найдены — введите ID вручную',
            share_hint_no_groups: 'Группы не найдены — введите ID вручную',
            share_priority: 'Приоритет узла для Failover (меньше = выше)',
            share_permissions: 'Права доступа',
            share_perm_rw: 'Чтение и запись (R/W)',
            share_perm_r: 'Только чтение (R)',
            share_expires: 'Срок действия (необязательно)',
            folders_title: 'Синхронизация папок (автопубликация)',
            folders_path_label: 'Путь папки (например /TeamShared)',
            folders_publish_btn: 'Добавить папку',
            folders_publish_tip: 'Зарегистрировать подпапку для автопубликации текущих и новых файлов выбранному пиру/получателю',
            del_folder_tip: 'Остановить отслеживание папки (уже опубликованные файлы останутся в Mesh)',
            folder_deleted: 'Папка удалена из автосинхронизации',
            folder_shares_count: 'получателей: {count}',
            folders_empty: 'Отслеживаемых папок пока нет.',
            folders_required_err: 'Укажите путь папки, целевой узел и ID пользователя/группы',
            folders_published_ok: 'Папка добавлена (синхронизировано новых файлов: {count})',
            btn_resolve_conflict: 'Конфликт',
            btn_resolve_conflict_tip: 'Сравнить конфликтную копию с основной, скачать любую версию и выбрать, какую оставить',
            btn_retry_sync: 'Повторить',
            btn_retry_sync_tip: 'Немедленно повторить доставку отложенных обновлений этого файла пирам',
            btn_handoff: 'Передать Master',
            btn_handoff_tip: 'Плавно передать роль Active Master другому синхронизированному узлу (например, перед обслуживанием)',
            btn_handoff_confirm_tip: 'Передать роль Active Master выбранному узлу и повысить epoch',
            handoff_no_peers: 'Нет других узлов-участников для передачи роли Active Master.',
            btn_branch: 'Ветка',
            btn_branch_tip: 'Создать независимую локальную копию на этом сервере без влияния на другие узлы',
            btn_audit: 'История',
            btn_audit_tip: 'Открыть журнал событий (публикации, шары, сохранения, failover и конфликты) для этого файла',
            audit_col_time: 'Время',
            audit_col_event: 'Событие',
            audit_col_node: 'Узел',
            audit_col_user: 'Пользователь',
            audit_col_details: 'Детали',
            btn_discovery: 'Обзор',
            btn_discovery_tip: 'Настроить разрешение на получение списка пользователей и групп для этого пира (allow_discovery и allowed_groups)',
            btn_save: 'Сохранить',
            btn_save_tip: 'Сохранить изменения',
            btn_cancel_tip: 'Отменить без сохранения',
            btn_regen_token: 'Обновить токен',
            btn_regen_token_tip: 'Сгенерировать новый bootstrap-токен со сроком действия 1 час (прежний перестанет действовать)',
            btn_rotate_key: 'Сменить ключи',
            btn_rotate_key_tip: 'Сгенерировать новую пару ключей Ed25519 и отправить подписанное уведомление всем подключённым пирам',
            peer_mode_tip: 'Способ подключения браузеров к DocumentServer этого пира (proxy через локальный Nginx или direct)',
            conflict_keep_local_tip: 'Оставить текущую основную реплику и снять флаг конфликта',
            conflict_accept_copy_tip: 'Заменить основную реплику конфликтной копией и повысить revision',
            conflict_dismiss_tip: 'Снять статус конфликта без изменения файлов',
            nginx_elevate_submit_tip: 'Разово установить mf-nginx-apply с паролем sudo (не сохраняется) и применить конфиг Nginx',
            sync_retried_ok: 'Синхронизация запущена (отправлено: {sent}, ошибок: {failed})',
            branch_created_ok: 'Создана автономная ветка: {path}',
            audit_modal_title: 'История событий: {name}',
            audit_empty: 'Записей аудита нет.',
            handoff_modal_title: 'Перенос Active Master: {name}',
            handoff_target_label: 'Целевой узел-участник',
            conflict_modal_title: 'Разрешение конфликта: {name}',
            conflict_local_label: 'Основная реплика',
            conflict_copy_label: 'Конфликтная копия',
            conflict_keep_local: 'Оставить основную',
            conflict_accept_copy: 'Принять конфликтную',
            conflict_dismiss: 'Снять флаг',
            conflict_resolved_ok: 'Конфликт разрешён',
            failover_switched: 'Master переключён на {master} (epoch {epoch})',
            failover_no_quorum: 'Нет кворума ({votes}/{needed}) — включён режим только чтения',
            failover_master_online: 'Текущий Active Master доступен — переключение не требуется',
            failover_kept: 'Результат failover: {reason}',
            token_expires_at: 'Срок действия токена до: {time}',
            token_no_expiry: 'Бессрочный токен — нажмите «Обновить токен» для TTL 1 ч',
            token_regenerated_ok: 'Bootstrap-токен обновлён (действует 1 час)',
            confirm_rotate_key: 'Сменить пару ключей Ed25519 этого узла и уведомить подключённые пиры?',
            key_rotated_ok: 'Ключи обновлены (уведомлено: {ok}, ошибок: {fail})',
            local_node_temp_dir: 'Каталог временных файлов pull (опционально)',
            local_node_proxy_ca: 'Путь к CA-сертификату для Nginx proxy_ssl_verify (опционально)',
            local_node_retention: 'Срок хранения журнала аудита (дней)',
            warn_plaintext_http: 'Внимание: есть узлы с незашифрованным http:// ({count}) — в продакшене используйте https://.',
            warn_plaintext_http_one: 'Внимание: {count} узел использует незашифрованный http:// — в продакшене используйте https://.',
            warn_plaintext_http_few: 'Внимание: {count} узла используют незашифрованный http:// — в продакшене используйте https://.',
            warn_plaintext_http_many: 'Внимание: {count} узлов используют незашифрованный http:// — в продакшене используйте https://.',
            peer_edit_title: 'Настройки discovery пира:',
            peer_edit_allow_discovery: 'Разрешить discovery пользователей и групп',
            peer_discovery_saved: 'Настройки discovery сохранены',
            confirm_force_delete_peer: 'Пир участвует в {count} активных ресурсах. Удалить принудительно и пересчитать кворум?',
            share_submit: 'Отправить приглашение и реплику',
            share_submit_tip: 'Создаёт права доступа, отправляет файл на выбранный сервер и помещает его в папку Federation получателей',
            share_cancel: 'Отмена',
            share_cancel_tip: 'Закрыть форму шаринга без отправки',
            share_sent: 'Приглашение и реплика отправлены на узел {uid}',

            // Topology tab
            local_node_title: 'Инициализация / настройки локального узла',
            local_node_name: 'Имя узла',
            local_node_base_url: 'Base URL этого Nextcloud',
            local_node_ds_public: 'Public URL своего OnlyOffice DS',
            local_node_ds_internal: 'Internal URL своего DS (опционально)',
            local_node_ds_jwt: 'JWT Secret своего OnlyOffice DS (оставьте пустым, чтобы не менять)',
            local_node_jwt_set_ph: 'Секрет задан (оставьте пустым, чтобы сохранить текущий)',
            local_node_jwt_unset_ph: 'Введите JWT секрет (если JWT включён)',
            local_node_token: 'Bootstrap-токен этого узла (для подключения пиров)',
            local_node_jwt_chk: 'Включить JWT-подпись для OnlyOffice DocumentServer',
            local_node_tls_chk: 'Разрешить самоподписанные HTTPS-сертификаты (S2S / DS)',
            save_local_node: 'Сохранить локальный узел',
            save_local_node_tip: 'Сохраняет URL, ключи и параметры OnlyOffice/TLS текущего узла и включает allow_local_remote_servers в config.php',
            local_node_saved: 'Локальный узел сохранён',

            add_peer_title: 'Подключить пир (произвольная связь в графе)',
            add_peer_url: 'Base URL удалённого Nextcloud',
            add_peer_token: 'Bootstrap-токен удалённого узла',
            add_peer_token_ph: 'токен пира',
            add_peer_mode: 'Режим доступа к DocumentServer пира',
            mode_proxy_opt: 'proxy (через локальный Nginx площадки)',
            mode_direct_opt: 'direct (напрямую из браузера к DS пира)',
            add_peer_groups: 'Разрешённые группы (через запятую, пусто = все)',
            add_peer_btn: 'Выполнить Handshake и связать',
            add_peer_btn_tip: 'Обменивается Ed25519-ключами с удалённым сервером и добавляет его в список пиров',
            peer_linked_ok: 'Пир успешно подключён по Ed25519 handshake',

            syscfg_title: 'Проверка config.php Nextcloud',
            syscfg_loading: 'Загрузка состояния...',
            syscfg_offline: 'Закрытый контур без интернета (has_internet_connection = false)',
            syscfg_btn: 'Проверить и исправить config.php',
            syscfg_btn_tip: 'Проверяет allow_local_remote_servers и has_internet_connection в config.php и автоматически дописывает недостающие строки',
            syscfg_updated: 'config.php обновлён: {keys}',
            syscfg_already_ok: 'config.php уже содержит все необходимые параметры.',
            syscfg_allow_ok: 'OK (true)',
            syscfg_allow_fix: 'ТРЕБУЕТ ИСПРАВЛЕНИЯ (не true)',
            syscfg_inet_false: 'false (закрытый контур)',
            syscfg_inet_true: 'true (онлайн)',
            syscfg_inet_unset: 'не задано (по умолчанию true)',

            peers_title: 'Подключённые узлы',
            col_peer_name: 'Имя',
            col_peer_uid: 'Node UID',
            col_peer_url: 'Base URL',
            col_peer_mode: 'Режим DS',
            col_peer_status: 'Статус / Ping',
            no_peers: 'Пока нет подключённых пиров',
            btn_probe: 'Проверить',
            probe_btn_tip: 'Проверяет доступность удалённого узла по S2S и измеряет задержку (ping)',
            del_peer_btn_tip: 'Удаляет связь с этим сервером из таблицы пиров',
            peer_mode_updated: 'Режим подключения пира обновлён: {mode}',
            peer_online: 'Пир доступен ({ms} ms)',
            peer_online_skew: 'Пир доступен ({ms} ms) — расхождение часов: {skew} (проверьте NTP!)',
            peer_offline: 'Пир недоступен: {err}',
            peer_deleted: 'Пир удалён',

            // Diagnostics / Debug S2S
            debug_title: 'Диагностика и Debug-лог S2S',
            debug_desc: 'Ошибки, точные причины HTTP 403/503 и расхождение часов (>15с) пишутся всегда в кольцевой лог 512 KiB. Включите подробный режим, чтобы логировать и успешные запросы 200 OK.',
            debug_toggle_label: 'Подробный S2S Debug',
            debug_toggle_tip: 'Дополнительно записывать успешные S2S-запросы 200 OK (ошибки и рассинхрон часов пишутся всегда)',
            debug_refresh: 'Обновить',
            debug_refresh_tip: 'Перечитать состояние окружения сервера и последние события S2S',
            debug_copy: 'Копировать отчёт',
            debug_copy_tip: 'Скопировать очищенный JSON-отчёт диагностики (без секретов и ключей) в буфер обмена',
            debug_clear: 'Очистить лог',
            debug_clear_tip: 'Очистить файл debug-лога S2S (mf-s2s-debug.log)',
            debug_clear_confirm: 'Очистить все записанные события в mf-s2s-debug.log?',
            debug_cleared_ok: 'Debug-лог S2S очищен',
            debug_enabled_ok: 'Подробный S2S Debug включён',
            debug_disabled_ok: 'Подробный S2S Debug выключен (ошибки и рассинхрон часов продолжат записываться)',
            debug_loading: 'Загрузка диагностики...',
            debug_empty: 'Событий и ошибок S2S пока не зафиксировано.',
            debug_load_err: 'Ошибка загрузки диагностики: {err}',
            debug_retried: 'со 2-й попытки',
            debug_skew_badge: 'рассинхрон {skew}',
            debug_skew_tip: 'Расхождение часов между этим узлом и пиром: {skew}. S2S отклоняет запросы при >±120с — синхронизируйте NTP/chrony.',
            debug_col_time: 'UTC',
            debug_col_dir: 'Напр.',
            debug_col_peer: 'Пир',
            debug_col_request: 'Запрос',
            debug_col_status: 'Статус',
            debug_col_reason: 'Причина',
            debug_col_detail: 'Детали',
            debug_env_version: 'Приложение и PHP',
            debug_env_time: 'Часы сервера (UTC)',
            debug_env_memory: 'Память / Лимит',
            debug_env_disk: 'Свободно на диске',
            debug_env_net: 'Флаги сети Nextcloud',
            debug_env_proxies: 'Домены и прокси',
            debug_env_cron: 'Cron и очередь',
            debug_env_log: 'Размер debug-лога',

            // Nginx tab
            nginx_title: 'Сгенерированный Nginx Reverse-Proxy для проксирования DS пиров',
            nginx_desc: 'Включите этот конфиг в Nginx локальной площадки при использовании режима proxy.',
            nginx_refresh: 'Обновить сниппет',
            nginx_refresh_tip: 'Перегенерирует блоки map, upstream (keepalive) и location для актуального списка серверов',
            nginx_apply: 'Применить к Nginx',
            nginx_apply_tip: 'Применяет сниппет к Nginx этого сервера (при первом запуске на ВМ предложит ввести пароль администратора ОС для разовой установки помощника)',
            nginx_status_applied: 'Nginx: применён {time}',
            nginx_status_err: 'Nginx: ошибка применения — {err}',
            nginx_status_ready: 'Nginx: помощник установлен, ещё не применялся',
            nginx_status_elevate: 'Помощник не установлен — нажмите «Применить к Nginx» для разовой настройки с паролем ОС',
            nginx_status_docker: 'Nginx в отдельном контейнере (Docker) — применяйте через bootstrap_cluster.py',
            nginx_status_manual: 'Помощник не установлен — применение вручную (см. Документацию)',
            nginx_auto_ok: 'Nginx применён автоматически (nginx -t + reload)',
            nginx_auto_fail: 'Конфиг Nginx НЕ применён: {err}',
            nginx_apply_ok: 'Nginx-конфиг применён и перезагружен',
            nginx_elevate_title: 'Разовая настройка помощника Nginx (требуется подтверждение администратора ОС)',
            nginx_elevate_desc: 'Введите логин и пароль пользователя Linux с правами sudo. Приложение разово установит помощник mf-nginx-apply, подключит mf-locations.inc в vhost Nginx и применит конфиг. Логин и пароль не сохраняются — все последующие изменения будут применяться автоматически.',
            nginx_os_user: 'Логин администратора ОС (sudo)',
            nginx_os_user_ph: 'например: ubuntu, admin или root',
            nginx_os_pass: 'Пароль администратора ОС',
            nginx_os_pass_ph: 'пароль для su / sudo',
            nginx_elevate_submit: 'Установить помощник и применить к Nginx',
            nginx_elevate_ssh_alt: 'Альтернатива через SSH одной командой:',
            nginx_elevate_need_creds: 'Укажите логин и пароль администратора ОС.',
            nginx_elevate_ok: 'Помощник установлен и Nginx-конфиг применён! Дальнейшие изменения будут применяться автоматически.',
            nginx_elevate_err: 'Ошибка настройки Nginx: {err}',

            // Docs tab
            docs_select_label: 'Выберите инструкцию или мануал',
            docs_download: 'Скачать .md',
            docs_download_tip: 'Скачать выбранную инструкцию в формате Markdown (.md)',
            docs_loading: 'Загрузка документации...',
            docs_doc_loading: 'Загрузка документа...',
            docs_empty: 'Встроенные инструкции не найдены.',
            docs_load_err: 'Ошибка загрузки: {err}',
            docs_list_err: 'Ошибка списка документов: {err}',

            // Editor page
            ed_loading: 'Загрузка документа...',
            ed_forcesave: 'ForceSave',
            ed_forcesave_tip: 'Принудительно сбрасывает текущие правки из памяти DocumentServer на диск и запускает репликацию пирам',
            ed_failover: 'Перехват',
            ed_failover_tip: 'Проверяет доступность текущего Master и при необходимости перехватывает роль Master по кворуму',
            ed_branch: 'Ветка',
            ed_branch_tip: 'Создаёт независимую локальную копию документа для работы без кворума при разрыве связи',
            ed_refresh: 'Обновить',
            ed_refresh_tip: 'Перезагружает сессию редактора и обновляет статус документа',
            ed_back_mesh: 'Mesh',
            ed_back_mesh_tip: 'Возврат в панель управления Mesh Federation',
            ed_back_files: 'Файлы',
            ed_back_files_tip: 'Возврат в раздел Файлы Nextcloud',
            ed_admin_only_tip: 'Доступно только администраторам',
            ed_master_unreachable_admin: 'Active Master недоступен ({err}). Используйте «Проверить / Перехватить Master» или «Автономная ветка».',
            ed_master_unreachable_user: 'Сервер совместного редактирования временно недоступен. Попробуйте обновить страницу или обратитесь к администратору.',
            ed_readonly_admin: 'Active Master недоступен — документ открыт в режиме только для чтения (локальная реплика). Для редактирования используйте «Проверить / Перехватить Master» или «Автономная ветка».',
            ed_readonly_user: 'Active Master временно недоступен — документ открыт в режиме только для чтения.',
            ed_init_err: 'Ошибка инициализации редактора: {err}',
            ed_forcesave_sent: 'ForceSave отправлен на Active Master DS: {res}',
            ed_forcesave_err: 'Ошибка ForceSave: {err}',
            ed_failover_res: 'Результат Failover: {res}',
            ed_failover_err: 'Ошибка Failover: {err}',
            ed_branch_err: 'Ошибка создания автономной ветки: {err}',
            ed_filesync_title: 'Синхронизируемый файл (без редактора OnlyOffice)',
            ed_filesync_desc: 'Этот формат синхронизируется между серверами без совместного редактирования в OnlyOffice. Откройте его штатно в Nextcloud Files (встроенный просмотр PDF, картинок, текста) или скачайте напрямую.',
            ed_filesync_download: 'Скачать файл',
            ed_filesync_download_tip: 'Скачать локальную синхронизированную копию напрямую (потоково)',
            ed_filesync_files_tip: 'Открыть папку в Nextcloud Files (встроенный просмотрщик PDF, изображений и текста)',
            ed_filesync_size: 'Размер',
            ed_filesync_hash: 'SHA-256',
            ed_filesync_syncing: 'Идёт потоковая загрузка файла — повторите через несколько секунд.',
        },
    };

    const listeners = [];

    function detectDefaultLang() {
        try {
            const saved = localStorage.getItem(STORAGE_KEY);
            if (saved === 'ru' || saved === 'en') {
                return saved;
            }
        } catch (_) {
            // Ignore storage errors
        }
        const ocLoc = (window.OC && typeof OC.getLocale === 'function' ? OC.getLocale() : '') || navigator.language || 'en';
        return String(ocLoc).toLowerCase().startsWith('ru') ? 'ru' : 'en';
    }

    let currentLang = detectDefaultLang();

    function getLang() {
        return currentLang;
    }

    function t(key, vars = {}) {
        const pack = DICT[currentLang] || DICT.en;
        let text = pack[key] ?? DICT.en[key] ?? key;
        Object.keys(vars).forEach((k) => {
            text = text.replace(new RegExp('\\{' + k + '\\}', 'g'), String(vars[k] ?? ''));
        });
        return text;
    }

    function applyDom(root = document) {
        root.querySelectorAll('[data-i18n]').forEach((el) => {
            el.textContent = t(el.dataset.i18n);
        });
        root.querySelectorAll('[data-i18n-tip]').forEach((el) => {
            el.setAttribute('data-tip', t(el.dataset.i18nTip));
        });
        root.querySelectorAll('[data-i18n-placeholder]').forEach((el) => {
            el.setAttribute('placeholder', t(el.dataset.i18nPlaceholder));
        });
        root.querySelectorAll('[data-i18n-title]').forEach((el) => {
            el.setAttribute('title', t(el.dataset.i18nTitle));
        });
        document.querySelectorAll('.mf-lang-btn').forEach((btn) => {
            btn.classList.toggle('active', btn.dataset.lang === currentLang);
        });
    }

    function setLang(lang) {
        const normalized = lang === 'ru' ? 'ru' : 'en';
        if (normalized === currentLang) {
            return;
        }
        currentLang = normalized;
        try {
            localStorage.setItem(STORAGE_KEY, normalized);
        } catch (_) {
            // Ignore storage errors
        }
        applyDom(document);
        listeners.forEach((fn) => {
            try { fn(normalized); } catch (_) { /* ignore */ }
        });
    }

    function mountLangSwitch(container, onChange) {
        if (typeof onChange === 'function') {
            listeners.push(onChange);
        }
        if (!container) {
            return;
        }
        container.innerHTML =
            '<button type="button" class="mf-lang-btn" data-lang="en" data-i18n-tip="lang_en_tip" data-tip="' + t('lang_en_tip') + '">EN</button>' +
            '<button type="button" class="mf-lang-btn" data-lang="ru" data-i18n-tip="lang_ru_tip" data-tip="' + t('lang_ru_tip') + '">RU</button>';
        container.querySelectorAll('.mf-lang-btn').forEach((btn) => {
            btn.classList.toggle('active', btn.dataset.lang === currentLang);
            btn.addEventListener('click', () => setLang(btn.dataset.lang));
        });
    }

    function initFloatingTooltips() {
        if (window.__mfTipsInitialized) {
            return;
        }
        window.__mfTipsInitialized = true;
        let tipEl = null;
        let activeTarget = null;

        function ensureTip() {
            if (!tipEl) {
                tipEl = document.createElement('div');
                tipEl.className = 'mf-floating-tip';
                tipEl.setAttribute('role', 'tooltip');
                document.body.appendChild(tipEl);
            }
            return tipEl;
        }

        function hideTip() {
            activeTarget = null;
            if (tipEl) {
                tipEl.classList.remove('visible');
            }
        }

        function positionTip(target) {
            if (target.getAttribute('aria-expanded') === 'true') {
                hideTip();
                return;
            }
            const text = target.getAttribute('data-tip');
            if (!text) {
                hideTip();
                return;
            }
            const el = ensureTip();
            el.textContent = text;
            el.style.left = '-9999px';
            el.style.top = '-9999px';
            el.classList.add('visible');

            const tr = target.getBoundingClientRect();
            const er = el.getBoundingClientRect();
            const pad = 8;
            let left = tr.left + (tr.width / 2) - (er.width / 2);
            left = Math.max(pad, Math.min(window.innerWidth - er.width - pad, left));
            let top = tr.top - er.height - 8;
            if (top < pad) {
                top = Math.min(window.innerHeight - er.height - pad, tr.bottom + 8);
            }
            el.style.left = Math.round(left) + 'px';
            el.style.top = Math.round(top) + 'px';
        }

        document.addEventListener('mouseover', (e) => {
            const target = e.target && e.target.closest ? e.target.closest('[data-tip]') : null;
            if (!target) {
                hideTip();
                return;
            }
            activeTarget = target;
            positionTip(target);
        });
        document.addEventListener('mouseout', (e) => {
            if (activeTarget && (!e.relatedTarget || !activeTarget.contains(e.relatedTarget))) {
                hideTip();
            }
        });
        document.addEventListener('focusin', (e) => {
            const target = e.target && e.target.closest ? e.target.closest('[data-tip]') : null;
            if (target) {
                activeTarget = target;
                positionTip(target);
            }
        });
        document.addEventListener('focusout', hideTip);
        document.addEventListener('mousedown', hideTip);
        document.addEventListener('click', hideTip);
        window.addEventListener('scroll', hideTip, true);
        window.addEventListener('resize', hideTip);
        window.__mfHideTip = hideTip;
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initFloatingTooltips);
    } else {
        initFloatingTooltips();
    }

    window.MeshI18n = {
        getLang,
        setLang,
        t,
        applyDom,
        mountLangSwitch,
        hideTip: () => {
            if (typeof window.__mfHideTip === 'function') {
                window.__mfHideTip();
            }
        },
    };
})();
