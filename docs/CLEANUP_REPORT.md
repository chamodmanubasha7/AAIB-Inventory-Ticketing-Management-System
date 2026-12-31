# Cleanup and optimization

31 December 2026. For the people who develop and maintain the system. Part 1 was written before anything was removed; part 2 holds the results.

# Part 1: Audit and proposal

## What was inspected

| Area | How | Result |
|---|---|---|
| PHP code | Every class and method searched for its use, and test coverage measured | No unused class or method except the alias in R4. The tests run 92.4 % of the statements; the rest is almost only error handling and protective rules |
| Endpoints (257) | Compared with all calls of the frontend | None twice. Five are not called by a page: four single records of reference data, and the health check that Docker uses |
| JavaScript, CSS | Imports, exports, class names | No unused page, function or style |
| Database: 56 tables, 625 columns | Every name searched in the code; indexes and foreign keys compared | No unused or duplicate table, column, index or foreign key |
| Queries | Logged for 470 requests on 109 addresses | No query runs in a loop. Two run twice (O1, O2) |
| Requests of the browser | 417 page visits with all seven roles | No request sent twice; no page took longer than 0.1 s with test data. Two links lead to "no access" (F1, F2) |
| Packages | Composer and the libraries of the frontend | All used |
| Docker | Services, ports, volumes, networks, variables | All used. One PHP extension is not (R5) |
| Placeholder texts, TODO notes, debug output | Searched | None |

## Proposed removals

| No. | What and where | Purpose | Why remove | Dependencies checked | Risk | Effect | Class |
|---|---|---|---|---|---|---|---|
| R1 | `frontend/assets/images/favicon.ico` | Icon of the browser tab | Exact copy of `frontend/favicon.ico` | Pages use `/favicon.ico` only | None | None | Safe to remove |
| R2 | `backend/preload.php` | Sample of the framework for a PHP feature | The feature is not switched on | `php.ini`, Dockerfile, Compose, code: not mentioned | None | None | Safe to remove |
| R3 | `backend/app/ThirdParty` (empty) and `.gitkeep` in `app/Filters`, `app/Language` | Keep empty folders in Git | One folder is unused, the others have files | No code loads from there | None | None | Safe to remove |
| R4 | `backend/app/Commands/Daily.php` | Older name of `aaib:schedule --all` | Duplicate | Container start, tests, Windows tasks: not used. Mentioned in INSTALLATION.md | Low: anyone typing the old name gets "command not found" | Use `aaib:schedule --all` | Safe to remove |
| R5 | `pdo_mysql` in `docker/backend/Dockerfile` | Second way for PHP to reach MySQL | The application uses `mysqli` | Code and installed packages: no use of PDO | Low; needs a new image | Smaller build | Requires further verification: build, start, all tests |
| R6 | Debug toolbar and hot reload in `Config/Events.php` | Developer tools for HTML pages | The backend only sends JSON, so they can never appear, but every query is recorded for them in development | Toolbar filter is not active | Low, development only | Less work for each request | Requires further verification: all tests |
| R7 | `pagecache` in `Config/Filters.php` | Stores finished pages | No page is ever stored, and answers depend on the user | No call of `cachePage` | Low | One file check less per request | Requires further verification: all tests |

## Proposed consolidation

| No. | Repeated code | Change |
|---|---|---|
| C1 | The rule "only the branches the user may see" is written three times: `AnalyticsService`, `DashboardService`, `InventoryDashboardService` | Once in `BaseService` |
| C2 | The loop over the months of a chart, four times in three dashboard services | Once in `BaseService` |
| C3 | The panel "Pictures and documents" on three maintenance pages | One function in `pages/shared/files.js` |
| O1 | The main dashboard counts the assets twice | Count once |
| O2 | Notification settings ask twice for the last automatic run | Ask once |

## Corrections found on the way

| No. | Problem | Change |
|---|---|---|
| F1 | A technician sees a link to the maintenance request of a job but may not open it | Show the number without a link when the person has no access. The same for the ticket |
| F2 | The audit log offers the Auditor links to pages of the administration, for example users | Link only what the role may open |

The access rules themselves are correct and stay as they are.

## Must be preserved

| What | Why, although it looks unused or duplicated |
|---|---|
| The five endpoints without a page | Tested part of the API; `health` is needed by Docker |
| Columns such as `voided_by`, `event_key`, `is_example` | Written for traceability or to prevent double notifications |
| All 11 migrations | History of the database |
| `SuperAdminSeeder` next to `aaib:create-admin` | The first refuses to run when an administrator exists, the second adds more |
| `.htaccess` and `index.html` in `app`, `tests`, `writable` | Second protection if a server is configured wrongly |
| Standard files in `Config`; aliases of filters such as `honeypot` | Expected by the framework, or security features |
| phpMyAdmin | Development only; not part of the production configuration |
| Similar beginnings of `store()`, `approve()`, `search()` | The rules in them differ. One shared version would be harder to read |
| INTEGRATION_REPORT.md, RESTRUCTURING_FILES.md | Record of earlier work |

## Database

Nothing to remove, so no migration is proposed.

## Before the changes

- Database saved and the copy verified: all 56 tables could be restored and were identical.
- Project files and database copy in `backups/2026-12-31-before-cleanup` (not in Git).
- Git: the untouched state is the commit "State before the cleanup" on the branch `feature/project-cleanup-optimization`. Nothing was uploaded.

# Part 2: Results

All proposals of part 1 were carried out, first in a copy of the project, then in the installed system. Nothing beyond the list was removed.
The project was already in good order, so the cleanup is small: 28 program files changed or removed, 117 lines added (34 of them tests), 243 lines removed.

## 1. Files removed

`frontend/assets/images/favicon.ico`, `backend/preload.php`, `backend/app/Commands/Daily.php`, `backend/app/ThirdParty/.gitkeep`, `backend/app/Filters/.gitkeep`,
`backend/app/Language/.gitkeep`. With them the empty folders `frontend/assets/images` and `backend/app/ThirdParty` disappeared.

## 2. Files retained

Everything under "Must be preserved" in part 1, and all pages, endpoints, migrations, tests and documents.

## 3. Duplicate code removed

| What | Where it is now |
|---|---|
| Branch rule for figures, three copies | `BaseService::scoped()` |
| Months of a chart, four copies | `BaseService::byMonth()` |
| Panel with files, three copies | `filesPanel()` in `frontend/pages/shared/files.js` |

## 4. Unused dependencies removed

The PHP extension `pdo_mysql`. No Composer package and no library of the frontend was unused. `composer audit` had found no known security problem before the cleanup, and the packages are the same.

## 5. Parts of the interface removed

None; all are used. Two links that led to "no access" are now shown as plain text to people without the permission (F1, F2).

## 6. Database

Nothing changed: no table, column, index or record was unnecessary. No migration was needed.

## 7. Docker

Same services, ports, volumes and networks. The backend image is built without `pdo_mysql`; its size stays about the same.

## 8. Performance

| | Before | After |
|---|---|---|
| Queries of the main dashboard, Super Admin | 39 | 38 |
| Notification settings | The same question to the database twice | Once |
| Average answer of the API, 517 requests | 17 to 18 ms | 18 ms |
| Page visits with a request sent twice | 0 of 417 | 0 of 415 |

**The system is not noticeably faster**, because nothing slow was found. The page of a maintenance job now needs up to two more short queries, to decide about the links.
Measured with little data. Figures with 50,000 tickets: [PERFORMANCE.md](PERFORMANCE.md).

## 9. Security

| Check | Result |
|---|---|
| Sign-in, sessions, CSRF, roles, branch limits, validation, audit log | Program code unchanged, except that the audit log and the maintenance jobs offer fewer links. All tests passed |
| Every endpoint without sign-in and with each role | Refused or allowed as defined |
| Attack texts saved and opened on 27 pages | Nothing runs |
| Wrong file type, protected download | Refused; only with permission |
| `.env`, program files and folders over HTTP | Not readable |
| Passwords in Git | None |

## 10. Features verified

Sign-in, employees, roles, reference data, assets, stock, purchases, equipment requests, allocations, returns, transfers, tickets with assignment and rating, maintenance with request, work order,
inspection, spare parts, cost and report, notifications, dashboards, analytics, search, all 68 reports, PDF, Excel, CSV, uploads, downloads, settings, audit log, automatic jobs, backup and restore test.

## 11. Tests executed

| Test | Result |
|---|---|
| Automated tests in the installed system | 169 of 169, with 9,667 checks. Two are new, for F1 and F2 |
| API answers before and after, seven roles | 517 compared, no unexpected difference |
| Real clicks in Chrome | 183 of 183 |
| Page visits, seven roles | 415 without an error |
| Production containers in a trial | 46 pages, exports, backup and restore test passed |
| Installed system: new image, stop, start | 56 of 56 tables identical |

Details: [TEST_REPORT.md](TEST_REPORT.md). Not repeated: Edge and Firefox, large amounts of data, sending e-mail (there is no mail server yet).

## 12. Remaining issues

| What | Recommendation |
|---|---|
| `backups/` (4.9 MB, not in Git) holds the state before the restructuring and before the cleanup | Delete when nobody needs it any more. It contains personal data |
| Databases `aaib_test_…` in the MySQL server | Made by the tests, which make them again. They do no harm |
| Docker image `aaib-inventory-app` | From the time with one container; not used any more. `docker image rm aaib-inventory-app` |
| PHPUnit has a newer main version | Plan separately; only the tests use it |
| Missing for real use | Server, domain, mail account, acceptance test by AAIB: [ACCEPTANCE.md](ACCEPTANCE.md) |

### Features that could be simpler

Nothing was changed here. AAIB should decide after the acceptance test, when it is clear what people really use.

| Feature | Suggestion |
|---|---|
| 68 reports | Several differ only by a filter. Ask which are needed and combine the others |
| Ticket workflow and response times are configurable step by step | If AAIB has one fixed process, hide the settings and keep the standard values |
| Maintenance: request, job, work order, inspection, report, verification | For small repairs, allow a job without work order and inspection as the usual way |
| Selection lists show every asset | From some thousand assets on, replace them with a search field |

## Going back

The state before the cleanup is the commit "State before the cleanup". What changed since then: `git diff --stat HEAD~2`.
To undo the cleanup: `git revert HEAD`, then `docker compose up -d --build`. The database is not affected.
