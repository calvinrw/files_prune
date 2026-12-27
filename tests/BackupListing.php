<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Calvin Walden
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FilesPrune\Tests;

/**
 * Names and times of real backups made by AntennaPod and SMS Backup & Restore.
 */
final class BackupListing {
	/** Two days after the newest AntennaPod backup */
	public const NOW = '2026-12-26 12:00:00';

	public const ANTENNAPOD_PATTERN = '/^AntennaPodBackup-\d{4}-\d{2}-\d{2}\.db$/';
	public const SMS_PATTERN = '/^sms-\d{14}\.xml$/';
	public const CALLS_PATTERN = '/^calls-\d{14}\.xml$/';

	/** @return array<string, int> Modification time by name */
	public static function antennaPod(): array {
		$files = [];
		foreach (['2026-11-24', '2026-12-09', '2026-12-12', '2026-12-15', '2026-12-18', '2026-12-21', '2026-12-24'] as $date) {
			$files["AntennaPodBackup-$date.db"] = self::time("$date 03:00:00");
		}
		return $files;
	}

	/** @return array<string, int> Modification time by name */
	public static function sms(): array {
		$files = [];
		foreach (['calls', 'sms'] as $type) {
			foreach (['20261129004907', '20261206004908', '20261213004909', '20261220004910'] as $stamp) {
				$files["$type-$stamp.xml"] = self::time($stamp);
			}
		}
		return $files;
	}

	public static function time(string $time): int {
		return (new \DateTimeImmutable($time, new \DateTimeZone('UTC')))->getTimestamp();
	}
}
