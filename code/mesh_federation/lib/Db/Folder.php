<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 razkkman (https://github.com/razkkman/mesh_federation)
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\MeshFederation\Db;

use OCP\AppFramework\Db\Entity;

/**
 * @method string getFolderUid()
 * @method void setFolderUid(string $folderUid)
 * @method string getOwnerUser()
 * @method void setOwnerUser(string $ownerUser)
 * @method string getLocalPath()
 * @method void setLocalPath(string $localPath)
 * @method string getFailoverMode()
 * @method void setFailoverMode(string $failoverMode)
 * @method string getTargetSharesJson()
 * @method void setTargetSharesJson(string $targetSharesJson)
 * @method int getLastScanAt()
 * @method void setLastScanAt(int $lastScanAt)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
class Folder extends Entity {
    protected ?string $folderUid = null;
    protected ?string $ownerUser = null;
    protected ?string $localPath = null;
    protected ?string $failoverMode = null;
    protected ?string $targetSharesJson = null;
    protected ?int $lastScanAt = null;
    protected ?int $createdAt = null;

    public function __construct() {
        $this->addType('id', 'integer');
        $this->addType('lastScanAt', 'integer');
        $this->addType('createdAt', 'integer');
    }

    /**
     * @return array<int, array{target_node_uid: string, principal_type: string, principal_id: string, permissions: int, priority?: int, expires_at?: int}>
     */
    public function getTargetShares(): array {
        $decoded = json_decode((string)($this->getTargetSharesJson() ?? '[]'), true);
        return is_array($decoded) ? array_values($decoded) : [];
    }

    public function toArray(): array {
        return [
            'folder_uid' => $this->getFolderUid(),
            'owner_user' => $this->getOwnerUser(),
            'local_path' => $this->getLocalPath(),
            'failover_mode' => $this->getFailoverMode(),
            'target_shares' => $this->getTargetShares(),
            'last_scan_at' => $this->getLastScanAt(),
            'created_at' => $this->getCreatedAt(),
        ];
    }
}
