<?php

declare(strict_types=1);

use OCA\MeshFederation\Db;
use OCA\MeshFederation\Service;
use OCP\Http\Client\IClientService;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class OnlyofficeServiceTest extends TestCase {
    public function testExpiredShareExcludedFromPermissions(): void {
        $res = Db\Resource::fromParams(['resourceUid' => 'r1', 'ownerUser' => 'admin']);
        $expired = Db\Share::fromParams([
            'principalType' => 'user', 'principalId' => 'bob', 'permissions' => Db\Share::PERM_READ | Db\Share::PERM_WRITE, 'expiresAt' => time() - 60,
        ]);
        $valid = Db\Share::fromParams([
            'principalType' => 'user', 'principalId' => 'bob', 'permissions' => Db\Share::PERM_READ, 'expiresAt' => time() + 3600,
        ]);
        $shares = $this->createStub(Db\ShareMapper::class);
        $shares->method('findForPrincipal')->willReturn([$expired, $valid]);

        $svc = new Service\OnlyofficeService(
            $this->createStub(IDBConnection::class),
            $this->createStub(IClientService::class),
            $this->createStub(Service\TopologyService::class),
            $this->createStub(Service\CryptoService::class),
            $this->createStub(Service\StorageService::class),
            $this->createStub(Service\ReplicationService::class),
            $this->createStub(Service\FailoverService::class),
            $this->createStub(Service\S2sClient::class),
            $this->createStub(Db\NodeMapper::class),
            $this->createStub(Db\LinkMapper::class),
            $this->createStub(Db\ResourceMapper::class),
            $shares,
            $this->createStub(Db\AuditLogMapper::class),
            $this->createStub(LoggerInterface::class),
        );

        self::assertSame(Db\Share::PERM_READ, $svc->resolveUserPermissions($res, 'node-1', 'bob', []));
    }

    public function testHttp403DoesNotTriggerFailover(): void {
        $local = Db\Node::fromParams(['nodeUid' => 'node-2', 'isLocal' => true, 'displayName' => 'Node-2']);
        $master = Db\Node::fromParams(['nodeUid' => 'node-1', 'isLocal' => false, 'displayName' => 'Node-1']);
        $res = Db\Resource::fromParams([
            'resourceUid' => 'r-doc', 'ownerUser' => 'admin', 'fileName' => 'test.xlsx',
            'activeMasterUid' => 'node-1', 'epoch' => 1, 'revision' => 1, 'state' => Db\Resource::STATE_SYNCED,
        ]);

        $topology = $this->createStub(Service\TopologyService::class);
        $topology->method('getLocalNode')->willReturn($local);
        $nodes = $this->createStub(Db\NodeMapper::class);
        $nodes->method('findByUid')->willReturn($master);
        $resources = $this->createStub(Db\ResourceMapper::class);
        $resources->method('findByUid')->willReturn($res);
        $s2s = $this->createStub(Service\S2sClient::class);
        $s2s->method('requestJson')->willThrowException(new \RuntimeException('Permission denied on master node', 403));
        $failover = $this->createMock(Service\FailoverService::class);
        $failover->expects($this->never())->method('attemptFailover');

        $svc = new Service\OnlyofficeService(
            $this->createStub(IDBConnection::class),
            $this->createStub(IClientService::class),
            $topology,
            $this->createStub(Service\CryptoService::class),
            $this->createStub(Service\StorageService::class),
            $this->createStub(Service\ReplicationService::class),
            $failover,
            $s2s,
            $nodes,
            $this->createStub(Db\LinkMapper::class),
            $resources,
            $this->createStub(Db\ShareMapper::class),
            $this->createStub(Db\AuditLogMapper::class),
            $this->createStub(LoggerInterface::class),
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(403);
        $svc->resolveSessionForUser('r-doc', 'admin', 'Admin', [], 'ru');
    }

    public function testCallbackStatus3LogsErrorAndReturnsZero(): void {
        $local = Db\Node::fromParams(['nodeUid' => 'node-1', 'isLocal' => true]);
        $res = Db\Resource::fromParams([
            'resourceUid' => 'r-cb', 'activeMasterUid' => 'node-1', 'epoch' => 1, 'revision' => 2,
        ]);
        $topology = $this->createStub(Service\TopologyService::class);
        $topology->method('getLocalNode')->willReturn($local);
        $resources = $this->createStub(Db\ResourceMapper::class);
        $resources->method('findByUid')->willReturn($res);
        $crypto = $this->createStub(Service\CryptoService::class);
        $crypto->method('getDsJwtSecret')->willReturn('');
        $audit = $this->createMock(Db\AuditLogMapper::class);
        $audit->expects($this->once())->method('append')->with('r-cb', 'document_corrupted');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');

        $svc = new Service\OnlyofficeService(
            $this->createStub(IDBConnection::class),
            $this->createStub(IClientService::class),
            $topology,
            $crypto,
            $this->createStub(Service\StorageService::class),
            $this->createStub(Service\ReplicationService::class),
            $this->createStub(Service\FailoverService::class),
            $this->createStub(Service\S2sClient::class),
            $this->createStub(Db\NodeMapper::class),
            $this->createStub(Db\LinkMapper::class),
            $resources,
            $this->createStub(Db\ShareMapper::class),
            $audit,
            $logger,
        );

        self::assertSame(['error' => 0], $svc->handleCallback('r-cb', ['status' => 3]));
    }
}
