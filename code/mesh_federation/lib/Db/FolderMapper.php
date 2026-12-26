<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 razkkman (https://github.com/razkkman/mesh_federation)
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\MeshFederation\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\IDBConnection;

/**
 * @extends QBMapper<Folder>
 */
class FolderMapper extends QBMapper {
    public function __construct(IDBConnection $db) {
        parent::__construct($db, 'mf_folders', Folder::class);
    }

    public function findByUid(string $folderUid): ?Folder {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('folder_uid', $qb->createNamedParameter($folderUid)))
            ->setMaxResults(1);
        try {
            return $this->findEntity($qb);
        } catch (DoesNotExistException) {
            return null;
        }
    }

    /**
     * @return Folder[]
     */
    public function findAll(): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->orderBy('created_at', 'DESC');
        return $this->findEntities($qb);
    }
}
