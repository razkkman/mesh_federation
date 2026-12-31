/**
 * SPDX-FileCopyrightText: 2026 razkkman (https://github.com/razkkman/mesh_federation)
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

(() => {
    'use strict';

    const root = document.getElementById('mf-app');
    if (!root) {
        return;
    }
    const isAdmin = root.dataset.isAdmin === '1';
    const I18N = window.MeshI18n || {
        getLang: () => 'en',
        t: (k) => k,
        applyDom: () => {},
        mountLangSwitch: () => {},
    };
    const t = (k, vars) => I18N.t(k, vars);

    function url(path) {
        return window.OC && OC.generateUrl
            ? OC.generateUrl('/apps/mesh_federation' + path)
            : '/index.php/apps/mesh_federation' + path;
    }

    async function api(path, method = 'GET', body = null) {
        const headers = {
            'Accept': 'application/json',
            'requesttoken': window.OC ? OC.requestToken : '',
        };
        const opts = { method, headers, credentials: 'same-origin' };
        if (body !== null) {
            headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(body);
        }
        const resp = await fetch(url(path), opts);
        const data = await resp.json().catch(() => ({}));
        if (!resp.ok) {
            const msg = [data.message || data.error || ('HTTP ' + resp.status), data.detail].filter(Boolean).join(' — ');
            const err = new Error(msg);
            err.status = resp.status;
            err.data = data;
            throw err;
        }
        return data;
    }

    function showAlert(msg, isError = false) {
        const box = document.getElementById('mf-alert');
        const textEl = document.getElementById('mf-alert-text');
        if (!box) return;
        box.style.display = 'flex';
        box.classList.toggle('err', Boolean(isError));
        box.classList.toggle('ok', !isError);
        if (textEl) {
            textEl.textContent = msg;
        } else {
            box.textContent = msg;
        }
    }

    function esc(str) {
        const div = document.createElement('div');
        div.textContent = str == null ? '' : String(str);
        return div.innerHTML;
    }

    const ICONS = {
        open: '<svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>',
        download: '<svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>',
        folder: '<svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>',
        share: '<svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>',
        more: '<svg class="mf-icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>',
        swap: '<svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/></svg>',
        branch: '<svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="6" y1="3" x2="6" y2="15"/><circle cx="18" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M18 9a9 9 0 0 1-9 9"/></svg>',
        history: '<svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/></svg>',
        shield: '<svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
        trash: '<svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>',
        refresh: '<svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>',
        alert: '<svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
        pulse: '<svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>',
        users: '<svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        copy: '<svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>',
        check: '<svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>',
    };

    async function withBusy(btn, fn) {
        if (!btn) {
            return fn();
        }
        if (btn.classList.contains('is-busy')) {
            return;
        }
        btn.classList.add('is-busy');
        const wasDisabled = btn.disabled;
        btn.disabled = true;
        try {
            return await fn();
        } finally {
            btn.classList.remove('is-busy');
            btn.disabled = wasDisabled;
        }
    }

    async function copyText(text, btn) {
        const val = String(text || '');
        if (!val) return;
        let ok = false;
        try {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                await navigator.clipboard.writeText(val);
                ok = true;
            }
        } catch (_) {
            ok = false;
        }
        if (!ok) {
            const ta = document.createElement('textarea');
            ta.value = val;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.focus();
            ta.select();
            try { ok = document.execCommand('copy'); } catch (_) { ok = false; }
            document.body.removeChild(ta);
        }
        if (ok && btn) {
            const prevHtml = btn.innerHTML;
            const prevTip = btn.getAttribute('data-tip') || '';
            btn.classList.add('mf-copied');
            btn.setAttribute('data-tip', t('btn_copied'));
            const span = btn.querySelector('span');
            if (span) {
                btn.innerHTML = ICONS.check + `<span>${esc(t('btn_copied'))}</span>`;
            } else {
                btn.innerHTML = ICONS.check;
            }
            setTimeout(() => {
                btn.classList.remove('mf-copied');
                btn.innerHTML = prevHtml;
                if (prevTip) btn.setAttribute('data-tip', prevTip);
            }, 1400);
        }
    }

    let activeMenuEl = null;
    let activeMenuBtn = null;
    let activeConfirmCancel = null;

    function closeActionMenu() {
        if (activeMenuEl && activeMenuEl.parentNode) {
            activeMenuEl.parentNode.removeChild(activeMenuEl);
        }
        if (activeMenuBtn) {
            activeMenuBtn.setAttribute('aria-expanded', 'false');
        }
        activeMenuEl = null;
        activeMenuBtn = null;
    }

    function openActionMenu(anchorBtn, items) {
        if (activeMenuBtn === anchorBtn) {
            closeActionMenu();
            return;
        }
        closeActionMenu();
        const menu = document.createElement('div');
        menu.className = 'mf-menu-popover';
        menu.setAttribute('role', 'menu');
        items.forEach((item) => {
            if (item.sep) {
                const sep = document.createElement('div');
                sep.className = 'mf-menu-sep';
                menu.appendChild(sep);
                return;
            }
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'mf-menu-item' + (item.danger ? ' danger' : '');
            b.setAttribute('role', 'menuitem');
            if (item.tip) b.setAttribute('data-tip', item.tip);
            b.innerHTML = `${item.icon || ''}<span>${esc(item.label)}</span>`;
            b.addEventListener('click', () => {
                closeActionMenu();
                item.onClick();
            });
            menu.appendChild(b);
        });
        document.body.appendChild(menu);
        const br = anchorBtn.getBoundingClientRect();
        const mr = menu.getBoundingClientRect();
        const pad = 8;
        let left = br.right - mr.width;
        if (left < pad) left = Math.min(window.innerWidth - mr.width - pad, br.left);
        left = Math.max(pad, Math.min(window.innerWidth - mr.width - pad, left));
        let top = br.bottom + 6;
        if (top + mr.height > window.innerHeight - pad) {
            top = Math.max(pad, br.top - mr.height - 6);
        }
        menu.style.left = Math.round(left) + 'px';
        menu.style.top = Math.round(top) + 'px';
        anchorBtn.setAttribute('aria-expanded', 'true');
        if (I18N && typeof I18N.hideTip === 'function') {
            I18N.hideTip();
        }
        activeMenuEl = menu;
        activeMenuBtn = anchorBtn;
    }

    document.addEventListener('click', (e) => {
        if (!activeMenuEl) return;
        if (activeMenuEl.contains(e.target) || (activeMenuBtn && activeMenuBtn.contains(e.target))) {
            return;
        }
        closeActionMenu();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeActionMenu();
            if (typeof activeConfirmCancel === 'function') {
                activeConfirmCancel();
            } else {
                closeModal();
            }
        }
    });
    window.addEventListener('scroll', closeActionMenu, true);
    window.addEventListener('resize', closeActionMenu);

    let topologyCache = null;
    let debugCache = null;
    let localFilesCache = null;
    let resourcesCache = null;
    let nginxStatusCache = null;
    let docsLoadedLang = null;
    let principalsCache = {};

    function updateFailoverHint() {
        const failoverSel = document.getElementById('mf-failover-mode');
        const failoverHint = document.getElementById('mf-failover-hint');
        if (!failoverSel || !failoverHint) return;
        const keyMap = {
            priority_quorum: 'failover_hint_quorum',
            priority_auto: 'failover_hint_auto',
            manual_branch: 'failover_hint_manual',
        };
        const k = keyMap[failoverSel.value];
        failoverHint.textContent = k ? t(k) : '';
    }

    I18N.applyDom(document);
    I18N.mountLangSwitch(document.getElementById('mf-lang-switch'), () => {
        if (topologyCache) {
            renderTopologyData(topologyCache);
        } else if (!isAdmin) {
            const summaryEl = document.getElementById('mf-local-summary');
            if (summaryEl) summaryEl.textContent = t('user_mode');
        }
        if (debugCache) renderDebugData(debugCache);
        if (localFilesCache) renderLocalFiles(localFilesCache);
        if (resourcesCache) renderResources(resourcesCache);
        if (isAdmin) loadFolders();
        if (nginxStatusCache) renderNginxApplyStatus(nginxStatusCache);
        const sharePeer = document.getElementById('mf-share-peer');
        if (sharePeer && sharePeer.value && principalsCache[sharePeer.value]) {
            renderSharePrincipalOptions(principalsCache[sharePeer.value]);
        }
        updateFailoverHint();
        const docsPanel = document.getElementById('mf-tab-docs');
        if (docsPanel && docsPanel.style.display !== 'none') {
            loadDocsList(true);
        } else {
            docsLoadedLang = null;
        }
    });

    // Tabs
    document.querySelectorAll('.mf-tab-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.mf-tab-btn').forEach((b) => b.classList.remove('active'));
            document.querySelectorAll('.mf-tab-panel').forEach((p) => { p.style.display = 'none'; });
            btn.classList.add('active');
            const panel = document.getElementById('mf-tab-' + btn.dataset.tab);
            if (panel) {
                panel.style.display = 'block';
            }
            if (btn.dataset.tab === 'nginx') {
                loadNginxSnippet();
            } else if (btn.dataset.tab === 'topology') {
                loadDebugInfo();
            } else if (btn.dataset.tab === 'docs') {
                loadDocsList(docsLoadedLang !== I18N.getLang());
            }
        });
    });

    function renderTopologyData(data) {
        const summaryEl = document.getElementById('mf-local-summary');
        const local = data.local_node;
        if (local) {
            const jwtLabel = data.ds_jwt_enabled ? 'JWT: ON' : 'JWT: OFF';
            const tlsLabel = data.allow_insecure_tls ? 'TLS: relaxed' : 'TLS: strict';
            summaryEl.textContent = t('node_summary', {
                name: local.display_name,
                uid: local.node_uid,
                ds: local.ds_public_url,
                jwt: jwtLabel,
                tls: tlsLabel,
            });
            document.getElementById('mf-node-name').value = local.display_name || '';
            document.getElementById('mf-node-base-url').value = local.base_url || '';
            document.getElementById('mf-node-ds-public').value = local.ds_public_url || '';
            document.getElementById('mf-node-ds-internal').value = local.ds_internal_url || '';
        } else {
            summaryEl.textContent = t('node_not_initialized');
        }
        document.getElementById('mf-node-ds-jwt-enabled').checked = Boolean(data.ds_jwt_enabled);
        document.getElementById('mf-node-allow-insecure-tls').checked = Boolean(data.allow_insecure_tls);
        document.getElementById('mf-node-ds-jwt').placeholder = data.has_ds_jwt_secret
            ? t('local_node_jwt_set_ph')
            : t('local_node_jwt_unset_ph');
        document.getElementById('mf-local-bootstrap-token').value = data.bootstrap_token || '';
        const expEl = document.getElementById('mf-token-expiry');
        if (expEl) {
            const exp = Number(data.bootstrap_token_expires_at || 0);
            expEl.textContent = exp > 0
                ? t('token_expires_at', { time: new Date(exp * 1000).toLocaleString() })
                : t('token_no_expiry');
        }
        const tempEl = document.getElementById('mf-node-temp-dir');
        if (tempEl) tempEl.value = data.pull_temp_dir || '';
        const caEl = document.getElementById('mf-node-proxy-ca');
        if (caEl) caEl.value = data.proxy_ssl_ca_path || '';
        const retEl = document.getElementById('mf-node-retention');
        if (retEl) retEl.value = data.audit_retention_days || 180;

        const httpWarn = document.getElementById('mf-http-warning');
        if (httpWarn) {
            const httpNodes = (data.nodes || []).filter((n) => String(n.base_url || '').toLowerCase().startsWith('http://'));
            const httpCount = httpNodes.length;
            httpWarn.style.display = httpCount > 0 ? 'block' : 'none';
            if (httpCount > 0) {
                let key;
                if (I18N.getLang() === 'ru') {
                    const mod100 = httpCount % 100;
                    const mod10 = httpCount % 10;
                    key = (mod10 === 1 && mod100 !== 11)
                        ? 'warn_plaintext_http_one'
                        : (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14))
                            ? 'warn_plaintext_http_few'
                            : 'warn_plaintext_http_many';
                } else {
                    key = httpCount === 1 ? 'warn_plaintext_http_one' : 'warn_plaintext_http_many';
                }
                httpWarn.textContent = t(key, { count: httpCount });
            }
        }

        const sysCfg = data.system_config || {};
        const sysStatusEl = document.getElementById('mf-syscfg-status');
        if (sysStatusEl) {
            const allowTxt = sysCfg.allow_local_remote_servers ? t('syscfg_allow_ok') : t('syscfg_allow_fix');
            const inetTxt = sysCfg.has_internet_connection === false
                ? t('syscfg_inet_false')
                : (sysCfg.has_internet_connection === true ? t('syscfg_inet_true') : t('syscfg_inet_unset'));
            sysStatusEl.textContent = `allow_local_remote_servers: ${allowTxt} | has_internet_connection: ${inetTxt}`;
        }
        const offlineChk = document.getElementById('mf-syscfg-offline');
        if (offlineChk) {
            offlineChk.checked = Boolean(sysCfg.is_offline);
        }

        renderPeersTable(data);
        renderSharePeerOptions(data);
    }

    async function loadTopology() {
        const summaryEl = document.getElementById('mf-local-summary');
        if (!isAdmin) {
            summaryEl.textContent = t('user_mode');
            return;
        }
        try {
            const data = await api('/api/v1/topology');
            topologyCache = data;
            renderTopologyData(data);
        } catch (err) {
            summaryEl.textContent = t('topology_load_err', { err: err.message });
        }
    }

    function renderPeersTable(data) {
        const tbody = document.getElementById('mf-peers-tbody');
        if (!tbody) return;
        const linkByPeer = {};
        (data.links || []).forEach((l) => { linkByPeer[l.peer_node_uid] = l; });
        const diagByPeer = data.peer_diagnostics || {};

        const peers = (data.nodes || []).filter((n) => !n.is_local);
        tbody.innerHTML = peers.map((n) => {
            const link = linkByPeer[n.node_uid] || { connection_mode: 'proxy', latency_ms: 0, status: n.status };
            const diag = diagByPeer[n.node_uid] || null;
            let diagChipHtml = '';
            if (diag && !diag.ok && diag.reason) {
                const statusPart = diag.http_status > 0 ? `HTTP ${diag.http_status} · ` : '';
                const tipTxt = [statusPart + diag.reason, diag.detail].filter(Boolean).join(' — ');
                diagChipHtml = `<button type="button" class="mf-diag-chip err" data-uid="${esc(n.node_uid)}" data-tip="${esc(tipTxt)}">${esc(statusPart + diag.reason)}</button>`;
            } else if (diag && diag.skew_sec != null && Math.abs(Number(diag.skew_sec)) > 15) {
                const skewStr = `${Number(diag.skew_sec) > 0 ? '+' : ''}${diag.skew_sec}s`;
                diagChipHtml = `<button type="button" class="mf-diag-chip warn" data-uid="${esc(n.node_uid)}" data-tip="${esc(t('debug_skew_tip', { skew: skewStr }))}">${esc(t('debug_skew_badge', { skew: skewStr }))}</button>`;
            }
            return `<tr>
                <td><strong>${esc(n.display_name)}</strong></td>
                <td>
                    <span class="mf-uid-cell">
                        <code class="mf-uid-code" data-tip="${esc(n.node_uid)}">${esc(n.node_uid.slice(0, 8))}…</code>
                        <button type="button" class="mf-btn mf-copy-inline mf-copy-uid-btn" data-uid="${esc(n.node_uid)}" data-tip="${esc(t('btn_copy_uid_tip'))}" aria-label="${esc(t('btn_copy_uid_tip'))}">${ICONS.copy}</button>
                    </span>
                </td>
                <td>${esc(n.base_url)}</td>
                <td>
                    <select class="mf-mode-select" data-uid="${esc(n.node_uid)}" data-tip="${esc(t('peer_mode_tip'))}">
                        <option value="proxy" ${link.connection_mode === 'proxy' ? 'selected' : ''}>proxy</option>
                        <option value="direct" ${link.connection_mode === 'direct' ? 'selected' : ''}>direct</option>
                    </select>
                </td>
                <td>
                    <div class="mf-peer-status-cell">
                        <span class="mf-badge ${esc(n.status)}">${esc(n.status)} (${esc(link.latency_ms)} ms)</span>
                        ${diagChipHtml}
                    </div>
                </td>
                <td>
                    <div class="mf-actions">
                        <button type="button" class="mf-btn mf-probe-btn" data-uid="${esc(n.node_uid)}" data-tip="${esc(t('probe_btn_tip'))}">${ICONS.pulse}<span>${esc(t('btn_probe'))}</span></button>
                        <button type="button" class="mf-btn mf-edit-peer-btn" data-uid="${esc(n.node_uid)}" data-name="${esc(n.display_name)}" data-tip="${esc(t('btn_discovery_tip'))}">${ICONS.users}<span>${esc(t('btn_discovery'))}</span></button>
                        <button type="button" class="mf-btn danger mf-del-peer-btn" data-uid="${esc(n.node_uid)}" data-tip="${esc(t('del_peer_btn_tip'))}">${ICONS.trash}<span>${esc(t('btn_delete'))}</span></button>
                    </div>
                </td>
            </tr>`;
        }).join('') || `<tr><td colspan="6">${esc(t('no_peers'))}</td></tr>`;

        tbody.querySelectorAll('.mf-mode-select').forEach((sel) => {
            sel.addEventListener('change', async () => {
                try {
                    const res = await api('/api/v1/peers/' + encodeURIComponent(sel.dataset.uid), 'PUT', {
                        connection_mode: sel.value,
                    });
                    notifyNginxApply(res, t('peer_mode_updated', { mode: sel.value }));
                } catch (e) {
                    showAlert(e.message, true);
                }
            });
        });

        tbody.querySelectorAll('.mf-copy-uid-btn').forEach((btn) => {
            btn.addEventListener('click', () => copyText(btn.dataset.uid, btn));
        });

        tbody.querySelectorAll('.mf-diag-chip').forEach((chip) => {
            chip.addEventListener('click', () => {
                const card = document.getElementById('mf-debug-card');
                if (card) {
                    card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
                loadDebugInfo();
            });
        });

        tbody.querySelectorAll('.mf-probe-btn').forEach((btn) => {
            btn.addEventListener('click', () => withBusy(btn, async () => {
                try {
                    const res = await api('/api/v1/peers/' + encodeURIComponent(btn.dataset.uid) + '/probe', 'POST', {});
                    if (res.online) {
                        if (res.clock_warning && res.skew_sec != null) {
                            const skewStr = `${Number(res.skew_sec) > 0 ? '+' : ''}${res.skew_sec}s`;
                            showAlert(t('peer_online_skew', { ms: res.latency_ms, skew: skewStr }), true);
                        } else {
                            const retrySuffix = res.retried ? ` (${t('debug_retried')})` : '';
                            showAlert(t('peer_online', { ms: res.latency_ms }) + retrySuffix);
                        }
                    } else {
                        const parts = [];
                        if (res.http_status > 0) parts.push(`HTTP ${res.http_status}`);
                        if (res.reason) parts.push(res.reason);
                        if (res.detail) parts.push(res.detail);
                        const errTxt = parts.length ? parts.join(' · ') : (res.error || 'unknown');
                        showAlert(t('peer_offline', { err: errTxt }), true);
                    }
                    loadTopology();
                    loadDebugInfo();
                } catch (e) {
                    showAlert(e.message, true);
                }
            }));
        });

        tbody.querySelectorAll('.mf-edit-peer-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const l = linkByPeer[btn.dataset.uid] || {};
                const panel = document.getElementById('mf-peer-edit-panel');
                if (!panel) return;
                document.getElementById('mf-peer-edit-uid').value = btn.dataset.uid;
                document.getElementById('mf-peer-edit-name').textContent = btn.dataset.name || btn.dataset.uid;
                document.getElementById('mf-peer-edit-discovery').checked = Boolean(l.allow_discovery);
                document.getElementById('mf-peer-edit-groups').value = Array.isArray(l.allowed_groups) ? l.allowed_groups.join(', ') : '';
                panel.style.display = 'block';
                panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            });
        });

        tbody.querySelectorAll('.mf-del-peer-btn').forEach((btn) => {
            btn.addEventListener('click', () => withBusy(btn, async () => {
                const uid = btn.dataset.uid;
                try {
                    const res = await api('/api/v1/peers/' + encodeURIComponent(uid), 'DELETE');
                    notifyNginxApply(res, t('peer_deleted'));
                    loadTopology();
                } catch (e) {
                    if (e.status === 409 && e.data && e.data.code === 'peer_has_active_resources') {
                        const ok = await confirmModal({
                            title: t('confirm_title_danger'),
                            message: t('confirm_force_delete_peer', { count: e.data.count || 0 }),
                            confirmLabel: t('btn_delete'),
                            danger: true,
                        });
                        if (ok) {
                            try {
                                const res2 = await api('/api/v1/peers/' + encodeURIComponent(uid) + '?force=1', 'DELETE');
                                notifyNginxApply(res2, t('peer_deleted'));
                                loadTopology();
                                loadResources();
                            } catch (e2) {
                                showAlert(e2.message, true);
                            }
                        }
                    } else {
                        showAlert(e.message, true);
                    }
                }
            }));
        });
    }

    function renderSharePeerOptions(data) {
        const sel = document.getElementById('mf-share-peer');
        const folderSel = document.getElementById('mf-folder-peer');
        const nodes = data.nodes || [];
        const sorted = [...nodes].sort((a, b) => Number(!!a.is_local) - Number(!!b.is_local));
        const html = sorted.map((n) => {
            const label = n.is_local
                ? `${n.display_name} ${t('share_local_suffix')}`
                : `${n.display_name} (${n.base_url})`;
            return `<option value="${esc(n.node_uid)}">${esc(label)}</option>`;
        }).join('');
        [sel, folderSel].forEach((el) => {
            if (!el) return;
            const prev = el.value;
            el.innerHTML = html;
            if (prev && sorted.some((n) => n.node_uid === prev)) {
                el.value = prev;
            }
        });
    }

    function syncPrincipalInputVisibility() {
        const sel = document.getElementById('mf-share-principal-select');
        const input = document.getElementById('mf-share-principal-id');
        if (!sel || !input) return;
        const isManual = !sel.value || sel.value === '__manual__';
        input.style.display = isManual ? 'block' : 'none';
    }

    function renderSharePrincipalOptions(data) {
        const sel = document.getElementById('mf-share-principal-select');
        const typeEl = document.getElementById('mf-share-principal-type');
        const hintEl = document.getElementById('mf-share-principal-hint');
        if (!sel || !typeEl) return;

        const pType = typeEl.value === 'group' ? 'group' : 'user';
        const items = pType === 'group' ? ((data && data.groups) || []) : ((data && data.users) || []);
        const prevVal = sel.value;

        const options = items.map((item) => {
            const id = String(item.id || '');
            const disp = String(item.display_name || '').trim();
            const label = disp && disp !== id ? `${disp} (${id})` : id;
            return `<option value="${esc(id)}">${esc(label)}</option>`;
        });
        options.push(`<option value="__manual__">${esc(t('share_manual_option'))}</option>`);
        sel.innerHTML = options.join('');

        if (items.length > 0) {
            const keepPrev = prevVal && prevVal !== '__manual__' && items.some((it) => String(it.id) === prevVal);
            sel.value = keepPrev ? prevVal : String(items[0].id);
        } else {
            sel.value = '__manual__';
        }
        syncPrincipalInputVisibility();

        if (hintEl) {
            if (!data) {
                hintEl.textContent = t('share_hint_remote_unreachable');
            } else if (items.length > 0) {
                if (data.is_local) {
                    hintEl.textContent = t(pType === 'group' ? 'share_hint_local_groups' : 'share_hint_local_users', { count: items.length });
                } else if (data.scoped) {
                    hintEl.textContent = t('share_hint_remote_scoped', { count: items.length });
                } else {
                    hintEl.textContent = t(pType === 'group' ? 'share_hint_remote_groups' : 'share_hint_remote_users', { count: items.length });
                }
            } else if (data.reason === 'discovery_disabled' || data.reason === 'discovery_disabled_remote') {
                hintEl.textContent = t('share_hint_discovery_disabled');
            } else if (!data.discovery_available) {
                hintEl.textContent = t('share_hint_remote_unreachable');
            } else {
                hintEl.textContent = t(pType === 'group' ? 'share_hint_no_groups' : 'share_hint_no_users');
            }
        }
    }

    async function loadSharePrincipals(nodeUid, forceRefresh = false) {
        const sel = document.getElementById('mf-share-principal-select');
        const hintEl = document.getElementById('mf-share-principal-hint');
        if (!sel || !nodeUid) return;

        if (!forceRefresh && principalsCache[nodeUid]) {
            renderSharePrincipalOptions(principalsCache[nodeUid]);
            return;
        }

        sel.innerHTML = `<option value="__manual__">${esc(t('share_principals_loading'))}</option>`;
        if (hintEl) hintEl.textContent = t('share_principals_loading');
        syncPrincipalInputVisibility();

        try {
            const data = await api('/api/v1/discovery/principals?node_uid=' + encodeURIComponent(nodeUid));
            principalsCache[nodeUid] = data;
            const currentPeer = document.getElementById('mf-share-peer');
            if (!currentPeer || currentPeer.value === nodeUid) {
                renderSharePrincipalOptions(data);
            }
        } catch (_) {
            renderSharePrincipalOptions(null);
        }
    }

    function renderLocalFiles(files) {
        const sel = document.getElementById('mf-local-file-select');
        if (!sel) return;
        const prev = sel.value;
        const filterEl = document.getElementById('mf-local-file-filter');
        const q = filterEl ? filterEl.value.trim().toLowerCase() : '';
        const filtered = (files || []).filter((f) => {
            if (f.is_folder) return false;
            if (!q) return true;
            const hay = ((f.path || f.name || '') + '').toLowerCase();
            return hay.includes(q);
        });
        sel.innerHTML = filtered.map((f) => `<option value="${esc(f.id)}">${esc(f.path)} (${esc(f.size)} B)</option>`).join('')
            || `<option value="">${esc(t('no_root_files'))}</option>`;
        if (prev && filtered.some((f) => String(f.id) === String(prev))) {
            sel.value = prev;
        }
    }

    async function loadLocalFiles() {
        const sel = document.getElementById('mf-local-file-select');
        if (!sel) return;
        try {
            const data = await api('/api/v1/local-files?recursive=1');
            localFilesCache = data.files || [];
            renderLocalFiles(localFilesCache);
        } catch (e) {
            showAlert(t('local_files_err', { err: e.message }), true);
        }
    }

    function openModal(title, bodyHtml, compact = false) {
        const backdrop = document.getElementById('mf-modal-backdrop');
        const box = document.getElementById('mf-modal-box');
        if (!backdrop) return;
        if (box) box.classList.toggle('mf-modal-compact', Boolean(compact));
        document.getElementById('mf-modal-title').textContent = title;
        const body = document.getElementById('mf-modal-body');
        body.innerHTML = bodyHtml;
        backdrop.style.display = 'flex';
        return body;
    }

    function confirmModal({ title, message, confirmLabel, danger = false }) {
        return new Promise((resolve) => {
            let settled = false;
            const closeBtn = document.getElementById('mf-modal-close');
            const bg = document.getElementById('mf-modal-backdrop');
            const onBg = (e) => {
                if (e.target === bg) finish(false);
            };
            const onClose = () => finish(false);
            const finish = (val) => {
                if (settled) return;
                settled = true;
                activeConfirmCancel = null;
                if (closeBtn) closeBtn.removeEventListener('click', onClose);
                if (bg) bg.removeEventListener('click', onBg);
                closeModal();
                resolve(val);
            };
            activeConfirmCancel = () => finish(false);
            const bodyEl = openModal(
                title || t('confirm_title_danger'),
                `<p style="margin:0;">${esc(message)}</p>
                 <div class="mf-confirm-actions">
                     <button type="button" id="mf-confirm-cancel" class="mf-btn" data-tip="${esc(t('btn_cancel_tip'))}">${esc(t('share_cancel'))}</button>
                     <button type="button" id="mf-confirm-ok" class="mf-btn ${danger ? 'danger-solid' : 'primary'}">${esc(confirmLabel || t('confirm_ok'))}</button>
                 </div>`,
                true
            );
            if (!bodyEl) {
                activeConfirmCancel = null;
                resolve(false);
                return;
            }
            bodyEl.querySelector('#mf-confirm-cancel').addEventListener('click', () => finish(false));
            bodyEl.querySelector('#mf-confirm-ok').addEventListener('click', () => finish(true));
            if (closeBtn) closeBtn.addEventListener('click', onClose);
            if (bg) bg.addEventListener('click', onBg);
        });
    }

    function closeModal() {
        const backdrop = document.getElementById('mf-modal-backdrop');
        const box = document.getElementById('mf-modal-box');
        if (backdrop) backdrop.style.display = 'none';
        if (box) box.classList.remove('mf-modal-compact');
    }

    function formatFailoverSummary(res) {
        if (!res) return '';
        const nodeNameByUid = {};
        if (topologyCache && Array.isArray(topologyCache.nodes)) {
            topologyCache.nodes.forEach((n) => { nodeNameByUid[n.node_uid] = n.display_name; });
        }
        if (res.switched) {
            return t('failover_switched', {
                master: nodeNameByUid[res.active_master_uid] || res.active_master_uid || '-',
                epoch: res.epoch ?? '-',
            });
        }
        if (res.reason === 'no_quorum') {
            return t('failover_no_quorum', { votes: res.votes ?? 0, needed: res.quorum_needed ?? 0 });
        }
        if (res.reason === 'current_master_online') {
            return t('failover_master_online');
        }
        return t('failover_kept', { reason: res.reason || 'unchanged' });
    }

    function renderResources(list) {
        const tbody = document.getElementById('mf-resources-tbody');
        if (!tbody) return;
        const filterEl = document.getElementById('mf-resources-filter');
        const q = filterEl ? filterEl.value.trim().toLowerCase() : '';
        const nodeNameByUid = {};
        if (topologyCache && Array.isArray(topologyCache.nodes)) {
            topologyCache.nodes.forEach((n) => { nodeNameByUid[n.node_uid] = n.display_name; });
        }
        const filteredList = (list || []).filter((r) => {
            if (!q) return true;
            return ((r.file_name || '') + ' ' + (r.local_path || '')).toLowerCase().includes(q);
        });
        tbody.innerHTML = filteredList.map((r) => {
            const isOffice = r.onlyoffice_supported !== false;
            const editorHref = url('/editor/' + encodeURIComponent(r.resource_uid));
            const downloadHref = url('/api/v1/resources/' + encodeURIComponent(r.resource_uid) + '/download');
            const localPath = String(r.local_path || '/');
            const parentDir = localPath.includes('/') ? (localPath.slice(0, localPath.lastIndexOf('/')) || '/') : '/';
            const filesBase = window.OC && OC.generateUrl ? OC.generateUrl('/apps/files/files') : '/index.php/apps/files/files';
            const filesHref = filesBase + '?dir=' + encodeURIComponent(parentDir);
            const masterName = nodeNameByUid[r.active_master_uid];
            const masterLabel = masterName
                ? `<strong>${esc(masterName)}</strong><br><code title="${esc(r.active_master_uid)}">${esc(r.active_master_uid.slice(0, 8))}…</code>`
                : `<code title="${esc(r.active_master_uid)}">${esc(r.active_master_uid)}</code>`;
            const queueByPeer = {};
            (r.sync_queue || []).forEach((qi) => { queueByPeer[qi.target_node_uid] = qi; });
            const peerChips = (r.peers || []).map((p) => {
                const pName = nodeNameByUid[p.node_uid] || (p.node_uid || '').slice(0, 6);
                const qItem = queueByPeer[p.node_uid];
                if (qItem && Number(qItem.attempts) > 0) {
                    return `<span class="mf-sync-chip warn" data-tip="${esc(qItem.last_error || '')}">${esc(pName)} ⚠ ${esc(qItem.attempts)}</span>`;
                }
                if (qItem || (Number(p.synced_revision) < Number(r.revision) && r.state === 'syncing')) {
                    return `<span class="mf-sync-chip pending">${esc(pName)} ⏳ r${esc(p.synced_revision)}</span>`;
                }
                const upToDate = Number(p.synced_epoch) >= Number(r.epoch) && Number(p.synced_revision) >= Number(r.revision);
                return `<span class="mf-sync-chip ${upToDate ? 'ok' : 'pending'}">${esc(pName)} ${upToDate ? '✓' : '…'} r${esc(p.synced_revision)}</span>`;
            }).join('');
            const sharesHtml = (r.shares || []).map((s) => {
                const nName = nodeNameByUid[s.target_node_uid] || (s.target_node_uid || '').slice(0, 8);
                const permLabel = (Number(s.permissions) & 2) ? 'R/W' : 'R';
                const expTag = Number(s.expires_at || 0) > 0
                    ? ` · exp ${new Date(Number(s.expires_at) * 1000).toISOString().slice(0, 10)}`
                    : '';
                return `<span class="mf-badge mf-share-pill">
                    <span>${esc(nName)}: ${esc(s.principal_type)}:${esc(s.principal_id)} (${permLabel}${esc(expTag)})</span>
                    <button type="button" class="mf-del-share-btn" data-uid="${esc(r.resource_uid)}" data-share-id="${esc(s.id)}" data-tip="${esc(t('del_share_title'))}" aria-label="${esc(t('del_share_title'))}">×</button>
                </span>`;
            }).join('') || `<span style="opacity:0.65;">${esc(t('no_shares'))}</span>`;
            const typeBadge = `<span class="mf-badge ${isOffice ? 'type-oo' : 'type-sync'}">${esc(t(isOffice ? 'mode_onlyoffice' : 'mode_file_sync'))}</span>`;
            const primaryAction = isOffice
                ? `<a class="mf-btn primary" href="${esc(editorHref)}" data-tip="${esc(t('btn_open_oo_tip'))}">${ICONS.open}<span>${esc(t('btn_open_oo'))}</span></a>`
                : `<a class="mf-btn primary" href="${esc(downloadHref)}" data-tip="${esc(t('btn_download_tip'))}">${ICONS.download}<span>${esc(t('btn_download'))}</span></a>
                   <a class="mf-btn" href="${esc(filesHref)}" data-tip="${esc(t('btn_open_files_tip'))}">${ICONS.folder}<span>${esc(t('btn_open_files'))}</span></a>`;
            const conflictBtn = r.state === 'conflict'
                ? `<button type="button" class="mf-btn danger mf-conflict-btn" data-uid="${esc(r.resource_uid)}" data-name="${esc(r.file_name)}" data-tip="${esc(t('btn_resolve_conflict_tip'))}">${ICONS.alert}<span>${esc(t('btn_resolve_conflict'))}</span></button>`
                : '';
            const retryBtn = ((r.sync_queue || []).length > 0 || r.state === 'syncing')
                ? `<button type="button" class="mf-btn mf-retry-sync-btn" data-uid="${esc(r.resource_uid)}" data-tip="${esc(t('btn_retry_sync_tip'))}">${ICONS.refresh}<span>${esc(t('btn_retry_sync'))}</span></button>`
                : '';
            return `<tr>
                <td>
                    <div class="mf-file-title"><strong>${esc(r.file_name)}</strong>${typeBadge}</div>
                    <small class="mf-file-path">${esc(r.local_path)}</small>
                    <div class="mf-sync-chips">${peerChips}</div>
                </td>
                <td>${masterLabel}</td>
                <td>e${esc(r.epoch)} / r${esc(r.revision)}</td>
                <td><span class="mf-badge ${esc(r.state)}">${esc(r.state)}</span></td>
                <td><div class="mf-shares-list">${sharesHtml}</div></td>
                <td>
                    <div class="mf-actions">
                        ${primaryAction}
                        ${conflictBtn}
                        ${retryBtn}
                        <button type="button" class="mf-btn mf-open-share-btn" data-uid="${esc(r.resource_uid)}" data-name="${esc(r.file_name)}" data-tip="${esc(t('btn_share_tip'))}">${ICONS.share}<span>${esc(t('btn_share'))}</span></button>
                        <button type="button" class="mf-btn mf-icon-btn mf-more-btn" data-uid="${esc(r.resource_uid)}" data-name="${esc(r.file_name)}" data-tip="${esc(t('btn_more_tip'))}" aria-haspopup="menu" aria-expanded="false" aria-label="${esc(t('btn_more_tip'))}">${ICONS.more}</button>
                    </div>
                </td>
            </tr>`;
        }).join('') || `<tr><td colspan="6">${esc(t('no_resources'))}</td></tr>`;

        const openAuditFor = async (uid, name) => {
            try {
                const res = await api('/api/v1/resources/' + encodeURIComponent(uid) + '/audit?limit=100');
                const rows = (res.audit || []).map((a) => `<tr>
                    <td>${esc(new Date((a.created_at || 0) * 1000).toLocaleString())}</td>
                    <td><code>${esc(a.event_type)}</code></td>
                    <td>${esc(nodeNameByUid[a.actor_node_uid] || (a.actor_node_uid || '').slice(0, 8))}</td>
                    <td>${esc(a.actor_user)}</td>
                    <td><code>${esc(JSON.stringify(a.details || {}))}</code></td>
                </tr>`).join('') || `<tr><td colspan="5">${esc(t('audit_empty'))}</td></tr>`;
                openModal(t('audit_modal_title', { name }), `<div class="mf-table-wrap"><table class="mf-table mf-table-audit"><thead><tr><th>${esc(t('audit_col_time'))}</th><th>${esc(t('audit_col_event'))}</th><th>${esc(t('audit_col_node'))}</th><th>${esc(t('audit_col_user'))}</th><th>${esc(t('audit_col_details'))}</th></tr></thead><tbody>${rows}</tbody></table></div>`);
            } catch (e) {
                showAlert(e.message, true);
            }
        };

        const openHandoffFor = (uid, name) => {
            const resObj = (resourcesCache || []).find((x) => x.resource_uid === uid);
            const peers = ((resObj && resObj.peers) || []).filter((p) => p.node_uid !== (resObj && resObj.active_master_uid));
            if (!peers.length) {
                openModal(t('handoff_modal_title', { name }), `<p class="mf-hint">${esc(t('handoff_no_peers'))}</p>`, true);
                return;
            }
            const opts = peers.map((p) => `<option value="${esc(p.node_uid)}">${esc(nodeNameByUid[p.node_uid] || p.node_uid)} (r${esc(p.synced_revision)})</option>`).join('');
            const bodyEl = openModal(t('handoff_modal_title', { name }), `
                <div class="mf-field"><label>${esc(t('handoff_target_label'))}</label><select id="mf-handoff-target">${opts}</select></div>
                <div class="mf-confirm-actions">
                    <button type="button" id="mf-handoff-confirm" class="mf-btn primary" data-tip="${esc(t('btn_handoff_confirm_tip'))}">${ICONS.swap}<span>${esc(t('btn_handoff'))}</span></button>
                </div>
            `, true);
            const go = bodyEl && bodyEl.querySelector('#mf-handoff-confirm');
            if (go) {
                go.addEventListener('click', () => withBusy(go, async () => {
                    const targetUid = bodyEl.querySelector('#mf-handoff-target').value;
                    try {
                        const out = await api('/api/v1/resources/' + encodeURIComponent(uid) + '/handoff', 'POST', { target_node_uid: targetUid });
                        closeModal();
                        showAlert(formatFailoverSummary(out));
                        loadResources();
                    } catch (e) {
                        showAlert(e.message, true);
                    }
                }));
            }
        };

        const runBranchFor = async (uid) => {
            try {
                const res = await api('/api/v1/resources/' + encodeURIComponent(uid) + '/branch', 'POST', {});
                showAlert(t('branch_created_ok', { path: (res.branch && res.branch.local_path) || '' }));
                loadResources();
            } catch (e) {
                showAlert(e.message, true);
            }
        };

        const runFailoverFor = async (uid) => {
            try {
                const res = await api('/api/v1/resources/' + encodeURIComponent(uid) + '/failover', 'POST', { force_local: false });
                showAlert(formatFailoverSummary(res), !res.switched && res.reason === 'no_quorum');
                loadResources();
            } catch (e) {
                showAlert(e.message, true);
            }
        };

        const confirmDeleteFor = async (uid, name) => {
            const ok = await confirmModal({
                title: t('confirm_title_danger'),
                message: t('confirm_delete_resource', { name: name || uid }),
                confirmLabel: t('btn_delete'),
                danger: true,
            });
            if (!ok) return;
            try {
                await api('/api/v1/resources/' + encodeURIComponent(uid), 'DELETE');
                showAlert(t('resource_deleted', { name: name || uid }));
                loadResources();
            } catch (e) {
                showAlert(e.message, true);
            }
        };

        tbody.querySelectorAll('.mf-del-share-btn').forEach((btn) => {
            btn.addEventListener('click', async () => {
                try {
                    await api('/api/v1/resources/' + encodeURIComponent(btn.dataset.uid) + '/shares/' + encodeURIComponent(btn.dataset.shareId), 'DELETE');
                    showAlert(t('share_deleted'));
                    loadResources();
                } catch (e) {
                    showAlert(e.message, true);
                }
            });
        });

        tbody.querySelectorAll('.mf-open-share-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.getElementById('mf-share-resource-uid').value = btn.dataset.uid;
                document.getElementById('mf-share-title').textContent = btn.dataset.name;
                const panel = document.getElementById('mf-share-panel');
                panel.style.display = 'block';
                const peerSel = document.getElementById('mf-share-peer');
                if (peerSel && peerSel.value) {
                    loadSharePrincipals(peerSel.value, true);
                }
                panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            });
        });

        tbody.querySelectorAll('.mf-retry-sync-btn').forEach((btn) => {
            btn.addEventListener('click', () => withBusy(btn, async () => {
                try {
                    const res = await api('/api/v1/resources/' + encodeURIComponent(btn.dataset.uid) + '/retry-sync', 'POST', {});
                    showAlert(t('sync_retried_ok', { sent: (res.stats && res.stats.sent) || 0, failed: (res.stats && res.stats.failed) || 0 }));
                    loadResources();
                } catch (e) {
                    showAlert(e.message, true);
                }
            }));
        });

        tbody.querySelectorAll('.mf-more-btn').forEach((btn) => {
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                const uid = btn.dataset.uid;
                const name = btn.dataset.name || uid;
                openActionMenu(btn, [
                    { icon: ICONS.swap, label: t('btn_handoff'), tip: t('btn_handoff_tip'), onClick: () => openHandoffFor(uid, name) },
                    { icon: ICONS.branch, label: t('btn_branch'), tip: t('btn_branch_tip'), onClick: () => runBranchFor(uid) },
                    { icon: ICONS.history, label: t('btn_audit'), tip: t('btn_audit_tip'), onClick: () => openAuditFor(uid, name) },
                    { icon: ICONS.shield, label: t('btn_failover'), tip: t('btn_failover_tip'), onClick: () => runFailoverFor(uid) },
                    { sep: true },
                    { icon: ICONS.trash, label: t('btn_delete'), tip: t('btn_delete_tip'), danger: true, onClick: () => confirmDeleteFor(uid, name) },
                ]);
            });
        });

        tbody.querySelectorAll('.mf-conflict-btn').forEach((btn) => {
            btn.addEventListener('click', () => withBusy(btn, async () => {
                const uid = btn.dataset.uid;
                try {
                    const info = await api('/api/v1/resources/' + encodeURIComponent(uid) + '/conflict');
                    const localSize = info.local_file ? info.local_file.size : '-';
                    const confSize = info.conflict_file ? info.conflict_file.size : '-';
                    const confDl = url('/api/v1/resources/' + encodeURIComponent(uid) + '/conflict/download');
                    const locDl = url('/api/v1/resources/' + encodeURIComponent(uid) + '/download');
                    const bodyEl = openModal(t('conflict_modal_title', { name: btn.dataset.name }), `
                        <p><strong>${esc(t('conflict_local_label'))}:</strong> ${esc(info.local_file ? info.local_file.path : '-')} (${esc(localSize)} B) <a href="${esc(locDl)}">${esc(t('btn_download'))}</a></p>
                        <p><strong>${esc(t('conflict_copy_label'))}:</strong> ${esc(info.conflict_path || '-')} (${esc(confSize)} B) ${info.conflict_file ? `<a href="${esc(confDl)}">${esc(t('btn_download'))}</a>` : ''}</p>
                        <div class="mf-actions" style="margin-top:14px;">
                            <button type="button" class="mf-btn primary mf-conf-act" data-action="keep_local" data-tip="${esc(t('conflict_keep_local_tip'))}">${esc(t('conflict_keep_local'))}</button>
                            ${info.conflict_file ? `<button type="button" class="mf-btn mf-conf-act" data-action="accept_conflict" data-tip="${esc(t('conflict_accept_copy_tip'))}">${esc(t('conflict_accept_copy'))}</button>` : ''}
                            <button type="button" class="mf-btn mf-conf-act" data-action="dismiss" data-tip="${esc(t('conflict_dismiss_tip'))}">${esc(t('conflict_dismiss'))}</button>
                        </div>
                    `);
                    bodyEl.querySelectorAll('.mf-conf-act').forEach((ab) => {
                        ab.addEventListener('click', () => withBusy(ab, async () => {
                            try {
                                await api('/api/v1/resources/' + encodeURIComponent(uid) + '/conflict/resolve', 'POST', { action: ab.dataset.action });
                                closeModal();
                                showAlert(t('conflict_resolved_ok'));
                                loadResources();
                            } catch (e) {
                                showAlert(e.message, true);
                            }
                        }));
                    });
                } catch (e) {
                    showAlert(e.message, true);
                }
            }));
        });
    }

    async function loadResources() {
        const tbody = document.getElementById('mf-resources-tbody');
        if (!tbody) return;
        try {
            const data = await api('/api/v1/resources');
            resourcesCache = data.resources || [];
            renderResources(resourcesCache);
        } catch (e) {
            showAlert(t('resources_load_err', { err: e.message }), true);
        }
    }

    async function loadNginxSnippet() {
        const pre = document.getElementById('mf-nginx-pre');
        if (!pre) return;
        try {
            const data = await api('/api/v1/nginx-config');
            pre.textContent = data.nginx_config || '';
            renderNginxApplyStatus(data.apply_status);
        } catch (e) {
            pre.textContent = 'Error: ' + e.message;
        }
    }

    function renderNginxApplyStatus(st) {
        nginxStatusCache = st || null;
        const badge = document.getElementById('mf-nginx-apply-status');
        const btn = document.getElementById('mf-apply-nginx');
        const cmdEl = document.getElementById('mf-nginx-installer-cmd');
        const elevatePanel = document.getElementById('mf-nginx-elevate-panel');
        if (!badge) return;
        if (!st) { badge.textContent = ''; return; }
        if (cmdEl && st.installer_command) {
            cmdEl.textContent = st.installer_command;
        }
        if (st.helper_installed) {
            const last = st.last_apply;
            badge.textContent = last
                ? (last.ok
                    ? t('nginx_status_applied', { time: new Date(last.applied_at * 1000).toLocaleTimeString() })
                    : t('nginx_status_err', { err: last.error || '' }))
                : t('nginx_status_ready');
            badge.className = 'mf-badge ' + (last && !last.ok ? 'offline' : 'online');
            if (btn) btn.disabled = false;
            if (elevatePanel) elevatePanel.style.display = 'none';
        } else if (st.can_elevate) {
            badge.textContent = t('nginx_status_elevate');
            badge.className = 'mf-badge readonly';
            if (btn) btn.disabled = false;
        } else if (st.has_local_nginx === false) {
            badge.textContent = t('nginx_status_docker');
            badge.className = 'mf-badge readonly';
            if (btn) btn.disabled = true;
        } else {
            badge.textContent = t('nginx_status_manual');
            badge.className = 'mf-badge offline';
            if (btn) btn.disabled = true;
        }
    }

    function notifyNginxApply(res, baseMsg = '') {
        if (!res || !res.nginx_apply) {
            if (baseMsg) showAlert(baseMsg);
            return;
        }
        const r = res.nginx_apply;
        const prefix = baseMsg ? baseMsg + ' | ' : '';
        if (r.ok) {
            showAlert(prefix + t('nginx_auto_ok'));
        } else {
            const errDetail = [r.message || r.error || 'error', r.detail].filter(Boolean).join(' — ');
            showAlert(prefix + t('nginx_auto_fail', { err: errDetail }), true);
        }
    }

    function formatInlineMd(text) {
        let s = esc(text);
        s = s.replace(/!\[([^\]]*)\]\((?:\.\.\/)?assets\/([a-zA-Z0-9._-]+)\)/g, (_, alt, file) => {
            const src = url('/api/v1/docs/assets/' + encodeURIComponent(file));
            return `<img src="${esc(src)}" alt="${alt}" class="mf-doc-img">`;
        });
        s = s.replace(/`([^`]+)`/g, '<code>$1</code>');
        s = s.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
        s = s.replace(/\[\[([^\]|#]+)(?:#[^\]]+)?\]\]/g, '<a href="#" class="mf-doc-wikilink" data-doc="$1.md">$1</a>');
        s = s.replace(/\[([^\]]+)\]\((?:\.\/)?([a-zA-Z0-9._-]+\.md)(?:#[^)]+)?\)/g, '<a href="#" class="mf-doc-wikilink" data-doc="$2">$1</a>');
        s = s.replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');
        return s;
    }

    function renderMarkdown(md) {
        const lines = String(md || '').replace(/\r\n/g, '\n').split('\n');
        const out = [];
        let inCode = false;
        let codeLang = '';
        let codeLines = [];
        let inList = false;
        let inTable = false;

        const closeList = () => {
            if (inList) {
                out.push('</ul>');
                inList = false;
            }
        };
        const closeTable = () => {
            if (inTable) {
                out.push('</tbody></table>');
                inTable = false;
            }
        };

        for (let i = 0; i < lines.length; i++) {
            const line = lines[i];
            if (line.startsWith('```')) {
                closeList();
                closeTable();
                if (!inCode) {
                    inCode = true;
                    codeLang = line.slice(3).trim();
                    codeLines = [];
                } else {
                    out.push(`<pre><code class="lang-${esc(codeLang)}">${esc(codeLines.join('\n'))}</code></pre>`);
                    inCode = false;
                }
                continue;
            }
            if (inCode) {
                codeLines.push(line);
                continue;
            }
            if (/^---+$/.test(line.trim())) {
                closeList();
                closeTable();
                out.push('<hr>');
                continue;
            }
            if (line.trim().startsWith('|') && line.trim().endsWith('|')) {
                closeList();
                const cells = line.trim().slice(1, -1).split('|').map((c) => c.trim());
                if (cells.every((c) => /^:?-+:?$/.test(c))) {
                    continue;
                }
                if (!inTable) {
                    const nextLine = (lines[i + 1] || '').trim();
                    const isHeader = nextLine.startsWith('|') && nextLine.includes('---');
                    out.push('<table>');
                    if (isHeader) {
                        out.push('<thead><tr>' + cells.map((c) => `<th>${formatInlineMd(c)}</th>`).join('') + '</tr></thead><tbody>');
                    } else {
                        out.push('<tbody><tr>' + cells.map((c) => `<td>${formatInlineMd(c)}</td>`).join('') + '</tr>');
                    }
                    inTable = true;
                } else {
                    out.push('<tr>' + cells.map((c) => `<td>${formatInlineMd(c)}</td>`).join('') + '</tr>');
                }
                continue;
            }
            closeTable();

            const heading = line.match(/^(#{1,4})\s+(.+)$/);
            if (heading) {
                closeList();
                const lvl = heading[1].length;
                out.push(`<h${lvl}>${formatInlineMd(heading[2])}</h${lvl}>`);
                continue;
            }
            const listItem = line.match(/^\s*(?:-|\*|\d+\.)\s+(.+)$/);
            if (listItem) {
                if (!inList) {
                    out.push('<ul>');
                    inList = true;
                }
                out.push(`<li>${formatInlineMd(listItem[1])}</li>`);
                continue;
            }
            closeList();

            if (line.startsWith('>')) {
                const quoteLines = [];
                while (i < lines.length && lines[i].startsWith('>')) {
                    quoteLines.push(formatInlineMd(lines[i].replace(/^>\s?/, '')));
                    i++;
                }
                i--;
                out.push(`<blockquote>${quoteLines.join('<br>')}</blockquote>`);
                continue;
            }
            if (line.trim() === '') {
                continue;
            }
            out.push(`<p>${formatInlineMd(line)}</p>`);
        }
        closeList();
        closeTable();
        return out.join('\n');
    }

    async function loadDocContent(name) {
        const contentEl = document.getElementById('mf-doc-content');
        const dlEl = document.getElementById('mf-doc-download');
        if (!contentEl || !name) return;
        const lang = I18N.getLang();
        if (dlEl) {
            dlEl.href = url('/api/v1/docs/' + encodeURIComponent(name) + '?download=1&lang=' + encodeURIComponent(lang));
            dlEl.setAttribute('download', name);
        }
        contentEl.textContent = t('docs_doc_loading');
        try {
            const data = await api('/api/v1/docs/' + encodeURIComponent(name) + '?lang=' + encodeURIComponent(lang));
            contentEl.innerHTML = renderMarkdown(data.content || '');
            contentEl.querySelectorAll('.mf-doc-wikilink').forEach((link) => {
                link.addEventListener('click', (e) => {
                    e.preventDefault();
                    const target = link.dataset.doc;
                    const sel = document.getElementById('mf-doc-select');
                    if (sel && Array.from(sel.options).some((o) => o.value === target)) {
                        sel.value = target;
                        loadDocContent(target);
                    }
                });
            });
        } catch (e) {
            contentEl.textContent = t('docs_load_err', { err: e.message });
        }
    }

    async function loadDocsList(forceReload = false) {
        const sel = document.getElementById('mf-doc-select');
        if (!sel) return;
        const lang = I18N.getLang();
        if (!forceReload && sel.options.length > 0 && docsLoadedLang === lang) {
            return;
        }
        const prevSelected = sel.value;
        try {
            const data = await api('/api/v1/docs?lang=' + encodeURIComponent(lang));
            const docs = data.docs || [];
            docsLoadedLang = lang;
            sel.innerHTML = docs.map((d) => `<option value="${esc(d.name)}">${esc(String(d.title || '').replace(/`/g, ''))} (${esc(d.name)})</option>`).join('');
            if (docs.length > 0) {
                const pick = docs.some((d) => d.name === prevSelected) ? prevSelected : docs[0].name;
                sel.value = pick;
                loadDocContent(pick);
            } else {
                document.getElementById('mf-doc-content').textContent = t('docs_empty');
            }
            if (!sel.dataset.bound) {
                sel.dataset.bound = '1';
                sel.addEventListener('change', () => loadDocContent(sel.value));
            }
        } catch (e) {
            document.getElementById('mf-doc-content').textContent = t('docs_list_err', { err: e.message });
        }
    }

    // Event bindings
    const publishBtn = document.getElementById('mf-publish-btn');
    if (publishBtn) {
        publishBtn.addEventListener('click', () => withBusy(publishBtn, async () => {
            const fileId = parseInt(document.getElementById('mf-local-file-select').value, 10);
            const failoverMode = document.getElementById('mf-failover-mode').value;
            if (!fileId) {
                showAlert(t('select_file_err'), true);
                return;
            }
            try {
                await api('/api/v1/resources/publish', 'POST', {
                    file_id: fileId,
                    failover_mode: failoverMode,
                    priority: 10,
                });
                showAlert(t('file_published_ok'));
                loadResources();
            } catch (e) {
                showAlert(e.message, true);
            }
        }));
    }

    const sharePeerSel = document.getElementById('mf-share-peer');
    if (sharePeerSel) {
        sharePeerSel.addEventListener('change', () => {
            loadSharePrincipals(sharePeerSel.value, false);
        });
    }

    const shareTypeSel = document.getElementById('mf-share-principal-type');
    if (shareTypeSel) {
        shareTypeSel.addEventListener('change', () => {
            const peerVal = sharePeerSel ? sharePeerSel.value : '';
            if (peerVal && principalsCache[peerVal]) {
                renderSharePrincipalOptions(principalsCache[peerVal]);
            } else if (peerVal) {
                loadSharePrincipals(peerVal, false);
            }
        });
    }

    const sharePrincipalSel = document.getElementById('mf-share-principal-select');
    if (sharePrincipalSel) {
        sharePrincipalSel.addEventListener('change', syncPrincipalInputVisibility);
    }

    const shareRefreshBtn = document.getElementById('mf-share-refresh-principals');
    if (shareRefreshBtn) {
        shareRefreshBtn.addEventListener('click', () => {
            if (sharePeerSel && sharePeerSel.value) {
                loadSharePrincipals(sharePeerSel.value, true);
            }
        });
    }

    const shareSubmit = document.getElementById('mf-share-submit');
    if (shareSubmit) {
        shareSubmit.addEventListener('click', () => withBusy(shareSubmit, async () => {
            const resourceUid = document.getElementById('mf-share-resource-uid').value;
            const targetNodeUid = document.getElementById('mf-share-peer').value;
            const principalType = document.getElementById('mf-share-principal-type').value;
            const selectEl = document.getElementById('mf-share-principal-select');
            const inputEl = document.getElementById('mf-share-principal-id');
            const principalId = (selectEl && selectEl.value && selectEl.value !== '__manual__')
                ? selectEl.value.trim()
                : (inputEl ? inputEl.value.trim() : '');
            const priority = parseInt(document.getElementById('mf-share-priority').value, 10) || 100;
            const permEl = document.getElementById('mf-share-permissions');
            const permissions = permEl ? (parseInt(permEl.value, 10) || 3) : 3;
            const expEl = document.getElementById('mf-share-expires');
            const expiresAt = (expEl && expEl.value) ? Math.floor(new Date(expEl.value).getTime() / 1000) : 0;

            if (!principalId) {
                showAlert(t('share_principal_required'), true);
                return;
            }

            try {
                await api('/api/v1/resources/' + encodeURIComponent(resourceUid) + '/share', 'POST', {
                    target_node_uid: targetNodeUid,
                    principal_type: principalType,
                    principal_id: principalId,
                    permissions,
                    priority,
                    expires_at: expiresAt > 0 ? expiresAt : 0,
                });
                if (expEl) expEl.value = '';
                document.getElementById('mf-share-panel').style.display = 'none';
                showAlert(t('share_sent', { uid: targetNodeUid }));
                loadResources();
            } catch (e) {
                showAlert(e.message, true);
            }
        }));
    }

    const shareCancel = document.getElementById('mf-share-cancel');
    if (shareCancel) {
        shareCancel.addEventListener('click', () => {
            document.getElementById('mf-share-panel').style.display = 'none';
        });
    }

    const alertClose = document.getElementById('mf-alert-close');
    if (alertClose) {
        alertClose.addEventListener('click', () => {
            const box = document.getElementById('mf-alert');
            if (box) box.style.display = 'none';
        });
    }
    const modalClose = document.getElementById('mf-modal-close');
    if (modalClose) modalClose.addEventListener('click', closeModal);
    const modalBg = document.getElementById('mf-modal-backdrop');
    if (modalBg) modalBg.addEventListener('click', (e) => { if (e.target === modalBg) closeModal(); });

    const resFilterEl = document.getElementById('mf-resources-filter');
    if (resFilterEl) {
        resFilterEl.addEventListener('input', () => {
            if (resourcesCache) renderResources(resourcesCache);
        });
    }

    function formatBytes(bytes) {
        if (bytes == null || Number.isNaN(Number(bytes))) return '—';
        const n = Number(bytes);
        if (n < 1024) return `${n} B`;
        if (n < 1024 * 1024) return `${(n / 1024).toFixed(1)} KiB`;
        if (n < 1024 * 1024 * 1024) return `${(n / (1024 * 1024)).toFixed(1)} MiB`;
        return `${(n / (1024 * 1024 * 1024)).toFixed(1)} GiB`;
    }

    function renderDebugData(data) {
        const toggleEl = document.getElementById('mf-debug-toggle');
        if (toggleEl) toggleEl.checked = Boolean(data.debug_enabled);

        const envBox = document.getElementById('mf-debug-env');
        const env = data.env || {};
        if (envBox) {
            const cronAge = env.lastcron_age_sec != null ? `${env.lastcron_age_sec}s` : '—';
            const inetVal = env.has_internet_connection === false
                ? 'false'
                : (env.has_internet_connection === true ? 'true' : 'unset');
            const items = [
                {
                    label: t('debug_env_version'),
                    val: `v${env.app_version || '?'} · PHP ${env.php_version || '?'} (${env.php_sapi || '?'})`,
                    cls: '',
                },
                {
                    label: t('debug_env_time'),
                    val: env.server_time_iso || '—',
                    cls: '',
                },
                {
                    label: t('debug_env_memory'),
                    val: `${env.memory_limit || '?'} / ${env.max_execution_time != null ? env.max_execution_time + 's' : '?'}`,
                    cls: '',
                },
                {
                    label: t('debug_env_disk'),
                    val: `data: ${formatBytes(env.datadirectory_free_bytes)} · tmp: ${formatBytes(env.pull_temp_free_bytes)}`,
                    cls: '',
                },
                {
                    label: t('debug_env_net'),
                    val: `local_remote=${env.allow_local_remote_servers ? 'true' : 'false'} · internet=${inetVal}`,
                    cls: env.allow_local_remote_servers ? 'ok' : 'warn',
                },
                {
                    label: t('debug_env_proxies'),
                    val: `domains=${env.trusted_domains_count ?? 0} · proxies=${env.trusted_proxies_count ?? 0}${env.overwriteprotocol ? ' · ' + env.overwriteprotocol : ''}`,
                    cls: '',
                },
                {
                    label: t('debug_env_cron'),
                    val: `${env.backgroundjobs_mode || '?'} (age ${cronAge}) · queue=${env.sync_queue_depth ?? 0}`,
                    cls: (env.backgroundjobs_mode === 'cron' && env.lastcron_age_sec != null && env.lastcron_age_sec > 900) ? 'warn' : '',
                },
                {
                    label: t('debug_env_log'),
                    val: `${formatBytes(env.log_size_bytes)} / ${formatBytes(env.log_max_bytes)}`,
                    cls: '',
                    tip: env.log_path || '',
                },
            ];
            envBox.innerHTML = items.map((it) => `
                <div class="mf-debug-stat ${it.cls}" ${it.tip ? `data-tip="${esc(it.tip)}"` : ''}>
                    <span class="mf-debug-stat-label">${esc(it.label)}</span>
                    <span class="mf-debug-stat-val">${esc(it.val)}</span>
                </div>
            `).join('');
        }

        const tbody = document.getElementById('mf-debug-tbody');
        if (!tbody) return;
        const events = Array.isArray(data.events) ? data.events : [];
        if (!events.length) {
            tbody.innerHTML = `<tr><td colspan="7" class="mf-hint">${esc(t('debug_empty'))}</td></tr>`;
            return;
        }
        tbody.innerHTML = events.map((ev) => {
            const iso = String(ev.time || '');
            const shortTime = iso.includes('T') ? iso.split('T')[1].replace('Z', '').slice(0, 8) : iso;
            const status = Number(ev.http_status || 0);
            const reason = String(ev.reason || '');
            const isOk = status >= 200 && status < 400 && (!reason || reason === 'ok');
            const isWarn = reason === 'clock_drift';
            const badgeCls = isOk ? 'online' : (isWarn ? 'pending' : 'offline');
            const peerLabel = ev.peer_name || (ev.peer_uid ? `${String(ev.peer_uid).slice(0, 8)}…` : (ev.remote_ip || '—'));
            const peerTip = [ev.peer_uid, ev.remote_ip ? `ip=${ev.remote_ip}` : ''].filter(Boolean).join(' · ');
            const statusTxt = status > 0 ? String(status) : 'NET';
            const latTxt = ev.latency_ms != null ? ` (${ev.latency_ms} ms)` : '';
            const dir = String(ev.dir || 'IN').toUpperCase() === 'OUT' ? 'OUT' : 'IN';
            const rawDetail = String(ev.detail || '');
            const hasSkewInDetail = rawDetail.includes('skew=');
            const skewTxt = (ev.skew_sec != null && !hasSkewInDetail && Number(ev.skew_sec) !== 0)
                ? ` [skew ${Number(ev.skew_sec) > 0 ? '+' : ''}${ev.skew_sec}s]`
                : '';
            const fullPath = String(ev.path || '');
            const shortPath = fullPath.replace(/^\/index\.php\/apps\/mesh_federation/, '') || fullPath;
            return `<tr class="mf-debug-row ${isOk ? '' : (isWarn ? 'is-warn' : 'is-err')}">
                <td class="mf-nowrap"><code data-tip="${esc(iso)}">${esc(shortTime)}</code></td>
                <td class="mf-nowrap"><span class="mf-dir-pill ${dir === 'OUT' ? 'out' : 'in'}">${esc(dir)}</span></td>
                <td class="mf-nowrap"><span ${peerTip ? `data-tip="${esc(peerTip)}"` : ''}>${esc(peerLabel)}</span></td>
                <td class="mf-debug-path"><code data-tip="${esc((ev.method || '') + ' ' + fullPath)}">${esc((ev.method || '') + ' ' + shortPath)}</code></td>
                <td class="mf-nowrap"><span class="mf-badge ${badgeCls}">${esc(statusTxt + latTxt)}</span></td>
                <td class="mf-nowrap"><code class="mf-reason-code ${badgeCls}">${esc(reason || '—')}</code></td>
                <td class="mf-debug-detail">${esc((rawDetail || '—') + skewTxt)}</td>
            </tr>`;
        }).join('');
    }

    async function loadDebugInfo() {
        if (!isAdmin) return;
        const tbody = document.getElementById('mf-debug-tbody');
        try {
            const data = await api('/api/v1/debug?limit=100');
            debugCache = data;
            renderDebugData(data);
        } catch (err) {
            if (tbody) {
                tbody.innerHTML = `<tr><td colspan="7" class="mf-hint">${esc(t('debug_load_err', { err: err.message }))}</td></tr>`;
            }
        }
    }

    async function loadFolders() {
        const box = document.getElementById('mf-folders-list');
        if (!box || !isAdmin) return;
        try {
            const res = await api('/api/v1/folders');
            const folders = res.folders || [];
            if (!folders.length) {
                box.innerHTML = `<small class="mf-hint">${esc(t('folders_empty'))}</small>`;
                return;
            }
            box.innerHTML = folders.map((f) => `
                <div class="mf-badge mf-share-pill">
                    <span>${esc(f.local_path)} · ${esc(t('folder_shares_count', { count: (f.target_shares || []).length }))}</span>
                    <button type="button" class="mf-del-folder-btn" data-uid="${esc(f.folder_uid)}" data-tip="${esc(t('del_folder_tip'))}" aria-label="${esc(t('del_folder_tip'))}">×</button>
                </div>
            `).join('');
            box.querySelectorAll('.mf-del-folder-btn').forEach((b) => {
                b.addEventListener('click', async () => {
                    try {
                        await api('/api/v1/folders/' + encodeURIComponent(b.dataset.uid), 'DELETE');
                        showAlert(t('folder_deleted'));
                        loadFolders();
                    } catch (e) {
                        showAlert(e.message, true);
                    }
                });
            });
        } catch (_) {
            // Ignored
        }
    }

    if (isAdmin) {
        const saveLocalBtn = document.getElementById('mf-save-local-node');
        saveLocalBtn.addEventListener('click', () => withBusy(saveLocalBtn, async () => {
            try {
                const res = await api('/api/v1/node/init', 'POST', {
                    display_name: document.getElementById('mf-node-name').value,
                    base_url: document.getElementById('mf-node-base-url').value,
                    ds_public_url: document.getElementById('mf-node-ds-public').value,
                    ds_internal_url: document.getElementById('mf-node-ds-internal').value,
                    ds_jwt_secret: document.getElementById('mf-node-ds-jwt').value,
                    ds_jwt_enabled: document.getElementById('mf-node-ds-jwt-enabled').checked,
                    allow_insecure_tls: document.getElementById('mf-node-allow-insecure-tls').checked,
                    pull_temp_dir: (document.getElementById('mf-node-temp-dir') || {}).value || '',
                    proxy_ssl_ca_path: (document.getElementById('mf-node-proxy-ca') || {}).value || '',
                    audit_retention_days: parseInt((document.getElementById('mf-node-retention') || {}).value || '180', 10) || 180,
                });
                notifyNginxApply(res, t('local_node_saved'));
                loadTopology();
            } catch (e) {
                showAlert(e.message, true);
            }
        }));

        const copyTokenBtn = document.getElementById('mf-copy-token-btn');
        if (copyTokenBtn) {
            copyTokenBtn.addEventListener('click', () => {
                copyText(document.getElementById('mf-local-bootstrap-token').value, copyTokenBtn);
            });
        }

        const copyNginxBtn = document.getElementById('mf-copy-nginx');
        if (copyNginxBtn) {
            copyNginxBtn.addEventListener('click', () => {
                copyText(document.getElementById('mf-nginx-pre').textContent, copyNginxBtn);
            });
        }

        const regenBtn = document.getElementById('mf-regen-token-btn');
        if (regenBtn) {
            regenBtn.addEventListener('click', () => withBusy(regenBtn, async () => {
                try {
                    await api('/api/v1/node/token/regenerate', 'POST', { ttl_seconds: 3600 });
                    showAlert(t('token_regenerated_ok'));
                    loadTopology();
                } catch (e) {
                    showAlert(e.message, true);
                }
            }));
        }

        const rotKeyBtn = document.getElementById('mf-rotate-key-btn');
        if (rotKeyBtn) {
            rotKeyBtn.addEventListener('click', async () => {
                const ok = await confirmModal({
                    title: t('btn_rotate_key'),
                    message: t('confirm_rotate_key'),
                    confirmLabel: t('btn_rotate_key'),
                    danger: false,
                });
                if (!ok) return;
                withBusy(rotKeyBtn, async () => {
                    try {
                        const res = await api('/api/v1/node/key/rotate', 'POST', {});
                        showAlert(t('key_rotated_ok', { ok: (res.notified || []).length, fail: (res.failed || []).length }));
                        loadTopology();
                    } catch (e) {
                        showAlert(e.message, true);
                    }
                });
            });
        }

        const peerEditCancel = document.getElementById('mf-peer-edit-cancel');
        if (peerEditCancel) {
            peerEditCancel.addEventListener('click', () => {
                document.getElementById('mf-peer-edit-panel').style.display = 'none';
            });
        }
        const peerEditSave = document.getElementById('mf-peer-edit-save');
        if (peerEditSave) {
            peerEditSave.addEventListener('click', async () => {
                const uid = document.getElementById('mf-peer-edit-uid').value;
                const allowDiscovery = document.getElementById('mf-peer-edit-discovery').checked;
                const rawGroups = document.getElementById('mf-peer-edit-groups').value.trim();
                const groups = rawGroups ? rawGroups.split(',').map((s) => s.trim()).filter(Boolean) : [];
                try {
                    await api('/api/v1/peers/' + encodeURIComponent(uid), 'PUT', {
                        allow_discovery: allowDiscovery,
                        allowed_groups: groups,
                    });
                    document.getElementById('mf-peer-edit-panel').style.display = 'none';
                    showAlert(t('peer_discovery_saved'));
                    principalsCache = {};
                    loadTopology();
                } catch (e) {
                    showAlert(e.message, true);
                }
            });
        }

        const folderPubBtn = document.getElementById('mf-folder-publish-btn');
        if (folderPubBtn) {
            folderPubBtn.addEventListener('click', () => withBusy(folderPubBtn, async () => {
                const path = document.getElementById('mf-folder-path').value.trim();
                const targetUid = document.getElementById('mf-folder-peer').value;
                const pType = document.getElementById('mf-folder-principal-type').value;
                const pId = document.getElementById('mf-folder-principal-id').value.trim();
                if (!path || !targetUid || !pId) {
                    showAlert(t('folders_required_err'), true);
                    return;
                }
                try {
                    const res = await api('/api/v1/folders/publish', 'POST', {
                        path,
                        target_shares: [{ target_node_uid: targetUid, principal_type: pType, principal_id: pId, permissions: 3 }],
                    });
                    showAlert(t('folders_published_ok', { count: res.synced_files || 0 }));
                    loadFolders();
                    loadResources();
                } catch (e) {
                    showAlert(e.message, true);
                }
            }));
        }

        const addPeerBtn = document.getElementById('mf-add-peer-btn');
        addPeerBtn.addEventListener('click', () => withBusy(addPeerBtn, async () => {
            const groupsRaw = document.getElementById('mf-peer-groups').value.trim();
            const groups = groupsRaw ? groupsRaw.split(',').map((s) => s.trim()).filter(Boolean) : [];
            try {
                const res = await api('/api/v1/peers', 'POST', {
                    base_url: document.getElementById('mf-peer-url').value,
                    bootstrap_token: document.getElementById('mf-peer-token').value,
                    connection_mode: document.getElementById('mf-peer-mode').value,
                    allow_discovery: true,
                    allowed_groups: groups,
                });
                notifyNginxApply(res, t('peer_linked_ok'));
                loadTopology();
            } catch (e) {
                showAlert(e.message, true);
            }
        }));

        const refreshNginxBtn = document.getElementById('mf-refresh-nginx');
        refreshNginxBtn.addEventListener('click', () => withBusy(refreshNginxBtn, loadNginxSnippet));

        document.getElementById('mf-apply-nginx').addEventListener('click', async () => {
            if (nginxStatusCache && !nginxStatusCache.helper_installed && nginxStatusCache.can_elevate) {
                const panel = document.getElementById('mf-nginx-elevate-panel');
                if (panel) {
                    panel.style.display = 'block';
                    const userInput = document.getElementById('mf-os-user');
                    if (userInput) userInput.focus();
                }
                return;
            }
            const btn = document.getElementById('mf-apply-nginx');
            btn.disabled = true;
            try {
                const res = await api('/api/v1/nginx-config/apply', 'POST', {});
                const errDetail = [res.message || res.error, res.detail].filter(Boolean).join(' — ');
                showAlert(res.ok ? t('nginx_apply_ok') : errDetail, !res.ok);
            } catch (e) {
                showAlert(e.message, true);
            } finally {
                btn.disabled = false;
                loadNginxSnippet();
            }
        });

        const elevateCancel = document.getElementById('mf-nginx-elevate-cancel');
        if (elevateCancel) {
            elevateCancel.addEventListener('click', () => {
                document.getElementById('mf-os-password').value = '';
                document.getElementById('mf-nginx-elevate-panel').style.display = 'none';
            });
        }

        const elevateSubmit = document.getElementById('mf-nginx-elevate-submit');
        if (elevateSubmit) {
            elevateSubmit.addEventListener('click', async () => {
                const osUser = document.getElementById('mf-os-user').value.trim();
                const osPassEl = document.getElementById('mf-os-password');
                const osPassword = osPassEl.value;
                if (!osUser || !osPassword) {
                    showAlert(t('nginx_elevate_need_creds'), true);
                    return;
                }
                elevateSubmit.disabled = true;
                try {
                    const res = await api('/api/v1/nginx-config/apply', 'POST', {
                        os_user: osUser,
                        os_password: osPassword,
                    });
                    if (res.ok) {
                        document.getElementById('mf-nginx-elevate-panel').style.display = 'none';
                        showAlert(t('nginx_elevate_ok'));
                    } else {
                        const errDetail = [res.message || res.error, res.detail].filter(Boolean).join(' — ');
                        showAlert(t('nginx_elevate_err', { err: errDetail }), true);
                    }
                } catch (e) {
                    showAlert(t('nginx_elevate_err', { err: e.message }), true);
                } finally {
                    osPassEl.value = '';
                    elevateSubmit.disabled = false;
                    loadNginxSnippet();
                }
            });
        }

        const failoverSel = document.getElementById('mf-failover-mode');
        if (failoverSel) {
            failoverSel.addEventListener('change', updateFailoverHint);
            updateFailoverHint();
        }

        const fileFilterEl = document.getElementById('mf-local-file-filter');
        if (fileFilterEl) {
            fileFilterEl.addEventListener('input', () => {
                if (localFilesCache) renderLocalFiles(localFilesCache);
            });
        }

        const sysCfgBtn = document.getElementById('mf-syscfg-check-btn');
        if (sysCfgBtn) {
            sysCfgBtn.addEventListener('click', async () => {
                try {
                    const offlineMode = document.getElementById('mf-syscfg-offline').checked;
                    const res = await api('/api/v1/system-config/check', 'POST', { offline_mode: offlineMode });
                    const r = res.report || {};
                    const changedKeys = Object.keys(r).filter((k) => r[k] && r[k].changed);
                    showAlert(changedKeys.length
                        ? t('syscfg_updated', { keys: changedKeys.join(', ') })
                        : t('syscfg_already_ok'));
                    loadTopology();
                } catch (e) {
                    showAlert(e.message, true);
                }
            });
        }

        const debugToggle = document.getElementById('mf-debug-toggle');
        if (debugToggle) {
            debugToggle.addEventListener('change', async () => {
                try {
                    const res = await api('/api/v1/debug/toggle', 'POST', { enabled: debugToggle.checked });
                    showAlert(res.debug_enabled ? t('debug_enabled_ok') : t('debug_disabled_ok'));
                    loadDebugInfo();
                } catch (e) {
                    debugToggle.checked = !debugToggle.checked;
                    showAlert(e.message, true);
                }
            });
        }

        const debugRefresh = document.getElementById('mf-debug-refresh');
        if (debugRefresh) {
            debugRefresh.addEventListener('click', () => withBusy(debugRefresh, async () => {
                await Promise.all([loadDebugInfo(), loadTopology()]);
            }));
        }

        const debugCopy = document.getElementById('mf-debug-copy');
        if (debugCopy) {
            debugCopy.addEventListener('click', async () => {
                if (!debugCache) await loadDebugInfo();
                if (!debugCache) return;
                const report = JSON.stringify({
                    generated_at: new Date().toISOString(),
                    env: debugCache.env || {},
                    peer_diagnostics: debugCache.peer_diagnostics || {},
                    events: (debugCache.events || []).slice(0, 100),
                }, null, 2);
                copyText(report, debugCopy);
            });
        }

        const debugClear = document.getElementById('mf-debug-clear');
        if (debugClear) {
            debugClear.addEventListener('click', async () => {
                const ok = await confirmModal({
                    title: t('confirm_title_danger'),
                    message: t('debug_clear_confirm'),
                    confirmLabel: t('debug_clear'),
                    danger: true,
                });
                if (!ok) return;
                withBusy(debugClear, async () => {
                    try {
                        await api('/api/v1/debug/clear', 'POST', {});
                        showAlert(t('debug_cleared_ok'));
                        loadDebugInfo();
                    } catch (e) {
                        showAlert(e.message, true);
                    }
                });
            });
        }
    }

    loadLocalFiles();
    loadTopology().then(() => { loadResources(); loadFolders(); });
})();
