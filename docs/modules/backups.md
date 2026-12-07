---
title: Backups
description: Daily database backups, copied to the disks you choose, with a screen to make and download them and a command to restore one.
order: 14
---

# Backups

The `lynxcms/backup` module backs up the site's database every day, and whenever someone asks for a backup. Each **backup** is one zip, copied to every disk you choose. It holds everything in the database: pages and their values, drafts, revisions, the activity log, users, roles and your app's own tables. Restoring one puts the whole site back as it was when the backup was made.

Lynx backs up SQLite and PostgreSQL. The module builds on [spatie/laravel-backup](https://spatie.be/docs/laravel-backup), which zips, encrypts, copies and cleans up the backups.

![The Backups screen in the Lynx admin, with daily backups and one made from the admin](https://raw.githubusercontent.com/LynxCMS/lynxcms/main/packages/backup/screenshots/backups.png)

## Setting up

```bash
composer require lynxcms/backup
php artisan lynx:migrate
```

Once the module is installed, Laravel's scheduler backs up the database every day at 02:00. The scheduler needs its cron entry, which every Laravel app with scheduled tasks has. To back up now from the command line:

```bash
php artisan lynx:backup:database --reason="Before the redesign"
```

SQLite needs no extra program: Lynx copies the database with SQLite's `VACUUM INTO`, and writes keep working while it copies. PostgreSQL needs `pg_dump`, from the PostgreSQL client of the same version as the server or newer.

**Back up now** on the Backups screen runs on Laravel's queue, and so does the backup Insights makes before an approval. A site that uses them needs a [queue worker](https://laravel.com/docs/queues#running-the-queue-worker) (`php artisan queue:work`). The scheduled backup and `lynx:backup:database` run without one.

## Keeping backups safe

By default, backups go to the `local` disk, in `storage/app/private/backups`, outside the public folder. A backup on the same server as the site is lost with the server, so add a second disk somewhere else. Any [filesystem disk](https://laravel.com/docs/filesystem) works, such as S3 or Cloudflare R2:

```ini
LYNX_BACKUP_DISKS=local,s3
```

A backup holds every user's password hash and two-factor secret. Set a password, and each zip is encrypted with AES-256:

```ini
LYNX_BACKUP_PASSWORD=a-long-random-password
```

Keep the password somewhere other than the server too. Without it, an encrypted backup can't be opened, even by you.

## Retention

After each backup, the oldest ones are removed. Spatie's default strategy keeps:

- every backup for 7 days,
- one a day for the next 16 days,
- one a week for the next 8 weeks,
- one a month for the next 4 months,
- one a year for the next 2 years.

With one backup a day, that is about 37 zips on each disk once the site is two years old. A site whose zips are 20 MB uses about 740 MB per disk. When the backups pass 5,000 MB, the oldest are removed first. To keep more or fewer, publish Spatie's config file and change `cleanup` in `config/backup.php`:

```bash
php artisan vendor:publish --provider="Spatie\Backup\BackupServiceProvider" --tag=backup-config
```

Lynx sets the rest of Spatie's settings itself, from `config/lynx-backup.php`.

The cache can make every backup larger. Laravel's `database` cache store keeps the cache in the database, so each backup carries it: on one demo site, the cache was 51 MB of a 68 MB database. Use the `file` store, or `redis` where the server has it:

```ini
CACHE_STORE=file
```

## The Backups screen

**Settings > Backups** lists the backups, newest first, with when each was made, its size, why it was made and who asked. It shows the schedule, the disks and whether the zips are encrypted.

- **Back up now** queues a backup. Its row shows it running until it is done.
- **Download** sends a backup's zip after you confirm your password.
- **Delete** removes a backup from every disk.
- **Include files** adds the files in `storage/app` to each backup, uploaded media included. Backups then take longer and use more space. Files on a remote disk, such as S3, stay out: that provider keeps its own copies.
- **SQLite format** chooses between a copy of the database file (the default), which any SQLite tool opens, and an SQL dump, which needs the `sqlite3` program. The choice shows only when `sqlite3` is installed.

The screen needs the `backup.manage` permission. Only superusers have it unless you grant it to a role, since a backup holds every user's password hash.

## Restoring a backup

Restoring replaces the whole database, so it runs from the command line only. Find the backup's number on the Backups screen, then:

```bash
php artisan lynx:backup:restore 42
```

The command asks you to type the database's name (the file's name for SQLite), then:

1. puts the site in maintenance mode,
2. makes a **safety backup** of the database as it is now,
3. replaces the database with the backup,
4. runs `lynx:migrate`, so a backup from an older Lynx version gets its newer tables,
5. clears the cache and brings the site back up, unless it was down before.

When the restore fails, the database is left as it was, or the safety backup is put back, and the site stays down if its database changed. When `lynx:migrate` fails afterwards, the command names the safety backup. To undo a restore, restore the safety backup: its reason names the backup it came before.

`--files` also puts back the files a backup holds, inside the folders it backed up. Files added since stay.

Restore with `lynx:backup:restore`. The restore package Lynx builds on adds a `backup:restore` command of its own, which skips the archive checks and the safety backup, and leaves the list of backups as the backup had it.

## Backups before risky changes

Other parts of Lynx ask for a backup before a change that is hard to undo:

- `lynx:migrate` offers to back up the database before it applies database changes. `--force --backup` backs up without asking, for deploy scripts. See [Upgrading](/prologue/upgrade#updating).
- [Insights](/modules/insights#backing-up-before-an-approval) backs up the database before an approved plan runs.

Your own code can ask for one through the `DatabaseBackups` contract from `lynxcms/contracts`. Call it from a queued job or a command, since a large database takes a while:

```php
use LynxCms\Contracts\Backups\DatabaseBackups;

$backups = app(DatabaseBackups::class);

if ($backups->isAvailable()) {
    $backup = $backups->create('Before the price import');
}
```

`create()` returns a `BackupReference` with the backup's id, disks, path and size, and throws `CouldNotBackUp` when the backup fails. The module fires `BackupStarted`, `BackupCompleted` and `BackupFailed` for each backup, and `BackupRestored` after a restore.

## Checks

[`lynx:doctor`](/reference/artisan#checking-a-site) warns when:

- the connection's driver is neither SQLite nor PostgreSQL,

- no backup finished in the last 26 hours, which usually means the scheduler is not running,
- a backup has been queued or running for 30 minutes, which usually means no queue worker runs,
- the latest backup failed,
- `pg_dump`, or `sqlite3` for SQL dumps, is missing,
- backups go to one disk only,
- a local disk has less free space than two more backups,
- the cache is stored in the database,
- backups have no password.

## Configuration

Publish the config file with `php artisan vendor:publish --tag=lynx-backup-config`. Most settings have an `.env` variable.

| Key | Default | Description |
| --- | --- | --- |
| `connection` | `LYNX_BACKUP_CONNECTION` (null) | The connection to back up; null is the default connection. |
| `schedule` | `LYNX_BACKUP_SCHEDULE` (`daily`) | When the scheduler backs up: `daily`, a cron expression, or empty for never. |
| `time` | `02:00` | The time of the daily backup. |
| `disks` | `LYNX_BACKUP_DISKS` (`local`) | The disks that get a copy of each backup, separated by commas. |
| `path` | `backups` | The folder on each disk. |
| `password` | `LYNX_BACKUP_PASSWORD` (null) | Encrypts each zip with AES-256. |
| `sqlite_format` | `LYNX_BACKUP_SQLITE_FORMAT` (`copy`) | `copy` or `dump`. The Backups screen's choice takes precedence. |
| `include_files` | `LYNX_BACKUP_INCLUDE_FILES` (false) | Adds `files` to each backup. The Backups screen's switch takes precedence. |
| `files` | `storage/app` | The folders added when files are included. |
