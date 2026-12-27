<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Calvin Walden
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FilesPrune\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method int getFolderId()
 * @method void setFolderId(int $folderId)
 * @method string getPattern()
 * @method void setPattern(string $pattern)
 * @method int getKeepCount()
 * @method void setKeepCount(int $keepCount)
 * @method int getMinAgeDays()
 * @method void setMinAgeDays(int $minAgeDays)
 * @method int getIgnoreSmallerPercent()
 * @method void setIgnoreSmallerPercent(int $ignoreSmallerPercent)
 */
class Rule extends Entity {
	// Without null as default, setting a value equal to the default would not be saved
	protected ?string $userId = null;
	protected ?int $folderId = null;
	protected ?string $pattern = null;
	protected ?int $keepCount = null;
	protected ?int $minAgeDays = null;
	protected ?int $ignoreSmallerPercent = null;

	public function __construct() {
		$this->addType('userId', Types::STRING);
		$this->addType('folderId', Types::BIGINT);
		$this->addType('pattern', Types::STRING);
		$this->addType('keepCount', Types::INTEGER);
		$this->addType('minAgeDays', Types::INTEGER);
		$this->addType('ignoreSmallerPercent', Types::INTEGER);
	}
}
