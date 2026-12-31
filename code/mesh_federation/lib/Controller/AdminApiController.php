<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 razkkman (https://github.com/razkkman/mesh_federation)
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\MeshFederation\Controller;

use OCA\MeshFederation\AppInfo\Application;
use OCA\MeshFederation\Db\Link;
use OCA\MeshFederation\Db\LinkMapper;
use OCA\MeshFederation\Db\NodeMapper;
use OCA\MeshFederation\Db\ResourceMapper;
use OCA\MeshFederation\Db\ResourcePeerMapper;
use OCA\MeshFederation\Db\ShareMapper;
use OCA\MeshFederation\Db\SyncQueueMapper;
use OCA\MeshFederation\Service\CryptoService;
use OCA\MeshFederation\Service\NginxApplyService;
use OCA\MeshFederation\Service\NginxConfigService;
use OCA\MeshFederation\Service\S2sDebugService;
use OCA\MeshFederation\Service\TopologyService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

class AdminApiController extends Controller {
    public function __construct(
        IRequest $request,
        private TopologyService $topology,
        private NginxConfigService $nginxConfig,
        private NginxApplyService $nginxApply,
        private NodeMapper $nodeMapper,
        private LinkMapper $linkMapper,
        private SyncQueueMapper $syncQueueMapper,
        private ResourceMapper $resourceMapper,
        private ResourcePeerMapper $peerMapper,
        private ShareMapper $shareMapper,
        private CryptoService $crypto,
        private ?S2sDebugService $debug = null,
    ) {
        parent::__construct(Application::APP_ID, $request);
    }

    public function getTopology(): DataResponse {
        return new DataResponse($this->topology->getTopologySnapshot());
    }

    public function checkSystemConfig(): DataResponse {
        $data = $this->request->getParams();
        $offlineMode = array_key_exists('offline_mode', $data) && $data['offline_mode'] !== null
            ? (bool)$data['offline_mode']
            : null;
        $report = $this->topology->ensureSystemConfig($offlineMode);
        return new DataResponse([
            'report' => $report,
            'system_config' => $this->topology->getSystemConfigStatus(),
        ]);
    }

    public function initLocalNode(): DataResponse {
        $data = $this->request->getParams();
        $displayName = trim((string)($data['display_name'] ?? ''));
        $baseUrl = trim((string)($data['base_url'] ?? ''));
        $dsPublicUrl = trim((string)($data['ds_public_url'] ?? ''));
        $dsInternalUrl = trim((string)($data['ds_internal_url'] ?? ''));
        $dsJwtSecret = (string)($data['ds_jwt_secret'] ?? '');
        $dsJwtEnabled = array_key_exists('ds_jwt_enabled', $data) ? (bool)$data['ds_jwt_enabled'] : null;
        $allowInsecureTls = array_key_exists('allow_insecure_tls', $data) ? (bool)$data['allow_insecure_tls'] : null;

        if ($displayName === '' || $baseUrl === '' || $dsPublicUrl === '') {
            return new DataResponse(['error' => 'display_name, base_url, and ds_public_url are required'], Http::STATUS_BAD_REQUEST);
        }
        if (!$this->isValidHttpUrl($baseUrl) || !$this->isValidHttpUrl($dsPublicUrl) || ($dsInternalUrl !== '' && !$this->isValidHttpUrl($dsInternalUrl))) {
            return new DataResponse(['error' => 'Invalid URL: base_url, ds_public_url, and ds_internal_url must use http:// or https:// with a host'], Http::STATUS_BAD_REQUEST);
        }

        $node = $this->topology->initLocalNode(
            $displayName,
            $baseUrl,
            $dsPublicUrl,
            $dsInternalUrl,
            $dsJwtSecret,
            $dsJwtEnabled,
            $allowInsecureTls
        );
        if (array_key_exists('pull_temp_dir', $data)) {
            $this->topology->setPullTempDir((string)$data['pull_temp_dir']);
        }
        if (array_key_exists('proxy_ssl_ca_path', $data)) {
            try {
                $this->topology->setProxySslCaPath((string)$data['proxy_ssl_ca_path']);
            } catch (\Throwable $e) {
                return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
            }
        }
        if (array_key_exists('audit_retention_days', $data) && is_numeric($data['audit_retention_days'])) {
            $this->topology->setAuditRetentionDays((int)$data['audit_retention_days']);
        }
        $snapshot = $this->topology->getTopologySnapshot();
        $snapshot['nginx_apply'] = $this->nginxApply->applyIfAvailable();
        return new DataResponse($snapshot);
    }

    public function regenerateToken(): DataResponse {
        $ttl = (int)$this->request->getParam('ttl_seconds', 3600);
        if ($ttl < 0 || $ttl > 604800) {
            $ttl = 3600;
        }
        return new DataResponse($this->crypto->regenerateBootstrapToken($ttl));
    }

    public function rotateKey(): DataResponse {
        try {
            return new DataResponse($this->topology->rotateLocalKeysAndBroadcast());
        } catch (\Throwable $e) {
            return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
        }
    }

    public function getMetrics(): Response {
        $resources = $this->resourceMapper->findAll();
        $stateCounts = [
            'synced' => 0,
            'syncing' => 0,
            'editing' => 0,
            'readonly' => 0,
            'conflict' => 0,
            'autonomous' => 0,
        ];
        foreach ($resources as $r) {
            $st = $r->getState();
            $stateCounts[$st] = ($stateCounts[$st] ?? 0) + 1;
        }

        $queue = $this->syncQueueMapper->findAll();
        $now = time();
        $oldestAge = 0;
        $maxAttempts = 0;
        foreach ($queue as $q) {
            $age = max(0, $now - $q->getNextRetryAt());
            if ($age > $oldestAge) {
                $oldestAge = $age;
            }
            if ($q->getAttempts() > $maxAttempts) {
                $maxAttempts = $q->getAttempts();
            }
        }

        $peersOnline = 0;
        $peersOffline = 0;
        foreach ($this->nodeMapper->findPeers() as $p) {
            if ($p->getStatus() === 'online') {
                $peersOnline++;
            } else {
                $peersOffline++;
            }
        }

        $nginx = $this->nginxApply->status();
        $payload = [
            'resources_total' => count($resources),
            'resources_by_state' => $stateCounts,
            'sync_queue_depth' => count($queue),
            'sync_queue_oldest_overdue_seconds' => $oldestAge,
            'sync_queue_max_attempts' => $maxAttempts,
            'peers_online' => $peersOnline,
            'peers_offline' => $peersOffline,
            'nginx_helper_installed' => (bool)$nginx['helper_installed'],
            'nginx_last_apply_ok' => is_array($nginx['last_apply']) ? (bool)($nginx['last_apply']['ok'] ?? false) : null,
            'timestamp' => $now,
        ];

        if (strtolower((string)$this->request->getParam('format', 'json')) === 'prometheus') {
            $lines = [
                '# HELP mf_resources_total Total federated resources on this node',
                '# TYPE mf_resources_total gauge',
                'mf_resources_total ' . count($resources),
                '# HELP mf_resources_state Federated resources by state',
                '# TYPE mf_resources_state gauge',
            ];
            foreach ($stateCounts as $st => $cnt) {
                $lines[] = sprintf('mf_resources_state{state="%s"} %d', $st, $cnt);
            }
            $lines[] = '# HELP mf_sync_queue_depth Pending items in replication queue';
            $lines[] = '# TYPE mf_sync_queue_depth gauge';
            $lines[] = 'mf_sync_queue_depth ' . count($queue);
            $lines[] = '# HELP mf_peers_online Online peer nodes';
            $lines[] = '# TYPE mf_peers_online gauge';
            $lines[] = 'mf_peers_online ' . $peersOnline;
            $lines[] = '# HELP mf_peers_offline Offline peer nodes';
            $lines[] = '# TYPE mf_peers_offline gauge';
            $lines[] = 'mf_peers_offline ' . $peersOffline;
            $lines[] = '# HELP mf_sync_queue_max_attempts Maximum retry attempts in queue';
            $lines[] = '# TYPE mf_sync_queue_max_attempts gauge';
            $lines[] = 'mf_sync_queue_max_attempts ' . $maxAttempts;
            return new DataDownloadResponse(implode("\n", $lines) . "\n", 'metrics.prom', 'text/plain; version=0.0.4; charset=utf-8');
        }

        return new DataResponse($payload);
    }

    public function addPeer(): DataResponse {
        $data = $this->request->getParams();
        $baseUrl = trim((string)($data['base_url'] ?? ''));
        $token = trim((string)($data['bootstrap_token'] ?? ''));
        $mode = (string)($data['connection_mode'] ?? Link::MODE_PROXY);
        $allowDiscovery = (bool)($data['allow_discovery'] ?? true);
        $allowedGroups = is_array($data['allowed_groups'] ?? null) ? $data['allowed_groups'] : [];

        if ($baseUrl === '' || $token === '') {
            return new DataResponse(['error' => 'base_url and bootstrap_token are required'], Http::STATUS_BAD_REQUEST);
        }
        if (!$this->isValidHttpUrl($baseUrl)) {
            return new DataResponse(['error' => 'Invalid peer base_url: must use http:// or https:// with a host'], Http::STATUS_BAD_REQUEST);
        }

        try {
            $res = $this->topology->addPeerByHandshake($baseUrl, $token, $mode, $allowDiscovery, $allowedGroups);
            return new DataResponse([
                'node' => $res['node']->toPublicArray(),
                'link' => $res['link']->toArray(),
                'nginx_apply' => $this->nginxApply->applyIfAvailable(),
            ]);
        } catch (\Throwable $e) {
            return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_GATEWAY);
        }
    }

    public function updatePeer(string $nodeUid): DataResponse {
        $data = $this->request->getParams();
        $link = $this->linkMapper->findByPeerUid($nodeUid);
        if ($link === null) {
            return new DataResponse(['error' => 'Peer link not found'], Http::STATUS_NOT_FOUND);
        }

        $mode = (string)($data['connection_mode'] ?? $link->getConnectionMode());
        $allowDiscovery = array_key_exists('allow_discovery', $data) ? (bool)$data['allow_discovery'] : $link->getAllowDiscovery();
        $allowedGroups = is_array($data['allowed_groups'] ?? null) ? $data['allowed_groups'] : $link->getAllowedGroupsList();

        $updated = $this->topology->upsertLink($nodeUid, $mode, $allowDiscovery, $allowedGroups, $link->getStatus());
        return new DataResponse(['link' => $updated->toArray(), 'nginx_apply' => $this->nginxApply->applyIfAvailable()]);
    }

    public function deletePeer(string $nodeUid): DataResponse {
        $node = $this->nodeMapper->findByUid($nodeUid);
        if ($node === null || $node->getIsLocal()) {
            return new DataResponse(['error' => 'Peer not found'], Http::STATUS_NOT_FOUND);
        }
        $force = in_array(strtolower((string)$this->request->getParam('force', '0')), ['1', 'true', 'yes'], true);
        $activePeers = $this->peerMapper->findByNodeUid($nodeUid);
        if (!empty($activePeers) && !$force) {
            $uids = array_values(array_unique(array_map(static fn ($rp): string => $rp->getResourceUid(), $activePeers)));
            return new DataResponse([
                'error' => 'Peer participates in active resources; pass force=1 to remove and recalculate quorum.',
                'code' => 'peer_has_active_resources',
                'resources' => $uids,
                'count' => count($uids),
            ], Http::STATUS_CONFLICT);
        }

        $link = $this->linkMapper->findByPeerUid($nodeUid);
        if ($link !== null) {
            $this->linkMapper->delete($link);
        }
        $this->peerMapper->deleteByNodeUid($nodeUid);
        $this->shareMapper->deleteByTargetNodeUid($nodeUid);
        $this->syncQueueMapper->deleteByTargetNodeUid($nodeUid);
        $this->nodeMapper->delete($node);
        return new DataResponse([
            'deleted' => $nodeUid,
            'removed_memberships' => count($activePeers),
            'nginx_apply' => $this->nginxApply->applyIfAvailable(),
        ]);
    }

    private function isValidHttpUrl(string $url): bool {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $scheme = strtolower((string)(parse_url($url, PHP_URL_SCHEME) ?? ''));
        $host = (string)(parse_url($url, PHP_URL_HOST) ?? '');
        return in_array($scheme, ['http', 'https'], true) && $host !== '';
    }

    public function probePeer(string $nodeUid): DataResponse {
        try {
            return new DataResponse($this->topology->probePeer($nodeUid));
        } catch (\Throwable $e) {
            return new DataResponse(['online' => false, 'error' => $e->getMessage()], Http::STATUS_BAD_GATEWAY);
        }
    }

    public function getDebugInfo(): DataResponse {
        if ($this->debug === null) {
            return new DataResponse(['error' => 'Debug service unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
        }
        $limit = max(1, min(S2sDebugService::MAX_RETAINED_LINES, (int)$this->request->getParam('limit', 100)));
        try {
            $queueDepth = count($this->syncQueueMapper->findAll());
        } catch (\Throwable) {
            $queueDepth = -1;
        }
        $env = $this->debug->getEnvironmentSnapshot($queueDepth);
        $events = $this->debug->getRecentEvents($limit);
        $peerNames = [];
        try {
            foreach ($this->nodeMapper->findAll() as $n) {
                $peerNames[$n->getNodeUid()] = $n->getDisplayName();
            }
        } catch (\Throwable) {
            // Keep raw peer_uid when DB is unavailable
        }
        foreach ($events as &$ev) {
            $uid = (string)($ev['peer_uid'] ?? '');
            if ($uid !== '' && empty($ev['peer_name']) && isset($peerNames[$uid])) {
                $ev['peer_name'] = $peerNames[$uid];
            }
        }
        unset($ev);

        return new DataResponse([
            'debug_enabled' => (bool)$env['debug_enabled'],
            'env' => $env,
            'peer_diagnostics' => $env['peer_diagnostics'],
            'events' => $events,
        ]);
    }

    public function toggleDebug(): DataResponse {
        if ($this->debug === null) {
            return new DataResponse(['error' => 'Debug service unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
        }
        $enabled = (bool)$this->request->getParam('enabled', false);
        $this->debug->setDebugEnabled($enabled);
        return new DataResponse(['debug_enabled' => $this->debug->isDebugEnabled()]);
    }

    public function clearDebugLog(): DataResponse {
        if ($this->debug === null) {
            return new DataResponse(['error' => 'Debug service unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
        }
        $this->debug->clear();
        return new DataResponse(['cleared' => true]);
    }

    public function getNginxSnippet(): DataResponse {
        return new DataResponse([
            'nginx_config' => $this->nginxConfig->generateProxySnippet(),
            'apply_status' => $this->nginxApply->status(),
        ]);
    }

    public function applyNginxConfig(): DataResponse {
        $data = $this->request->getParams();
        $osUser = trim((string)($data['os_user'] ?? ''));
        $osPassword = (string)($data['os_password'] ?? '');

        if ($osUser !== '' || $osPassword !== '') {
            $result = $this->nginxApply->installAndApplyWithCredentials($osUser, $osPassword);
        } else {
            $result = $this->nginxApply->apply();
        }
        return new DataResponse($result, !empty($result['ok']) ? Http::STATUS_OK : Http::STATUS_BAD_GATEWAY);
    }

    public function listDocs(): DataResponse {
        $lang = strtolower(trim((string)$this->request->getParam('lang', 'en')));
        $baseDir = dirname(__DIR__, 2) . '/docs';
        $docsDir = ($lang === 'ru' && is_dir($baseDir . '/ru')) ? ($baseDir . '/ru') : $baseDir;
        if (!is_dir($docsDir)) {
            return new DataResponse(['docs' => []]);
        }
        $priorityOrder = [
            'user-guide.md' => 1,
            'infrastructure-checklist.md' => 2,
            'deployment-and-testing.md' => 3,
            'nextcloud-ubuntu-22.04-setup.md' => 4,
            'architecture-spec.md' => 5,
            'ha-federation-architecture.md' => 6,
            'onlyoffice-federation-problem-analysis.md' => 7,
        ];
        $docs = [];
        foreach (glob($docsDir . '/*.md') ?: [] as $filePath) {
            $name = basename($filePath);
            $raw = (string)file_get_contents($filePath);
            $title = $name;
            if (preg_match('/^#\s+(.+)$/m', $raw, $m)) {
                $title = trim($m[1]);
            }
            $docs[] = [
                'name' => $name,
                'title' => $title,
                'size' => filesize($filePath) ?: 0,
                'order' => $priorityOrder[$name] ?? 99,
            ];
        }
        usort($docs, static fn (array $a, array $b) => $a['order'] <=> $b['order']);
        return new DataResponse(['docs' => $docs, 'lang' => $lang]);
    }

    #[NoCSRFRequired]
    public function getDoc(string $name): Response {
        if (!preg_match('/^[a-zA-Z0-9._-]+\.md$/', $name)) {
            return new DataResponse(['error' => 'Invalid document name'], Http::STATUS_BAD_REQUEST);
        }
        $lang = strtolower(trim((string)$this->request->getParam('lang', 'en')));
        $baseDir = dirname(__DIR__, 2) . '/docs';
        $filePath = ($lang === 'ru' && is_file($baseDir . '/ru/' . $name))
            ? ($baseDir . '/ru/' . $name)
            : ($baseDir . '/' . $name);
        if (!is_file($filePath)) {
            return new DataResponse(['error' => 'Document not found'], Http::STATUS_NOT_FOUND);
        }
        $raw = (string)file_get_contents($filePath);
        if ((int)$this->request->getParam('download', 0) === 1) {
            return new DataDownloadResponse($raw, $name, 'text/markdown; charset=utf-8');
        }
        $clean = preg_replace('/\A---\r?\n.*?\r?\n---\r?\n*/s', '', $raw) ?? $raw;
        $title = $name;
        if (preg_match('/^#\s+(.+)$/m', $clean, $m)) {
            $title = trim($m[1]);
        }
        return new DataResponse([
            'name' => $name,
            'title' => $title,
            'content' => $clean,
            'lang' => $lang,
        ]);
    }

    #[NoCSRFRequired]
    public function getDocAsset(string $file): Response {
        if (!preg_match('/^[a-zA-Z0-9._-]+\.(png|jpg|jpeg|webp|svg)$/i', $file)) {
            return new DataResponse(['error' => 'Invalid asset name'], Http::STATUS_BAD_REQUEST);
        }
        $filePath = dirname(__DIR__, 2) . '/docs/assets/' . $file;
        if (!is_file($filePath)) {
            return new DataResponse(['error' => 'Asset not found'], Http::STATUS_NOT_FOUND);
        }
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            default => 'application/octet-stream',
        };
        $resp = new DataDownloadResponse((string)file_get_contents($filePath), $file, $mime);
        $resp->addHeader('Content-Disposition', 'inline; filename="' . $file . '"');
        return $resp;
    }
}
