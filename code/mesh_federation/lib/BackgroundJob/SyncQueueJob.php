<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 razkkman (https://github.com/razkkman/mesh_federation)
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\MeshFederation\BackgroundJob;

use OCA\MeshFederation\AppInfo\Application;
use OCA\MeshFederation\Db\AuditLogMapper;
use OCA\MeshFederation\Service\CryptoService;
use OCA\MeshFederation\Service\ReplicationService;
use OCA\MeshFederation\Service\TopologyService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IConfig;

class SyncQueueJob extends TimedJob {
    public function __construct(
        ITimeFactory $time,
        private ReplicationService $replication,
        private CryptoService $crypto,
        private AuditLogMapper $auditLog,
        private TopologyService $topology,
        private IConfig $config,
    ) {
        parent::__construct($time);
        $this->setInterval(60);
    }

    protected function run(mixed $argument): void {
        $this->replication->processReplicationQueue(100);

        // Run expired-nonce and audit-log retention cleanup once per hour
        $now = time();
        $lastCleanup = (int)$this->config->getAppValue(Application::APP_ID, 'last_housekeeping_at', '0');
        if (($now - $lastCleanup) >= 3600) {
            try {
                $this->crypto->cleanupExpiredNonces();
                $days = $this->topology->getAuditRetentionDays();
                $this->auditLog->pruneOlderThan($now - ($days * 86400));
                $this->config->setAppValue(Application::APP_ID, 'last_housekeeping_at', (string)$now);
            } catch (\Throwable) {
                // Non-fatal maintenance
            }
        }
    }
}
