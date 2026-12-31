# Testing

## Run the tests

The tests are part of the backend and send requests to the REST API. They use their own databases (`aaib_test...`) and never touch your data. Docker prepares them.

```powershell
docker compose exec backend bash tests/run-parallel.sh      # all tests, side by side
docker compose exec backend php vendor/bin/phpunit          # all tests, one after the other
```

## Required scenarios

All are in `backend/tests/feature`. Most tests check valid and invalid use.

| # | Scenario | Test |
|---|---|---|
| 1 | Valid login | `AuthTest::testValidLogin` |
| 2 | Invalid login | `AuthTest::testInvalidLogins`, `testRepeatedFailuresAreBlocked`, `testInactiveAccountIsLockedOutImmediately` |
| 3 | Password reset | `AuthTest::testPasswordReset`, `testExpiredResetLink`, `testUnknownAddressGetsTheSameAnswer` |
| 4 | Unauthorized access | `AccessTest::testGuestsAreSentToLogin`, `testForbiddenPages`, `testAuditorCannotChangeAnything`, `testRecordsOfOtherBranchesAreHidden` |
| 5 | Role assignment | `AccessTest::testRoleAssignmentAndEscalation`, `testPermissionsComeFromTheDatabase` |
| 6, 7 | Add and edit asset | `InventoryTest::testAddAndEditAsset`, `testInvalidAssets` |
| 8, 9 | Stock receiving and issuing | `InventoryTest::testReceiveAndIssueStock`, `testPurchaseAndPartialDeliveries` |
| 10 | Negative stock | `InventoryTest::testStockNeverBecomesNegative` |
| 11, 12 | Allocation and return | `InventoryTest::testRequestApprovalIssueAndReturn`, `testRejectedRequest` |
| 13 | Branch transfer | `InventoryTest::testBranchTransfer` |
| 14 | Ticket creation | `SupportTest::testCreateAndEditTicket`, `testDueDateFollowsThePriority` |
| 15 | Ticket assignment | `SupportTest::testAssignAndReassign` |
| 16 | Ticket status | `SupportTest::testFullTicketWorkflow` |
| 17 | Reopening | `SupportTest::testReopeningPeriodAndRejection` |
| 18 | Maintenance scheduling | `MaintenancePlanningTest::testRecurringScheduleCreatesEachDateOnce`, `testDatesOfASchedule` |
| 19 | Maintenance completion | `MaintenanceTest::testFromTicketToVerifiedCompletion`, `testUnrepairableAssetDoesNotBecomeAvailable`, `testAllocatedAssetReturnsToItsHolder` |
| 20 | Low-stock notification | `InventoryTest::testLowStockNotification` |
| 21 | Reports | `ReportTest::testAllReportsWithAllFilters`, `testFiguresMatchTheDatabase`, `testSensitiveReportsAreProtected` |
| 22 | PDF export | `ReportTest::testPdfExport` |
| 23 | Excel export | `ReportTest::testExcelExportIsReadableAndHasNoFormulas` |
| 24 | Audit log | `ReportTest::testAuditLogKeepsChangesWithoutSecrets` |
| 25 | Secure upload | `InventoryTest::testSecureUploads` |

Also covered: CSRF protection, escaped output (XSS), every page for every role, settings, dashboard figures,
personal notifications.

## Docker checks (phase 2)

| # | Check | Result |
|---|---|---|
| 1, 2 | Image builds, all three services start with `docker compose up -d --build` | Passed |
| 3 | MySQL health check, also on the very first start | Passed |
| 4 | Application connects to `db` as `aaib_user`, not as root | Passed |
| 5 | phpMyAdmin: sign-in, all tables listed | Passed |
| 6 | Application opens in the browser | Passed on port 8082; 8080 was used by another project |
| 7, 8 | Migrations and all three seeders | Passed |
| 9, 10 | Database and uploads unchanged after `restart`, and after `down` and `up` | Passed |
| 11 | Packages available, `composer install` works in the container | Passed |

## Authentication checks (phase 2)

| # | Check | Automated test | In Chrome |
|---|---|---|---|
| 12, 13 | Valid and invalid login | `testValidLogin`, `testInvalidLogins` | yes |
| 14 | Logout | `testLogout` | yes |
| 15, 16 | Forgotten password by e-mail, reset, link works once | `testPasswordReset`, `testExpiredResetLink` | yes, with a local test mail server |
| 17 | Change password | `testChangePasswordEndsOtherSessions` | yes |
| 18, 19 | Create accounts, assign roles | `AccessTest::testRoleAssignmentAndEscalation` | no |
| 20 | Unauthorized pages | `AccessTest::testForbiddenPages` and others | yes, 8 pages as Staff |
| – | Remember me; ends with logout, deactivation and password change | `testRememberMe`, `testRememberMeEndsWithLogoutDeactivationAndPasswordChange` | yes, the logout part |

Files that must stay private (`.env`, `app`, `vendor`, `writable`, `docker/secrets`) cannot be opened in the browser.

## Inventory checks (phase 3)

| Area | Check | Test |
|---|---|---|
| Assets | Create, edit, status, upload; unique number; search, filter, export | `InventoryTest`, `InventoryWorkflowTest::testAssetNumbersAreUnique`, `testAssetFiltersSearchAndExport` |
| Assets | Complete history with record numbers; one warranty reminder only | `testAssetHistoryIsCompleteWithReferences`, `testWarrantyReminderIsSentOnce` |
| Stock | In, out, adjustment, never negative, references, low stock | `InventoryTest`, `testReceiptDetailsAndReferenceSearch`, `testLowStockPage` |
| Stock | Four users issue 5 of 10 pieces at the same moment: exactly two succeed | `testConcurrentIssuesNeverOverdraw` |
| Requests | Supplies leave stock only when issued; cancel; own branch only | `testStockRequestIsIssuedOnlyAfterApproval`, `testCancelAndBranchRulesOfRequests` |
| Allocation | To an employee, for a department, from stock | `testDirectAllocations` |
| Returns | Damage, further inspection, rejected return | `testReturnWithFurtherInspection`, `testRejectedReturnKeepsTheAllocation` |
| Transfers | All steps, both quantities, rejection, stock gone before dispatch | `testStockTransferMovesQuantitiesStepByStep`, `testTransferCanBeRejectedOrFailWhenStockIsGone` |
| Dashboard | Figures equal the records | `testDashboardCountsRealRecords` |
| Upgrade | Older requests and transfers survive the new migration, and its reversal | `MigrationTest` |
| Security | Every page for every role | `PagesAdministrationTest`, `PagesOtherRolesTest`, `AccessTest` |

Tests without a class name are in `InventoryWorkflowTest`.

## Ticketing checks (phase 4)

| Area | Check | Test |
|---|---|---|
| Creation | Requester, status and number cannot be set from outside; ten categories | `testProtectedFieldsAreIgnoredOnCreation` |
| Equipment | A ticket leaves the asset unchanged, appears in its history, earlier tickets are shown | `testTicketAboutEquipmentLeavesTheAssetUnchanged` |
| Assignment | Due date, hidden instructions, acceptance, reassignment, history kept | `testAssignmentDetails`, `testReopeningKeepsTheEarlierAssignment`, `SupportTest::testAssignAndReassign` |
| Access | Own branch only, other roles refused, auditor reads only | `testBranchManagerWorksOnlyInTheOwnBranch`, `testRolesCannotActForOthers`, `AccessTest` |
| Status | All steps, invalid steps refused, steps can be configured | `SupportTest::testFullTicketWorkflow`, `testWorkflowIsConfigurable` |
| Priority | Needs a reason, is recorded | `testPriorityAndDueDateNeedAReason` |
| Comments | Replies; internal notes and their files stay hidden | `testConversation`, `testFilesFollowTheAccessOfTheTicket` |
| Files | Wrong types refused, access follows the ticket | `testFilesFollowTheAccessOfTheTicket` |
| Targets | No target means never late; working hours, weekends, holidays | `testWithoutTargetsNothingIsLate`, `testTargetsCanBeConfigured`, `testWorkingCalendar` |
| Notifications | Each kind once; reminders once for each date | `testEveryKindOfNotification`, `testRemindersAreSentOnce`, `testWaitingForInformationTellsTheRequesterOnce` |
| Feedback | One valid rating, correction, configurable scale | `testFeedbackCanBeCorrectedOnlyByTheSupportStaff`, `testRatingScaleIsConfigurable` |
| Dashboard, search, reports | Figures equal the records; every filter; PDF and Excel | `testDashboardSearchAndReportsAgree`, `ReportTest` |
| Upgrade | Older tickets, ratings and assignments survive the migration and its reversal | `MigrationTest::testOlderTicketsSurviveTheUpgrade` |

Tests without a class name are in `TicketTest` and `TicketPolicyTest`.

## Maintenance checks (phase 5)

| Area | Check | Test |
|---|---|---|
| Requests | Submit, edit, review, approve, reject, cancel, comment, files; same problem refused | `testRequestToApprovedJob`, `testRejectCancelAndForeignRequests`, `testRequestFiles` |
| Schedules | All intervals, end of month, leap year, no job twice, missed dates, last date, pause, disposed asset | `testDatesOfASchedule`, `testRecurringScheduleCreatesEachDateOnce`, `testMissedDatesAreNotedAndTheLastDateEndsTheSchedule`, `testPauseCancelAndDisposedAssets` |
| Assignment | Technician, dates, reason for changes, earlier assignments kept | `testAssignReassignAndReschedule` |
| Work orders | Approval before the start, hold, completion, print | `testWorkOrder` |
| Inspections | Required findings, closed after finishing, one follow-up, rule for tickets, templates | `testInspectionAndFollowUp`, `testChecklistTemplates` |
| Spare parts | Never below zero, form sent twice, return to stock, nothing left after a refusal | `testPartsComeFromStockOnce` |
| Cost | Drafts, cancelled and late expenses, hidden from people without the permission | `testExpensesAndWhoSeesThem`, `ReportTest::testSensitiveReportsAreProtected` |
| Completion | Nothing changes before the approval; return, correction, nobody approves the own report; ticket stays open | `testFromTicketToVerifiedCompletion`, `testReturnedReportAndCorrection`, `testNobodyVerifiesTheirOwnReport` |
| Access | Other branches, other technicians, files, read-only auditor | `testOtherBranchesAndOtherTechnicians`, `testAttachmentsAreProtected`, `AccessTest` |
| Reports, search, reminders | Dates, PDF, Excel; filters; reminders once | `testReportsAsPdfAndExcelWithDates`, `testSearchAndFilters`, `testRemindersAreSentOnce` |
| Upgrade | Older jobs, checklists, cost and schedules survive the migration and its reversal | `MigrationTest::testOlderMaintenanceSurvivesTheUpgrade` |

Tests without a class name are in `MaintenanceTest` and `MaintenancePlanningTest`.

## Dashboard, notification and report checks (phase 6)

| Area | Check | Test |
|---|---|---|
| Dashboard | Counts equal the database; branch filter; another branch cannot be chosen; what each role sees | `testCountsMatchTheDatabase`, `testBranchFilterAndBranchRestriction`, `testEveryRoleSeesItsOwnDashboard` |
| Analytics | Repeated repairs, stock forecast, marks, permissions | `testAnalyticsCountsRepeatedProblemsAndMarksEstimates` |
| Notifications | Create, counter, read, unread, archive, all read; nobody reaches those of others; announcements; accounts | `testCreateReadUnreadArchive`, `testAnnouncements`, `testAccountEventsAreNotified` |
| E-mail (with a stand-in for the mail server) | Not configured, sent once, refused, tried again, given up, preferences, templates, internal notes and passwords left out | `testWithoutMailServerTheApplicationKeepsWorking`, `testEmailIsSentOnceAndCarriesTheRecord`, `testRefusedEmailIsTriedAgainAndThenGivenUp`, `testPreferencesStopEmailButNotTheNotification`, `testInternalNotesStayOutOfEmails`, `testTemplates` |
| Automatic jobs | No duplicates, intervals, one run at a time, one failure does not stop the others, retention | `testScheduledJobsNeverRepeatThemselves`, `testScheduleFollowsTheIntervalsAndRunsOnlyOnceAtATime`, `testAFailedJobIsRecordedAndTheOthersContinue`, `testRetentionKeepsUnreadNotifications` |
| Reports | Totals, sorting, filters, PDF, Excel, CSV, export record, permissions, 30,000 rows | `testReportTotalsSortingAndFilters`, `testExportsAreLoggedAndRestricted`, `testLargeExport`, `ReportTest` |
| Search | All modules, by name and number, nothing without permission | `testSearchFindsRecordsOfAllModulesWithinTheRights` |
| Audit | Record type and user, refused pages, no way to change an entry | `testAuditLogNamesTheRecordAndCannotBeChanged` |
| Upgrade | Older notifications and audit entries survive | `MigrationTest::testOlderNotificationsSurviveTheUpgrade` |

Tests without a class name are in `DashboardTest` and `NotificationTest`.

## Complete system (phase 7)

| Class | What it checks |
|---|---|
| `IntegrationTest` | The workflows A to E from the first step to the last, each person with their own sign-in |
| `RouteProtectionTest` | Every address needs a sign-in; an auditor cannot change anything; hidden records |
| `ApiTest` | Form of the answers, status codes, no costs or internal notes for people who may not see them, no secrets |
| `EndpointTest` | Each endpoint that no other test uses successfully: reference data from creation to deletion, roles, accounts, pictures, work orders |
| `InputTest` | Attack texts, impossible page numbers and filters in every list |
| `SystemTest` | Wrong input, unique numbers, paging, sign-in limits, health check, backup and restore |
| `InventoryWorkflowTest::testConcurrentTransfersOfOneAssetOpenOnlyOne` | Five users request a transfer of the same asset at once |

`backend/tests/_support/concurrent_worker.php` plays one of several users at the same moment.

## Results

[TEST_REPORT.md](TEST_REPORT.md) contains every test case with its result, the checks in Chrome, Edge and Firefox and in the production containers, and what was **not** tested.
