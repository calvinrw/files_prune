<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2017 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 Calvin Walden
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Adapted from https://github.com/nextcloud/files_retention
 */

namespace OCA\FilesPrune\Service;

use OCA\FilesPrune\Db\Rule;
use OCA\FilesPrune\Exception\FolderUnavailableException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IHomeStorage;
use OCP\Files\IRootFolder;
use Psr\Log\LoggerInterface;

class Pruner {
	private const SECONDS_PER_DAY = 24 * 60 * 60;

	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly ITimeFactory $timeFactory,
		private readonly LoggerInterface $logger,
	) {
	}

	/**
	 * @throws FolderUnavailableException
	 */
	public function getFolder(string $userId, int $folderId): Folder {
		foreach ($this->rootFolder->getUserFolder($userId)->getById($folderId) as $node) {
			if ($node instanceof Folder && $this->isOwnFolder($node, $userId)) {
				return $node;
			}
		}

		throw new FolderUnavailableException("Folder $folderId of user $userId is not available");
	}

	/**
	 * Received shares, team folders and external storages are not supported,
	 * so that a rule can only ever delete files of the user who created it.
	 */
	public function isOwnFolder(Folder $folder, string $userId): bool {
		return $folder->getOwner()?->getUID() === $userId
			&& $folder->getStorage()->instanceOfStorage(IHomeStorage::class);
	}

	/**
	 * Only looks at files directly inside the folder, never at subfolders.
	 *
	 * @param positive-int $keepCount Number of newest matching files to keep regardless of their age
	 * @param non-negative-int $minAgeDays Other matching files are kept until they are this old
	 */
	public function plan(Folder $folder, string $userId, string $pattern, int $keepCount, int $minAgeDays): PrunePlan {
		$files = [];
		foreach ($folder->getDirectoryListing() as $node) {
			// Files others shared with the user can be mounted between the user's own files
			if ($node instanceof File
				&& $node->getOwner()?->getUID() === $userId
				&& $this->matchesPattern($node, $pattern)) {
				$files[] = $node;
			}
		}

		// Newest first. Backups usually have the date in their name, so that decides when the times are equal.
		usort($files, static fn (File $a, File $b): int => ($b->getMTime() <=> $a->getMTime())
			?: strnatcmp($b->getName(), $a->getName()));

		$deleteUntil = $this->timeFactory->getTime() - $minAgeDays * self::SECONDS_PER_DAY;

		// Never trust a stored count below 1, it would delete the last backup
		$keep = array_splice($files, 0, max(1, $keepCount));
		$delete = [];
		foreach ($files as $file) {
			if ($file->getMTime() <= $deleteUntil) {
				$delete[] = $file;
			} else {
				$keep[] = $file;
			}
		}

		return new PrunePlan($keep, $delete);
	}

	/**
	 * @return int Number of deleted files
	 * @throws FolderUnavailableException
	 */
	public function prune(Rule $rule): int {
		$folder = $this->getFolder($rule->getUserId(), $rule->getFolderId());
		$plan = $this->plan($folder, $rule->getUserId(), $rule->getPattern(), $rule->getKeepCount(), $rule->getMinAgeDays());

		$deleted = 0;
		foreach ($plan->delete as $file) {
			$fileId = $file->getId();
			try {
				$file->delete();
				$deleted++;
				$this->logger->debug("Rule {$rule->getId()} deleted file $fileId");
			} catch (\Exception $e) {
				// For example locked, because it is being downloaded. The next run tries again.
				$this->logger->warning("Rule {$rule->getId()} could not delete file $fileId", ['exception' => $e]);
			}
		}

		return $deleted;
	}

	private function matchesPattern(File $file, string $pattern): bool {
		$result = @preg_match($pattern, $file->getName());
		if ($result === false) {
			$this->logger->warning('Keeping file ' . $file->getId() . ', because matching its name failed: ' . preg_last_error_msg());
		}

		return $result === 1;
	}
}
