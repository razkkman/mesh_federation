<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 razkkman (https://github.com/razkkman/mesh_federation)
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\MeshFederation\Command;

use OCA\MeshFederation\Db\Resource;
use OCA\MeshFederation\Db\ResourceMapper;
use OCA\MeshFederation\Db\SyncQueueMapper;
use OCA\MeshFederation\Service\TopologyService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class StatusCommand extends Command {
    public function __construct(
        private TopologyService $topology,
        private ResourceMapper $resourceMapper,
        private ?SyncQueueMapper $syncQueueMapper = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void {
        $this->setName('mesh:status')
            ->setDescription('Show Mesh Federation local node, peer links, resources, and queue metrics')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Emit compact single-line JSON metrics/status');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int {
        $snap = $this->topology->getTopologySnapshot();
        $resources = $this->resourceMapper->findAll();
        $snap['resources'] = array_map(
            static fn (Resource $r) => $r->toArray(),
            $resources
        );
        $stateCounts = [];
        foreach ($resources as $r) {
            $st = $r->getState();
            $stateCounts[$st] = ($stateCounts[$st] ?? 0) + 1;
        }
        $queueCount = $this->syncQueueMapper !== null ? count($this->syncQueueMapper->findAll()) : 0;
        $snap['metrics'] = [
            'resources_total' => count($resources),
            'resources_by_state' => $stateCounts,
            'sync_queue_depth' => $queueCount,
        ];
        $flags = $input->getOption('json') ? JSON_UNESCAPED_SLASHES : (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $output->writeln((string)json_encode($snap, $flags));
        return Command::SUCCESS;
    }
}
