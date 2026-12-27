<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Calvin Walden
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FilesPrune\Tests\Integration;

use OC\Files\Filesystem;
use OCA\FilesPrune\BackgroundJob\PruneJob;
use OCA\FilesPrune\Db\RuleMapper;
use OCA\FilesPrune\Exception\InvalidRuleException;
use OCA\FilesPrune\Service\RuleService;
use OCA\FilesPrune\Tests\BackupListing;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\BackgroundJob\IJobList;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Server;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Test\TestCase;

/**
 * Runs rules on real files of real users, including the trash bin.
 */
#[Group('DB')]
class PruneTest extends TestCase {
	private RuleService $service;
	private RuleMapper $mapper;
	/** @var array<string, IUser> */
	private array $users = [];

	protected function setUp(): void {
		parent::setUp();

		Server::get(IAppManager::class)->enableApp('files_trashbin');
		Server::get(IAppManager::class)->loadApp('files_trashbin');

		$this->service = Server::get(RuleService::class);
		$this->mapper = Server::get(RuleMapper::class);
		foreach (['alice', 'bob'] as $name) {
			$uid = $this->getUniqueID("prune-$name-");
			$user = Server::get(IUserManager::class)->createUser($uid, $this->getUniqueID('Pw-', 20));
			self::assertInstanceOf(IUser::class, $user);
			$this->users[$name] = $user;
		}
	}

	protected function tearDown(): void {
		foreach ($this->users as $user) {
			$user->delete();
		}
		Filesystem::tearDown();
		parent::tearDown();
	}

	private function uid(string $name): string {
		return $this->users[$name]->getUID();
	}

	/**
	 * @param array<string, int> $listing
	 */
	private function createFiles(string $name, string $path, array $listing): Folder {
		$userFolder = Server::get(IRootFolder::class)->getUserFolder($this->uid($name));
		$folder = $userFolder->nodeExists($path) ? $userFolder->get($path) : $userFolder->newFolder($path);
		self::assertInstanceOf(Folder::class, $folder);
		foreach ($listing as $fileName => $mtime) {
			$folder->newFile($fileName, 'backup')->touch($mtime);
		}
		return $folder;
	}

	/** @return list<string> */
	private function listFiles(string $name, string $path): array {
		$folder = Server::get(IRootFolder::class)->getUserFolder($this->uid($name))->get($path);
		self::assertInstanceOf(Folder::class, $folder);
		$names = array_map(static fn ($node): string => $node->getName(), $folder->getDirectoryListing());
		sort($names);
		return $names;
	}

	/** @return list<string> Original names, the trash bin appends the time of deletion */
	private function listTrash(string $name): array {
		$path = $this->uid($name) . '/files_trashbin/files';
		$root = Server::get(IRootFolder::class);
		if (!$root->nodeExists($path)) {
			return [];
		}
		$folder = $root->get($path);
		self::assertInstanceOf(Folder::class, $folder);
		$names = array_map(static fn ($node): string => preg_replace('/\.d\d+$/', '', $node->getName()), $folder->getDirectoryListing());
		sort($names);
		return $names;
	}

	private function runJob(): void {
		// Cron starts without a user or filesystem
		self::logout();
		Filesystem::tearDown();

		$job = Server::get(PruneJob::class);
		self::invokePrivate($job, 'run', [null]);
	}

	public function testJobIsRegistered(): void {
		self::assertTrue(Server::get(IJobList::class)->has(PruneJob::class, null));
	}

	public function testJobMovesOldBackupsOfAllUsersToTheirTrash(): void {
		$notes = ['notes.txt' => BackupListing::time('2020-01-01')];
		foreach (['alice', 'bob'] as $name) {
			$this->createFiles($name, 'Backups', []);
			$this->createFiles($name, 'Backups/SMS', BackupListing::sms() + $notes);
			$this->createFiles($name, 'Backups/AntennaPod', BackupListing::antennaPod());
			$this->service->addRule($this->uid($name), 'Backups/SMS', BackupListing::SMS_PATTERN, 2, 0, 0);
			$this->service->addRule($this->uid($name), 'Backups/SMS', BackupListing::CALLS_PATTERN, 3, 0, 0);
			$this->service->addRule($this->uid($name), 'Backups/AntennaPod', BackupListing::ANTENNAPOD_PATTERN, 1, 0, 0);
		}

		$this->runJob();

		foreach (['alice', 'bob'] as $name) {
			self::assertSame([
				'calls-20261206004908.xml',
				'calls-20261213004909.xml',
				'calls-20261220004910.xml',
				'notes.txt',
				'sms-20261213004909.xml',
				'sms-20261220004910.xml',
			], $this->listFiles($name, 'Backups/SMS'));
			self::assertSame(['AntennaPodBackup-2026-12-24.db'], $this->listFiles($name, 'Backups/AntennaPod'));
			self::assertSame([
				'AntennaPodBackup-2026-11-24.db',
				'AntennaPodBackup-2026-12-09.db',
				'AntennaPodBackup-2026-12-12.db',
				'AntennaPodBackup-2026-12-15.db',
				'AntennaPodBackup-2026-12-18.db',
				'AntennaPodBackup-2026-12-21.db',
				'calls-20261129004907.xml',
				'sms-20261129004907.xml',
				'sms-20261206004908.xml',
			], $this->listTrash($name));
		}
	}

	public function testRuleFollowsRenamedFolderAndSurvivesMissingOne(): void {
		$folder = $this->createFiles('alice', 'SMS', BackupListing::sms());
		$this->service->addRule($this->uid('alice'), 'SMS', BackupListing::SMS_PATTERN, 1, 0, 0);

		$folder->move($folder->getParent()->getPath() . '/Messages');
		self::assertSame('/Messages', $this->service->getRules($this->uid('alice'))[0]['folder']);
		$this->runJob();
		self::assertCount(5, $this->listFiles('alice', 'Messages'));

		Server::get(IRootFolder::class)->getUserFolder($this->uid('alice'))->get('Messages')->delete();
		$this->runJob();
		self::assertNull($this->service->getRules($this->uid('alice'))[0]['folder']);
	}

	public function testPreviewDeletesNothing(): void {
		$this->createFiles('alice', 'SMS', BackupListing::sms());

		$preview = $this->service->preview($this->uid('alice'), 'SMS', BackupListing::SMS_PATTERN, 3, 0, 0);

		self::assertSame(['sms-20261129004907.xml'], array_column($preview['delete'], 'name'));
		self::assertCount(3, $preview['keep']);
		self::assertCount(8, $this->listFiles('alice', 'SMS'));
		self::assertSame([], $this->service->getRules($this->uid('alice')));
	}

	public function testUsersCannotSeeOrDeleteRulesOfOthers(): void {
		$this->createFiles('alice', 'SMS', []);
		$rule = $this->service->addRule($this->uid('alice'), 'SMS', BackupListing::SMS_PATTERN, 1, 0, 0);

		self::assertSame([], $this->service->getRules($this->uid('bob')));
		self::assertFalse($this->service->deleteRule($this->uid('bob'), $rule['id']));
		self::assertSame([$rule], $this->service->getRules($this->uid('alice')));
		self::assertTrue($this->service->deleteRule($this->uid('alice'), $rule['id']));
		self::assertSame([], $this->service->getRules($this->uid('alice')));
	}

	public function testInterruptedBackupDoesNotReplaceCompleteOne(): void {
		$folder = $this->createFiles('alice', 'SMS', BackupListing::sms());
		foreach ($folder->getDirectoryListing() as $file) {
			$mtime = $file->getMTime();
			$file->putContent(str_repeat('x', 1000));
			$file->touch($mtime);
		}
		$folder->newFile('sms-20261227004911.xml', 'cut off')->touch(BackupListing::time('20261227004911'));
		$this->service->addRule($this->uid('alice'), 'SMS', BackupListing::SMS_PATTERN, 1, 0, 25);

		$preview = $this->service->preview($this->uid('alice'), 'SMS', BackupListing::SMS_PATTERN, 1, 0, 25);
		self::assertSame(['sms-20261227004911.xml' => 99, 'sms-20261220004910.xml' => null], array_column($preview['keep'], 'smallerByPercent', 'name'));

		$this->runJob();
		self::assertSame(['sms-20261220004910.xml', 'sms-20261227004911.xml'], array_values(preg_grep('/^sms/', $this->listFiles('alice', 'SMS'))));
	}

	public function testUpdateRule(): void {
		$this->createFiles('alice', 'SMS', BackupListing::sms());
		$this->createFiles('alice', 'AntennaPod', BackupListing::antennaPod());
		$other = $this->service->addRule($this->uid('alice'), 'SMS', BackupListing::CALLS_PATTERN, 4, 0, 0);
		$rule = $this->service->addRule($this->uid('alice'), 'SMS', BackupListing::SMS_PATTERN, 1, 0, 0);

		$updated = $this->service->updateRule($this->uid('alice'), $rule['id'], 'AntennaPod', BackupListing::ANTENNAPOD_PATTERN, 5, 7, 40);

		self::assertSame([
			'id' => $rule['id'],
			'folder' => '/AntennaPod',
			'pattern' => BackupListing::ANTENNAPOD_PATTERN,
			'keepCount' => 5,
			'minAgeDays' => 7,
			'ignoreSmallerPercent' => 40,
		], $updated);
		self::assertSame([$other, $updated], $this->service->getRules($this->uid('alice')));

		// The job uses the new settings, not the old ones
		$this->runJob();
		self::assertCount(8, $this->listFiles('alice', 'SMS'));
		self::assertCount(5, $this->listFiles('alice', 'AntennaPod'));
	}

	public function testInvalidUpdateChangesNothing(): void {
		$this->createFiles('alice', 'SMS', []);
		$rule = $this->service->addRule($this->uid('alice'), 'SMS', BackupListing::SMS_PATTERN, 1, 0, 0);

		try {
			$this->service->updateRule($this->uid('alice'), $rule['id'], 'SMS', '/(sms/', 5, 0, 0);
			self::fail('The pattern is invalid');
		} catch (InvalidRuleException $e) {
			self::assertSame('pattern', $e->getMessage());
		}
		self::assertSame([$rule], $this->service->getRules($this->uid('alice')));
	}

	public function testUsersCannotUpdateRulesOfOthers(): void {
		$this->createFiles('alice', 'SMS', []);
		$this->createFiles('bob', 'SMS', []);
		$rule = $this->service->addRule($this->uid('alice'), 'SMS', BackupListing::SMS_PATTERN, 1, 0, 0);

		$this->expectException(DoesNotExistException::class);
		$this->service->updateRule($this->uid('bob'), $rule['id'], 'SMS', BackupListing::SMS_PATTERN, 5, 0, 0);
	}

	public static function dataInvalidRule(): array {
		return [
			'missing folder' => ['Missing', '/a/', 1, 0, 0, 'folder'],
			'file instead of folder' => ['SMS/file.xml', '/a/', 1, 0, 0, 'folder'],
			'outside of own files' => ['../../', '/a/', 1, 0, 0, 'folder'],
			'empty pattern' => ['SMS', '', 1, 0, 0, 'pattern'],
			'no delimiters' => ['SMS', 'sms-1', 1, 0, 0, 'pattern'],
			'broken pattern' => ['SMS', '/(sms/', 1, 0, 0, 'pattern'],
			'too long pattern' => ['SMS', '/' . str_repeat('a', 511) . '/', 1, 0, 0, 'pattern'],
			'keep nothing' => ['SMS', '/a/', 0, 0, 0, 'keepCount'],
			'negative percentage' => ['SMS', '/a/', 1, 0, -1, 'ignoreSmallerPercent'],
			'100 percent' => ['SMS', '/a/', 1, 0, 100, 'ignoreSmallerPercent'],
			'negative age' => ['SMS', '/a/', 1, -1, 0, 'minAgeDays'],
		];
	}

	#[DataProvider('dataInvalidRule')]
	public function testInvalidRule(string $path, string $pattern, int $keepCount, int $minAgeDays, int $ignoreSmallerPercent, string $error): void {
		$this->createFiles('alice', 'SMS', ['file.xml' => 1]);

		$this->expectException(InvalidRuleException::class);
		$this->expectExceptionMessage($error);
		$this->service->addRule($this->uid('alice'), $path, $pattern, $keepCount, $minAgeDays, $ignoreSmallerPercent);
	}

	public function testRulesAreRemovedWithTheUser(): void {
		$this->createFiles('alice', 'SMS', []);
		$uid = $this->uid('alice');
		$this->service->addRule($uid, 'SMS', BackupListing::SMS_PATTERN, 1, 0, 0);

		$this->users['alice']->delete();
		unset($this->users['alice']);

		self::assertSame([], $this->mapper->findAllOfUser($uid));
	}
}
