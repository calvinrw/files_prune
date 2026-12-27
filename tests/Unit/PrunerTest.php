<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Calvin Walden
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FilesPrune\Tests\Unit;

use OCA\FilesPrune\Db\Rule;
use OCA\FilesPrune\Exception\FolderUnavailableException;
use OCA\FilesPrune\Service\Pruner;
use OCA\FilesPrune\Tests\BackupListing;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IHomeStorage;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\Storage\IStorage;
use OCP\IUser;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Test\TestCase;

#[AllowMockObjectsWithoutExpectations]
class PrunerTest extends TestCase {
	private IRootFolder&MockObject $rootFolder;
	private Pruner $pruner;

	protected function setUp(): void {
		parent::setUp();

		$this->rootFolder = $this->createMock(IRootFolder::class);
		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getTime')->willReturn(BackupListing::time(BackupListing::NOW));

		$this->pruner = new Pruner($this->rootFolder, $timeFactory, $this->createMock(LoggerInterface::class));
	}

	private function user(string $uid): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}

	private function file(string $name, int $mtime, string $owner = 'alice', int $size = 100): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn($name);
		$file->method('getMTime')->willReturn($mtime);
		$file->method('getSize')->willReturn($size);
		$file->method('getOwner')->willReturn($this->user($owner));
		return $file;
	}

	/**
	 * @param array<string, int> $listing
	 * @return list<File&MockObject>
	 */
	private function files(array $listing): array {
		$files = [];
		foreach ($listing as $name => $mtime) {
			$files[] = $this->file($name, $mtime);
		}
		// The order of a directory listing must not matter
		shuffle($files);
		return $files;
	}

	/**
	 * @param list<Node> $content
	 */
	private function folder(array $content, string $owner = 'alice', bool $home = true): Folder&MockObject {
		$storage = $this->createMock(IStorage::class);
		$storage->method('instanceOfStorage')->with(IHomeStorage::class)->willReturn($home);

		$folder = $this->createMock(Folder::class);
		$folder->method('getDirectoryListing')->willReturn($content);
		$folder->method('getOwner')->willReturn($this->user($owner));
		$folder->method('getStorage')->willReturn($storage);
		return $folder;
	}

	/**
	 * @param list<File> $files
	 * @return list<string>
	 */
	private static function names(array $files): array {
		return array_map(static fn (File $file): string => $file->getName(), $files);
	}

	public static function dataPlan(): array {
		return [
			'AntennaPod, keep 3' => [
				BackupListing::antennaPod(), BackupListing::ANTENNAPOD_PATTERN, 3, 0,
				['AntennaPodBackup-2026-12-24.db', 'AntennaPodBackup-2026-12-21.db', 'AntennaPodBackup-2026-12-18.db'],
				['AntennaPodBackup-2026-12-15.db', 'AntennaPodBackup-2026-12-12.db', 'AntennaPodBackup-2026-12-09.db', 'AntennaPodBackup-2026-11-24.db'],
			],
			'AntennaPod, keep 3 and everything newer than 14 days' => [
				BackupListing::antennaPod(), BackupListing::ANTENNAPOD_PATTERN, 3, 14,
				['AntennaPodBackup-2026-12-24.db', 'AntennaPodBackup-2026-12-21.db', 'AntennaPodBackup-2026-12-18.db', 'AntennaPodBackup-2026-12-15.db'],
				['AntennaPodBackup-2026-12-12.db', 'AntennaPodBackup-2026-12-09.db', 'AntennaPodBackup-2026-11-24.db'],
			],
			'SMS, calls in the same folder are ignored' => [
				BackupListing::sms(), BackupListing::SMS_PATTERN, 2, 0,
				['sms-20261220004910.xml', 'sms-20261213004909.xml'],
				['sms-20261206004908.xml', 'sms-20261129004907.xml'],
			],
			'calls, SMS in the same folder are ignored' => [
				BackupListing::sms(), BackupListing::CALLS_PATTERN, 1, 0,
				['calls-20261220004910.xml'],
				['calls-20261213004909.xml', 'calls-20261206004908.xml', 'calls-20261129004907.xml'],
			],
			'the newest files are kept however old they are' => [
				['sms-20200101000000.xml' => BackupListing::time('2020-01-01'), 'sms-20200108000000.xml' => BackupListing::time('2020-01-08')],
				BackupListing::SMS_PATTERN, 2, 7,
				['sms-20200108000000.xml', 'sms-20200101000000.xml'],
				[],
			],
			'equal times are ordered by the date in the name' => [
				array_fill_keys(array_keys(BackupListing::antennaPod()), 1_000_000_000), BackupListing::ANTENNAPOD_PATTERN, 6, 0,
				['AntennaPodBackup-2026-12-24.db', 'AntennaPodBackup-2026-12-21.db', 'AntennaPodBackup-2026-12-18.db', 'AntennaPodBackup-2026-12-15.db', 'AntennaPodBackup-2026-12-12.db', 'AntennaPodBackup-2026-12-09.db'],
				['AntennaPodBackup-2026-11-24.db'],
			],
			'an invalid stored count still keeps one file' => [
				BackupListing::sms(), BackupListing::SMS_PATTERN, 0, 0,
				['sms-20261220004910.xml'],
				['sms-20261213004909.xml', 'sms-20261206004908.xml', 'sms-20261129004907.xml'],
			],
			'an invalid stored pattern deletes nothing' => [
				BackupListing::sms(), '/(sms/', 1, 0, [], [],
			],
		];
	}

	#[DataProvider('dataPlan')]
	public function testPlan(array $listing, string $pattern, int $keepCount, int $minAgeDays, array $keep, array $delete): void {
		$plan = $this->pruner->plan($this->folder($this->files($listing)), 'alice', $pattern, $keepCount, $minAgeDays, 25);

		self::assertSame($keep, self::names($plan->keep));
		self::assertSame($delete, self::names($plan->delete));
	}

	public static function dataSmallFiles(): array {
		return [
			// sizes from newest to oldest, keep, percent, sizes kept, sizes deleted, marked
			'interrupted newest backup' => [[200, 634, 630, 626, 621], 2, 25, [200, 634, 630], [626, 621], [200]],
			'turned off' => [[200, 634, 630, 626, 621], 2, 0, [200, 634], [630, 626, 621], []],
			'empty file' => [[0, 634, 630], 1, 25, [0, 634], [630], [0]],
			'only slightly smaller' => [[500, 634, 630], 1, 25, [500], [634, 630], []],
			'exactly at the limit still counts' => [[75, 100, 100], 1, 25, [75], [100, 100], []],
			'just below the limit' => [[74, 100, 100], 1, 25, [74, 100], [100], [74]],
			'larger percentage' => [[200, 634, 630], 1, 80, [200], [634, 630], []],
			'several interrupted backups in a row' => [[90, 50, 120, 80, 630, 626], 2, 25, [90, 50, 120, 80, 630, 626], [], [90, 50, 120, 80]],
			'old interrupted backup is cleaned up' => [[634, 630, 200, 626], 2, 25, [634, 630], [200, 626], [200]],
			'fewer complete files than to keep' => [[200, 634], 3, 25, [200, 634], [], [200]],
			'single file' => [[10], 1, 25, [10], [], []],
			'all files are empty' => [[0, 0, 0], 1, 25, [0], [0, 0], []],
			'growing backups' => [[600, 500, 400, 300, 200, 100], 2, 25, [600, 500], [400, 300, 200, 100], [200, 100]],
		];
	}

	#[DataProvider('dataSmallFiles')]
	public function testSmallFilesDoNotCount(array $sizes, int $keepCount, int $percent, array $keep, array $delete, array $small): void {
		$files = [];
		foreach ($sizes as $i => $size) {
			$files[] = $this->file("sms-$i.xml", 1000 - $i, size: $size);
		}
		shuffle($files);

		$plan = $this->pruner->plan($this->folder($files), 'alice', '/^sms-/', $keepCount, 0, $percent);

		$getSizes = static fn (array $files): array => array_map(static fn (File $file): int|float => $file->getSize(), $files);
		self::assertSame($keep, $getSizes($plan->keep));
		self::assertSame($delete, $getSizes($plan->delete));
		self::assertSame($small, $getSizes(array_values(array_filter([...$plan->keep, ...$plan->delete], static fn (File $file): bool => isset($plan->smallerByPercent[$file->getName()])))));
	}

	/**
	 * Run a rule after every new backup, until backups that really became smaller are treated as normal
	 */
	#[DataProvider('dataShrunkBackups')]
	public function testShrunkBackupsCountAgain(int $newSize, int $maxRuns): void {
		$files = [$this->file('sms-2.xml', 2, size: 600), $this->file('sms-1.xml', 1, size: 600)];
		for ($run = 1; $run <= $maxRuns; $run++) {
			array_unshift($files, $this->file('sms-' . ($run + 2) . '.xml', $run + 2, size: $newSize));
			$files = $this->pruner->plan($this->folder($files), 'alice', '/^sms-/', 2, 0, 25)->keep;
			if (count($files) === 2 && $files[1]->getSize() === $newSize) {
				$this->addToAssertionCount(1);
				return;
			}
		}
		self::fail("Still keeps the larger backups after $maxRuns runs");
	}

	public static function dataShrunkBackups(): array {
		return [
			'a third smaller' => [400, 4],
			'half' => [300, 6],
			'a sixth of the size' => [100, 32],
		];
	}

	public function testPlanIgnoresFoldersAndFilesOfOthers(): void {
		$subfolder = $this->createMock(Folder::class);
		$subfolder->method('getName')->willReturn('sms-20200101000000.xml');
		$shared = $this->file('sms-20200101000001.xml', 1, 'bob');

		$plan = $this->pruner->plan($this->folder([...$this->files(BackupListing::sms()), $subfolder, $shared]), 'alice', BackupListing::SMS_PATTERN, 3, 0, 25);

		self::assertSame(['sms-20261129004907.xml'], self::names($plan->delete));
		self::assertCount(3, $plan->keep);
	}

	public function testPruneContinuesAfterFailure(): void {
		$newest = $this->file('sms-3.xml', 3);
		$newest->expects(self::never())->method('delete');
		$locked = $this->file('sms-2.xml', 2);
		$locked->expects(self::once())->method('delete')->willThrowException(new \Exception('locked'));
		$oldest = $this->file('sms-1.xml', 1);
		$oldest->expects(self::once())->method('delete');

		$this->mockUserFolder([$this->folder([$newest, $locked, $oldest])]);

		self::assertSame(1, $this->pruner->prune($this->rule('/^sms-/', 1)));
	}

	public static function dataFolderUnavailable(): array {
		return [
			'folder of another user' => ['bob', true],
			'team folder or external storage' => ['alice', false],
		];
	}

	#[DataProvider('dataFolderUnavailable')]
	public function testPruneRejectsForeignFolder(string $owner, bool $home): void {
		$file = $this->file('sms-1.xml', 1);
		$file->expects(self::never())->method('delete');
		$this->mockUserFolder([$this->folder([$this->file('sms-2.xml', 2), $file], $owner, $home)]);

		$this->expectException(FolderUnavailableException::class);
		$this->pruner->prune($this->rule('/^sms-/', 1));
	}

	public function testPruneWithoutFolder(): void {
		$this->mockUserFolder([]);

		$this->expectException(FolderUnavailableException::class);
		$this->pruner->prune($this->rule('/^sms-/', 1));
	}

	/**
	 * @param list<Folder> $nodes
	 */
	private function mockUserFolder(array $nodes): void {
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->with(42)->willReturn($nodes);
		$this->rootFolder->method('getUserFolder')->with('alice')->willReturn($userFolder);
	}

	private function rule(string $pattern, int $keepCount): Rule {
		$rule = new Rule();
		$rule->setId(1);
		$rule->setUserId('alice');
		$rule->setFolderId(42);
		$rule->setPattern($pattern);
		$rule->setKeepCount($keepCount);
		$rule->setMinAgeDays(0);
		$rule->setIgnoreSmallerPercent(0);
		return $rule;
	}
}
