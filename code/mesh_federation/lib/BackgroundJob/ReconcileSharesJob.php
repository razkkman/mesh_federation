<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 razkkman (https://github.com/razkkman/mesh_federation)
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\MeshFederation\BackgroundJob;

use OCA\MeshFederation\Service\FolderSyncService;
use OCA\MeshFederation\Service\ReplicationService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;

/**
 * Periodic reconciliation (every 15 min) for expired shares, group shares, and watched Mesh Folders.
 */
class ReconcileSharesJob extends TimedJob {
    public function __construct(
        ITimeFactory $time,
        private ReplicationService $replication,
        private FolderSyncService $folderSync,
    ) {
        parent::__construct($time);
        $this->setInterval(900);
    }

    protected function run(mixed $argument): void {
        $this->replication->removeExpiredShares();
        $this->replication->syncLocalSharesForAllResources();
        $this->folderSync->scanAllFolders();
    }
}
