<?php
/**
 * SPDX-FileCopyrightText: 2026 razkkman (https://github.com/razkkman/mesh_federation)
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
script('mesh_federation', 'i18n');
script('mesh_federation', 'app');
style('mesh_federation', 'style');
?>
<div id="mf-app" class="mf-container" data-is-admin="<?php p($_['isAdmin'] ? '1' : '0'); ?>">
    <div class="mf-header">
        <div class="mf-header-title">
            <h2 data-i18n="app_title">Mesh Federation — Collaborative Documents (N-Node Network)</h2>
            <div id="mf-local-summary" data-i18n="loading_node_status">Loading node status...</div>
        </div>
        <div class="mf-header-controls">
            <div class="mf-tabs">
                <button type="button" class="mf-tab-btn active" data-tab="resources" data-i18n-tip="tab_resources_tip" data-tip="Publish files to the mesh network, grant access to peers/groups, and open the editor">
                    <svg class="mf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                    <span data-i18n="tab_resources">Documents &amp; Sharing</span>
                </button>
                <?php if ($_['isAdmin']): ?>
                    <button type="button" class="mf-tab-btn" data-tab="topology" data-i18n-tip="tab_topology_tip" data-tip="Configure the local server, link peer servers, and verify config.php">
                        <svg class="mf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
                        <span data-i18n="tab_topology">Nodes &amp; Links</span>
                    </button>
                    <button type="button" class="mf-tab-btn" data-tab="nginx" data-i18n-tip="tab_nginx_tip" data-tip="Generated Nginx reverse-proxy configuration for peer OnlyOffice DocumentServers">
                        <svg class="mf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="8" rx="2"/><rect x="2" y="14" width="20" height="8" rx="2"/><line x1="6" y1="6" x2="6.01" y2="6"/><line x1="6" y1="18" x2="6.01" y2="18"/></svg>
                        <span data-i18n="tab_nginx">Nginx Proxy</span>
                    </button>
                    <button type="button" class="mf-tab-btn" data-tab="docs" data-i18n-tip="tab_docs_tip" data-tip="Built-in guides, infrastructure checklist, and manuals (read online or download)">
                        <svg class="mf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                        <span data-i18n="tab_docs">Documentation</span>
                    </button>
                <?php endif; ?>
            </div>
            <div id="mf-lang-switch" class="mf-lang-switch" aria-label="Language"></div>
        </div>
    </div>

    <div id="mf-alert" class="mf-card mf-alert" style="display:none;" role="status">
        <span id="mf-alert-text" class="mf-alert-text"></span>
        <button type="button" id="mf-alert-close" class="mf-btn mf-icon-btn" data-i18n-tip="modal_close_tip" data-tip="Close" aria-label="Close">×</button>
    </div>

    <section id="mf-tab-resources" class="mf-tab-panel">
        <div class="mf-card">
            <h3 data-i18n="publish_title">Publish Local File to Mesh Federation</h3>
            <div class="mf-grid-2">
                <div class="mf-field">
                    <label for="mf-local-file-select" data-i18n="publish_file_label">File from your storage</label>
                    <input type="search" id="mf-local-file-filter" data-i18n-placeholder="publish_file_filter_ph" data-i18n-tip="publish_filter_tip" placeholder="Filter by folder or filename..." autocomplete="off">
                    <select id="mf-local-file-select"></select>
                </div>
                <div class="mf-field">
                    <label for="mf-failover-mode" data-i18n="publish_failover_label" data-i18n-tip="publish_failover_tip" data-tip="Defines behavior when the Active Master server goes down or becomes unreachable">Failover Policy</label>
                    <select id="mf-failover-mode">
                        <option value="priority_quorum" data-i18n="failover_opt_quorum">priority_quorum (majority quorum, split-brain safe)</option>
                        <option value="priority_auto" data-i18n="failover_opt_auto">priority_auto (automatic takeover by priority)</option>
                        <option value="manual_branch" data-i18n="failover_opt_manual">manual_branch (manual autonomous branch only)</option>
                    </select>
                    <small id="mf-failover-hint" style="opacity: 0.85; line-height: 1.35;"></small>
                </div>
            </div>
            <div class="mf-card-actions">
                <button type="button" id="mf-publish-btn" class="mf-btn primary" data-i18n-tip="publish_btn_tip" data-tip="Registers the selected file in Mesh Federation and makes this server its Active Master for co-editing">
                    <svg class="mf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                    <span data-i18n="publish_btn">Publish to Mesh</span>
                </button>
            </div>
        </div>

        <div class="mf-card">
            <h3 data-i18n="resources_title">Available Federated Documents</h3>
            <div class="mf-field" style="max-width:420px; margin-bottom:10px;">
                <input type="search" id="mf-resources-filter" data-i18n-placeholder="resources_filter_ph" data-i18n-tip="resources_filter_tip" placeholder="Filter federated files..." autocomplete="off">
            </div>
            <div class="mf-table-wrap">
                <table class="mf-table mf-table-resources">
                    <thead>
                    <tr>
                        <th data-i18n="col_file">File</th>
                        <th data-i18n="col_master">Active Master</th>
                        <th data-i18n="col_epoch_rev">Epoch / Rev</th>
                        <th data-i18n="col_status">Status</th>
                        <th data-i18n="col_shares">Access (Shares)</th>
                        <th data-i18n="col_actions">Actions</th>
                    </tr>
                    </thead>
                    <tbody id="mf-resources-tbody"></tbody>
                </table>
            </div>
        </div>

        <div id="mf-share-panel" class="mf-card" style="display:none;">
            <h3><span data-i18n="share_panel_title">Share Resource:</span> <span id="mf-share-title"></span></h3>
            <input type="hidden" id="mf-share-resource-uid" value="">
            <div class="mf-grid-2">
                <div class="mf-field">
                    <label for="mf-share-peer" data-i18n="share_peer_label">Target Node (Peer)</label>
                    <select id="mf-share-peer"></select>
                </div>
                <div class="mf-field">
                    <label for="mf-share-principal-type" data-i18n="share_principal_type">Principal Type</label>
                    <select id="mf-share-principal-type">
                        <option value="user" data-i18n="share_type_user">User (user)</option>
                        <option value="group" data-i18n="share_type_group">Group (group)</option>
                    </select>
                </div>
                <div class="mf-field">
                    <label for="mf-share-principal-select" data-i18n="share_principal_id">Username or Group ID on target node</label>
                    <div class="mf-inline-select">
                        <select id="mf-share-principal-select"></select>
                        <button type="button" id="mf-share-refresh-principals" class="mf-btn mf-icon-btn" data-i18n-tip="share_refresh_tip" data-tip="Refresh users and groups list from target server" aria-label="Refresh">
                            <svg class="mf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                        </button>
                    </div>
                    <input type="text" id="mf-share-principal-id" data-i18n-placeholder="share_principal_ph" placeholder="e.g. admin or editors" style="display:none; margin-top:6px;">
                    <small id="mf-share-principal-hint" class="mf-hint"></small>
                </div>
                <div class="mf-field">
                    <label for="mf-share-priority" data-i18n="share_priority">Node Failover Priority (lower = higher)</label>
                    <input type="number" id="mf-share-priority" value="20" min="1" max="1000">
                </div>
                <div class="mf-field">
                    <label for="mf-share-permissions" data-i18n="share_permissions">Permissions</label>
                    <select id="mf-share-permissions">
                        <option value="3" data-i18n="share_perm_rw">Read &amp; Write (R/W)</option>
                        <option value="1" data-i18n="share_perm_r">Read Only (R)</option>
                    </select>
                </div>
                <div class="mf-field">
                    <label for="mf-share-expires" data-i18n="share_expires">Expiration Date (optional)</label>
                    <input type="datetime-local" id="mf-share-expires">
                </div>
            </div>
            <div class="mf-actions mf-card-actions">
                <button type="button" id="mf-share-submit" class="mf-btn primary" data-i18n="share_submit" data-i18n-tip="share_submit_tip" data-tip="Creates access permissions, sends the file to the target server, and places it in recipients' /Federation folder">Send Invite &amp; Replica</button>
                <button type="button" id="mf-share-cancel" class="mf-btn" data-i18n="share_cancel" data-i18n-tip="share_cancel_tip" data-tip="Close share form without sending">Cancel</button>
            </div>
        </div>

        <?php if ($_['isAdmin']): ?>
            <div id="mf-folders-card" class="mf-card">
                <h3 data-i18n="folders_title">Mesh Folder Sync (Auto-Publish Subfolder)</h3>
                <div class="mf-grid-2">
                    <div class="mf-field">
                        <label for="mf-folder-path" data-i18n="folders_path_label">Folder path (e.g. /TeamShared)</label>
                        <input type="text" id="mf-folder-path" placeholder="/TeamShared">
                    </div>
                    <div class="mf-field">
                        <label for="mf-folder-peer" data-i18n="share_peer_label">Target Node (Peer)</label>
                        <select id="mf-folder-peer"></select>
                    </div>
                    <div class="mf-field">
                        <label for="mf-folder-principal-type" data-i18n="share_principal_type">Principal Type</label>
                        <select id="mf-folder-principal-type">
                            <option value="group" data-i18n="share_type_group">Group (group)</option>
                            <option value="user" data-i18n="share_type_user">User (user)</option>
                        </select>
                    </div>
                    <div class="mf-field">
                        <label for="mf-folder-principal-id" data-i18n="share_principal_id">Username or Group ID on target node</label>
                        <input type="text" id="mf-folder-principal-id" data-i18n-placeholder="share_principal_ph" placeholder="e.g. admin or editors">
                    </div>
                </div>
                <div class="mf-card-actions">
                    <button type="button" id="mf-folder-publish-btn" class="mf-btn primary" data-i18n-tip="folders_publish_tip" data-tip="Register this subfolder to auto-publish existing and new files">
                        <svg class="mf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/><line x1="12" y1="11" x2="12" y2="17"/><line x1="9" y1="14" x2="15" y2="14"/></svg>
                        <span data-i18n="folders_publish_btn">Add Folder</span>
                    </button>
                </div>
                <div id="mf-folders-list" class="mf-folders-list"></div>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($_['isAdmin']): ?>
        <section id="mf-tab-topology" class="mf-tab-panel" style="display:none;">
            <div class="mf-card">
                <h3 data-i18n="local_node_title">Local Node Initialization &amp; Settings</h3>
                <div class="mf-grid-2">
                    <div class="mf-field">
                        <label data-i18n="local_node_name">Node Name</label>
                        <input type="text" id="mf-node-name" placeholder="NC-Node-1">
                    </div>
                    <div class="mf-field">
                        <label data-i18n="local_node_base_url">Base URL of this Nextcloud</label>
                        <input type="text" id="mf-node-base-url" placeholder="https://nc1.example.com">
                    </div>
                    <div class="mf-field">
                        <label data-i18n="local_node_ds_public">Public URL of local OnlyOffice DS</label>
                        <input type="text" id="mf-node-ds-public" placeholder="https://ds1.example.com">
                    </div>
                    <div class="mf-field">
                        <label data-i18n="local_node_ds_internal">Internal URL of local DS (optional)</label>
                        <input type="text" id="mf-node-ds-internal" placeholder="http://ds1-vm.corp.local:8080">
                    </div>
                    <div class="mf-field">
                        <label data-i18n="local_node_ds_jwt">JWT Secret of local OnlyOffice DS (leave blank to keep)</label>
                        <input type="password" id="mf-node-ds-jwt" placeholder="supersecret" autocomplete="new-password">
                    </div>
                    <div class="mf-field">
                        <label data-i18n="local_node_retention">Audit log retention (days)</label>
                        <input type="number" id="mf-node-retention" value="180" min="1" max="3650">
                    </div>
                    <div class="mf-field">
                        <label data-i18n="local_node_temp_dir">Large-file pull temp directory (optional)</label>
                        <input type="text" id="mf-node-temp-dir" placeholder="/var/www/nextcloud/data/mf-tmp">
                    </div>
                    <div class="mf-field">
                        <label data-i18n="local_node_proxy_ca">CA certificate path for Nginx proxy_ssl_verify (optional)</label>
                        <input type="text" id="mf-node-proxy-ca" placeholder="/etc/ssl/certs/ca.crt">
                    </div>
                    <div class="mf-field mf-field-full">
                        <label data-i18n="local_node_token">Bootstrap Token (for peer pairing)</label>
                        <div class="mf-inline-select">
                            <input type="text" id="mf-local-bootstrap-token" readonly>
                            <button type="button" id="mf-copy-token-btn" class="mf-btn" data-i18n-tip="btn_copy_token_tip" data-tip="Copy bootstrap token to clipboard">
                                <svg class="mf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                                <span data-i18n="btn_copy">Copy</span>
                            </button>
                            <button type="button" id="mf-regen-token-btn" class="mf-btn" data-i18n-tip="btn_regen_token_tip" data-tip="Generate a new bootstrap token with a 1-hour TTL">
                                <svg class="mf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                                <span data-i18n="btn_regen_token">Regenerate</span>
                            </button>
                            <button type="button" id="mf-rotate-key-btn" class="mf-btn" data-i18n-tip="btn_rotate_key_tip" data-tip="Generate a new Ed25519 keypair and notify linked peers">
                                <svg class="mf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
                                <span data-i18n="btn_rotate_key">Rotate Keys</span>
                            </button>
                        </div>
                        <small id="mf-token-expiry" class="mf-hint"></small>
                    </div>
                </div>
                <div id="mf-http-warning" class="mf-warn-banner" style="display:none;"></div>
                <div class="mf-actions" style="margin-bottom: 12px; gap: 18px;">
                    <label style="display:flex; align-items:center; gap:6px; cursor:pointer;">
                        <input type="checkbox" id="mf-node-ds-jwt-enabled" checked>
                        <span data-i18n="local_node_jwt_chk">Enable JWT signing for OnlyOffice DocumentServer</span>
                    </label>
                    <label style="display:flex; align-items:center; gap:6px; cursor:pointer;">
                        <input type="checkbox" id="mf-node-allow-insecure-tls">
                        <span data-i18n="local_node_tls_chk">Allow self-signed HTTPS certificates (S2S / DS)</span>
                    </label>
                </div>
                <button type="button" id="mf-save-local-node" class="mf-btn primary" data-i18n-tip="save_local_node_tip" data-tip="Saves URLs, keys, and OnlyOffice/TLS settings for this node and enables allow_local_remote_servers in config.php">
                    <svg class="mf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                    <span data-i18n="save_local_node">Save Local Node</span>
                </button>
            </div>

            <div class="mf-card">
                <h3 data-i18n="add_peer_title">Connect Peer (Arbitrary Graph Link)</h3>
                <div class="mf-grid-2">
                    <div class="mf-field">
                        <label data-i18n="add_peer_url">Remote Nextcloud Base URL</label>
                        <input type="text" id="mf-peer-url" placeholder="https://nc2.example.com">
                    </div>
                    <div class="mf-field">
                        <label data-i18n="add_peer_token">Remote Node Bootstrap Token</label>
                        <input type="text" id="mf-peer-token" data-i18n-placeholder="add_peer_token_ph" placeholder="peer token">
                    </div>
                    <div class="mf-field">
                        <label data-i18n="add_peer_mode">Access Mode to Peer DocumentServer</label>
                        <select id="mf-peer-mode">
                            <option value="proxy" data-i18n="mode_proxy_opt">proxy (via local site Nginx)</option>
                            <option value="direct" data-i18n="mode_direct_opt">direct (browser connects directly to peer DS)</option>
                        </select>
                    </div>
                    <div class="mf-field">
                        <label data-i18n="add_peer_groups">Allowed Groups (comma-separated, empty = all)</label>
                        <input type="text" id="mf-peer-groups" placeholder="editors, finance">
                    </div>
                </div>
                <div class="mf-card-actions">
                    <button type="button" id="mf-add-peer-btn" class="mf-btn primary" data-i18n-tip="add_peer_btn_tip" data-tip="Exchanges Ed25519 public keys with the remote server and adds it to the peer registry">
                        <svg class="mf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
                        <span data-i18n="add_peer_btn">Handshake &amp; Link</span>
                    </button>
                </div>
            </div>

            <div class="mf-card">
                <h3 data-i18n="syscfg_title">Nextcloud config.php Verification</h3>
                <p id="mf-syscfg-status" data-i18n="syscfg_loading">Loading status...</p>
                <label class="mf-checkbox-row" style="display:flex; align-items:center; gap:8px; margin-bottom:10px;">
                    <input type="checkbox" id="mf-syscfg-offline">
                    <span data-i18n="syscfg_offline">Air-gapped / offline network (has_internet_connection = false)</span>
                </label>
                <button type="button" id="mf-syscfg-check-btn" class="mf-btn" data-i18n="syscfg_btn" data-i18n-tip="syscfg_btn_tip" data-tip="Checks allow_local_remote_servers and has_internet_connection in config.php and writes missing settings">Check &amp; Fix config.php</button>
            </div>

            <div class="mf-card">
                <h3 data-i18n="peers_title">Connected Nodes</h3>
                <div class="mf-table-wrap">
                    <table class="mf-table mf-table-peers">
                        <thead>
                        <tr>
                            <th data-i18n="col_peer_name">Name</th>
                            <th data-i18n="col_peer_uid">Node UID</th>
                            <th data-i18n="col_peer_url">Base URL</th>
                            <th data-i18n="col_peer_mode">DS Mode</th>
                            <th data-i18n="col_peer_status">Status / Ping</th>
                            <th data-i18n="col_actions">Actions</th>
                        </tr>
                        </thead>
                        <tbody id="mf-peers-tbody"></tbody>
                    </table>
                </div>
            </div>

            <div id="mf-peer-edit-panel" class="mf-card" style="display:none;">
                <h3><span data-i18n="peer_edit_title">Peer Discovery Settings:</span> <span id="mf-peer-edit-name"></span></h3>
                <input type="hidden" id="mf-peer-edit-uid">
                <div class="mf-grid-2">
                    <div class="mf-field">
                        <label style="display:flex; align-items:center; gap:6px; cursor:pointer; padding-top:20px;">
                            <input type="checkbox" id="mf-peer-edit-discovery">
                            <span data-i18n="peer_edit_allow_discovery">Allow principal discovery (users/groups)</span>
                        </label>
                    </div>
                    <div class="mf-field">
                        <label for="mf-peer-edit-groups" data-i18n="add_peer_groups">Allowed Groups (comma-separated, empty = all)</label>
                        <input type="text" id="mf-peer-edit-groups" placeholder="editors, finance">
                    </div>
                </div>
                <div class="mf-actions mf-card-actions">
                    <button type="button" id="mf-peer-edit-save" class="mf-btn primary" data-i18n="btn_save" data-i18n-tip="btn_save_tip" data-tip="Save changes">Save</button>
                    <button type="button" id="mf-peer-edit-cancel" class="mf-btn" data-i18n="share_cancel" data-i18n-tip="btn_cancel_tip" data-tip="Cancel without saving">Cancel</button>
                </div>
            </div>

            <div id="mf-debug-card" class="mf-card">
                <div class="mf-debug-head">
                    <div class="mf-debug-title-wrap">
                        <h3 data-i18n="debug_title">S2S Diagnostics &amp; Debug Log</h3>
                        <p class="mf-hint" data-i18n="debug_desc">Errors, HTTP 403/503 reasons, and clock drift (&gt;15s) are always captured in a 512 KiB ring log. Enable verbose mode to also record successful 200 OK S2S requests.</p>
                    </div>
                    <div class="mf-actions mf-debug-actions">
                        <label class="mf-debug-toggle" data-i18n-tip="debug_toggle_tip" data-tip="Log successful 200 OK S2S calls in addition to errors and clock drift warnings">
                            <input type="checkbox" id="mf-debug-toggle">
                            <span data-i18n="debug_toggle_label">Verbose S2S Debug</span>
                        </label>
                        <button type="button" id="mf-debug-refresh" class="mf-btn" data-i18n-tip="debug_refresh_tip" data-tip="Reload server environment diagnostics and recent S2S events">
                            <svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                            <span data-i18n="debug_refresh">Refresh</span>
                        </button>
                        <button type="button" id="mf-debug-copy" class="mf-btn" data-i18n-tip="debug_copy_tip" data-tip="Copy sanitized JSON diagnostics report (no secrets or private keys) to clipboard">
                            <svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                            <span data-i18n="debug_copy">Copy Report</span>
                        </button>
                        <button type="button" id="mf-debug-clear" class="mf-btn danger" data-i18n-tip="debug_clear_tip" data-tip="Truncate the S2S debug log file (mf-s2s-debug.log)">
                            <svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
                            <span data-i18n="debug_clear">Clear Log</span>
                        </button>
                    </div>
                </div>
                <div id="mf-debug-env" class="mf-debug-env"></div>
                <div class="mf-table-wrap">
                    <table class="mf-table mf-table-debug">
                        <thead>
                        <tr>
                            <th data-i18n="debug_col_time">Time</th>
                            <th data-i18n="debug_col_dir">Dir</th>
                            <th data-i18n="debug_col_peer">Peer</th>
                            <th data-i18n="debug_col_request">Request</th>
                            <th data-i18n="debug_col_status">Status</th>
                            <th data-i18n="debug_col_reason">Reason</th>
                            <th data-i18n="debug_col_detail">Detail</th>
                        </tr>
                        </thead>
                        <tbody id="mf-debug-tbody">
                        <tr><td colspan="7" data-i18n="debug_loading">Loading diagnostics...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <section id="mf-tab-nginx" class="mf-tab-panel" style="display:none;">
            <div class="mf-card">
                <h3 data-i18n="nginx_title">Generated Nginx Reverse-Proxy for Peer DS Routing</h3>
                <p data-i18n="nginx_desc">Include this snippet in your local site Nginx when using proxy mode.</p>
                <div class="mf-actions" style="align-items:center; margin-bottom:12px;">
                    <button type="button" id="mf-refresh-nginx" class="mf-btn" data-i18n-tip="nginx_refresh_tip" data-tip="Regenerates map, upstream (keepalive), and location blocks for the current peer list">
                        <svg class="mf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                        <span data-i18n="nginx_refresh">Refresh Snippet</span>
                    </button>
                    <button type="button" id="mf-copy-nginx" class="mf-btn" data-i18n-tip="btn_copy_nginx_tip" data-tip="Copy generated Nginx snippet to clipboard">
                        <svg class="mf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                        <span data-i18n="btn_copy">Copy</span>
                    </button>
                    <button type="button" id="mf-apply-nginx" class="mf-btn primary" data-i18n-tip="nginx_apply_tip" data-tip="Stages the snippet and applies it to this server's Nginx via privileged helper">
                        <svg class="mf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                        <span data-i18n="nginx_apply">Apply to Nginx</span>
                    </button>
                    <span id="mf-nginx-apply-status" class="mf-badge" style="white-space:normal;"></span>
                </div>
                <div id="mf-nginx-elevate-panel" class="mf-card" style="display:none; margin-top:12px;">
                    <h4 data-i18n="nginx_elevate_title">One-Time Nginx Helper Setup (OS Admin Confirmation Required)</h4>
                    <p style="font-size:13px; opacity:0.9; margin-bottom:10px;" data-i18n="nginx_elevate_desc">
                        Enter Linux sudo username and password. The app will install mf-nginx-apply once, include mf-locations.inc in the Nginx vhost, and apply the config. Credentials are never stored — future updates will apply automatically.
                    </p>
                    <div class="mf-grid-2">
                        <div class="mf-field">
                            <label for="mf-os-user" data-i18n="nginx_os_user">OS Admin Username (sudo)</label>
                            <input type="text" id="mf-os-user" data-i18n-placeholder="nginx_os_user_ph" placeholder="e.g. ubuntu, admin or root" autocomplete="off">
                        </div>
                        <div class="mf-field">
                            <label for="mf-os-password" data-i18n="nginx_os_pass">OS Admin Password</label>
                            <input type="password" id="mf-os-password" data-i18n-placeholder="nginx_os_pass_ph" placeholder="password for su / sudo" autocomplete="new-password">
                        </div>
                    </div>
                    <div class="mf-actions mf-card-actions">
                        <button type="button" id="mf-nginx-elevate-submit" class="mf-btn primary" data-i18n="nginx_elevate_submit" data-i18n-tip="nginx_elevate_submit_tip" data-tip="Install mf-nginx-apply once using your OS sudo password and apply Nginx config">Install Helper &amp; Apply to Nginx</button>
                        <button type="button" id="mf-nginx-elevate-cancel" class="mf-btn" data-i18n="share_cancel" data-i18n-tip="btn_cancel_tip" data-tip="Cancel without saving">Cancel</button>
                    </div>
                    <p style="font-size:12px; opacity:0.8; margin-top:10px;">
                        <span data-i18n="nginx_elevate_ssh_alt">One-command SSH alternative:</span> <code id="mf-nginx-installer-cmd"></code>
                    </p>
                </div>
                <pre id="mf-nginx-pre" class="mf-pre"></pre>
            </div>
        </section>

        <section id="mf-tab-docs" class="mf-tab-panel" style="display:none;">
            <div class="mf-card">
                <div class="mf-actions" style="justify-content: space-between; align-items: center; margin-bottom: 14px;">
                    <div class="mf-field" style="flex: 1; min-width: 260px; margin-bottom: 0;">
                        <label for="mf-doc-select" data-i18n="docs_select_label">Select a guide or manual</label>
                        <select id="mf-doc-select"></select>
                    </div>
                    <a id="mf-doc-download" class="mf-btn primary" href="#" download data-i18n-tip="docs_download_tip" data-tip="Download the selected guide in Markdown (.md) format">
                        <svg class="mf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                        <span data-i18n="docs_download">Download .md</span>
                    </a>
                </div>
                <div id="mf-doc-content" class="mf-doc-body" data-i18n="docs_loading">Loading documentation...</div>
            </div>
        </section>
    <?php endif; ?>

    <div id="mf-modal-backdrop" class="mf-modal-backdrop" style="display:none;">
        <div id="mf-modal-box" class="mf-modal" role="dialog" aria-modal="true" aria-labelledby="mf-modal-title">
            <div class="mf-modal-header">
                <h3 id="mf-modal-title"></h3>
                <button type="button" id="mf-modal-close" class="mf-btn mf-icon-btn" data-i18n-tip="modal_close_tip" data-tip="Close dialog" aria-label="Close">×</button>
            </div>
            <div id="mf-modal-body" class="mf-modal-body"></div>
        </div>
    </div>
</div>
