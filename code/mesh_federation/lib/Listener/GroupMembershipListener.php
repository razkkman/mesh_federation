<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 razkkman (https://github.com/razkkman/mesh_federation)
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\MeshFederation\Listener;

use OCA\MeshFederation\Service\ReplicationService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Group\Events\UserAddedEvent;
use OCP\Group\Events\UserRemovedEvent;

/**
 * Reacts immediately to local Nextcloud group membership changes instead of polling every minute.
 *
 * @implements IEventListener<Event>
 */
class GroupMembershipListener implements IEventListener {
    public function __construct(
        private ReplicationService $replication,
    ) {}

    public function handle(Event $event): void {
        if (!($event instanceof UserAddedEvent) && !($event instanceof UserRemovedEvent)) {
            return;
        }
        try {
            $groupId = $event->getGroup()->getGID();
            $this->replication->syncLocalSharesForGroup($groupId);
        } catch (\Throwable) {
            // ReconcileSharesJob provides eventual consistency fallback
        }
    }
}
