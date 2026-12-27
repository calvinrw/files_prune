<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2017 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 Calvin Walden
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Adapted from https://github.com/nextcloud/files_retention
 */

namespace OCA\FilesPrune\BackgroundJob;

use OC\Files\Filesystem;
use OCA\FilesPrune\Db\RuleMapper;
use OCA\FilesPrune\Exception\FolderUnavailableException;
use OCA\FilesPrune\Service\Pruner;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

class PruneJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private readonly RuleMapper $ruleMapper,
		private readonly Pruner $pruner,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct($time);
		// Run once a day
		$this->setInterval(24 * 60 * 60);
		$this->setTimeSensitivity(self::TIME_INSENSITIVE);
	}

	#[\Override]
	protected function run($argument): void {
		foreach ($this->ruleMapper->findAll() as $rule) {
			try {
				$this->setupFilesystem($rule->getUserId());
				$deleted = $this->pruner->prune($rule);
				$this->logger->info("Rule {$rule->getId()} of user {$rule->getUserId()} deleted $deleted files");
			} catch (FolderUnavailableException $e) {
				// The folder can come back, for example from the trash bin, so the rule stays
				$this->logger->info("Skipping rule {$rule->getId()}: " . $e->getMessage());
			} catch (\Throwable $e) {
				// A problem with one rule must not stop the rules of other users
				$this->logger->error("Rule {$rule->getId()} failed", ['exception' => $e]);
			}
		}
	}

	/**
	 * The trash bin only moves files to the trash when the legacy filesystem is
	 * set up for their owner. Otherwise they would be deleted permanently.
	 */
	private function setupFilesystem(string $userId): void {
		$root = '/' . $userId . '/files';
		if (Filesystem::getRoot() !== $root) {
			Filesystem::tearDown();
			Filesystem::init($userId, $root);
		}
	}
}
