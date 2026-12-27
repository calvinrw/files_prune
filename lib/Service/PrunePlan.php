<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Calvin Walden
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FilesPrune\Service;

use OCP\Files\File;

/**
 * What a rule does with the files matching its pattern, newest files first.
 */
class PrunePlan {
	/**
	 * @param list<File> $keep
	 * @param list<File> $delete
	 * @param array<array-key, int> $smallerByPercent Names of the files that do not count as kept, because they are this much smaller than the average of the others
	 */
	public function __construct(
		public readonly array $keep,
		public readonly array $delete,
		public readonly array $smallerByPercent = [],
	) {
	}
}
