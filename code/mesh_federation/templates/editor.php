<?php
/**
 * SPDX-FileCopyrightText: 2026 razkkman (https://github.com/razkkman/mesh_federation)
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
script('mesh_federation', 'i18n');
script('mesh_federation', 'editor');
style('mesh_federation', 'style');
$isAdmin = !empty($_['isAdmin']);
?>
<div id="mf-editor-root" class="mf-editor-wrap" data-resource-uid="<?php p($_['resourceUid']); ?>" data-is-admin="<?php p($isAdmin ? '1' : '0'); ?>">
    <div class="mf-editor-bar">
        <div class="mf-editor-meta">
            <strong id="mf-ed-title" data-i18n="ed_loading">Loading document...</strong>
            <span id="mf-ed-master" class="mf-badge">Master: -</span>
            <span id="mf-ed-epoch" class="mf-badge">Epoch: - / Rev: -</span>
            <span id="mf-ed-mode" class="mf-badge">Mode: -</span>
            <span id="mf-ed-state" class="mf-badge">-</span>
        </div>
        <div class="mf-actions">
            <?php if ($isAdmin): ?>
                <button type="button" id="mf-ed-forcesave" class="mf-btn" data-i18n-tip="ed_forcesave_tip" data-tip="Forces DocumentServer to flush in-memory edits to disk and replicate to peers immediately">
                    <svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                    <span data-i18n="ed_forcesave">ForceSave</span>
                </button>
                <button type="button" id="mf-ed-failover" class="mf-btn" data-i18n-tip="ed_failover_tip" data-tip="Checks current Master availability and promotes a standby Master by quorum if needed">
                    <svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                    <span data-i18n="ed_failover">Failover</span>
                </button>
                <button type="button" id="mf-ed-branch" class="mf-btn" data-i18n-tip="ed_branch_tip" data-tip="Creates an independent local copy of the document to edit without quorum during network split">
                    <svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="6" y1="3" x2="6" y2="15"/><circle cx="18" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M18 9a9 9 0 0 1-9 9"/></svg>
                    <span data-i18n="ed_branch">Branch</span>
                </button>
                <button type="button" id="mf-ed-refresh" class="mf-btn mf-icon-btn" data-i18n-tip="ed_refresh_tip" data-tip="Reloads editor session and refreshes document status" aria-label="Refresh">
                    <svg class="mf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                </button>
                <a href="<?php p(\OC::$server->getURLGenerator()->linkToRoute('mesh_federation.page.index')); ?>" class="mf-btn" data-i18n-tip="ed_back_mesh_tip" data-tip="Return to Mesh Federation control panel">
                    <svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
                    <span data-i18n="ed_back_mesh">Mesh</span>
                </a>
            <?php else: ?>
                <button type="button" id="mf-ed-refresh" class="mf-btn mf-icon-btn" data-i18n-tip="ed_refresh_tip" data-tip="Reloads editor session and refreshes document status" aria-label="Refresh">
                    <svg class="mf-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
                </button>
                <a href="<?php p(\OC::$server->getURLGenerator()->linkToRoute('files.view.index')); ?>" class="mf-btn" data-i18n-tip="ed_back_files_tip" data-tip="Return to Nextcloud Files">
                    <svg class="mf-icon mf-icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
                    <span data-i18n="ed_back_files">Files</span>
                </a>
            <?php endif; ?>
            <div id="mf-lang-switch" class="mf-lang-switch" aria-label="Language"></div>
        </div>
    </div>
    <div id="mf-ed-error" class="mf-card" style="display:none; margin:16px;"></div>
    <div class="mf-editor-frame">
        <div id="mf-onlyoffice-container"></div>
    </div>
</div>
