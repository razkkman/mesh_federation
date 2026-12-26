<?php

declare(strict_types=1);

use OCA\MeshFederation\Service\CryptoService;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

final class CryptoServiceTest extends TestCase {
    private function makeCrypto(array &$store = []): CryptoService {
        $config = $this->createStub(IConfig::class);
        $config->method('getAppValue')->willReturnCallback(
            static function (string $app, string $key, string $default = '') use (&$store): string {
                return $store[$app . ':' . $key] ?? $default;
            }
        );
        $config->method('setAppValue')->willReturnCallback(
            static function (string $app, string $key, string $value) use (&$store): void {
                $store[$app . ':' . $key] = $value;
            }
        );
        $db = $this->createStub(IDBConnection::class);
        return new CryptoService($config, $db);
    }

    public function testJwtValidationRejectsBadAlgAndFutureNbfAndExpired(): void {
        $crypto = $this->makeCrypto();
        $secret = 'test_secret_12345';

        $valid = $crypto->encodeJwt(['sub' => 'u1', 'exp' => time() + 60, 'nbf' => time() - 5], $secret);
        $decoded = $crypto->decodeJwt($valid, $secret);
        self::assertSame('u1', $decoded['sub'] ?? null);

        $expired = $crypto->encodeJwt(['sub' => 'u1', 'exp' => time() - 10], $secret);
        self::assertNull($crypto->decodeJwt($expired, $secret));

        $futureNbf = $crypto->encodeJwt(['sub' => 'u1', 'nbf' => time() + 120, 'exp' => time() + 240], $secret);
        self::assertNull($crypto->decodeJwt($futureNbf, $secret));

        // Tampered header alg=none
        $noneHdr = rtrim(strtr(base64_encode('{"alg":"none","typ":"JWT"}'), '+/', '-_'), '=');
        $body = rtrim(strtr(base64_encode('{"sub":"admin"}'), '+/', '-_'), '=');
        $sig = rtrim(strtr(base64_encode(hash_hmac('sha256', "$noneHdr.$body", $secret, true)), '+/', '-_'), '=');
        self::assertNull($crypto->decodeJwt("$noneHdr.$body.$sig", $secret));
    }

    public function testBootstrapTokenTtlAndHandshakeRateLimit(): void {
        $store = [];
        $crypto = $this->makeCrypto($store);

        $gen = $crypto->regenerateBootstrapToken(3600);
        self::assertNotEmpty($gen['token']);
        self::assertFalse($crypto->isBootstrapTokenExpired());

        $crypto->setBootstrapToken('old-token', time() - 10);
        self::assertTrue($crypto->isBootstrapTokenExpired());

        for ($i = 0; $i < 10; $i++) {
            self::assertTrue($crypto->checkAndRecordHandshakeFailure('10.0.0.99'));
        }
        self::assertTrue($crypto->isHandshakeRateLimited('10.0.0.99'));
        self::assertFalse($crypto->checkAndRecordHandshakeFailure('10.0.0.99'));
        self::assertFalse($crypto->isHandshakeRateLimited('10.0.0.100'));
    }

    public function testRotateLocalKeypairProducesValidEd25519Key(): void {
        $store = [];
        $crypto = $this->makeCrypto($store);
        $oldPub = $crypto->ensureLocalKeypair();
        $newPub = $crypto->rotateLocalKeypair();
        self::assertNotSame($oldPub, $newPub);
        self::assertSame(SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES, strlen((string)base64_decode($newPub, true)));
    }
}
