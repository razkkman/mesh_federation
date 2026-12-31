<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 razkkman (https://github.com/razkkman/mesh_federation)
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\MeshFederation\Service;

use OCA\MeshFederation\AppInfo\Application;
use OCP\IConfig;
use OCP\IDBConnection;
use RuntimeException;

class CryptoService {
    private const CONFIG_PRIVATE_KEY = 'local_private_key';
    private const CONFIG_DOWNLOAD_SECRET = 'download_hmac_secret';
    private const CONFIG_JOIN_TOKEN = 'bootstrap_join_token';
    private const CONFIG_JOIN_TOKEN_EXPIRES = 'bootstrap_token_expires_at';
    private const CONFIG_HANDSHAKE_FAILS = 'handshake_rate_limits';
    private const CONFIG_DS_JWT_SECRET = 'ds_jwt_secret';
    private const CONFIG_DS_JWT_ENABLED = 'ds_jwt_enabled';
    private const CONFIG_ALLOW_INSECURE_TLS = 'allow_insecure_tls';

    public function __construct(
        private IConfig $config,
        private IDBConnection $db,
    ) {}

    public function generateUuidV4(): string {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    /**
     * Ensure local Ed25519 keypair exists and return base64 public key.
     */
    public function ensureLocalKeypair(): string {
        $existingPriv = $this->config->getAppValue(Application::APP_ID, self::CONFIG_PRIVATE_KEY, '');
        if ($existingPriv !== '') {
            $rawSecret = base64_decode($existingPriv, true);
            if ($rawSecret !== false && strlen($rawSecret) === SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
                return base64_encode(sodium_crypto_sign_publickey_from_secretkey($rawSecret));
            }
        }

        $keypair = sodium_crypto_sign_keypair();
        $secretKey = sodium_crypto_sign_secretkey($keypair);
        $publicKey = sodium_crypto_sign_publickey($keypair);

        $this->config->setAppValue(Application::APP_ID, self::CONFIG_PRIVATE_KEY, base64_encode($secretKey));
        return base64_encode($publicKey);
    }

    public function getLocalPrivateKey(): string {
        $b64 = $this->config->getAppValue(Application::APP_ID, self::CONFIG_PRIVATE_KEY, '');
        if ($b64 === '') {
            throw new RuntimeException('Local node keypair is not initialized.');
        }
        $raw = base64_decode($b64, true);
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new RuntimeException('Corrupted local Ed25519 secret key.');
        }
        return $raw;
    }

    public function getOrCreateBootstrapToken(): string {
        $token = $this->config->getAppValue(Application::APP_ID, self::CONFIG_JOIN_TOKEN, '');
        if ($token === '') {
            $token = bin2hex(random_bytes(24));
            $this->config->setAppValue(Application::APP_ID, self::CONFIG_JOIN_TOKEN, $token);
            $this->config->setAppValue(Application::APP_ID, self::CONFIG_JOIN_TOKEN_EXPIRES, '0');
        }
        return $token;
    }

    public function setBootstrapToken(string $token, int $expiresAt = 0): void {
        $this->config->setAppValue(Application::APP_ID, self::CONFIG_JOIN_TOKEN, $token);
        $this->config->setAppValue(Application::APP_ID, self::CONFIG_JOIN_TOKEN_EXPIRES, (string)max(0, $expiresAt));
    }

    public function getBootstrapTokenExpiresAt(): int {
        return (int)$this->config->getAppValue(Application::APP_ID, self::CONFIG_JOIN_TOKEN_EXPIRES, '0');
    }

    public function isBootstrapTokenExpired(?int $now = null): bool {
        $exp = $this->getBootstrapTokenExpiresAt();
        return $exp > 0 && $exp < ($now ?? time());
    }

    /**
     * @return array{token: string, expires_at: int}
     */
    public function regenerateBootstrapToken(int $ttlSeconds = 3600): array {
        $token = bin2hex(random_bytes(24));
        $expiresAt = $ttlSeconds > 0 ? (time() + $ttlSeconds) : 0;
        $this->setBootstrapToken($token, $expiresAt);
        return ['token' => $token, 'expires_at' => $expiresAt];
    }

    /**
     * Rotate the local Ed25519 keypair and return the new base64-encoded public key.
     */
    public function rotateLocalKeypair(): string {
        $keypair = sodium_crypto_sign_keypair();
        $secretKey = sodium_crypto_sign_secretkey($keypair);
        $publicKey = sodium_crypto_sign_publickey($keypair);
        $this->config->setAppValue(Application::APP_ID, self::CONFIG_PRIVATE_KEY, base64_encode($secretKey));
        return base64_encode($publicKey);
    }

    /**
     * Track failed handshake attempts per remote IP (max 10 failures per 300s).
     * Returns true if allowed, false if rate-limited.
     */
    public function checkAndRecordHandshakeFailure(string $remoteIp, int $maxAttempts = 10, int $windowSeconds = 300): bool {
        $now = time();
        $key = $remoteIp !== '' ? $remoteIp : 'unknown';
        $raw = $this->config->getAppValue(Application::APP_ID, self::CONFIG_HANDSHAKE_FAILS, '{}');
        $map = json_decode($raw, true);
        if (!is_array($map)) {
            $map = [];
        }
        $cutoff = $now - $windowSeconds;
        foreach ($map as $ip => $timestamps) {
            $kept = array_values(array_filter(is_array($timestamps) ? $timestamps : [], static fn ($t) => (int)$t >= $cutoff));
            if (empty($kept)) {
                unset($map[$ip]);
            } else {
                $map[$ip] = $kept;
            }
        }
        $list = $map[$key] ?? [];
        if (count($list) >= $maxAttempts) {
            $this->config->setAppValue(Application::APP_ID, self::CONFIG_HANDSHAKE_FAILS, (string)json_encode($map));
            return false;
        }
        $list[] = $now;
        $map[$key] = $list;
        $this->config->setAppValue(Application::APP_ID, self::CONFIG_HANDSHAKE_FAILS, (string)json_encode($map));
        return true;
    }

    public function isHandshakeRateLimited(string $remoteIp, int $maxAttempts = 10, int $windowSeconds = 300): bool {
        $key = $remoteIp !== '' ? $remoteIp : 'unknown';
        $raw = $this->config->getAppValue(Application::APP_ID, self::CONFIG_HANDSHAKE_FAILS, '{}');
        $map = json_decode($raw, true);
        if (!is_array($map) || empty($map[$key]) || !is_array($map[$key])) {
            return false;
        }
        $cutoff = time() - $windowSeconds;
        $recent = array_filter($map[$key], static fn ($t) => (int)$t >= $cutoff);
        return count($recent) >= $maxAttempts;
    }

    public function cleanupExpiredNonces(): int {
        $del = $this->db->getQueryBuilder();
        $del->delete('mf_nonces')
            ->where($del->expr()->lt('expires_at', $del->createNamedParameter(time(), \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)));
        return $del->executeStatement();
    }

    public function isDsJwtEnabled(): bool {
        $flag = $this->config->getAppValue(Application::APP_ID, self::CONFIG_DS_JWT_ENABLED, '');
        if ($flag !== '') {
            return $flag === '1' || $flag === 'true';
        }
        return $this->getRawStoredDsJwtSecret() !== '';
    }

    public function setDsJwtEnabled(bool $enabled): void {
        $this->config->setAppValue(Application::APP_ID, self::CONFIG_DS_JWT_ENABLED, $enabled ? '1' : '0');
    }

    public function getRawStoredDsJwtSecret(): string {
        $secret = $this->config->getAppValue(Application::APP_ID, self::CONFIG_DS_JWT_SECRET, '');
        if ($secret !== '') {
            return $secret;
        }
        return $this->config->getAppValue('onlyoffice', 'jwt_secret', '');
    }

    public function getDsJwtSecret(): string {
        if (!$this->isDsJwtEnabled()) {
            return '';
        }
        return $this->getRawStoredDsJwtSecret();
    }

    public function setDsJwtSecret(string $secret): void {
        $this->config->setAppValue(Application::APP_ID, self::CONFIG_DS_JWT_SECRET, $secret);
    }

    public function isAllowInsecureTls(): bool {
        $flag = $this->config->getAppValue(Application::APP_ID, self::CONFIG_ALLOW_INSECURE_TLS, '0');
        return $flag === '1' || $flag === 'true';
    }

    public function setAllowInsecureTls(bool $allow): void {
        $this->config->setAppValue(Application::APP_ID, self::CONFIG_ALLOW_INSECURE_TLS, $allow ? '1' : '0');
    }

    public function signS2sRequest(string $nodeUid, string $method, string $path, string $body): array {
        $timestamp = (string)time();
        $nonce = bin2hex(random_bytes(16));
        $canonical = $this->buildCanonicalString($method, $path, $timestamp, $nonce, $body);
        $signature = sodium_crypto_sign_detached($canonical, $this->getLocalPrivateKey());

        return [
            'X-MF-Node-Id' => $nodeUid,
            'X-MF-Timestamp' => $timestamp,
            'X-MF-Nonce' => $nonce,
            'X-MF-Signature' => base64_encode($signature),
        ];
    }

    /**
     * Verify an incoming S2S Ed25519 signature and return structured diagnostic details.
     *
     * @return array{ok: bool, reason: string, detail: string, skew_sec: ?int}
     */
    public function verifyS2sSignatureWithReason(
        string $nodeUid,
        string $publicKeyB64,
        string $method,
        string $path,
        string $timestamp,
        string $nonce,
        string $body,
        string $signatureB64,
    ): array {
        $missing = [];
        if ($nodeUid === '') {
            $missing[] = 'X-MF-Node-Id';
        }
        if ($publicKeyB64 === '') {
            $missing[] = 'public_key';
        }
        if ($timestamp === '') {
            $missing[] = 'X-MF-Timestamp';
        }
        if ($nonce === '') {
            $missing[] = 'X-MF-Nonce';
        }
        if ($signatureB64 === '') {
            $missing[] = 'X-MF-Signature';
        }
        if (!empty($missing)) {
            return [
                'ok' => false,
                'reason' => 'missing_headers',
                'detail' => 'missing: ' . implode(', ', $missing),
                'skew_sec' => null,
            ];
        }

        if (!ctype_digit($timestamp)) {
            return [
                'ok' => false,
                'reason' => 'timestamp_format',
                'detail' => 'X-MF-Timestamp must be unix seconds integer',
                'skew_sec' => null,
            ];
        }

        $skewSec = (int)$timestamp - time();
        if (abs($skewSec) > 120) {
            return [
                'ok' => false,
                'reason' => 'timestamp_skew',
                'detail' => sprintf('skew=%+ds (limit ±120s)', $skewSec),
                'skew_sec' => $skewSec,
            ];
        }

        $publicKey = base64_decode($publicKeyB64, true);
        $signature = base64_decode($signatureB64, true);
        if ($publicKey === false || $signature === false) {
            return [
                'ok' => false,
                'reason' => 'bad_key_or_sig_encoding',
                'detail' => $publicKey === false ? 'stored public_key is not valid base64' : 'X-MF-Signature is not valid base64',
                'skew_sec' => $skewSec,
            ];
        }
        if (strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return [
                'ok' => false,
                'reason' => 'bad_key_or_sig_length',
                'detail' => sprintf(
                    'key=%dB (need %dB), sig=%dB (need %dB)',
                    strlen($publicKey),
                    SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES,
                    strlen($signature),
                    SODIUM_CRYPTO_SIGN_BYTES
                ),
                'skew_sec' => $skewSec,
            ];
        }

        $normalizedPath = preg_replace('#^/index\.php#', '', $path) ?? $path;
        $canonical = $this->buildCanonicalString($method, $path, $timestamp, $nonce, $body);
        if (!sodium_crypto_sign_verify_detached($signature, $canonical, $publicKey)) {
            return [
                'ok' => false,
                'reason' => 'signature_mismatch',
                'detail' => sprintf('%s %s (check peer public_key, proxy path rewrite, or body alteration)', strtoupper($method), $normalizedPath),
                'skew_sec' => $skewSec,
            ];
        }

        $nonceRes = $this->consumeNonceWithReason($nodeUid, $nonce);
        if (!$nonceRes['ok']) {
            return [
                'ok' => false,
                'reason' => $nonceRes['reason'],
                'detail' => $nonceRes['detail'],
                'skew_sec' => $skewSec,
            ];
        }

        return [
            'ok' => true,
            'reason' => 'ok',
            'detail' => '',
            'skew_sec' => $skewSec,
        ];
    }

    public function verifyS2sSignature(
        string $nodeUid,
        string $publicKeyB64,
        string $method,
        string $path,
        string $timestamp,
        string $nonce,
        string $body,
        string $signatureB64,
    ): bool {
        return $this->verifyS2sSignatureWithReason(
            $nodeUid,
            $publicKeyB64,
            $method,
            $path,
            $timestamp,
            $nonce,
            $body,
            $signatureB64
        )['ok'];
    }

    private function buildCanonicalString(string $method, string $path, string $timestamp, string $nonce, string $body): string {
        $normalizedPath = preg_replace('#^/index\.php#', '', $path) ?? $path;
        return strtoupper($method) . "\n" . $normalizedPath . "\n" . $timestamp . "\n" . $nonce . "\n" . hash('sha256', $body);
    }

    /**
     * @return array{ok: bool, reason: string, detail: string}
     */
    private function consumeNonceWithReason(string $nodeUid, string $nonce): array {
        $now = time();
        try {
            $ins = $this->db->getQueryBuilder();
            $ins->insert('mf_nonces')
                ->values([
                    'node_uid' => $ins->createNamedParameter($nodeUid),
                    'nonce' => $ins->createNamedParameter($nonce),
                    'expires_at' => $ins->createNamedParameter($now + 180, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT),
                ]);
            $ins->executeStatement();
            return ['ok' => true, 'reason' => 'ok', 'detail' => ''];
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            $lower = strtolower($msg);
            $isUnique = $e instanceof \Doctrine\DBAL\Exception\UniqueConstraintViolationException
                || str_contains($lower, '23505')
                || str_contains($lower, 'unique constraint')
                || str_contains($lower, 'duplicate key')
                || str_contains($lower, 'duplicate entry');
            if ($isUnique) {
                return [
                    'ok' => false,
                    'reason' => 'replay_nonce',
                    'detail' => 'nonce already used within 180s replay window',
                ];
            }
            return [
                'ok' => false,
                'reason' => 'nonce_db_error',
                'detail' => mb_substr(preg_replace('/[\x00-\x1f\x7f]+/', ' ', $msg) ?? $msg, 0, 220),
            ];
        }
    }

    public function encodeJwt(array $payload, string $secret): string {
        $header = $this->base64UrlEncode((string)json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $body = $this->base64UrlEncode((string)json_encode($payload, JSON_UNESCAPED_SLASHES));
        $sig = hash_hmac('sha256', $header . '.' . $body, $secret, true);
        return $header . '.' . $body . '.' . $this->base64UrlEncode($sig);
    }

    public function decodeJwt(string $jwt, string $secret): ?array {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return null;
        }
        [$headerB64, $payloadB64, $sigB64] = $parts;
        $headerRaw = $this->base64UrlDecode($headerB64);
        $header = $headerRaw !== null ? json_decode($headerRaw, true) : null;
        if (!is_array($header) || strtoupper((string)($header['alg'] ?? '')) !== 'HS256') {
            return null;
        }
        $expectedSig = $this->base64UrlEncode(hash_hmac('sha256', $headerB64 . '.' . $payloadB64, $secret, true));
        if (!hash_equals($expectedSig, $sigB64)) {
            return null;
        }
        $payloadRaw = $this->base64UrlDecode($payloadB64);
        $payload = $payloadRaw !== null ? json_decode($payloadRaw, true) : null;
        if (!is_array($payload)) {
            return null;
        }
        $now = time();
        if (isset($payload['nbf']) && is_numeric($payload['nbf']) && (int)$payload['nbf'] > $now) {
            return null;
        }
        if (isset($payload['exp']) && is_numeric($payload['exp']) && (int)$payload['exp'] < $now) {
            return null;
        }
        return $payload;
    }

    public function createDownloadToken(string $resourceUid, int $ttlSeconds = 3600): string {
        $secret = $this->getDownloadSecret();
        $payload = [
            'res' => $resourceUid,
            'exp' => time() + $ttlSeconds,
            'rnd' => bin2hex(random_bytes(8)),
        ];
        return $this->encodeJwt($payload, $secret);
    }

    public function verifyDownloadToken(string $token, string $resourceUid): bool {
        $payload = $this->decodeJwt($token, $this->getDownloadSecret());
        return $payload !== null && ($payload['res'] ?? '') === $resourceUid;
    }

    private function getDownloadSecret(): string {
        $secret = $this->config->getAppValue(Application::APP_ID, self::CONFIG_DOWNLOAD_SECRET, '');
        if ($secret === '') {
            $secret = bin2hex(random_bytes(32));
            $this->config->setAppValue(Application::APP_ID, self::CONFIG_DOWNLOAD_SECRET, $secret);
        }
        return $secret;
    }

    private function base64UrlEncode(string $data): string {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): ?string {
        $pad = strlen($data) % 4;
        if ($pad > 0) {
            $data .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded === false ? null : $decoded;
    }
}
