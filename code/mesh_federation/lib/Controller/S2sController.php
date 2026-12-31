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
use OCA\MeshFederation\Db\Node;
use OCA\MeshFederation\Db\NodeMapper;
use OCA\MeshFederation\Db\Resource;
use OCA\MeshFederation\Db\ResourceMapper;
use OCA\MeshFederation\Db\ResourcePeerMapper;
use OCA\MeshFederation\Db\Share;
use OCA\MeshFederation\Service\CryptoService;
use OCA\MeshFederation\Service\FailoverService;
use OCA\MeshFederation\Service\OnlyofficeService;
use OCA\MeshFederation\Service\ReplicationService;
use OCA\MeshFederation\Service\S2sClient;
use OCA\MeshFederation\Service\S2sDebugService;
use OCA\MeshFederation\Service\StorageService;
use OCA\MeshFederation\Service\TopologyService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\StreamResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

class S2sController extends Controller {
    /** @var array{http_status: int, reason: string, detail: string, skew_sec: ?int}|null */
    private ?array $lastAuthError = null;

    public function __construct(
        IRequest $request,
        private CryptoService $crypto,
        private TopologyService $topology,
        private ReplicationService $replication,
        private OnlyofficeService $onlyoffice,
        private FailoverService $failover,
        private StorageService $storage,
        private NodeMapper $nodeMapper,
        private LinkMapper $linkMapper,
        private ResourceMapper $resourceMapper,
        private ResourcePeerMapper $peerMapper,
        private IUserManager $userManager,
        private IGroupManager $groupManager,
        private ?S2sClient $s2sClient = null,
        private ?S2sDebugService $debug = null,
        private ?LoggerInterface $logger = null,
    ) {
        parent::__construct(Application::APP_ID, $request);
    }

    #[PublicPage]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function handshake(): DataResponse {
        $raw = file_get_contents('php://input') ?: '{}';
        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            return new DataResponse(['error' => 'Invalid JSON'], Http::STATUS_BAD_REQUEST);
        }

        $remoteIp = (string)$this->request->getRemoteAddress();
        if ($this->crypto->isHandshakeRateLimited($remoteIp)) {
            $this->recordHandshakeError('handshake_rate_limited', 'too many failed handshake attempts', 429, $remoteIp, $payload);
            return new DataResponse(['error' => 'Too many failed handshake attempts', 'reason' => 'handshake_rate_limited', 'server_time' => time()], 429);
        }

        $expectedToken = $this->crypto->getOrCreateBootstrapToken();
        $providedToken = (string)($payload['bootstrap_token'] ?? '');
        if ($this->crypto->isBootstrapTokenExpired()) {
            $this->crypto->checkAndRecordHandshakeFailure($remoteIp);
            $this->recordHandshakeError('handshake_token_expired', 'bootstrap token has expired', Http::STATUS_FORBIDDEN, $remoteIp, $payload);
            return new DataResponse(['error' => 'Bootstrap token has expired', 'reason' => 'handshake_token_expired', 'server_time' => time()], Http::STATUS_FORBIDDEN);
        }
        if ($expectedToken === '' || !hash_equals($expectedToken, $providedToken)) {
            $this->crypto->checkAndRecordHandshakeFailure($remoteIp);
            $this->recordHandshakeError('handshake_invalid_token', 'bootstrap token mismatch', Http::STATUS_FORBIDDEN, $remoteIp, $payload);
            return new DataResponse(['error' => 'Invalid bootstrap token', 'reason' => 'handshake_invalid_token', 'server_time' => time()], Http::STATUS_FORBIDDEN);
        }

        if (empty($payload['node_uid']) || empty($payload['public_key']) || empty($payload['base_url'])) {
            return new DataResponse(['error' => 'Missing peer identity fields'], Http::STATUS_BAD_REQUEST);
        }
        if (!$this->isValidHttpUrl((string)$payload['base_url'])) {
            return new DataResponse(['error' => 'Invalid base_url scheme or host'], Http::STATUS_BAD_REQUEST);
        }
        foreach (['ds_public_url', 'ds_internal_url'] as $urlField) {
            if (!empty($payload[$urlField]) && !$this->isValidHttpUrl((string)$payload[$urlField])) {
                return new DataResponse(['error' => 'Invalid ' . $urlField . ' scheme or host'], Http::STATUS_BAD_REQUEST);
            }
        }

        $peerNode = $this->topology->upsertRemoteNode($payload);
        $existingLink = $this->linkMapper->findByPeerUid($peerNode->getNodeUid());
        $mode = $existingLink !== null
            ? $existingLink->getConnectionMode()
            : (string)($payload['connection_mode'] ?? Link::MODE_PROXY);
        $allowDiscovery = $existingLink !== null ? $existingLink->getAllowDiscovery() : true;
        $allowedGroups = $existingLink !== null ? $existingLink->getAllowedGroupsList() : [];
        $this->topology->upsertLink($peerNode->getNodeUid(), $mode, $allowDiscovery, $allowedGroups, 'connected');

        $local = $this->topology->getLocalNode();
        return new DataResponse([
            'accepted' => true,
            'node' => $local->toPublicArray(),
        ]);
    }

    #[PublicPage]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function rotatePeerKey(): DataResponse {
        $raw = file_get_contents('php://input') ?: '{}';
        $sender = $this->verifySignedCaller($raw);
        if ($sender === null) {
            return $this->authErrorResponse();
        }
        $payload = json_decode($raw, true);
        $newPub = is_array($payload) ? trim((string)($payload['new_public_key'] ?? '')) : '';
        $decoded = base64_decode($newPub, true);
        if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return new DataResponse(['error' => 'Invalid Ed25519 public key'], Http::STATUS_BAD_REQUEST);
        }
        $sender->setPublicKey($newPub);
        $sender->setLastSeenAt(time());
        $this->nodeMapper->update($sender);
        return new DataResponse(['rotated' => true, 'node_uid' => $sender->getNodeUid()]);
    }

    #[PublicPage]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function relay(): DataResponse {
        $raw = file_get_contents('php://input') ?: '{}';
        $sender = $this->verifySignedCaller($raw);
        if ($sender === null) {
            return $this->authErrorResponse();
        }
        if ($this->linkMapper->findByPeerUid($sender->getNodeUid()) === null) {
            return new DataResponse(['error' => 'Sender is not a linked peer'], Http::STATUS_FORBIDDEN);
        }
        if ($this->s2sClient === null) {
            return new DataResponse(['error' => 'Relay client unavailable'], Http::STATUS_BAD_GATEWAY);
        }

        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            return new DataResponse(['error' => 'Invalid JSON'], Http::STATUS_BAD_REQUEST);
        }
        $targetUid = trim((string)($payload['target_node_uid'] ?? ''));
        $method = strtoupper(trim((string)($payload['method'] ?? 'POST')));
        $path = (string)($payload['path'] ?? '');
        $body = (string)($payload['body'] ?? '');
        $hops = (int)($payload['hops'] ?? 0);
        $signedHeaders = is_array($payload['signed_headers'] ?? null) ? $payload['signed_headers'] : [];

        if ($hops <= 0 || $hops > 3) {
            return new DataResponse(['error' => 'Relay hop limit exceeded'], Http::STATUS_BAD_REQUEST);
        }
        if (!in_array($method, ['GET', 'POST', 'PUT'], true)) {
            return new DataResponse(['error' => 'Unsupported relay HTTP method'], Http::STATUS_BAD_REQUEST);
        }
        $allowedPath = ($path === '/index.php/apps/mesh_federation/s2s/v1/health')
            || str_starts_with($path, '/index.php/apps/mesh_federation/s2s/v1/resources/');
        if (!$allowedPath || str_contains($path, '..') || str_contains($path, '/relay')) {
            return new DataResponse(['error' => 'Relay path not permitted'], Http::STATUS_FORBIDDEN);
        }
        if ($this->linkMapper->findByPeerUid($targetUid) === null) {
            return new DataResponse(['error' => 'Target node is not directly linked from this relay'], Http::STATUS_NOT_FOUND);
        }
        $targetNode = $this->nodeMapper->findByUid($targetUid);
        if ($targetNode === null || $targetNode->getIsLocal() || $targetUid === $sender->getNodeUid()) {
            return new DataResponse(['error' => 'Invalid relay target'], Http::STATUS_BAD_REQUEST);
        }

        try {
            $forwarded = $this->s2sClient->forwardSignedRequest($targetNode, $method, $path, $body, $signedHeaders, 12);
            $decoded = json_decode($forwarded['body'], true);
            return new DataResponse(is_array($decoded) ? $decoded : ['raw' => $forwarded['body']], $forwarded['status']);
        } catch (\Throwable $e) {
            return new DataResponse(['error' => 'Relay forwarding failed: ' . $e->getMessage()], Http::STATUS_BAD_GATEWAY);
        }
    }

    #[PublicPage]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function health(): DataResponse {
        $sender = $this->verifySignedCaller('');
        if ($sender === null) {
            return $this->authErrorResponse();
        }
        $local = $this->topology->getLocalNode();
        $now = time();
        return new DataResponse([
            'status' => 'ok',
            'node_uid' => $local->getNodeUid(),
            'display_name' => $local->getDisplayName(),
            'time' => $now,
            'server_time' => $now,
        ]);
    }

    #[PublicPage]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function requestSession(string $resourceUid): DataResponse {
        $raw = file_get_contents('php://input') ?: '{}';
        $sender = $this->verifySignedCaller($raw);
        if ($sender === null) {
            return $this->authErrorResponse();
        }

        $payload = json_decode($raw, true) ?: [];
        $resource = $this->resourceMapper->findByUid($resourceUid);
        if ($resource === null) {
            return new DataResponse(['error' => 'Resource not found'], Http::STATUS_NOT_FOUND);
        }

        $local = $this->topology->getLocalNode();
        if ($resource->getActiveMasterUid() !== $local->getNodeUid()) {
            return new DataResponse([
                'error' => 'This node is not the active master',
                'active_master_uid' => $resource->getActiveMasterUid(),
                'epoch' => $resource->getEpoch(),
            ], Http::STATUS_CONFLICT);
        }

        // Enforce permissions authoritatively on the Master node using mf_shares
        $rawUserId = (string)($payload['viewer_raw_user_id'] ?? '');
        $groups = is_array($payload['viewer_groups'] ?? null) ? $payload['viewer_groups'] : [];
        $perms = $this->onlyoffice->resolveUserPermissions($resource, $sender->getNodeUid(), $rawUserId, $groups);
        if (($perms & Share::PERM_READ) === 0) {
            return new DataResponse(['error' => 'Permission denied on master node'], Http::STATUS_FORBIDDEN);
        }

        $canWrite = ($perms & Share::PERM_WRITE) === Share::PERM_WRITE;
        $displayName = (string)($payload['viewer_display_name'] ?? $rawUserId);
        $viewerLang = (string)($payload['viewer_lang'] ?? 'en');

        $session = $this->onlyoffice->buildMasterEditorConfig(
            $resource,
            $rawUserId,
            $displayName,
            $sender->getNodeUid(),
            $canWrite,
            $viewerLang
        );
        return new DataResponse($session);
    }

    #[PublicPage]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function requestForceSave(string $resourceUid): DataResponse {
        $raw = file_get_contents('php://input') ?: '{}';
        $sender = $this->verifySignedCaller($raw);
        if ($sender === null) {
            return $this->authErrorResponse();
        }
        if ($this->resourceMapper->findByUid($resourceUid) !== null && !$this->isResourceParticipant($resourceUid, $sender->getNodeUid())) {
            return new DataResponse(['error' => 'Sender is not a participant of this resource'], Http::STATUS_FORBIDDEN);
        }

        try {
            return new DataResponse($this->onlyoffice->triggerForceSave($resourceUid));
        } catch (\Throwable $e) {
            return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_GATEWAY);
        }
    }

    #[PublicPage]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function receiveShareInvite(string $resourceUid): DataResponse {
        $raw = file_get_contents('php://input') ?: '{}';
        $sender = $this->verifySignedCaller($raw);
        if ($sender === null) {
            return $this->authErrorResponse();
        }
        if ($this->linkMapper->findByPeerUid($sender->getNodeUid()) === null) {
            return new DataResponse(['error' => 'Sender is not a linked peer'], Http::STATUS_FORBIDDEN);
        }

        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            return new DataResponse(['error' => 'Invalid JSON'], Http::STATUS_BAD_REQUEST);
        }

        $res = $this->replication->acceptShareInvite($sender->getNodeUid(), $payload);
        $isPullQueued = $res->getState() === Resource::STATE_SYNCING;
        if ($isPullQueued) {
            $this->scheduleBackgroundQueueDrain();
        }
        return new DataResponse([
            'accepted' => true,
            'status' => $isPullQueued ? 'pull_queued' : 'applied',
            'resource' => $res->toArray(),
        ]);
    }

    #[PublicPage]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function receiveUnshare(string $resourceUid): DataResponse {
        $raw = file_get_contents('php://input') ?: '{}';
        $sender = $this->verifySignedCaller($raw);
        if ($sender === null) {
            return $this->authErrorResponse();
        }
        if ($this->resourceMapper->findByUid($resourceUid) !== null && !$this->isResourceParticipant($resourceUid, $sender->getNodeUid())) {
            return new DataResponse(['error' => 'Sender is not a participant of this resource'], Http::STATUS_FORBIDDEN);
        }

        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            return new DataResponse(['error' => 'Invalid JSON'], Http::STATUS_BAD_REQUEST);
        }

        $targetNodeUid = trim((string)($payload['target_node_uid'] ?? ''));
        $principalType = (string)($payload['principal_type'] ?? 'user');
        $principalId = trim((string)($payload['principal_id'] ?? ''));
        $actorUser = (string)($payload['actor_user'] ?? 's2s');
        if ($targetNodeUid === '' || $principalId === '') {
            return new DataResponse(['error' => 'target_node_uid and principal_id are required'], Http::STATUS_BAD_REQUEST);
        }

        $resp = $this->replication->unshareResource($resourceUid, $actorUser, $targetNodeUid, $principalType, $principalId, false);
        return new DataResponse($resp);
    }

    #[PublicPage]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function receiveDeleteResource(string $resourceUid): DataResponse {
        $raw = file_get_contents('php://input') ?: '{}';
        $sender = $this->verifySignedCaller($raw);
        if ($sender === null) {
            return $this->authErrorResponse();
        }
        if ($this->resourceMapper->findByUid($resourceUid) !== null && !$this->isResourceParticipant($resourceUid, $sender->getNodeUid())) {
            return new DataResponse(['error' => 'Sender is not a participant of this resource'], Http::STATUS_FORBIDDEN);
        }

        $payload = json_decode($raw, true);
        $actorUser = is_array($payload) ? (string)($payload['actor_user'] ?? 's2s') : 's2s';
        $resp = $this->replication->deleteResource($resourceUid, $actorUser, false);
        return new DataResponse($resp);
    }

    #[PublicPage]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function receiveReplication(string $resourceUid): DataResponse {
        $raw = file_get_contents('php://input') ?: '{}';
        $sender = $this->verifySignedCaller($raw);
        if ($sender === null) {
            return $this->authErrorResponse();
        }
        if ($this->resourceMapper->findByUid($resourceUid) !== null && !$this->isResourceParticipant($resourceUid, $sender->getNodeUid())) {
            return new DataResponse(['error' => 'Sender is not a participant of this resource'], Http::STATUS_FORBIDDEN);
        }

        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            return new DataResponse(['error' => 'Invalid JSON'], Http::STATUS_BAD_REQUEST);
        }

        $result = $this->replication->applyIncomingReplication($sender->getNodeUid(), $resourceUid, $payload);
        if (($result['status'] ?? '') === 'pull_queued') {
            $this->scheduleBackgroundQueueDrain();
        }
        return new DataResponse($result);
    }

    #[PublicPage]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function receiveReplicationAck(string $resourceUid): DataResponse {
        $raw = file_get_contents('php://input') ?: '{}';
        $sender = $this->verifySignedCaller($raw);
        if ($sender === null) {
            return $this->authErrorResponse();
        }
        if ($this->resourceMapper->findByUid($resourceUid) !== null && !$this->isResourceParticipant($resourceUid, $sender->getNodeUid())) {
            return new DataResponse(['error' => 'Sender is not a participant of this resource'], Http::STATUS_FORBIDDEN);
        }

        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            return new DataResponse(['error' => 'Invalid JSON'], Http::STATUS_BAD_REQUEST);
        }

        return new DataResponse($this->replication->recordPeerPullAck($sender->getNodeUid(), $resourceUid, $payload));
    }

    #[PublicPage]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function pullReplication(string $resourceUid): StreamResponse|DataDownloadResponse|DataResponse {
        $sender = $this->verifySignedCaller('');
        if ($sender === null) {
            return $this->authErrorResponse();
        }
        $resource = $this->resourceMapper->findByUid($resourceUid);
        if ($resource === null) {
            return new DataResponse(['error' => 'Resource not found'], Http::STATUS_NOT_FOUND);
        }
        if (!$this->isResourceParticipant($resourceUid, $sender->getNodeUid())) {
            return new DataResponse(['error' => 'Sender is not a participant of this resource'], Http::STATUS_FORBIDDEN);
        }
        @set_time_limit(0);
        $range = (string)$this->request->getHeader('Range');
        return $this->storage->buildDownloadResponse($resource->getOwnerUser(), $resource->getLocalPath(), $resource->getLocalFileId(), $range);
    }

    private function scheduleBackgroundQueueDrain(): void {
        $replication = $this->replication;
        register_shutdown_function(static function () use ($replication): void {
            if (function_exists('fastcgi_finish_request')) {
                @fastcgi_finish_request();
            }
            @ignore_user_abort(true);
            @set_time_limit(0);
            try {
                $replication->processReplicationQueue(5);
            } catch (\Throwable) {
                // Retry continues via SyncQueueJob
            }
        });
    }

    #[PublicPage]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function failoverVote(string $resourceUid): DataResponse {
        $raw = file_get_contents('php://input') ?: '{}';
        $sender = $this->verifySignedCaller($raw);
        if ($sender === null) {
            return $this->authErrorResponse();
        }
        if ($this->resourceMapper->findByUid($resourceUid) !== null && !$this->isResourceParticipant($resourceUid, $sender->getNodeUid())) {
            return new DataResponse(['error' => 'Sender is not a participant of this resource'], Http::STATUS_FORBIDDEN);
        }
        $payload = json_decode($raw, true) ?: [];
        return new DataResponse($this->failover->handleFailoverVote($sender->getNodeUid(), $resourceUid, $payload));
    }

    #[PublicPage]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function notifyMasterChange(string $resourceUid): DataResponse {
        $raw = file_get_contents('php://input') ?: '{}';
        $sender = $this->verifySignedCaller($raw);
        if ($sender === null) {
            return $this->authErrorResponse();
        }
        if ($this->resourceMapper->findByUid($resourceUid) !== null && !$this->isResourceParticipant($resourceUid, $sender->getNodeUid())) {
            return new DataResponse(['error' => 'Sender is not a participant of this resource'], Http::STATUS_FORBIDDEN);
        }
        $payload = json_decode($raw, true) ?: [];

        if (!empty($payload['request_takeover'])) {
            $resource = $this->resourceMapper->findByUid($resourceUid);
            if ($resource === null) {
                return new DataResponse(['error' => 'Resource not found'], Http::STATUS_NOT_FOUND);
            }
            $res = $this->failover->promoteLocalToMaster($resource, (int)($payload['proposed_epoch'] ?? ($resource->getEpoch() + 1)), 's2s-election');
            return new DataResponse($res);
        }

        $newMasterUid = (string)($payload['active_master_uid'] ?? $sender->getNodeUid());
        $newEpoch = (int)($payload['epoch'] ?? 0);
        return new DataResponse($this->failover->applyMasterAnnouncement($resourceUid, $newMasterUid, $newEpoch, 's2s-announce'));
    }

    #[PublicPage]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function discoverPrincipals(): DataResponse {
        $sender = $this->verifySignedCaller('');
        if ($sender === null) {
            return $this->authErrorResponse();
        }

        $link = $this->linkMapper->findByPeerUid($sender->getNodeUid());
        if ($link === null || !$link->getAllowDiscovery()) {
            return new DataResponse([
                'users' => [],
                'groups' => [],
                'scoped' => true,
                'discovery_enabled' => false,
            ]);
        }

        // Granular discovery: if allowed_groups is non-empty, return ONLY users & groups in those groups
        $allowedGroups = $link->getAllowedGroupsList();
        $usersOut = [];
        $groupsOut = [];

        if (!empty($allowedGroups)) {
            foreach ($allowedGroups as $gid) {
                $group = $this->topology->resolveGroup((string)$gid);
                if ($group === null) {
                    continue;
                }
                $canonicalGid = $group->getGID();
                $disp = trim((string)$group->getDisplayName());
                $groupsOut[$canonicalGid] = [
                    'id' => $canonicalGid,
                    'display_name' => $disp !== '' ? $disp : $canonicalGid,
                ];
                foreach ($group->getUsers() as $u) {
                    $uid = $u->getUID();
                    $uDisp = trim((string)$u->getDisplayName());
                    $usersOut[$uid] = [
                        'id' => $uid,
                        'display_name' => $uDisp !== '' ? $uDisp : $uid,
                    ];
                }
            }
            $usersOut = array_values($usersOut);
            $groupsOut = array_values($groupsOut);
        } else {
            $local = $this->topology->listLocalPrincipals(500);
            $usersOut = $local['users'];
            $groupsOut = $local['groups'];
        }

        return new DataResponse([
            'users' => $usersOut,
            'groups' => $groupsOut,
            'scoped' => !empty($allowedGroups),
            'discovery_enabled' => true,
        ]);
    }

    private function isResourceParticipant(string $resourceUid, string $nodeUid): bool {
        return $this->peerMapper->findOne($resourceUid, $nodeUid) !== null;
    }

    private function isValidHttpUrl(string $url): bool {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $scheme = strtolower((string)(parse_url($url, PHP_URL_SCHEME) ?? ''));
        $host = (string)(parse_url($url, PHP_URL_HOST) ?? '');
        return in_array($scheme, ['http', 'https'], true) && $host !== '';
    }

    private function recordHandshakeError(string $reason, string $detail, int $status, string $remoteIp, array $payload): void {
        $this->debug?->record([
            'dir' => 'IN',
            'peer_uid' => (string)($payload['node_uid'] ?? ''),
            'peer_name' => (string)($payload['display_name'] ?? ''),
            'method' => 'POST',
            'path' => '/s2s/v1/handshake',
            'http_status' => $status,
            'reason' => $reason,
            'detail' => $detail,
            'remote_ip' => $remoteIp,
        ]);
    }

    private function authErrorResponse(): DataResponse {
        $err = $this->lastAuthError ?? [
            'http_status' => Http::STATUS_FORBIDDEN,
            'reason' => 'invalid_signature',
            'detail' => 'S2S signature verification failed',
            'skew_sec' => null,
        ];
        $message = $err['reason'] === 'nonce_db_error'
            ? 'S2S nonce storage temporarily unavailable'
            : 'Invalid S2S signature';
        return new DataResponse([
            'error' => $message,
            'reason' => $err['reason'],
            'detail' => $err['detail'],
            'skew_sec' => $err['skew_sec'],
            'server_time' => time(),
        ], $err['http_status']);
    }

    private function verifySignedCaller(string $body): ?Node {
        $this->lastAuthError = null;
        $nodeUid = trim((string)$this->request->getHeader('X-MF-Node-Id'));
        $timestamp = trim((string)$this->request->getHeader('X-MF-Timestamp'));
        $nonce = trim((string)$this->request->getHeader('X-MF-Nonce'));
        $signature = trim((string)$this->request->getHeader('X-MF-Signature'));
        $requestUri = parse_url($this->request->getRequestUri(), PHP_URL_PATH) ?: '';
        $method = $this->request->getMethod();
        $remoteIp = (string)$this->request->getRemoteAddress();

        if ($nodeUid === '') {
            $missing = ['X-MF-Node-Id'];
            if ($timestamp === '') $missing[] = 'X-MF-Timestamp';
            if ($nonce === '') $missing[] = 'X-MF-Nonce';
            if ($signature === '') $missing[] = 'X-MF-Signature';
            $this->lastAuthError = [
                'http_status' => Http::STATUS_FORBIDDEN,
                'reason' => 'missing_headers',
                'detail' => 'missing: ' . implode(', ', $missing),
                'skew_sec' => null,
            ];
            $this->debug?->record([
                'dir' => 'IN',
                'method' => $method,
                'path' => $requestUri,
                'http_status' => Http::STATUS_FORBIDDEN,
                'reason' => 'missing_headers',
                'detail' => $this->lastAuthError['detail'],
                'remote_ip' => $remoteIp,
            ]);
            if ($this->debug === null && $this->logger !== null) {
                $this->logger->warning('S2S IN rejected: missing_headers ' . $this->lastAuthError['detail'], ['app' => Application::APP_ID]);
            }
            return null;
        }

        $node = $this->nodeMapper->findByUid($nodeUid);
        if ($node === null || $node->getIsLocal()) {
            $this->lastAuthError = [
                'http_status' => Http::STATUS_FORBIDDEN,
                'reason' => 'unknown_node',
                'detail' => $node === null
                    ? 'node_uid not registered locally: ' . substr($nodeUid, 0, 64)
                    : 'caller node_uid matches local node',
                'skew_sec' => null,
            ];
            $this->debug?->record([
                'dir' => 'IN',
                'peer_uid' => $nodeUid,
                'method' => $method,
                'path' => $requestUri,
                'http_status' => Http::STATUS_FORBIDDEN,
                'reason' => 'unknown_node',
                'detail' => $this->lastAuthError['detail'],
                'remote_ip' => $remoteIp,
            ]);
            if ($this->debug === null && $this->logger !== null) {
                $this->logger->warning('S2S IN rejected: unknown_node ' . $nodeUid, ['app' => Application::APP_ID]);
            }
            return null;
        }

        $res = $this->crypto->verifyS2sSignatureWithReason(
            $nodeUid,
            $node->getPublicKey(),
            $method,
            $requestUri,
            $timestamp,
            $nonce,
            $body,
            $signature
        );

        if (!$res['ok']) {
            $httpStatus = $res['reason'] === 'nonce_db_error' ? 503 : Http::STATUS_FORBIDDEN;
            $this->lastAuthError = [
                'http_status' => $httpStatus,
                'reason' => $res['reason'],
                'detail' => $res['detail'],
                'skew_sec' => $res['skew_sec'],
            ];
            $this->debug?->record([
                'dir' => 'IN',
                'peer_uid' => $nodeUid,
                'peer_name' => $node->getDisplayName(),
                'method' => $method,
                'path' => $requestUri,
                'http_status' => $httpStatus,
                'reason' => $res['reason'],
                'detail' => $res['detail'],
                'remote_ip' => $remoteIp,
                'skew_sec' => $res['skew_sec'],
            ]);
            $this->debug?->recordPeerDiagnostic($nodeUid, [
                'ok' => false,
                'http_status' => $httpStatus,
                'reason' => $res['reason'],
                'detail' => $res['detail'],
                'skew_sec' => $res['skew_sec'],
                'source' => 's2s_in',
            ]);
            if ($this->debug === null && $this->logger !== null) {
                $this->logger->warning('S2S IN rejected: ' . $res['reason'] . ' ' . $res['detail'], ['app' => Application::APP_ID]);
            }
            return null;
        }

        $driftWarn = $res['skew_sec'] !== null && abs($res['skew_sec']) > S2sDebugService::CLOCK_WARN_SECONDS;
        $this->debug?->record([
            'dir' => 'IN',
            'peer_uid' => $nodeUid,
            'peer_name' => $node->getDisplayName(),
            'method' => $method,
            'path' => $requestUri,
            'http_status' => Http::STATUS_OK,
            'reason' => $driftWarn ? 'clock_drift' : 'ok',
            'detail' => $driftWarn ? sprintf('skew=%+ds', $res['skew_sec']) : '',
            'remote_ip' => $remoteIp,
            'skew_sec' => $res['skew_sec'],
        ]);
        if ($this->debug !== null) {
            $prevDiag = $this->debug->getPeerDiagnostics()[$nodeUid] ?? null;
            $hadError = is_array($prevDiag) && empty($prevDiag['ok']);
            if ($hadError || $driftWarn) {
                $this->debug->recordPeerDiagnostic($nodeUid, [
                    'ok' => true,
                    'http_status' => Http::STATUS_OK,
                    'reason' => $driftWarn ? 'clock_drift' : 'ok',
                    'detail' => $driftWarn ? sprintf('skew=%+ds', $res['skew_sec']) : '',
                    'skew_sec' => $res['skew_sec'],
                    'source' => 's2s_in',
                ]);
            }
        }

        $node->setStatus('online');
        $node->setLastSeenAt(time());
        $this->nodeMapper->update($node);
        return $node;
    }
}
