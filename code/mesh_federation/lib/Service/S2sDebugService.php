<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 razkkman (https://github.com/razkkman/mesh_federation)
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\MeshFederation\Service;

use OCA\MeshFederation\AppInfo\Application;
use OCP\IConfig;
use Psr\Log\LoggerInterface;

/**
 * Lightweight file-backed S2S diagnostics ring buffer & server environment inspector.
 *
 * Events are stored as capped JSONL in <datadirectory>/mf-s2s-debug.log so diagnostics
 * continue to work even when PostgreSQL/DB throws errors (e.g. nonce_db_error).
 */
class S2sDebugService {
    public const MAX_LOG_BYTES = 524288; // 512 KiB
    public const MAX_RETAINED_LINES = 200;
    public const CLOCK_WARN_SECONDS = 15;

    private const CONFIG_DEBUG_ENABLED = 's2s_debug_enabled';
    private const CONFIG_PEER_DIAGNOSTICS = 'peer_diagnostics';
    private const LOG_FILENAME = 'mf-s2s-debug.log';

    public function __construct(
        private IConfig $config,
        private ?LoggerInterface $logger = null,
    ) {}

    public function isDebugEnabled(): bool {
        try {
            $val = $this->config->getAppValue(Application::APP_ID, self::CONFIG_DEBUG_ENABLED, '0');
            return $val === '1' || $val === 'true';
        } catch (\Throwable) {
            return false;
        }
    }

    public function setDebugEnabled(bool $enabled): void {
        $this->config->setAppValue(Application::APP_ID, self::CONFIG_DEBUG_ENABLED, $enabled ? '1' : '0');
    }

    public function getLogPath(): string {
        $dataDir = '';
        try {
            $dataDir = trim((string)$this->config->getSystemValue('datadirectory', ''));
        } catch (\Throwable) {
            $dataDir = '';
        }
        if ($dataDir !== '' && is_dir($dataDir) && is_writable($dataDir)) {
            return rtrim($dataDir, '/\\') . DIRECTORY_SEPARATOR . self::LOG_FILENAME;
        }
        return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . self::LOG_FILENAME;
    }

    /**
     * Append a sanitized S2S diagnostic event.
     * Errors, non-2xx statuses, and clock drift warnings (>15s) are always logged;
     * verbose successful events are logged only when s2s_debug_enabled is true.
     *
     * @param array<string, mixed> $entry
     */
    public function record(array $entry): void {
        $httpStatus = isset($entry['http_status']) ? (int)$entry['http_status'] : 0;
        $reason = $this->sanitizeText((string)($entry['reason'] ?? ''), 64);
        $skewSec = isset($entry['skew_sec']) && $entry['skew_sec'] !== null ? (int)$entry['skew_sec'] : null;

        $isFailure = $httpStatus === 0 || $httpStatus >= 400 || ($reason !== '' && $reason !== 'ok');
        $isClockWarn = $skewSec !== null && abs($skewSec) > self::CLOCK_WARN_SECONDS;
        if (!$isFailure && !$isClockWarn && !$this->isDebugEnabled()) {
            return;
        }

        $now = time();
        $path = (string)($entry['path'] ?? '');
        $qPos = strpos($path, '?');
        if ($qPos !== false) {
            $path = substr($path, 0, $qPos);
        }

        $record = [
            'ts' => $now,
            'time' => gmdate('c', $now),
            'dir' => strtoupper((string)($entry['dir'] ?? 'IN')) === 'OUT' ? 'OUT' : 'IN',
            'peer_uid' => $this->sanitizeText((string)($entry['peer_uid'] ?? ''), 64),
            'peer_name' => $this->sanitizeText((string)($entry['peer_name'] ?? ''), 80),
            'method' => strtoupper($this->sanitizeText((string)($entry['method'] ?? ''), 10)),
            'path' => $this->sanitizeText($path, 200),
            'http_status' => $httpStatus,
            'latency_ms' => isset($entry['latency_ms']) && $entry['latency_ms'] !== null ? (int)$entry['latency_ms'] : null,
            'reason' => $reason !== '' ? $reason : ($isFailure ? 'error' : 'ok'),
            'detail' => $this->sanitizeDetail((string)($entry['detail'] ?? '')),
            'remote_ip' => $this->sanitizeText((string)($entry['remote_ip'] ?? ''), 64),
            'skew_sec' => $skewSec,
        ];

        $this->appendJsonLine($record);

        if (($isFailure || $isClockWarn) && $this->logger !== null) {
            $this->logger->warning(sprintf(
                'S2S %s %s %s peer=%s status=%d reason=%s skew=%s detail=%s',
                $record['dir'],
                $record['method'],
                $record['path'],
                $record['peer_name'] !== '' ? $record['peer_name'] : ($record['peer_uid'] !== '' ? substr($record['peer_uid'], 0, 8) : '-'),
                $record['http_status'],
                $record['reason'],
                $record['skew_sec'] === null ? '-' : sprintf('%+ds', $record['skew_sec']),
                $record['detail']
            ), ['app' => Application::APP_ID]);
        }
    }

    /**
     * Read most recent diagnostic events (newest first).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getRecentEvents(int $limit = 100): array {
        $limit = max(1, min(self::MAX_RETAINED_LINES, $limit));
        $path = $this->getLogPath();
        if (!is_file($path)) {
            return [];
        }
        $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines) || empty($lines)) {
            return [];
        }
        $slice = array_slice($lines, -$limit);
        $events = [];
        for ($i = count($slice) - 1; $i >= 0; $i--) {
            $decoded = json_decode($slice[$i], true);
            if (is_array($decoded)) {
                $events[] = $decoded;
            }
        }
        return $events;
    }

    public function clear(): void {
        $path = $this->getLogPath();
        if (!is_file($path)) {
            return;
        }
        $fp = @fopen($path, 'c+');
        if ($fp === false) {
            return;
        }
        if (@flock($fp, LOCK_EX)) {
            @ftruncate($fp, 0);
            @rewind($fp);
            @fflush($fp);
            @flock($fp, LOCK_UN);
        }
        @fclose($fp);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getPeerDiagnostics(): array {
        try {
            $raw = $this->config->getAppValue(Application::APP_ID, self::CONFIG_PEER_DIAGNOSTICS, '{}');
            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Store compact last diagnostic result for a peer node (swallows DB errors safely).
     *
     * @param array<string, mixed> $diag
     */
    public function recordPeerDiagnostic(string $peerUid, array $diag): void {
        $peerUid = trim($peerUid);
        if ($peerUid === '') {
            return;
        }
        try {
            $map = $this->getPeerDiagnostics();
            $now = time();
            $map[$peerUid] = [
                'ok' => (bool)($diag['ok'] ?? false),
                'ts' => $now,
                'time' => gmdate('c', $now),
                'http_status' => (int)($diag['http_status'] ?? 0),
                'latency_ms' => isset($diag['latency_ms']) && $diag['latency_ms'] !== null ? (int)$diag['latency_ms'] : null,
                'reason' => $this->sanitizeText((string)($diag['reason'] ?? ''), 64),
                'detail' => $this->sanitizeDetail((string)($diag['detail'] ?? '')),
                'skew_sec' => isset($diag['skew_sec']) && $diag['skew_sec'] !== null ? (int)$diag['skew_sec'] : null,
                'remote_time' => isset($diag['remote_time']) && $diag['remote_time'] !== null ? (int)$diag['remote_time'] : null,
                'source' => $this->sanitizeText((string)($diag['source'] ?? 'probe'), 20),
            ];
            $this->config->setAppValue(
                Application::APP_ID,
                self::CONFIG_PEER_DIAGNOSTICS,
                (string)json_encode($map, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            );
        } catch (\Throwable) {
            // Never fail S2S responses if DB is degraded
        }
    }

    /**
     * Classify an exception or HTTP error body into a stable reason code and sanitized detail.
     *
     * @return array{http_status: int, reason: string, detail: string, skew_sec: ?int, remote_time: ?int}
     */
    public function classifyError(\Throwable $e, ?int $httpStatus = null, ?string $rawBody = null): array {
        $status = $httpStatus ?? (int)$e->getCode();
        if ($rawBody !== null && $rawBody !== '') {
            $decoded = json_decode($rawBody, true);
            if (is_array($decoded)) {
                $reason = $this->sanitizeText((string)($decoded['reason'] ?? ''), 64);
                $detail = $this->sanitizeDetail((string)($decoded['detail'] ?? ($decoded['error'] ?? '')));
                $remoteTime = isset($decoded['server_time']) && is_numeric($decoded['server_time'])
                    ? (int)$decoded['server_time']
                    : (isset($decoded['time']) && is_numeric($decoded['time']) ? (int)$decoded['time'] : null);
                $skewSec = isset($decoded['skew_sec']) && is_numeric($decoded['skew_sec'])
                    ? (int)$decoded['skew_sec']
                    : ($remoteTime !== null ? ($remoteTime - time()) : null);
                if ($reason !== '') {
                    return [
                        'http_status' => $status,
                        'reason' => $reason,
                        'detail' => $detail !== '' ? $detail : $this->sanitizeDetail($e->getMessage()),
                        'skew_sec' => $skewSec,
                        'remote_time' => $remoteTime,
                    ];
                }
            }
        }

        $msg = $e->getMessage();
        $lower = strtolower($msg);

        // Extract bracketed reason code injected by S2sClient::requestJson if present
        if (preg_match('/\[([a-z0-9_]+)\]:\s*(.*)$/i', $msg, $m)) {
            $extractedReason = strtolower($m[1]);
            $extractedDetail = $this->sanitizeDetail($m[2]);
            $skewSec = null;
            if (preg_match('/skew=([+\-]?\d+)s/i', $extractedDetail, $sm)) {
                $skewSec = (int)$sm[1];
            }
            return [
                'http_status' => $status,
                'reason' => $extractedReason,
                'detail' => $extractedDetail,
                'skew_sec' => $skewSec,
                'remote_time' => null,
            ];
        }

        if ($status === 0) {
            if (str_contains($lower, 'timed out') || str_contains($lower, 'timeout') || preg_match('/\bcurl error 28\b/', $lower)) {
                $reason = 'timeout';
            } elseif (
                str_contains($lower, 'ssl') || str_contains($lower, 'tls') || str_contains($lower, 'certificate')
                || preg_match('/\bcurl error (35|51|58|60)\b/', $lower)
            ) {
                $reason = 'tls_error';
            } elseif (str_contains($lower, 'could not resolve host') || preg_match('/\bcurl error 6\b/', $lower)) {
                $reason = 'dns_error';
            } elseif (str_contains($lower, 'connection refused') || str_contains($lower, 'failed to connect') || preg_match('/\bcurl error 7\b/', $lower)) {
                $reason = 'connect_refused';
            } elseif (
                str_contains($lower, 'empty reply') || str_contains($lower, 'unexpected eof')
                || str_contains($lower, 'connection reset') || preg_match('/\bcurl error (52|56)\b/', $lower)
            ) {
                $reason = 'connection_reset';
            } else {
                $reason = 'network_error';
            }
        } elseif ($status === 401) {
            $reason = 'http_401';
        } elseif ($status === 403) {
            $reason = 'http_403';
        } elseif ($status === 404) {
            $reason = 'http_404';
        } elseif ($status === 503) {
            $reason = 'http_503';
        } elseif ($status >= 500) {
            $reason = 'http_5xx';
        } else {
            $reason = 'http_' . $status;
        }

        return [
            'http_status' => $status,
            'reason' => $reason,
            'detail' => $this->sanitizeDetail($msg),
            'skew_sec' => null,
            'remote_time' => null,
        ];
    }

    /**
     * Collect non-secret server environment snapshot for admin troubleshooting.
     *
     * @return array<string, mixed>
     */
    public function getEnvironmentSnapshot(int $syncQueueDepth = 0): array {
        $now = time();
        $dataDir = '';
        $pullTempDir = '';
        $allowLocal = null;
        $hasInternet = null;
        $trustedDomains = [];
        $trustedProxies = [];
        $overwriteProtocol = '';
        $bgMode = 'ajax';
        $lastCron = 0;

        try {
            $dataDir = trim((string)$this->config->getSystemValue('datadirectory', ''));
            $pullTempDir = trim((string)$this->config->getAppValue(Application::APP_ID, 'pull_temp_dir', ''));
            $allowLocal = $this->config->getSystemValue('allow_local_remote_servers', null);
            $hasInternet = $this->config->getSystemValue('has_internet_connection', null);
            $td = $this->config->getSystemValue('trusted_domains', []);
            $tp = $this->config->getSystemValue('trusted_proxies', []);
            $trustedDomains = is_array($td) ? $td : [];
            $trustedProxies = is_array($tp) ? $tp : [];
            $overwriteProtocol = (string)$this->config->getSystemValue('overwriteprotocol', '');
            $bgMode = (string)$this->config->getAppValue('core', 'backgroundjobs_mode', 'ajax');
            $lastCron = (int)$this->config->getAppValue('core', 'lastcron', '0');
        } catch (\Throwable) {
            // Keep safe defaults when DB/config is unavailable
        }

        $effectiveTempDir = $pullTempDir !== ''
            ? $pullTempDir
            : ($dataDir !== '' ? rtrim($dataDir, '/\\') . DIRECTORY_SEPARATOR . 'mf-tmp' : sys_get_temp_dir());
        $dataFree = ($dataDir !== '' && @is_dir($dataDir) && function_exists('disk_free_space')) ? @disk_free_space($dataDir) : false;
        $tmpCheckDir = @is_dir($effectiveTempDir) ? $effectiveTempDir : (dirname($effectiveTempDir) ?: sys_get_temp_dir());
        $tmpFree = (@is_dir($tmpCheckDir) && function_exists('disk_free_space')) ? @disk_free_space($tmpCheckDir) : false;

        $logPath = $this->getLogPath();
        $logSize = is_file($logPath) ? (int)@filesize($logPath) : 0;

        return [
            'app_version' => $this->readAppVersion(),
            'server_time' => $now,
            'server_time_iso' => gmdate('Y-m-d H:i:s', $now) . ' UTC',
            'php_version' => PHP_VERSION,
            'php_sapi' => PHP_SAPI,
            'memory_limit' => (string)ini_get('memory_limit'),
            'max_execution_time' => (int)ini_get('max_execution_time'),
            'datadirectory_free_bytes' => $dataFree === false ? null : (int)$dataFree,
            'pull_temp_dir' => $effectiveTempDir,
            'pull_temp_free_bytes' => $tmpFree === false ? null : (int)$tmpFree,
            'allow_local_remote_servers' => $allowLocal === true,
            'has_internet_connection' => $hasInternet,
            'trusted_domains_count' => count($trustedDomains),
            'trusted_proxies_count' => count($trustedProxies),
            'overwriteprotocol' => $overwriteProtocol,
            'backgroundjobs_mode' => $bgMode,
            'lastcron' => $lastCron,
            'lastcron_age_sec' => $lastCron > 0 ? max(0, $now - $lastCron) : null,
            'sync_queue_depth' => $syncQueueDepth,
            'debug_enabled' => $this->isDebugEnabled(),
            'log_path' => $logPath,
            'log_size_bytes' => $logSize,
            'log_max_bytes' => self::MAX_LOG_BYTES,
            'peer_diagnostics' => $this->getPeerDiagnostics(),
        ];
    }

    private function readAppVersion(): string {
        $infoXml = dirname(__DIR__, 2) . '/appinfo/info.xml';
        if (is_file($infoXml)) {
            $raw = (string)@file_get_contents($infoXml);
            if (preg_match('/<version>([^<]+)<\/version>/', $raw, $m)) {
                return trim($m[1]);
            }
        }
        return 'unknown';
    }

    /**
     * @param array<string, mixed> $record
     */
    private function appendJsonLine(array $record): void {
        $line = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($line === false) {
            return;
        }
        $path = $this->getLogPath();
        $fp = @fopen($path, 'c+');
        if ($fp === false) {
            return;
        }
        if (@flock($fp, LOCK_EX)) {
            @fseek($fp, 0, SEEK_END);
            @fwrite($fp, $line . "\n");
            @fflush($fp);
            $stat = @fstat($fp);
            $size = is_array($stat) ? (int)($stat['size'] ?? 0) : 0;
            if ($size > self::MAX_LOG_BYTES) {
                @rewind($fp);
                $content = @stream_get_contents($fp);
                if (is_string($content)) {
                    $lines = preg_split('/\r?\n/', trim($content)) ?: [];
                    $kept = array_slice($lines, -self::MAX_RETAINED_LINES);
                    $newContent = empty($kept) ? '' : (implode("\n", $kept) . "\n");
                    @ftruncate($fp, 0);
                    @rewind($fp);
                    @fwrite($fp, $newContent);
                    @fflush($fp);
                }
            }
            @flock($fp, LOCK_UN);
        }
        @fclose($fp);
        @chmod($path, 0640);
    }

    private function sanitizeText(string $value, int $maxLen): string {
        $clean = preg_replace('/[\x00-\x1f\x7f]+/', ' ', trim($value)) ?? '';
        return mb_substr($clean, 0, $maxLen);
    }

    private function sanitizeDetail(string $value): string {
        $clean = preg_replace('/[\x00-\x1f\x7f]+/', ' ', trim($value)) ?? '';
        // Redact accidental secret/token/signature key=value fragments
        $clean = preg_replace('/\b(bootstrap_token|password|passwd|secret|signature|x-mf-signature|authorization)\s*[:=]\s*[^\s,;]+/i', '$1=[REDACTED]', $clean) ?? $clean;
        return mb_substr($clean, 0, 300);
    }
}
