# Backup and restore

| Command in the backend container | What it does |
|---|---|
| `php spark aaib:backup` | Saves the database and the uploaded files, then checks that the copy is complete |
| `php spark aaib:restore-test [file]` | Proves that a backup works: restores it into the separate database `aaib_test_restore`, compares every table with the current data, and removes that database. **The current data is only read** |
| `php spark aaib:restore <file>` | **Replaces** the current database. Asks for the name of the database and saves the present state first |

## What is saved

| File | Content |
|---|---|
| `aaib-20261230-150831.sql` | Database, made by a person. Never removed automatically |
| `aaib-20261230-150831-uploads.tar.gz` | Uploaded files at the same moment. Missing when there are none |
| `aaib-auto-….sql`, `aaib-auto-…-uploads.tar.gz` | The same, made by the scheduler |

- **Automatic:** once a day. Interval and keeping time (14 days at the start) are under *Notification Settings*. The three newest always stay.
- **Failure:** the Super Admins get a notification, and *Automatic jobs* shows the reason.
- **Checked each time:** the file ends as `mysqldump` ends it, and it contains every table.
- **Private:** the folder is outside of `backend/public`, so no browser can open it. Backups contain personal data and password hashes. Keep copies as safe as the database.

| Environment | Where the files are |
|---|---|
| Development | In the volume `aaib-inventory_writable`, folder `backups`. Copy them out (below) |
| Production | In the folder `BACKUP_DIR` of `.env.production`, outside of Docker |

**A backup on the same disk is lost with that disk.** Copy the files to another computer or drive every day, for example with `rsync` or the backup
program AAIB already uses. Not saved: `.env`, `.env.production` and `docker/secrets`. Keep those passwords in a safe place, too.

## Development system (Windows PowerShell)

```powershell
docker compose exec backend php spark aaib:backup
docker compose exec backend php spark aaib:restore-test
docker compose exec backend ls -l writable/backups

# copy to another drive
docker compose cp backend:/var/www/html/writable/backups D:\aaib-backup
```

Do not write a backup with `>` in PowerShell 5.1: it changes the character encoding, and the file cannot be restored. Use the commands above.

**Restore:**

```powershell
# only when the file is no longer in the container
docker compose cp D:\aaib-backup\backups\aaib-20261230-150831.sql backend:/var/www/html/writable/backups/

docker compose exec backend php spark aaib:restore aaib-20261230-150831.sql
docker compose exec backend tar -xzf writable/backups/aaib-20261230-150831-uploads.tar.gz -C writable
docker compose exec backend php spark migrate
```

Use the names of your own files. The `tar` line brings the uploaded files back; files that are newer than the backup stay.

## Production (server)

With the alias `aaib` from [DEPLOYMENT.md](DEPLOYMENT.md#3-installation-on-ubuntu):

```bash
aaib exec backend php spark aaib:backup
aaib exec backend php spark aaib:restore-test

# restore: nobody should work during this time
aaib stop proxy
aaib exec backend php spark aaib:restore aaib-20270131-021500.sql
aaib exec backend tar -xzf writable/backups/aaib-20270131-021500-uploads.tar.gz -C writable
aaib exec backend php spark migrate
aaib start proxy
```

### New server after a loss

1. Install as in DEPLOYMENT.md up to `aaib up -d --build`. Do **not** run `migrate` or the seeders.
2. Copy the backup files into `BACKUP_DIR` and give them to the application: `sudo chown 33:33 /var/backups/aaib/*`
3. Restore as above. A new server has no present state, so none is saved.
4. Sign in with the former accounts and go through the checklist in DEPLOYMENT.md.

## Suggested routine

| When | What |
|---|---|
| Daily | Automatic backup, copied to another place |
| Before every update | `aaib:backup` |
| Monthly | `aaib:restore-test`, note date and result |
| Once a year | Rehearse "New server after a loss" on another computer |

At most one day of work is lost with a daily backup. Choose a shorter interval if that is too much.

## Checked on 30 December 2026

| Check | Result |
|---|---|
| Backup by command and by the scheduler | Passed, 56 tables (55 and the list of migrations) |
| Restore test in the separate database | 56 of 56 tables identical; the check database was removed |
| Restore over an existing database, with a safety copy | Passed |
| Wrong confirmation | Nothing changed |
| Half a file, foreign path (`../../.env`) | Refused |
| Cleaning up: only old automatic backups, never the last three | Passed |
| All volumes of the test installation deleted, new start, restore of database and uploads | Accounts, audit log and pictures were back; 46 pages opened without an error |
