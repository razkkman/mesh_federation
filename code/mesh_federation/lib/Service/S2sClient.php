<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 razkkman (https://github.com/razkkman/mesh_federation)
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\MeshFederation\Service;

use OCA\MeshFederation\AppInfo\Application;
use OCA\MeshFederation\Db\LinkMapper;
use OCA\MeshFederation\Db\Node;
use OCA\MeshFederation\Db\NodeMapper;
use OCP\Http\Client\IClientService;
use OCP\IConfig;
use RuntimeException;

class S2sClient {
    public function __construct(
        private IClientService $clientService,
        private CryptoService $crypto,
        private NodeMapper $nodeMapper,
        private ?LinkMapper $linkMapper = null,
        private ?IConfig $config = null,
        private ?S2sDebugService $debug = null,
    ) {}

    /**
     * Perform a signed JSON S2S request to a peer node.
     */
    public function requestJson(
        Node $targetNode,
        string $method,
        string $relativePath,
        array $payload = [],
        int $timeout = 8,
        bool $allowRelay = true,
    ): array {
        $localNode = $this->nodeMapper->findLocal();
        if ($localNode === null) {
            throw new RuntimeException('Local node is not initialized.');
        }

        $baseUrl = rtrim($targetNode->getBaseUrl(), '/');
        $fullPath = '/index.php/apps/mesh_federation' . $relativePath;
        $url = $baseUrl . $fullPath;

        $body = '';
        if ($method !== 'GET' && !empty($payload)) {
            $body = (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } elseif ($method !== 'GET') {
            $body = '{}';
        }

        $signHeaders = $this->crypto->signS2sRequest($localNode->getNodeUid(), $method, $fullPath, $body);
        $headers = array_merge($signHeaders, [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ]);

        $hasDirectLink = $this->linkMapper === null || $this->linkMapper->findByPeerUid($targetNode->getNodeUid()) !== null;
        if ($hasDirectLink || !$allowRelay) {
            $startedAt = microtime(true);
            $rawBody = null;
            $status = 0;
            try {
                $client = $this->clientService->newClient();
                $options = [
                    'headers' => $headers,
                    'timeout' => $timeout,
                    'connect_timeout' => min(4, $timeout),
                    'verify' => !$this->crypto->isAllowInsecureTls(),
                ];
                if ($method !== 'GET') {
                    $options['body'] = $body;
                }

                $response = match (strtoupper($method)) {
                    'GET' => $client->get($url, $options),
                    'POST' => $client->post($url, $options),
                    'PUT' => $client->put($url, $options),
                    default => throw new RuntimeException('Unsupported HTTP method: ' . $method),
                };

                $status = $response->getStatusCode();
                $rawBody = $response->getBody();
                $decoded = json_decode($rawBody, true);
                $latencyMs = (int)round((microtime(true) - $startedAt) * 1000);

                if ($status >= 400) {
                    $errReason = is_array($decoded) ? trim((string)($decoded['reason'] ?? '')) : '';
                    $errDetail = is_array($decoded) ? trim((string)($decoded['detail'] ?? '')) : '';
                    $errMsg = is_array($decoded) ? (string)($decoded['error'] ?? $rawBody) : $rawBody;
                    $remoteTime = (is_array($decoded) && isset($decoded['server_time']) && is_numeric($decoded['server_time']))
                        ? (int)$decoded['server_time']
                        : null;
                    $skewSec = (is_array($decoded) && isset($decoded['skew_sec']) && is_numeric($decoded['skew_sec']))
                        ? (int)$decoded['skew_sec']
                        : ($remoteTime !== null ? ($remoteTime - time()) : null);
                    $this->debug?->record([
                        'dir' => 'OUT',
                        'peer_uid' => $targetNode->getNodeUid(),
                        'peer_name' => $targetNode->getDisplayName(),
                        'method' => $method,
                        'path' => $relativePath,
                        'http_status' => $status,
                        'latency_ms' => $latencyMs,
                        'reason' => $errReason !== '' ? $errReason : ('http_' . $status),
                        'detail' => $errDetail !== '' ? $errDetail : $errMsg,
                        'skew_sec' => $skewSec,
                    ]);
                    $formatted = $errReason !== ''
                        ? sprintf('S2S %s %s failed (%d) [%s]: %s', $method, $url, $status, $errReason, $errDetail !== '' ? $errDetail : $errMsg)
                        : sprintf('S2S %s %s failed (%d): %s', $method, $url, $status, $errMsg);
                    throw new RuntimeException($formatted, $status);
                }

                $remoteTime = (is_array($decoded) && isset($decoded['server_time']) && is_numeric($decoded['server_time']))
                    ? (int)$decoded['server_time']
                    : ((is_array($decoded) && isset($decoded['time']) && is_numeric($decoded['time'])) ? (int)$decoded['time'] : null);
                $skewSec = $remoteTime !== null ? ($remoteTime - time()) : null;
                $this->debug?->record([
                    'dir' => 'OUT',
                    'peer_uid' => $targetNode->getNodeUid(),
                    'peer_name' => $targetNode->getDisplayName(),
                    'method' => $method,
                    'path' => $relativePath,
                    'http_status' => $status,
                    'latency_ms' => $latencyMs,
                    'reason' => ($skewSec !== null && abs($skewSec) > S2sDebugService::CLOCK_WARN_SECONDS) ? 'clock_drift' : 'ok',
                    'detail' => ($skewSec !== null && abs($skewSec) > S2sDebugService::CLOCK_WARN_SECONDS) ? sprintf('skew=%+ds', $skewSec) : '',
                    'skew_sec' => $skewSec,
                ]);

                return is_array($decoded) ? $decoded : ['raw' => $rawBody];
            } catch (\Throwable $e) {
                if ($status < 400) {
                    $latencyMs = (int)round((microtime(true) - $startedAt) * 1000);
                    $info = $this->debug !== null
                        ? $this->debug->classifyError($e, $status, $rawBody)
                        : ['http_status' => $status, 'reason' => 'network_error', 'detail' => $e->getMessage(), 'skew_sec' => null];
                    $this->debug?->record([
                        'dir' => 'OUT',
                        'peer_uid' => $targetNode->getNodeUid(),
                        'peer_name' => $targetNode->getDisplayName(),
                        'method' => $method,
                        'path' => $relativePath,
                        'http_status' => $info['http_status'],
                        'latency_ms' => $latencyMs,
                        'reason' => $info['reason'],
                        'detail' => $info['detail'],
                        'skew_sec' => $info['skew_sec'],
                    ]);
                }
                if (!$allowRelay || (int)$e->getCode() > 0 || $this->linkMapper === null) {
                    throw $e;
                }
                return $this->sendViaRelay($localNode, $targetNode, $method, $fullPath, $body, $timeout, $e);
            }
        }

        return $this->sendViaRelay($localNode, $targetNode, $method, $fullPath, $body, $timeout);
    }

    /**
     * Forward an already-signed inner S2S request verbatim on behalf of an origin peer (transitive partial-mesh relay).
     *
     * @return array{status: int, body: string}
     */
    public function forwardSignedRequest(
        Node $targetNode,
        string $method,
        string $fullPath,
        string $body,
        array $signedHeaders,
        int $timeout = 12,
    ): array {
        $url = rtrim($targetNode->getBaseUrl(), '/') . $fullPath;
        $headers = [
            'X-MF-Node-Id' => (string)($signedHeaders['X-MF-Node-Id'] ?? ''),
            'X-MF-Timestamp' => (string)($signedHeaders['X-MF-Timestamp'] ?? ''),
            'X-MF-Nonce' => (string)($signedHeaders['X-MF-Nonce'] ?? ''),
            'X-MF-Signature' => (string)($signedHeaders['X-MF-Signature'] ?? ''),
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
        $client = $this->clientService->newClient();
        $options = [
            'headers' => $headers,
            'timeout' => $timeout,
            'connect_timeout' => min(4, $timeout),
            'verify' => !$this->crypto->isAllowInsecureTls(),
        ];
        if (strtoupper($method) !== 'GET') {
            $options['body'] = $body;
        }
        $response = match (strtoupper($method)) {
            'GET' => $client->get($url, $options),
            'POST' => $client->post($url, $options),
            'PUT' => $client->put($url, $options),
            default => throw new RuntimeException('Unsupported relay method: ' . $method, 400),
        };
        return [
            'status' => $response->getStatusCode(),
            'body' => $response->getBody(),
        ];
    }

    private function sendViaRelay(
        Node $localNode,
        Node $targetNode,
        string $method,
        string $fullPath,
        string $body,
        int $timeout,
        ?\Throwable $directErr = null,
    ): array {
        if ($this->linkMapper === null) {
            throw $directErr ?? new RuntimeException('No direct link or relay available for ' . $targetNode->getNodeUid());
        }
        $lastErr = $directErr;
        foreach ($this->linkMapper->findAll() as $link) {
            $relayUid = $link->getPeerNodeUid();
            if ($relayUid === $localNode->getNodeUid() || $relayUid === $targetNode->getNodeUid()) {
                continue;
            }
            $relayNode = $this->nodeMapper->findByUid($relayUid);
            if ($relayNode === null || $relayNode->getStatus() === 'offline') {
                continue;
            }
            try {
                // Always sign a fresh nonce/timestamp for the inner relayed request so a timed-out
                // direct attempt that already reached the target does not trigger replay_nonce.
                $freshInnerHeaders = $this->crypto->signS2sRequest($localNode->getNodeUid(), $method, $fullPath, $body);
                $relayPayload = [
                    'target_node_uid' => $targetNode->getNodeUid(),
                    'method' => strtoupper($method),
                    'path' => $fullPath,
                    'body' => $body,
                    'hops' => 3,
                    'signed_headers' => $freshInnerHeaders,
                ];
                return $this->requestJson($relayNode, 'POST', '/s2s/v1/relay', $relayPayload, max(10, $timeout + 4), false);
            } catch (\Throwable $e) {
                $lastErr = $e;
            }
        }
        throw $lastErr ?? new RuntimeException('Target peer unreachable directly and via relay: ' . $targetNode->getNodeUid());
    }

    /**
     * Download binary content from a peer via signed GET S2S endpoint.
     */
    public function downloadBinary(Node $targetNode, string $relativePath, int $timeout = 20): string {
        $localNode = $this->nodeMapper->findLocal();
        if ($localNode === null) {
            throw new RuntimeException('Local node is not initialized.');
        }

        $baseUrl = rtrim($targetNode->getBaseUrl(), '/');
        $fullPath = '/index.php/apps/mesh_federation' . $relativePath;
        $url = $baseUrl . $fullPath;

        $signHeaders = $this->crypto->signS2sRequest($localNode->getNodeUid(), 'GET', $fullPath, '');
        $client = $this->clientService->newClient();
        $response = $client->get($url, [
            'headers' => $signHeaders,
            'timeout' => $timeout,
            'connect_timeout' => 5,
            'verify' => !$this->crypto->isAllowInsecureTls(),
        ]);

        if ($response->getStatusCode() >= 400) {
            throw new RuntimeException('Failed to pull binary from peer: HTTP ' . $response->getStatusCode(), $response->getStatusCode());
        }

        return $response->getBody();
    }

    /**
     * Resolve directory for large streaming pull temporary files (avoids small tmpfs /tmp when configured).
     */
    public function resolveTempDir(): string {
        if ($this->config !== null) {
            $configured = trim((string)$this->config->getAppValue(Application::APP_ID, 'pull_temp_dir', ''));
            if ($configured !== '' && (is_dir($configured) || @mkdir($configured, 0770, true))) {
                return rtrim($configured, '/');
            }
            $dataDir = trim((string)$this->config->getSystemValue('datadirectory', ''));
            if ($dataDir !== '') {
                $fallback = rtrim($dataDir, '/') . '/mf-tmp';
                if (is_dir($fallback) || @mkdir($fallback, 0770, true)) {
                    return $fallback;
                }
            }
        }
        return sys_get_temp_dir();
    }

    /**
     * Stream a remote file from a peer directly to a temporary file on disk with free-space check and HTTP Range resume.
     */
    public function downloadToTempFile(Node $targetNode, string $relativePath, int $timeout = 3600, int $expectedSize = 0): string {
        $localNode = $this->nodeMapper->findLocal();
        if ($localNode === null) {
            throw new RuntimeException('Local node is not initialized.');
        }

        $tmpDir = $this->resolveTempDir();
        if ($expectedSize > 0 && function_exists('disk_free_space')) {
            $free = @disk_free_space($tmpDir);
            if ($free !== false && $free < ($expectedSize * 1.1)) {
                throw new RuntimeException(sprintf('Insufficient disk space in %s: need %d bytes, available %d bytes.', $tmpDir, (int)($expectedSize * 1.1), (int)$free));
            }
        }

        $baseUrl = rtrim($targetNode->getBaseUrl(), '/');
        $fullPath = '/index.php/apps/mesh_federation' . $relativePath;
        $url = $baseUrl . $fullPath;

        $tmpPath = tempnam($tmpDir, 'mf_pull_');
        if ($tmpPath === false) {
            throw new RuntimeException('Failed to allocate temporary file for streaming transfer in ' . $tmpDir);
        }

        $maxAttempts = 3;
        $lastError = null;
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $offset = file_exists($tmpPath) ? (int)filesize($tmpPath) : 0;
            $signHeaders = $this->crypto->signS2sRequest($localNode->getNodeUid(), 'GET', $fullPath, '');
            if ($offset > 0) {
                $signHeaders['Range'] = 'bytes=' . $offset . '-';
            }
            $partPath = $offset > 0 ? ($tmpPath . '.part') : $tmpPath;
            try {
                $client = $this->clientService->newClient();
                $response = $client->get($url, [
                    'headers' => $signHeaders,
                    'sink' => $partPath,
                    'timeout' => $timeout,
                    'connect_timeout' => 10,
                    'verify' => !$this->crypto->isAllowInsecureTls(),
                ]);
                $status = $response->getStatusCode();
                if ($status >= 400 && $status !== 416) {
                    $this->debug?->record([
                        'dir' => 'OUT',
                        'peer_uid' => $targetNode->getNodeUid(),
                        'peer_name' => $targetNode->getDisplayName(),
                        'method' => 'GET',
                        'path' => $relativePath,
                        'http_status' => $status,
                        'reason' => 'http_' . $status,
                        'detail' => sprintf('streaming pull failed (attempt %d/%d)', $attempt, $maxAttempts),
                    ]);
                    throw new RuntimeException('Failed to stream binary from peer: HTTP ' . $status, $status);
                }
                if ($offset > 0) {
                    if ($status === 206 && file_exists($partPath)) {
                        $in = fopen($partPath, 'rb');
                        $out = fopen($tmpPath, 'ab');
                        if ($in !== false && $out !== false) {
                            stream_copy_to_stream($in, $out);
                        }
                        if (is_resource($in)) @fclose($in);
                        if (is_resource($out)) @fclose($out);
                        @unlink($partPath);
                    } elseif ($status === 200 && file_exists($partPath)) {
                        @rename($partPath, $tmpPath);
                    } elseif ($status === 416) {
                        @unlink($partPath);
                    }
                }
                if ($expectedSize > 0 && (int)filesize($tmpPath) < $expectedSize && $attempt < $maxAttempts) {
                    continue;
                }
                return $tmpPath;
            } catch (\Throwable $e) {
                $lastError = $e;
                if ((int)$e->getCode() === 0 && $this->debug !== null) {
                    $info = $this->debug->classifyError($e, 0);
                    $this->debug->record([
                        'dir' => 'OUT',
                        'peer_uid' => $targetNode->getNodeUid(),
                        'peer_name' => $targetNode->getDisplayName(),
                        'method' => 'GET',
                        'path' => $relativePath,
                        'http_status' => 0,
                        'reason' => $info['reason'],
                        'detail' => sprintf('attempt %d/%d: %s', $attempt, $maxAttempts, $info['detail']),
                    ]);
                }
                if ($offset > 0 && file_exists($partPath)) {
                    $in = @fopen($partPath, 'rb');
                    $out = @fopen($tmpPath, 'ab');
                    if ($in !== false && $out !== false) {
                        stream_copy_to_stream($in, $out);
                    }
                    if (is_resource($in)) @fclose($in);
                    if (is_resource($out)) @fclose($out);
                    @unlink($partPath);
                }
                if ((int)$e->getCode() >= 400 && (int)$e->getCode() < 500) {
                    break;
                }
            }
        }
        @unlink($tmpPath);
        throw $lastError ?? new RuntimeException('Streaming transfer failed.');
    }

    /**
     * Unsigned bootstrap handshake (protected by target bootstrap token).
     */
    public function sendHandshake(string $targetBaseUrl, array $payload, int $timeout = 8): array {
        $baseUrl = rtrim($targetBaseUrl, '/');
        $url = $baseUrl . '/index.php/apps/mesh_federation/s2s/v1/handshake';
        $startedAt = microtime(true);
        try {
            $client = $this->clientService->newClient();
            $response = $client->post($url, [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ],
                'body' => (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'timeout' => $timeout,
                'connect_timeout' => 4,
                'verify' => !$this->crypto->isAllowInsecureTls(),
            ]);

            $status = $response->getStatusCode();
            $decoded = json_decode($response->getBody(), true);
            $latencyMs = (int)round((microtime(true) - $startedAt) * 1000);
            if ($status >= 400) {
                $err = is_array($decoded) ? (string)($decoded['error'] ?? $response->getBody()) : $response->getBody();
                $reason = is_array($decoded) ? (string)($decoded['reason'] ?? ('http_' . $status)) : ('http_' . $status);
                $this->debug?->record([
                    'dir' => 'OUT',
                    'peer_name' => (string)(parse_url($baseUrl, PHP_URL_HOST) ?: $baseUrl),
                    'method' => 'POST',
                    'path' => '/s2s/v1/handshake',
                    'http_status' => $status,
                    'latency_ms' => $latencyMs,
                    'reason' => $reason,
                    'detail' => $err,
                ]);
                throw new RuntimeException('Handshake failed: ' . $err, $status);
            }

            return is_array($decoded) ? $decoded : [];
        } catch (\Throwable $e) {
            if ((int)$e->getCode() < 400 && $this->debug !== null) {
                $info = $this->debug->classifyError($e, (int)$e->getCode());
                $this->debug->record([
                    'dir' => 'OUT',
                    'peer_name' => (string)(parse_url($baseUrl, PHP_URL_HOST) ?: $baseUrl),
                    'method' => 'POST',
                    'path' => '/s2s/v1/handshake',
                    'http_status' => $info['http_status'],
                    'latency_ms' => (int)round((microtime(true) - $startedAt) * 1000),
                    'reason' => $info['reason'],
                    'detail' => $info['detail'],
                ]);
            }
            throw $e;
        }
    }
}
