<!--
  - SPDX-FileCopyrightText: 2026 Calvin Walden
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Prune

A Nextcloud app that keeps the newest backups in a folder and deletes the older ones automatically.

![Prune in the personal settings, with rules for SMS Backup & Restore and AntennaPod, and a preview in which an incomplete SMS backup does not count as kept](screenshots/settings.jpg)

Every user can create rules for their own folders under **Personal settings → Prune**. A rule has:

| Setting | Meaning |
|---|---|
| Folder | Only files directly inside it are considered. The rule follows the folder when it is renamed or moved. |
| File name pattern | A regular expression with delimiters. Files with other names are never deleted. |
| Files to keep | This many of the newest matching files are always kept, however old they are. |
| Minimum age | Other matching files are only deleted once they are this many days old. 0 deletes them on the next run. |
| Smaller files | Files more than this many percent smaller than the average of the other matching files do not count as kept. 0 counts all files. |

The pattern only selects files. Their order and age come from the modification time, not from dates in their names. Names only decide the order of files with the same modification time.

**Preview** shows what a rule would delete right now, without deleting anything.

### Incomplete backups

When a backup is interrupted, the phone may upload a file that is cut off. It is the newest file, so it would take the place of a complete backup. To prevent that, much smaller files do not count toward the files to keep, and the preview marks them. New rules use 25%.

- A small file is not deleted right away. It goes like any other old file once there are enough newer complete backups.
- When backups really become smaller, the average follows and they count again. Until then more files are kept than usual. This takes longer the bigger the drop is.
- Only the size is checked. A backup that is cut off near the end still counts.
- Rules created before version 0.2.0 count all files until you edit them and set a percentage.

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

## Install or update

Prune needs Nextcloud 35. Make a backup first, then follow the steps for your setup. The same steps install Prune and update it to the latest [release](https://github.com/calvinrw/files_prune/releases).

Prune is not in the App Store, so Nextcloud does not update it automatically. "No upgrade required" in the output is fine.

### Nextcloud All-in-One and other Docker setups

Run this on the Docker host. It works as is for All-in-One. For the [official Docker image](https://github.com/nextcloud/docker), replace `nextcloud-aio-nextcloud` with the name of your Nextcloud container.

```sh
sudo docker exec --user www-data nextcloud-aio-nextcloud sh -c '
  set -e
  cd /var/www/html/custom_apps
  curl -fsSL -o /tmp/files_prune.tar.gz https://github.com/calvinrw/files_prune/releases/latest/download/files_prune.tar.gz
  tar -tzf /tmp/files_prune.tar.gz >/dev/null
  rm -rf files_prune
  tar -xzf /tmp/files_prune.tar.gz
  rm /tmp/files_prune.tar.gz
  php ../occ upgrade || [ $? -eq 3 ]
  php ../occ app:enable files_prune'
```

`/var/www/html` has to be on a volume, or at least `custom_apps` in it. Otherwise the app is lost when the container is recreated. All-in-One takes care of that.

### Without Docker

Run this on the server. Adjust the first two lines if needed: `NC` is the folder that contains `occ`, and `WEB_USER` is the user the web server runs as, for example `apache` on Fedora or `http` on Arch Linux.

```sh
NC=/var/www/nextcloud
WEB_USER=www-data

sudo -u "$WEB_USER" sh -c '
  set -e
  cd "$1/apps"
  archive=$(mktemp)
  curl -fsSL -o "$archive" https://github.com/calvinrw/files_prune/releases/latest/download/files_prune.tar.gz
  tar -tzf "$archive" >/dev/null
  rm -rf files_prune
  tar -xzf "$archive"
  rm "$archive"
  php ../occ upgrade || [ $? -eq 3 ]
  php ../occ app:enable files_prune' sh "$NC"
```

If `apps_paths` in your `config.php` sets another folder for installed apps, use that instead of `apps`.

Without a shell on the server, such as on shared hosting, download and extract `files_prune.tar.gz` on your computer and upload the `files_prune` folder into `apps`. To update, delete the old folder on the server first. Then enable Prune as an administrator under **Apps**, or confirm the update when Nextcloud asks for it.

### After a Nextcloud update

Prune and its rules are kept. If Prune does not support the new Nextcloud version yet, it is disabled and nothing is pruned until you install a compatible release.

### Remove

This keeps the rules in the database. For Docker:

```sh
sudo docker exec --user www-data nextcloud-aio-nextcloud php occ app:disable files_prune
sudo docker exec --user www-data nextcloud-aio-nextcloud rm -r /var/www/html/custom_apps/files_prune
```

Without Docker, with `NC` and `WEB_USER` set as above:

```sh
sudo -u "$WEB_USER" php "$NC/occ" app:disable files_prune
sudo -u "$WEB_USER" rm -r "$NC/apps/files_prune"
```

## Development

The tests need a Nextcloud server checkout with this repository in `apps/files_prune`.

```sh
composer install
php ../../occ app:enable files_prune
composer test
npm ci
npm run build
```

### Releases

GitHub Actions checks every change and builds the archive. To release, set the same version in `appinfo/info.xml`, `package.json` and `package-lock.json`, commit, and push a matching tag such as `v1.2.3`. The release is only published when all checks pass. `scripts/package.sh` builds the same archive locally on Linux.

## Credits and license

Prune is based on [Retention](https://github.com/nextcloud/files_retention) (`files_retention`) by Nextcloud GmbH and Nextcloud contributors, and includes code adapted from it. Those files keep the copyright notices of their authors, see [AUTHORS.md](AUTHORS.md). Prune is a separate app and not affiliated with Nextcloud GmbH.

Like Retention, it is licensed under the GNU Affero General Public License, version 3. Most files allow later versions too (`AGPL-3.0-or-later`), but the settings page is `AGPL-3.0-only`, so that applies to the app as a whole.

Parts of this app were written with the help of AI (Claude Code).
