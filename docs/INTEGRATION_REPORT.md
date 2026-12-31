# System integration and project inspection report

> This report describes phase 7, on 30 December 2026. File names are those of that time. Since 31 December 2026 the project is divided into `frontend` and
> `backend`; [RESTRUCTURING.md](RESTRUCTURING.md) shows where each part is now.

Phase 07, 30 December 2026. For the project team and for AAIB's technical contact.

**Result.** All modules work together in one application with one sign-in, one database, one navigation and one permission system. The inspection found
20 problems. All were corrected and tested. The system is ready for the acceptance test by users. It is **not yet in production**: server, domain, mail account
and the approval by AAIB are still missing ([ACCEPTANCE.md](ACCEPTANCE.md)).

| Other reports | |
|---|---|
| Database | [DATABASE_INTEGRITY.md](DATABASE_INTEGRITY.md) |
| Tests | [TEST_REPORT.md](TEST_REPORT.md) |
| Security | [SECURITY_AUDIT.md](SECURITY_AUDIT.md) |
| Performance | [PERFORMANCE.md](PERFORMANCE.md) |

## 1. What was inspected

| Area | Found | State |
|---|---|---|
| CodeIgniter, PHP, MySQL | 4.7.7, 8.4.29, 8.4.13 | Current, no known security notices for the installed packages (`composer audit`) |
| Docker | One image, `compose.yaml` with application, database, phpMyAdmin | Good for development; no production setup |
| Apache | Only `public` is reachable | Correct; error pages and headers of static files missing |
| Migrations, seeders | 10 migrations, 3 seeders | All applied; new installations and upgrades tested |
| Database | 55 tables, 148 foreign keys | See the database report |
| Code | 47 controllers, 28 services, 40 models, 123 view files | Layers kept: no SQL in views, no business rules in controllers |
| Routes | Each one has the `auth` filter, and `perm` where a permission is needed | Only sign-in, reset link, logo and health check are public |
| Permissions | 48, now 49, in 7 roles | Checked in the backend for every route |
| Sign-in | Session, hashed passwords, reset, "remember me" | Works; limit by account missing |
| Notifications, e-mail, scheduler | One service each, used by all modules | Works |
| Reports, exports | 68 reports in one service | Works; one slow kind of query |
| Audit log | One table, written by all modules | Works |

## 2. Are the modules really connected?

| From | To | How it was checked |
|---|---|---|
| Equipment request | Allocation, asset or stock, history, notification | Workflow A |
| Return | Inspection, asset status, maintenance if damaged | Workflow B |
| Ticket | Asset history, maintenance request, job, notifications, rating | Workflows C, D |
| Maintenance | Spare parts in stock, cost, asset status, ticket history | Workflow D |
| Transfer | Branch of the asset or stock of both branches, history, both branch managers | Workflow E |
| All modules | Audit log, dashboards, reports, search | Figures compared with the database |

The workflows are automated tests (`tests/feature/IntegrationTest.php`) and were also run in Chrome with real clicks.

## 3. State of the features

| State | Features |
|---|---|
| Complete | Sign-in, users, roles, branches, departments, assets, stock, purchases, requests, allocation, returns, tickets, targets, maintenance, schedules, work orders, inspections, cost, notifications, dashboards, analytics, 68 reports, PDF, Excel, CSV, audit log |
| Were incomplete, now complete | Transfers (no part for branch managers), backup (no schedule, check or restore), production setup, error pages, health check |
| Were faulty, now correct | See section 4 |
| Not part of the system | Import of existing assets, barcodes, depreciation, Sinhala and Tamil ([ACCEPTANCE.md](ACCEPTANCE.md#known-limitations)) |

**Duplicate code:** none that matters. Lists, forms, filters and exports share their base classes and helpers. **Duplicate tables:** none.
**Unused packages:** `fakerphp/faker` and `mikey179/vfsstream`, removed. **Unused program parts:** none found.

## 4. Problems found and corrected

| # | Problem | Effect | Correction | Checked by |
|---|---|---|---|---|
| 1 | Several people requesting a transfer of the same asset at the same moment all succeeded | **Several open transfers of one asset** | Transactions now use *read committed*, so a check after waiting for a lock sees what the others saved (`BaseService`) | `testConcurrentTransfersOfOneAssetOpenOnlyOne`, 8 parallel users |
| 2 | Branch managers could only watch transfers and were not told about them | Workflow E did not work as specified | New permission *Review outgoing and confirm incoming transfers of the own branch*; both branches are told | `testTransferBetweenTwoBranches` |
| 3 | Ticket reports searched the history again for every ticket | One report ran for minutes when MySQL's table statistics were old | History read once for each report, new index | Performance report |
| 4 | Behind an HTTPS proxy every visitor had the address of the proxy | One person's failed sign-ins would have locked out everybody; useless addresses in the audit log | `AAIB_TRUSTED_PROXY`; forged headers are ignored | `testForwardedAddressCountsOnlyBehindTheProxy` |
| 5 | Sign-in limit only for each address | Guessing one password from many addresses was not limited | 30 attempts for each account and hour | `testOneAccountIsProtectedAgainstManyAddresses` |
| 6 | Password reset links were written to the access log of the web server | Somebody with access to the logs could have used a link within the hour | Not logged any more, also not by the proxy | Log checked |
| 7 | Error reports could contain values passed to functions | Possibly a password in a log | `zend.exception_ignore_args = On` | Production check |
| 8 | Redirects for `www.` and for a slash at the end led to `http://` | Unencrypted request | Removed or corrected | Production check |
| 9 | No production setup | Development settings might have been used | `compose.production.yaml`, own image, proxy, settings, networks | Production checks |
| 10 | Backup without schedule, check, keeping time or restore command; uploads left out | A broken backup would have been noticed too late | `BackupService`, three commands, daily job | `SystemTest`, rehearsal on an empty system |
| 11 | Health check did not notice a stopped database | "healthy" although nothing worked | `/health` | `testHealthCheckTellsNothingElse`, database stopped |
| 12 | Standard pages of CodeIgniter (400) and Apache (403, 404) | Looked like a fault | Own pages | Production check |
| 13 | Style sheets, pictures and error pages came without protective headers | Weaker protection in old browsers | Set by Apache | Headers read |
| 14 | Logs without a limit; warnings missing in production; failed uploads not logged | Full disk, faults hard to find | 60 days, limited container logs, level *warning* | Production check |
| 15 | Two unused test packages | More to keep up to date | Removed | Tests |
| 16 | Firefox: mark beside the tabs, date cut on phones | Cosmetic | Style sheet | Seen in Firefox |
| 17 | Project name in `composer.json` was that of the CodeIgniter template | Confusing | Corrected | – |
| 18 | Documents: old number of permissions, statement that branch managers can only look | Wrong information | Corrected | – |
| 19 | PDF export of long lists ended with an error | **33 of 68 reports and the asset list could not be saved as PDF** once they had several hundred rows | Rows limited by the number of columns, more memory for exports only | `testLargeExport`; all 68 reports with 20,000 assets and 50,000 tickets |
| 20 | Running the tests one after the other needed a database that can be missing | Command in the documentation failed | The tests create it | Command run |

## 5. Decisions worth knowing

- **Transfers:** Inventory Officers and Admins can still review and confirm for every branch, because a small branch may have no manager in the system. Remove
  *Request and receive asset transfers* from a role if AAIB wants only the branches to confirm.
- **Read committed** applies to every change in the system. Checks and changes happen under row locks, so this is the safer setting here.
- **Automatic backups** also start in the development system, once a day, and are kept for 14 days.

## 6. Changed and new files

**New**

| File | Purpose |
|---|---|
| `compose.production.yaml`, `.env.production.example` | Production environment |
| `docker/Caddyfile`, `docker/apache-production.conf`, `docker/php-production.ini` | HTTPS proxy, caching, production PHP |
| `docker/setup-production.sh`, `docker/setup-production.ps1` | Settings with random passwords |
| `docker/mysql/init-production/10-restore-check.sh` | Right for the restore test only |
| `app/Database/Migrations/2026-12-30-000011_IntegrateBranches.php` | Permission and index |
| `app/Services/BackupService.php`, `app/Commands/RestoreTest.php`, `Restore.php` | Backup |
| `app/Controllers/HealthController.php` | Health check |
| `public/static/errors/403.html`, `404.html` | Error pages of the web server |
| `tests/feature/IntegrationTest.php`, `RouteProtectionTest.php`, `InputTest.php`, `SystemTest.php`, `tests/_support/concurrent_worker.php` | Tests (the last one replaces `issue_worker.php`) |
| `docs/` | This report, DATABASE_INTEGRITY, TEST_REPORT, SECURITY_AUDIT, PERFORMANCE, DEPLOYMENT, BACKUP, UAT_PLAN, ACCEPTANCE |

**Changed**

| Area | Files |
|---|---|
| Docker | `Dockerfile`, `compose.yaml`, `docker/apache-vhost.conf`, `docker/php.ini`, `docker/entrypoint.sh`, `.dockerignore`, `.gitignore`, `composer.json`, `composer.lock` |
| Configuration | `App`, `Filters`, `Logger`, `Routes`, `Services` in `app/Config` |
| Services | `BaseService`, `TransferService`, `ReportService`, `SchedulerService`, `SettingsService`, `UploadService`, `ExportService` |
| Other code | `AuthController`, `AssetController`, `ReportController`, `NotificationSettingsController`, `SecurityHeadersFilter`, `Commands/Backup.php`, `InitialSeeder` |
| Pages | `transfers/show`, `notifications/settings`, `errors/html/error_400`, four layouts (version number), `app.css`, `public/.htaccess` |
| Tests | `AppTestCase`, `DashboardTest`, `InventoryWorkflowTest`, `MigrationTest`, `NotificationTest`, `run-parallel.sh` |
| Documents | README, INSTALLATION, ARCHITECTURE, DATABASE, DATA_DICTIONARY, USER_GUIDE, TESTING |
