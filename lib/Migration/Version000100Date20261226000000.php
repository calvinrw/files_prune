<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Calvin Walden
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FilesPrune\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version000100Date20261226000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('files_prune_rules')) {
			return null;
		}

		$table = $schema->createTable('files_prune_rules');
		$table->addColumn('id', Types::BIGINT, [
			'autoincrement' => true,
			'notnull' => true,
		]);
		$table->addColumn('user_id', Types::STRING, [
			'notnull' => true,
			'length' => 64,
		]);
		$table->addColumn('folder_id', Types::BIGINT, [
			'notnull' => true,
		]);
		$table->addColumn('pattern', Types::STRING, [
			'notnull' => true,
			'length' => 512,
		]);
		$table->addColumn('keep_count', Types::INTEGER, [
			'notnull' => true,
		]);
		$table->addColumn('min_age_days', Types::INTEGER, [
			'notnull' => true,
			'default' => 0,
		]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['user_id'], 'files_prune_user_idx');

		return $schema;
	}
}
