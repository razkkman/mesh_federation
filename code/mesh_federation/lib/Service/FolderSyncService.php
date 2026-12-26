<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 razkkman (https://github.com/razkkman/mesh_federation)
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\MeshFederation\Service;

use OCA\MeshFederation\Db\Folder;
use OCA\MeshFederation\Db\FolderMapper;
use OCA\MeshFederation\Db\Resource;
use OCA\MeshFederation\Db\ResourceMapper;
use OCA\MeshFederation\Db\Share;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use Psr\Log\LoggerInterface;
use RuntimeException;

class FolderSyncService {
    public function __construct(
        private FolderMapper $folderMapper,
        private ResourceMapper $resourceMapper,
        private ReplicationService $replication,
        private CryptoService $crypto,
        private IRootFolder $rootFolder,
        private LoggerInterface $logger,
    ) {}

    /**
     * Register a local folder for automatic publishing and sharing of contained files.
     *
     * @param array<int, array{target_node_uid: string, principal_type: string, principal_id: string, permissions?: int, priority?: int, expires_at?: int}> $targetShares
     */
    public function publishFolder(
        string $ownerUser,
        string $relativePath,
        array $targetShares,
        string $failoverMode = Resource::FAILOVER_QUORUM,
    ): array {
        $normPath = '/' . trim($relativePath, '/');
        if ($normPath === '/' || str_starts_with($normPath, '/Federation') || str_starts_with($normPath, '/MeshFederation')) {
            throw new RuntimeException('Choose a dedicated subfolder (not root or /Federation).');
        }

        $userFolder = $this->rootFolder->getUserFolder($ownerUser);
        $node = $userFolder->get(ltrim($normPath, '/'));
        if (!($node instanceof \OCP\Files\Folder)) {
            throw new RuntimeException('Target path is not a folder: ' . $normPath);
        }

        $cleanShares = [];
        foreach ($targetShares as $s) {
            $tUid = trim((string)($s['target_node_uid'] ?? ''));
            $pType = strtolower(trim((string)($s['principal_type'] ?? 'user')));
            $pId = trim((string)($s['principal_id'] ?? ''));
            if ($tUid === '' || $pId === '' || !in_array($pType, ['user', 'group'], true)) {
                continue;
            }
            $cleanShares[] = [
                'target_node_uid' => $tUid,
                'principal_type' => $pType,
                'principal_id' => $pId,
                'permissions' => (int)($s['permissions'] ?? (Share::PERM_READ | Share::PERM_WRITE)),
                'priority' => (int)($s['priority'] ?? 100),
                'expires_at' => (int)($s['expires_at'] ?? 0),
            ];
        }

        $existing = null;
        foreach ($this->folderMapper->findAll() as $f) {
            if ($f->getOwnerUser() === $ownerUser && $f->getLocalPath() === $normPath) {
                $existing = $f;
                break;
            }
        }

        $now = time();
        if ($existing === null) {
            $folder = new Folder();
            $folder->setFolderUid($this->crypto->generateUuidV4());
            $folder->setOwnerUser($ownerUser);
            $folder->setLocalPath($normPath);
            $folder->setFailoverMode($failoverMode);
            $folder->setTargetSharesJson((string)json_encode($cleanShares, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $folder->setLastScanAt($now);
            $folder->setCreatedAt($now);
            $folder = $this->folderMapper->insert($folder);
        } else {
            $existing->setFailoverMode($failoverMode);
            $existing->setTargetSharesJson((string)json_encode($cleanShares, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $existing->setLastScanAt($now);
            $folder = $this->folderMapper->update($existing);
        }

        $synced = $this->scanFolder($folder);
        return ['folder' => $folder->toArray(), 'synced_files' => $synced];
    }

    public function deleteFolder(string $folderUid): array {
        $folder = $this->folderMapper->findByUid($folderUid);
        if ($folder === null) {
            return ['deleted' => true, 'already_missing' => true];
        }
        $this->folderMapper->delete($folder);
        return ['deleted' => true, 'folder_uid' => $folderUid];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listFolders(): array {
        return array_map(static fn (Folder $f): array => $f->toArray(), $this->folderMapper->findAll());
    }

    /**
     * Handle newly created files under any published Mesh Folder.
     */
    public function handleFileCreated(File $file): void {
        $folders = $this->folderMapper->findAll();
        if (empty($folders)) {
            return;
        }
        $fullPath = $file->getPath();
        foreach ($folders as $folder) {
            $owner = $folder->getOwnerUser();
            $prefix = '/' . $owner . '/files' . $folder->getLocalPath() . '/';
            if (!str_starts_with($fullPath, $prefix)) {
                continue;
            }
            $this->syncSingleFileForFolder($folder, $file);
        }
    }

    public function scanAllFolders(): int {
        $total = 0;
        foreach ($this->folderMapper->findAll() as $folder) {
            try {
                $total += $this->scanFolder($folder);
            } catch (\Throwable $e) {
                $this->logger->warning('Mesh Federation: folder scan failed', [
                    'folder_uid' => $folder->getFolderUid(),
                    'error' => $e->getMessage(),
                ]);
            }
        }
        return $total;
    }

    public function scanFolder(Folder $folder): int {
        $owner = $folder->getOwnerUser();
        $userFolder = $this->rootFolder->getUserFolder($owner);
        $target = $userFolder->get(ltrim($folder->getLocalPath(), '/'));
        if (!($target instanceof \OCP\Files\Folder)) {
            return 0;
        }

        $count = 0;
        $queue = [[$target, 0]];
        while (!empty($queue) && $count < 500) {
            [$dir, $depth] = array_shift($queue);
            foreach ($dir->getDirectoryListing() as $node) {
                if (str_starts_with($node->getName(), '.')) {
                    continue;
                }
                if ($node instanceof File) {
                    if ($this->syncSingleFileForFolder($folder, $node)) {
                        $count++;
                    }
                } elseif ($node instanceof \OCP\Files\Folder && $depth < 8) {
                    $queue[] = [$node, $depth + 1];
                }
            }
        }

        $folder->setLastScanAt(time());
        $this->folderMapper->update($folder);
        return $count;
    }

    private function syncSingleFileForFolder(Folder $folder, File $file): bool {
        $fileId = (int)$file->getId();
        if ($fileId <= 0) {
            return false;
        }
        $existing = $this->resourceMapper->findByLocalFileId($fileId);
        $isNew = $existing === null;
        $res = $existing ?? $this->replication->publishLocalFile(
            $folder->getOwnerUser(),
            $fileId,
            $folder->getFailoverMode(),
            10
        );

        foreach ($folder->getTargetShares() as $ts) {
            try {
                $this->replication->shareWithPeer(
                    $res->getResourceUid(),
                    $folder->getOwnerUser(),
                    (string)$ts['target_node_uid'],
                    (string)$ts['principal_type'],
                    (string)$ts['principal_id'],
                    (int)($ts['permissions'] ?? (Share::PERM_READ | Share::PERM_WRITE)),
                    (int)($ts['priority'] ?? 100),
                    (int)($ts['expires_at'] ?? 0)
                );
            } catch (\Throwable $e) {
                $this->logger->warning('Mesh Federation: failed to apply folder target share', [
                    'folder_uid' => $folder->getFolderUid(),
                    'resource_uid' => $res->getResourceUid(),
                    'target' => $ts['target_node_uid'] ?? '',
                    'error' => $e->getMessage(),
                ]);
            }
        }
        return $isNew;
    }
}
