<!--
  - SPDX-FileCopyrightText: 2026 Calvin Walden
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Prune

A Nextcloud app that keeps the newest backups in a folder and deletes the older ones automatically.

Every user can create rules for their own folders under **Personal settings → Prune**. A rule has:

| Setting | Meaning |
|---|---|
| Folder | Only files directly inside it are considered. The rule follows the folder when it is renamed or moved. |
| File name pattern | A regular expression with delimiters. Files with other names are never deleted. |
| Files to keep | This many of the newest matching files are always kept, however old they are. |
| Minimum age | Other matching files are only deleted once they are this many days old. 0 deletes them on the next run. |

The pattern only selects files. Their order and age come from the modification time, not from dates in their names. Names only decide the order of files with the same modification time.

**Preview** shows what a rule would delete right now, without deleting anything.

## Example patterns

| App | Pattern |
|---|---|
| AntennaPod | `/^AntennaPodBackup-\d{4}-\d{2}-\d{2}\.db$/` |
| SMS Backup & Restore, messages | `/^sms-\d{14}\.xml$/` |
| SMS Backup & Restore, calls | `/^calls-\d{14}\.xml$/` |

Use separate rules for messages and calls. A single rule for both would count them together.

## Good to know

- Rules run once a day as a background job, so [cron](https://docs.nextcloud.com/server/stable/admin_manual/configuration_server/background_jobs_configuration.html) has to work.
- Deleted files go to the trash bin of their owner, where they still use space until the trash bin expires. Without the Deleted files app they are deleted permanently.
- Shared folders, team folders and external storages are not supported, so a rule can only delete files of the user who created it.

## Development

The tests need a Nextcloud server checkout with this repository in `apps/files_prune`.

```sh
composer install
php ../../occ app:enable files_prune
composer test
npm ci
npm run build
```

## Credits and license

Prune is based on [Retention](https://github.com/nextcloud/files_retention) (`files_retention`) by Nextcloud GmbH and Nextcloud contributors, and includes code adapted from it. Those files keep the copyright notices of their authors, see [AUTHORS.md](AUTHORS.md). Prune is a separate app and not affiliated with Nextcloud GmbH.

Like Retention, it is licensed under the GNU Affero General Public License, version 3. Most files allow later versions too (`AGPL-3.0-or-later`), but the settings page is `AGPL-3.0-only`, so that applies to the app as a whole.

Parts of this app were written with the help of AI (Claude Code).
