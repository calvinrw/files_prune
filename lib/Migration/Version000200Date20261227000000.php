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

/**
 * Existing rules get 0, so they keep working as before
 */
class Version000200Date20261227000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		$table = $schema->getTable('files_prune_rules');
		if ($table->hasColumn('ignore_smaller_percent')) {
			return null;
		}

		$table->addColumn('ignore_smaller_percent', Types::INTEGER, [
			'notnull' => true,
			'default' => 0,
		]);

		return $schema;
	}
}
