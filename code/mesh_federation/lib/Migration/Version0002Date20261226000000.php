<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 razkkman (https://github.com/razkkman/mesh_federation)
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\MeshFederation\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version0002Date20261226000000 extends SimpleMigrationStep {
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();

        if ($schema->hasTable('mf_shares')) {
            $shares = $schema->getTable('mf_shares');
            if (!$shares->hasColumn('expires_at')) {
                $shares->addColumn('expires_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
                $shares->addIndex(['expires_at'], 'mf_shares_exp_idx');
            }
        }

        if (!$schema->hasTable('mf_folders')) {
            $table = $schema->createTable('mf_folders');
            $table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
            $table->addColumn('folder_uid', Types::STRING, ['notnull' => true, 'length' => 64]);
            $table->addColumn('owner_user', Types::STRING, ['notnull' => true, 'length' => 64]);
            $table->addColumn('local_path', Types::STRING, ['notnull' => true, 'length' => 1024]);
            $table->addColumn('failover_mode', Types::STRING, ['notnull' => true, 'length' => 32, 'default' => 'priority_quorum']);
            $table->addColumn('target_shares_json', Types::TEXT, ['notnull' => false]);
            $table->addColumn('last_scan_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
            $table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'default' => 0]);
            $table->setPrimaryKey(['id']);
            $table->addUniqueIndex(['folder_uid'], 'mf_folders_uid_idx');
        }

        return $schema;
    }
}
