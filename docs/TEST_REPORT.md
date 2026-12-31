# Functional test report

**169 automated tests with 9,667 checks: 169 passed, 0 failed.** Run on 31 December 2026 in Docker (PHP 8.4.29, CodeIgniter 4.7.7,
MySQL 8.4.13), after the cleanup described in [CLEANUP_REPORT.md](CLEANUP_REPORT.md). The results below were read from the test program's own result files (`backend/build/junit`), not typed in.

Most tests send requests to the REST API, through routes, filters, controllers and services, to a MySQL database made for the test. All 257 endpoints are called; 255 of them also
successfully. The other two were used another way: *add files to a ticket* with a real upload in Chrome (FE-05), *send a test e-mail* only up to the refusal, because there is no mail server. How to repeat it: [TESTING.md](TESTING.md).

## 1. Test cases

### Complete workflows

| ID | What is tested | Expected | Actual | Result | Automated test |
|---|---|---|---|---|---|
| WF-01 | A. Equipment request: sign in, find, request, officer told, review, approval, issue, asset status, allocation history | Every step works, the asset is `allocated` only after the issue, the employee is told | As expected | Pass | `IntegrationTest::testEquipmentFromRequestToReturn` |
| WF-02 | B. Return: request, inspection, approval, new status, history | The asset stays with the employee until the inspection, then it is free again | As expected | Pass | `IntegrationTest::testEquipmentFromRequestToReturn` |
| WF-03 | C. Ticket: creation, unique number, admin told, review, assignment, technician told, progress, solution, rating, closing, history | Status history in the right order; a solved ticket is not closed by itself | As expected | Pass | `IntegrationTest::testTicketFromRequestToClosing` |
| WF-04 | D. Maintenance: request, review, plan, work order, work, parts from stock, expense, report, verification, asset, ticket | Stock falls by the parts used; the asset is free only after the verification; the ticket shows the job | As expected | Pass | `IntegrationTest::testMaintenanceFromRequestToVerification` |
| WF-05 | E. Transfer: request, review by the sending branch, approval, dispatch, receipt by the other branch | The branch of the asset changes at the receipt only; both branch managers are told | As expected | Pass | `IntegrationTest::testTransferBetweenTwoBranches` |
| WF-06 | E. Transfer: a manager acts for the other branch | Refused | As expected | Pass | `IntegrationTest::testTransferBetweenTwoBranches` |

### Creating, reading, changing

| ID | What is tested | Expected | Actual | Result | Automated test |
|---|---|---|---|---|---|
| CR-01 | Asset: create, edit, search, export | Saved with a number of its own; the branch cannot be edited | As expected | Pass | `InventoryTest::testAddAndEditAsset`, `InventoryWorkflowTest::testAssetFiltersSearchAndExport` |
| CR-02 | Asset: status and disposal | Disposed, never deleted | As expected | Pass | `InventoryTest::testStatusAndDisposal` |
| CR-03 | Branches, departments, categories, suppliers | Saved; a used category cannot be switched off carelessly | As expected | Pass | `AccessTest::testReferenceDataCrud`, `InventoryWorkflowTest::testCategoryCountAndProtection` |
| CR-04 | Purchase with deliveries in parts | Stock grows by what arrived | As expected | Pass | `InventoryTest::testPurchaseAndPartialDeliveries` |
| CR-05 | Ticket: create and edit | Only while it is new | As expected | Pass | `SupportTest::testCreateAndEditTicket` |
| CR-06 | Maintenance schedule: all intervals | Each date creates one job | As expected | Pass | `MaintenancePlanningTest::testRecurringScheduleCreatesEachDateOnce`, `MaintenancePlanningTest::testDatesOfASchedule` |
| CR-07 | Settings | Saved, recorded in the audit log | As expected | Pass | `ReportTest::testSettings` |

### Invalid input

| ID | What is tested | Expected | Actual | Result | Automated test |
|---|---|---|---|---|---|
| IN-01 | Required fields empty; invalid e-mail; unknown role or branch | Refused with a message, nothing saved | As expected | Pass | `SystemTest::testInvalidFormsAreRefused` |
| IN-02 | Employee ID or e-mail used twice | Refused | As expected | Pass | `SystemTest::testInvalidFormsAreRefused` |
| IN-03 | Asset serial number used twice; asset numbers | Refused; numbers are unique | As expected | Pass | `SystemTest::testInvalidFormsAreRefused`, `InventoryWorkflowTest::testAssetNumbersAreUnique` |
| IN-04 | Ticket and other reference numbers | Unique key in the database for 14 columns | As expected | Pass | `SystemTest::testReferencesAreUniqueInTheDatabase` |
| IN-05 | Impossible date (31 February), date in the past | Refused | As expected | Pass | `SystemTest::testInvalidFormsAreRefused`, `MaintenancePlanningTest::testRequestToApprovedJob` |
| IN-06 | Stock: negative, zero, decimal, text, more than there is | Refused, the quantity stays | As expected | Pass | `SystemTest::testInvalidFormsAreRefused`, `InventoryTest::testStockNeverBecomesNegative` |
| IN-07 | Record, page or report that does not exist | Friendly page, code 404 | As expected | Pass | `SystemTest::testInvalidFormsAreRefused` |
| IN-08 | Upload of a program with the name of a picture, wrong type, too large | Refused | As expected | Pass | `InventoryTest::testSecureUploads`, `TicketTest::testFilesFollowTheAccessOfTheTicket` |
| IN-09 | Invalid change of status | Refused | As expected | Pass | `SupportTest::testFullTicketWorkflow`, `MaintenanceTest::testFromTicketToVerifiedCompletion` |

### Lists and reports

| ID | What is tested | Expected | Actual | Result | Automated test |
|---|---|---|---|---|---|
| LR-01 | Empty search, unknown page number, senseless filters | Page opens, no error | As expected | Pass | `InputTest::testHostileInputInListsIsHarmless` |
| LR-02 | Paging | 12 records on pages of 5: 5, 5 and 2, each record once | As expected | Pass | `SystemTest::testPaginationShowsEveryRecordOnce` |
| LR-03 | Dashboard figures | Equal to the database | As expected | Pass | `DashboardTest::testCountsMatchTheDatabase`, `ReportTest::testDashboardUsesRealFigures` |
| LR-04 | All 68 reports with all filters | Every combination opens | As expected | Pass | `ReportTest::testAllReportsWithAllFilters` |
| LR-05 | Report figures, totals, sorting | Equal to the database | As expected | Pass | `ReportTest::testFiguresMatchTheDatabase`, `DashboardTest::testReportTotalsSortingAndFilters` |
| LR-06 | PDF and Excel | Valid files, no formulas from user input | As expected | Pass | `ReportTest::testPdfExport`, `ReportTest::testExcelExportIsReadableAndHasNoFormulas` |
| LR-07 | Export of 30,000 rows | CSV complete, Excel and PDF within the memory limit | As expected | Pass | `DashboardTest::testLargeExport` |

### At the same moment

| ID | What is tested | Expected | Actual | Result | Automated test |
|---|---|---|---|---|---|
| CC-01 | 4 people issue 4 of 10 pieces | Two succeed, 2 pieces are left | As expected | Pass | `InventoryWorkflowTest::testConcurrentIssuesNeverOverdraw` |
| CC-02 | 5 people request a transfer of the same asset | One transfer (before phase 7: five) | As expected | Pass | `InventoryWorkflowTest::testConcurrentTransfersOfOneAssetOpenOnlyOne` |
| CC-03 | Two runs of the automatic jobs | Only one works | As expected | Pass | `NotificationTest::testScheduleFollowsTheIntervalsAndRunsOnlyOnceAtATime` |
| CC-04 | A spare part form sent twice | Counted once | As expected | Pass | `MaintenanceTest::testPartsComeFromStockOnce` |

### Access

| ID | What is tested | Expected | Actual | Result | Automated test |
|---|---|---|---|---|---|
| AC-01 | Every protected endpoint, each role without the permission, and guests | Code 403, guests 401; the page then leads to the sign-in | As expected | Pass | `RouteProtectionTest::testEveryProtectedRouteChecksThePermissionInTheBackend` |
| AC-02 | Pages without sign-in | Only sign-in, forgotten password, reset link, logo, health check | As expected | Pass | `RouteProtectionTest::testOnlyTheSignInPagesArePublic` |
| AC-03 | Every menu page for all seven roles | Opens without an error | As expected | Pass | `PagesAdministrationTest::testEveryPageRendersForEveryRole`, `PagesOtherRolesTest::testEveryPageRendersForEveryRole` |
| AC-04 | Records and files of another branch | "Not found" | As expected | Pass | `AccessTest::testRecordsOfOtherBranchesAreHidden`, `MaintenanceTest::testOtherBranchesAndOtherTechnicians`, `MaintenanceTest::testAttachmentsAreProtected` |
| AC-05 | Auditor changes something | Refused everywhere | As expected | Pass | `AccessTest::testAuditorCannotChangeAnything` |
| AC-06 | Giving oneself a higher role | Refused | As expected | Pass | `AccessTest::testRoleAssignmentAndEscalation` |
| AC-07 | Reports with money or personal data | Only with the permission | As expected | Pass | `ReportTest::testSensitiveReportsAreProtected` |
| AC-08 | Links on a maintenance job | Request and ticket are linked only for people who may open them | As expected | Pass | `MaintenanceTest::testJobLinksOnlyToRecordsTheUserMayOpen` |
| AC-09 | Links in the audit log | The Auditor gets no links to pages of the administration | As expected | Pass | `DashboardTest::testAuditLogLinksOnlyToPagesTheRoleMayOpen` |

### Sign-in and protection

| ID | What is tested | Expected | Actual | Result | Automated test |
|---|---|---|---|---|---|
| SE-01 | Sign-in, wrong password, inactive account | Works or is refused with the same message | As expected | Pass | `AuthTest::testValidLogin`, `AuthTest::testInvalidLogins`, `AuthTest::testInactiveAccountIsLockedOutImmediately` |
| SE-02 | Many attempts from one address; on one account from many addresses | Blocked for a while | As expected | Pass | `AuthTest::testRepeatedFailuresAreBlocked`, `SystemTest::testOneAccountIsProtectedAgainstManyAddresses` |
| SE-03 | Password reset: link once, expiry, unknown address | Works once within an hour; the answer tells nothing | As expected | Pass | `AuthTest::testPasswordReset`, `AuthTest::testExpiredResetLink`, `AuthTest::testUnknownAddressGetsTheSameAnswer` |
| SE-04 | Password change, sign-out, "remember me" | Other sessions end | As expected | Pass | `AuthTest::testChangePasswordEndsOtherSessions`, `AuthTest::testLogout`, `AuthTest::testRememberMeEndsWithLogoutDeactivationAndPasswordChange` |
| SE-05 | Form without a token (CSRF) | Refused | As expected | Pass | `AuthTest::testPostWithoutCsrfTokenIsRejected` |
| SE-06 | SQL and script text in 6 parameters of 17 lists | No error, no effect, shown as text | As expected | Pass | `InputTest::testHostileInputInListsIsHarmless`, `InputTest::testSearchTermsAreData`, `AccessTest::testTextIsNeverSentAsAPage` |
| SE-07 | Forged address of the visitor | Believed only behind the own proxy | As expected | Pass | `SystemTest::testForwardedAddressCountsOnlyBehindTheProxy` |
| SE-08 | Audit log | Changes are recorded without passwords; no way to edit | As expected | Pass | `ReportTest::testAuditLogKeepsChangesWithoutSecrets`, `DashboardTest::testAuditLogNamesTheRecordAndCannotBeChanged` |

### Notifications, jobs, backup, upgrade

| ID | What is tested | Expected | Actual | Result | Automated test |
|---|---|---|---|---|---|
| NB-01 | Notifications: read, unread, archive, personal | Nobody reaches those of others | As expected | Pass | `NotificationTest::testCreateReadUnreadArchive`, `SupportTest::testNotificationsArePersonal` |
| NB-02 | E-mail: sent once, refused, tried again | No duplicates; the work is saved in any case | As expected | Pass | `NotificationTest::testEmailIsSentOnceAndCarriesTheRecord`, `NotificationTest::testRefusedEmailIsTriedAgainAndThenGivenUp` |
| NB-03 | Reminders | Once for each date | As expected | Pass | `TicketPolicyTest::testRemindersAreSentOnce`, `MaintenancePlanningTest::testRemindersAreSentOnce`, `InventoryWorkflowTest::testWarrantyReminderIsSentOnce` |
| NB-04 | A job fails | Recorded, administrators told, the others continue | As expected | Pass | `NotificationTest::testAFailedJobIsRecordedAndTheOthersContinue` |
| NB-05 | Backup and restore | All tables identical; a later restore brings the state back | As expected | Pass | `SystemTest::testBackupIsCompleteAndCanBeRestored` |
| NB-06 | Damaged backup, foreign file name | Refused | As expected | Pass | `SystemTest::testDamagedBackupsAreRecognised` |
| NB-07 | Removing old backups | Only automatic ones, never the last three | As expected | Pass | `SystemTest::testOnlyOldAutomaticBackupsAreRemoved` |
| NB-08 | Health check | `ok`, nothing else | As expected | Pass | `SystemTest::testHealthCheckTellsNothingElse` |
| NB-09 | Upgrade from the earlier phases | Older records keep their meaning | As expected | Pass | `MigrationTest::testOlderRecordsSurviveTheUpgrade`, `MigrationTest::testOlderTicketsSurviveTheUpgrade`, `MigrationTest::testOlderMaintenanceSurvivesTheUpgrade`, `MigrationTest::testOlderNotificationsSurviveTheUpgrade` |

### REST API

| ID | What is tested | Expected | Actual | Result | Automated test |
|---|---|---|---|---|---|
| AP-01 | Form of the answers: `success`, `message`, `data`; codes 200, 201, 403, 404, 409, 422 | The same everywhere | As expected | Pass | `ApiTest::testStatusCodesAndFormOfTheAnswers` |
| AP-02 | PATCH sent twice | The second time changes nothing | As expected | Pass | `ApiTest::testSwitchingARecordOnAndOffCanBeRepeated` |
| AP-03 | Cost, internal notes | Not in the answer for people who may not see them | As expected | Pass | `ApiTest::testCostsAndInternalTextsAreNotSentToEverybody` |
| AP-04 | Passwords, mail and database settings | Never in an answer | As expected | Pass | `ApiTest::testSignedInUserAndSettingsHoldNoSecrets` |
| AP-05 | Reference data: create, read, form, change, switch off and on, delete | The database holds what was sent | As expected | Pass | `EndpointTest::testReferenceDataFromCreationToDeletion` |
| AP-06 | Own roles: create, change, delete; built-in roles | Built-in roles cannot be deleted | As expected | Pass | `EndpointTest::testRolesFromCreationToDeletion` |
| AP-07 | Pictures of assets and employees, logo | Only for people who may see the record | As expected | Pass | `EndpointTest::testPicturesAndFilesOfAssets` |

## 2. Checks of the new structure

These were run with scripts, in a test installation beside the real one. They are not part of the automated tests.

### Frontend and integration

| ID | What | Expected | Actual | Result |
|---|---|---|---|---|
| FE-01 | Each page of the new frontend compared with the same page of the former system, same database, signed in as each of the 7 roles: headings, texts, tables, links, buttons, form fields | The same | 1,439 pages, 0 differences. In earlier rounds: ten kinds of differences, all corrected | Pass after correction |
| FE-02 | Sign-in: wrong password, return to the wanted page, reload, sign-out, expired session, forgotten password, page without permission; cookie not readable for scripts, nothing in `localStorage` | Work | 16 checks as expected | Pass |
| FE-03 | Inventory with real clicks: assets, pictures, requests, allocation, return, transfer | Saved, shown, recorded | 22 checks as expected | Pass |
| FE-04 | Stock and purchases | As above | 14 checks as expected | Pass |
| FE-05 | Tickets: create with file, add a file, refuse a program named as picture, assign, accept, comment, internal note, solve, rate; protected download | As above | 17 checks as expected | Pass |
| FE-06 | Maintenance: request to verified report | As above | 13 checks as expected | Pass |
| FE-07 | Administration: employees, roles, settings, notifications, reports as PDF and Excel | As above | 16 checks as expected | Pass |
| FE-08 | Lists: search, filters, sorting, paging, Back button | Without loading the whole page | 11 checks. The Back button after paging was wrong; corrected | Pass after correction |
| FE-09 | Widths 390, 768, 1280 and 1440 | Nothing wider than the screen, menu usable | 74 checks as expected | Pass |
| FE-10 | The same in Edge (tickets, lists, widths) and Firefox (sign-in, lists, tickets) | Work | 102 and 44 checks as expected | Pass |
| FE-11 | Attack texts saved as names, descriptions and comments, then opened on 27 pages | Shown as text, nothing runs | As expected | Pass |
| FE-12 | No connection; backend stopped | Understandable message | Without connection as expected. With a stopped backend the message came only after 60 seconds; corrected, now after 3 | Pass after correction |

FE-02 to FE-09 are from Chrome.

### Nginx, API and Docker

| ID | What | Expected | Actual | Result |
|---|---|---|---|---|
| DO-01 | Installation from nothing with `docker\setup.ps1` and `docker compose up -d --build` | All services start and become healthy | As expected | Pass |
| DO-02 | Migrations and seeders on the empty database | 11 migrations, 49 permissions, 7 roles | As expected | Pass |
| DO-03 | `restart`, and `down` followed by `up` | Data unchanged | As expected | Pass |
| DO-04 | Pages, CSS, JavaScript and unknown addresses; `/api` through Nginx | Files, frame of the page, JSON | As expected | Pass |
| DO-05 | `.env`, `app`, `vendor`, `writable`, `composer.json`, `.git`, directory lists over HTTP | Nothing readable | As expected | Pass |
| DO-06 | Change without CSRF token; broken JSON; wrong method; upload above 64 MB | 403, 400, 404, 413, always JSON | As expected | Pass |
| DO-07 | Backend stopped | Pages still load, API answers 503 with a message | As expected | Pass |
| DO-08 | Many requests of one session side by side, all roles | No sign-out | At first 401 and 500 at random. Corrected, then none | Pass after correction |
| PR-01 | Production containers: start, health, no port except the proxy | Yes | The frontend did not start at first (setting refused by Docker). Corrected, then as expected | Pass after correction |
| PR-02 | HTTPS with a local certificate; `http` leads to `https`; cookie `Secure`, `HttpOnly`, `SameSite` | Yes | As expected | Pass |
| PR-03 | All 46 menu pages of the Super Admin over HTTPS; three reports as PDF, Excel and CSV | No error in page or browser console | As expected | Pass |
| PR-04 | Read-only containers, health address hidden from outside | Yes | As expected | Pass |
| PR-05 | Backup by command and by the scheduler; restore test | Backup complete, restorable | As expected | Pass |

### Installed system

| ID | What | Expected | Actual | Result |
|---|---|---|---|---|
| LI-01 | Backup before the installation, restored into a separate database | Complete | 56 of 56 tables identical | Pass |
| LI-02 | Checksums of all tables before and after the installation | No difference | 56 of 56 tables identical; 12 uploaded files still there | Pass |
| LI-03 | All automated tests in the installed containers | Pass | 169 of 169 | Pass |
| LI-04 | All 46 menu pages as Super Admin; every one of them also as each other role | Open, or refused by the backend | As expected. The refusals are in the audit log of 31 December | Pass |
| LI-05 | `docker compose down` and `up -d`; automatic jobs | Data unchanged, jobs run | As expected | Pass |

### After the cleanup

| ID | What | Expected | Actual | Result |
|---|---|---|---|---|
| CL-01 | 517 answers of the API, seven roles, before and after on the same data | Same figures and charts | Same, apart from the two new values `allow.request` and `allow.ticket`, the log of the sign-ins, and warnings that an automatic job wrote in between | Pass |
| CL-02 | FE-02 to FE-09 again in Chrome | As before | 183 of 183 checks | Pass |
| CL-03 | Pages reachable by links, seven roles | No error, no request twice | 415 page visits, none. Before the cleanup two links led to "no access" | Pass after correction |
| CL-04 | FE-11 and FE-12 again; upload and protected download | As before | As before | Pass |
| CL-05 | Production containers built without `pdo_mysql`: PR-02, PR-03, backup and restore test | As before | As before | Pass |
| CL-06 | Installed system: backup restored for comparison, new image, `down` and `up -d` | Data unchanged | 56 of 56 tables identical | Pass |

Not repeated: FE-01 (the former system no longer exists), FE-10 (Edge and Firefox), and the menu pages of the installed system (LI-04), because each refusal writes to the real audit log.

### Phase 7, not repeated

These checks were made on 30 December 2026 with the former pages. The services, the models and the database are the same since then, but the checks were not run again:
8 people acting at the same moment over HTTP (four and five people are part of the automated tests); reports with 20,000 assets and 50,000 tickets (30,000 rows are part of the automated tests);
e-mail over SMTP with a local mail server; restore into a system whose volumes had been deleted.

## 3. Test classes

| Class | Tests | Checks | Not passed |
|---|---|---|---|
| AccessTest | 9 | 216 | 0 |
| ApiTest | 5 | 82 | 0 |
| AuthTest | 14 | 68 | 0 |
| DashboardTest | 10 | 326 | 0 |
| EndpointTest | 7 | 277 | 0 |
| InputTest | 2 | 1,686 | 0 |
| IntegrationTest | 4 | 218 | 0 |
| InventoryTest | 12 | 308 | 0 |
| InventoryWorkflowTest | 17 | 474 | 0 |
| MaintenancePlanningTest | 12 | 378 | 0 |
| MaintenanceTest | 14 | 597 | 0 |
| MigrationTest | 4 | 102 | 0 |
| NotificationTest | 13 | 194 | 0 |
| PagesAdministrationTest | 1 | 1,027 | 0 |
| PagesOtherRolesTest | 1 | 1,346 | 0 |
| ReportTest | 8 | 430 | 0 |
| RouteProtectionTest | 2 | 1,062 | 0 |
| SupportTest | 6 | 134 | 0 |
| SystemTest | 9 | 173 | 0 |
| TicketPolicyTest | 7 | 266 | 0 |
| TicketTest | 12 | 303 | 0 |

## 4. Further automated tests

80 tests that are not named in section 1.

| Test | Class | Checks | Result |
|---|---|---|---|
| Forbidden pages | AccessTest | 83 | Pass |
| Guests get nothing | AccessTest | 20 | Pass |
| No public folder shadows a route | AccessTest | 2 | Pass |
| Permissions come from the database | AccessTest | 9 | Pass |
| The session number does not change by time | ApiTest | 3 | Pass |
| Nothing is remembered without the checkbox | AuthTest | 2 | Pass |
| Passwords never stay in the session | AuthTest | 1 | Pass |
| Remember me | AuthTest | 10 | Pass |
| Analytics counts repeated problems and marks estimates | DashboardTest | 46 | Pass |
| Branch filter and branch restriction | DashboardTest | 26 | Pass |
| Every role sees its own dashboard | DashboardTest | 74 | Pass |
| Exports are logged and restricted | DashboardTest | 19 | Pass |
| Search finds records of all modules within the rights | DashboardTest | 31 | Pass |
| Accounts and profile | EndpointTest | 19 | Pass |
| Assets and stock items out of use | EndpointTest | 28 | Pass |
| Automatic jobs and test message | EndpointTest | 6 | Pass |
| Maintenance papers | EndpointTest | 43 | Pass |
| Adjustment needs approval | InventoryTest | 34 | Pass |
| Branch transfer | InventoryTest | 44 | Pass |
| Invalid assets | InventoryTest | 20 | Pass |
| Low stock notification | InventoryTest | 13 | Pass |
| Receive and issue stock | InventoryTest | 15 | Pass |
| Rejected request | InventoryTest | 18 | Pass |
| Request approval issue and return | InventoryTest | 55 | Pass |
| Asset history is complete with references | InventoryWorkflowTest | 24 | Pass |
| Cancel and branch rules of requests | InventoryWorkflowTest | 35 | Pass |
| Dashboard counts real records | InventoryWorkflowTest | 11 | Pass |
| Direct allocations | InventoryWorkflowTest | 39 | Pass |
| Low stock page | InventoryWorkflowTest | 30 | Pass |
| Receipt details and reference search | InventoryWorkflowTest | 19 | Pass |
| Rejected return keeps the allocation | InventoryWorkflowTest | 16 | Pass |
| Return with further inspection | InventoryWorkflowTest | 51 | Pass |
| Stock request is issued only after approval | InventoryWorkflowTest | 64 | Pass |
| Stock transfer moves quantities step by step | InventoryWorkflowTest | 61 | Pass |
| Transfer can be rejected or fail when stock is gone | InventoryWorkflowTest | 39 | Pass |
| Assign reassign and reschedule | MaintenancePlanningTest | 50 | Pass |
| Dashboard counts real records | MaintenancePlanningTest | 8 | Pass |
| Duplicate jobs need a confirmation | MaintenancePlanningTest | 17 | Pass |
| Missed dates are noted and the last date ends the schedule | MaintenancePlanningTest | 31 | Pass |
| Pause cancel and disposed assets | MaintenancePlanningTest | 36 | Pass |
| Reject cancel and foreign requests | MaintenancePlanningTest | 40 | Pass |
| Request files | MaintenancePlanningTest | 10 | Pass |
| Search and filters | MaintenancePlanningTest | 30 | Pass |
| Allocated asset returns to its holder | MaintenanceTest | 21 | Pass |
| Checklist templates | MaintenanceTest | 29 | Pass |
| Expenses and who sees them | MaintenanceTest | 68 | Pass |
| Inspection and follow up | MaintenanceTest | 70 | Pass |
| Nobody verifies their own report | MaintenanceTest | 20 | Pass |
| Reports as pdf and excel with dates | MaintenanceTest | 25 | Pass |
| Returned report and correction | MaintenanceTest | 52 | Pass |
| Unrepairable asset does not become available | MaintenanceTest | 24 | Pass |
| Work order | MaintenanceTest | 49 | Pass |
| Account events are notified | NotificationTest | 6 | Pass |
| Announcements | NotificationTest | 14 | Pass |
| Internal notes stay out of emails | NotificationTest | 13 | Pass |
| Preferences stop email but not the notification | NotificationTest | 11 | Pass |
| Retention keeps unread notifications | NotificationTest | 2 | Pass |
| Scheduled jobs never repeat themselves | NotificationTest | 27 | Pass |
| Templates | NotificationTest | 17 | Pass |
| Without mail server the application keeps working | NotificationTest | 15 | Pass |
| Assign and reassign | SupportTest | 20 | Pass |
| Due date follows the priority | SupportTest | 4 | Pass |
| Reopening period and rejection | SupportTest | 12 | Pass |
| Dashboard search and reports agree | TicketPolicyTest | 98 | Pass |
| Rating scale is configurable | TicketPolicyTest | 23 | Pass |
| Targets can be configured | TicketPolicyTest | 28 | Pass |
| Without targets nothing is late | TicketPolicyTest | 6 | Pass |
| Workflow is configurable | TicketPolicyTest | 66 | Pass |
| Working calendar | TicketPolicyTest | 23 | Pass |
| Assignment details | TicketTest | 29 | Pass |
| Branch manager works only in the own branch | TicketTest | 18 | Pass |
| Conversation | TicketTest | 34 | Pass |
| Every kind of notification | TicketTest | 35 | Pass |
| Feedback can be corrected only by the support staff | TicketTest | 44 | Pass |
| Priority and due date need a reason | TicketTest | 26 | Pass |
| Protected fields are ignored on creation | TicketTest | 12 | Pass |
| Reopening keeps the earlier assignment | TicketTest | 21 | Pass |
| Roles cannot act for others | TicketTest | 18 | Pass |
| Ticket about equipment leaves the asset unchanged | TicketTest | 36 | Pass |
| Waiting for information tells the requester once | TicketTest | 18 | Pass |

## 5. Not tested

- A real server, a certificate from Let's Encrypt, the mail server of AAIB
- Work by real users: [UAT_PLAN.md](UAT_PLAN.md)
- Load by many users over a longer time; phones and tablets as devices (only their screen sizes); Safari
- An independent security test
