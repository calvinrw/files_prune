<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 Calvin Walden
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Adapted from https://github.com/nextcloud/files_retention
 */

namespace OCA\FilesPrune\Service;

use OCA\FilesPrune\Db\Rule;
use OCA\FilesPrune\Db\RuleMapper;
use OCA\FilesPrune\Exception\FolderUnavailableException;
use OCA\FilesPrune\Exception\InvalidRuleException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;

/**
 * @psalm-type FilesPruneRule = array{id: int, folder: ?string, pattern: string, keepCount: int, minAgeDays: int, ignoreSmallerPercent: int}
 * @psalm-type FilesPruneFile = array{name: string, size: int|float, mtime: int, smallerByPercent: ?int}
 */
class RuleService {
	public const MAX_PATTERN_LENGTH = 512;
	public const MAX_KEEP_COUNT = 10_000;
	public const MAX_MIN_AGE_DAYS = 36_500;

	public function __construct(
		private readonly RuleMapper $ruleMapper,
		private readonly IRootFolder $rootFolder,
		private readonly Pruner $pruner,
	) {
	}

	/**
	 * @return list<FilesPruneRule>
	 */
	public function getRules(string $userId): array {
		return array_map($this->format(...), $this->ruleMapper->findAllOfUser($userId));
	}

	/**
	 * @return FilesPruneRule
	 * @throws InvalidRuleException
	 */
	public function addRule(string $userId, string $folderPath, string $pattern, int $keepCount, int $minAgeDays, int $ignoreSmallerPercent): array {
		$folder = $this->validate($userId, $folderPath, $pattern, $keepCount, $minAgeDays, $ignoreSmallerPercent);

		$rule = new Rule();
		$rule->setUserId($userId);
		$rule->setFolderId($folder->getId());
		$rule->setPattern($pattern);
		$rule->setKeepCount($keepCount);
		$rule->setMinAgeDays($minAgeDays);
		$rule->setIgnoreSmallerPercent($ignoreSmallerPercent);

		return $this->format($this->ruleMapper->insert($rule));
	}

	/**
	 * @return FilesPruneRule
	 * @throws DoesNotExistException when the user has no rule with this ID
	 * @throws InvalidRuleException
	 */
	public function updateRule(string $userId, int $id, string $folderPath, string $pattern, int $keepCount, int $minAgeDays, int $ignoreSmallerPercent): array {
		$rule = $this->ruleMapper->findOfUser($id, $userId);
		$folder = $this->validate($userId, $folderPath, $pattern, $keepCount, $minAgeDays, $ignoreSmallerPercent);

		$rule->setFolderId($folder->getId());
		$rule->setPattern($pattern);
		$rule->setKeepCount($keepCount);
		$rule->setMinAgeDays($minAgeDays);
		$rule->setIgnoreSmallerPercent($ignoreSmallerPercent);

		return $this->format($this->ruleMapper->update($rule));
	}

	/**
	 * @return bool false when the user has no rule with this ID
	 */
	public function deleteRule(string $userId, int $id): bool {
		return $this->ruleMapper->deleteOfUser($id, $userId);
	}

	/**
	 * Show what a rule would do right now, without saving it or deleting anything.
	 *
	 * @return array{keep: list<FilesPruneFile>, delete: list<FilesPruneFile>}
	 * @throws InvalidRuleException
	 */
	public function preview(string $userId, string $folderPath, string $pattern, int $keepCount, int $minAgeDays, int $ignoreSmallerPercent): array {
		$folder = $this->validate($userId, $folderPath, $pattern, $keepCount, $minAgeDays, $ignoreSmallerPercent);
		$plan = $this->pruner->plan($folder, $userId, $pattern, $keepCount, $minAgeDays, $ignoreSmallerPercent);

		$format = static fn (File $file): array => [
			'name' => $file->getName(),
			'size' => $file->getSize(),
			'mtime' => $file->getMTime(),
			'smallerByPercent' => $plan->smallerByPercent[$file->getName()] ?? null,
		];

		return [
			'keep' => array_map($format, $plan->keep),
			'delete' => array_map($format, $plan->delete),
		];
	}

	/**
	 * @psalm-assert positive-int $keepCount
	 * @psalm-assert non-negative-int $minAgeDays
	 * @throws InvalidRuleException
	 */
	private function validate(string $userId, string $folderPath, string $pattern, int $keepCount, int $minAgeDays, int $ignoreSmallerPercent): Folder {
		if (mb_strlen($pattern) > self::MAX_PATTERN_LENGTH || @preg_match($pattern, '') === false) {
			throw new InvalidRuleException('pattern');
		}
		if ($keepCount < 1 || $keepCount > self::MAX_KEEP_COUNT) {
			throw new InvalidRuleException('keepCount');
		}
		if ($minAgeDays < 0 || $minAgeDays > self::MAX_MIN_AGE_DAYS) {
			throw new InvalidRuleException('minAgeDays');
		}
		if ($ignoreSmallerPercent < 0 || $ignoreSmallerPercent > 99) {
			throw new InvalidRuleException('ignoreSmallerPercent');
		}

		try {
			$folder = $this->rootFolder->getUserFolder($userId)->get($folderPath);
		} catch (NotFoundException|NotPermittedException) {
			throw new InvalidRuleException('folder');
		}
		if (!$folder instanceof Folder || !$this->pruner->isOwnFolder($folder, $userId)) {
			throw new InvalidRuleException('folder');
		}

		return $folder;
	}

	/**
	 * @return FilesPruneRule
	 */
	private function format(Rule $rule): array {
		try {
			$folder = $this->pruner->getFolder($rule->getUserId(), $rule->getFolderId());
			$path = $this->rootFolder->getUserFolder($rule->getUserId())->getRelativePath($folder->getPath());
		} catch (FolderUnavailableException) {
			$path = null;
		}

		return [
			'id' => $rule->getId(),
			'folder' => $path,
			'pattern' => $rule->getPattern(),
			'keepCount' => $rule->getKeepCount(),
			'minAgeDays' => $rule->getMinAgeDays(),
			'ignoreSmallerPercent' => $rule->getIgnoreSmallerPercent(),
		];
	}
}
