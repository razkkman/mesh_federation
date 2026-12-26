<?php

declare(strict_types=1);

use OCA\MeshFederation\Db;
use OCA\MeshFederation\Service;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

final class FailoverServiceTest extends TestCase {
    private function makeFailover(Db\Resource $resource, ?Db\ResourcePeer $peer = null): Service\FailoverService {
        $localNode = Db\Node::fromParams(['nodeUid' => 'node-1', 'isLocal' => true]);
        $topology = $this->createStub(Service\TopologyService::class);
        $topology->method('getLocalNode')->willReturn($localNode);

        $resources = $this->createStub(Db\ResourceMapper::class);
        $resources->method('findByUid')->willReturn($resource);

        $peers = $this->createStub(Db\ResourcePeerMapper::class);
        $peers->method('findOne')->willReturn($peer);

        return new Service\FailoverService(
            $this->createStub(IDBConnection::class),
            $topology,
            $this->createStub(Service\ReplicationService::class),
            $this->createStub(Service\StorageService::class),
            $this->createStub(Service\S2sClient::class),
            $this->createStub(Db\NodeMapper::class),
            $resources,
            $peers,
            $this->createStub(Db\AuditLogMapper::class),
            $this->createStub(Service\CryptoService::class),
        );
    }

    public function testRejectsSameEpochConflictingMasterAnnouncement(): void {
        $res = Db\Resource::fromParams([
            'resourceUid' => 'r1', 'activeMasterUid' => 'node-1', 'epoch' => 3, 'state' => Db\Resource::STATE_SYNCED,
        ]);
        $svc = $this->makeFailover($res);
        $out = $svc->applyMasterAnnouncement('r1', 'node-2', 3, 's2s');
        self::assertFalse($out['accepted']);
        self::assertSame('epoch_conflict', $out['reason']);
    }

    public function testRejectsPromotingSyncingReplica(): void {
        $res = Db\Resource::fromParams([
            'resourceUid' => 'r2', 'activeMasterUid' => 'node-2', 'epoch' => 1, 'state' => Db\Resource::STATE_SYNCING,
        ]);
        $svc = $this->makeFailover($res);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/syncing/i');
        $svc->promoteLocalToMaster($res, 2, 'admin');
    }

    public function testHandoffRejectsNonParticipant(): void {
        $res = Db\Resource::fromParams([
            'resourceUid' => 'r3', 'activeMasterUid' => 'node-1', 'epoch' => 1, 'state' => Db\Resource::STATE_SYNCED,
        ]);
        $svc = $this->makeFailover($res, null);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/participant/i');
        $svc->handoffMaster('r3', 'node-9', 'admin');
    }
}
