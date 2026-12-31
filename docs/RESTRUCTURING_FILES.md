# Files of the restructuring

Made by comparing the project before and after 31 December 2026, file by file. Documentation, passwords, packages (`vendor`) and stored data are left out.
Six of these files were removed later on the same day: [CLEANUP_REPORT.md](CLEANUP_REPORT.md).

| | Files |
|---|---|
| Created | 28 |
| Moved, content unchanged | 174 |
| Moved and changed (for pages: rewritten from the PHP view as a JavaScript module) | 191 |
| Changed in place | 6 |
| Unchanged | 8 |
| Removed, because something else does their work | 17 |

## Created

**backend/app/Exceptions**: `ApiException.php`

**backend/app/Libraries**: `Api.php`, `ApiExceptionHandler.php`

**backend/tests**: `feature/ApiTest.php`, `feature/EndpointTest.php`

**docker/nginx**: `Dockerfile`, `default.conf`, `headers.inc`, `visitor-address.conf.template`

**frontend/assets/css**: `components.css`, `dashboard.css`, `responsive.css`

**frontend/assets/js**: `api.js`, `auth.js`, `charts.js`, `form-errors.js`, `format.js`, `forms.js`, `lists.js`, `login.js`, `notifications.js`, `router.js`, `routes.js`, `ui.js`

**frontend/components**: `modal.html`, `notification-dropdown.html`

**frontend**: `favicon.ico`

**frontend/pages/reports**: `totals.js`

## Moved, content unchanged

### backend/app/.htaccess

| Before | Now |
|---|---|
| `app/.htaccess` | `backend/app/.htaccess` |

### backend/app/Commands

| Before | Now |
|---|---|
| `app/Commands/Backup.php` | `backend/app/Commands/Backup.php` |
| `app/Commands/CreateAdmin.php` | `backend/app/Commands/CreateAdmin.php` |
| `app/Commands/Daily.php` | `backend/app/Commands/Daily.php` |
| `app/Commands/Restore.php` | `backend/app/Commands/Restore.php` |
| `app/Commands/RestoreTest.php` | `backend/app/Commands/RestoreTest.php` |
| `app/Commands/Schedule.php` | `backend/app/Commands/Schedule.php` |

### backend/app/Common.php

| Before | Now |
|---|---|
| `app/Common.php` | `backend/app/Common.php` |

### backend/app/Config

| Before | Now |
|---|---|
| `app/Config/Aaib.php` | `backend/app/Config/Aaib.php` |
| `app/Config/App.php` | `backend/app/Config/App.php` |
| `app/Config/Autoload.php` | `backend/app/Config/Autoload.php` |
| `app/Config/Boot/development.php` | `backend/app/Config/Boot/development.php` |
| `app/Config/Boot/production.php` | `backend/app/Config/Boot/production.php` |
| `app/Config/Boot/testing.php` | `backend/app/Config/Boot/testing.php` |
| `app/Config/CURLRequest.php` | `backend/app/Config/CURLRequest.php` |
| `app/Config/Cache.php` | `backend/app/Config/Cache.php` |
| `app/Config/Constants.php` | `backend/app/Config/Constants.php` |
| `app/Config/ContentSecurityPolicy.php` | `backend/app/Config/ContentSecurityPolicy.php` |
| `app/Config/Cookie.php` | `backend/app/Config/Cookie.php` |
| `app/Config/Cors.php` | `backend/app/Config/Cors.php` |
| `app/Config/Database.php` | `backend/app/Config/Database.php` |
| `app/Config/DocTypes.php` | `backend/app/Config/DocTypes.php` |
| `app/Config/Email.php` | `backend/app/Config/Email.php` |
| `app/Config/Encryption.php` | `backend/app/Config/Encryption.php` |
| `app/Config/Events.php` | `backend/app/Config/Events.php` |
| `app/Config/Feature.php` | `backend/app/Config/Feature.php` |
| `app/Config/ForeignCharacters.php` | `backend/app/Config/ForeignCharacters.php` |
| `app/Config/Format.php` | `backend/app/Config/Format.php` |
| `app/Config/Generators.php` | `backend/app/Config/Generators.php` |
| `app/Config/Honeypot.php` | `backend/app/Config/Honeypot.php` |
| `app/Config/Hostnames.php` | `backend/app/Config/Hostnames.php` |
| `app/Config/Images.php` | `backend/app/Config/Images.php` |
| `app/Config/Kint.php` | `backend/app/Config/Kint.php` |
| `app/Config/Logger.php` | `backend/app/Config/Logger.php` |
| `app/Config/Migrations.php` | `backend/app/Config/Migrations.php` |
| `app/Config/Mimes.php` | `backend/app/Config/Mimes.php` |
| `app/Config/Modules.php` | `backend/app/Config/Modules.php` |
| `app/Config/Optimize.php` | `backend/app/Config/Optimize.php` |
| `app/Config/Pager.php` | `backend/app/Config/Pager.php` |
| `app/Config/Paths.php` | `backend/app/Config/Paths.php` |
| `app/Config/Publisher.php` | `backend/app/Config/Publisher.php` |
| `app/Config/Routing.php` | `backend/app/Config/Routing.php` |
| `app/Config/Services.php` | `backend/app/Config/Services.php` |
| `app/Config/Toolbar.php` | `backend/app/Config/Toolbar.php` |
| `app/Config/UserAgents.php` | `backend/app/Config/UserAgents.php` |
| `app/Config/Validation.php` | `backend/app/Config/Validation.php` |
| `app/Config/View.php` | `backend/app/Config/View.php` |
| `app/Config/WorkerMode.php` | `backend/app/Config/WorkerMode.php` |

### backend/app/Database

| Before | Now |
|---|---|
| `app/Database/Migrations/2026-01-01-000001_CreateFoundationTables.php` | `backend/app/Database/Migrations/2026-01-01-000001_CreateFoundationTables.php` |
| `app/Database/Migrations/2026-01-01-000002_CreateInventoryTables.php` | `backend/app/Database/Migrations/2026-01-01-000002_CreateInventoryTables.php` |
| `app/Database/Migrations/2026-01-01-000003_CreateAllocationTables.php` | `backend/app/Database/Migrations/2026-01-01-000003_CreateAllocationTables.php` |
| `app/Database/Migrations/2026-01-01-000004_CreateTicketTables.php` | `backend/app/Database/Migrations/2026-01-01-000004_CreateTicketTables.php` |
| `app/Database/Migrations/2026-01-01-000005_CreateMaintenanceTables.php` | `backend/app/Database/Migrations/2026-01-01-000005_CreateMaintenanceTables.php` |
| `app/Database/Migrations/2026-12-30-000006_CreateRememberTokens.php` | `backend/app/Database/Migrations/2026-12-30-000006_CreateRememberTokens.php` |
| `app/Database/Migrations/2026-12-30-000007_ExtendInventoryWorkflows.php` | `backend/app/Database/Migrations/2026-12-30-000007_ExtendInventoryWorkflows.php` |
| `app/Database/Migrations/2026-12-30-000008_ExtendTicketing.php` | `backend/app/Database/Migrations/2026-12-30-000008_ExtendTicketing.php` |
| `app/Database/Migrations/2026-12-30-000009_ExtendMaintenance.php` | `backend/app/Database/Migrations/2026-12-30-000009_ExtendMaintenance.php` |
| `app/Database/Migrations/2026-12-30-000010_ExtendNotifications.php` | `backend/app/Database/Migrations/2026-12-30-000010_ExtendNotifications.php` |
| `app/Database/Migrations/2026-12-30-000011_IntegrateBranches.php` | `backend/app/Database/Migrations/2026-12-30-000011_IntegrateBranches.php` |
| `app/Database/Seeds/DemoSeeder.php` | `backend/app/Database/Seeds/DemoSeeder.php` |
| `app/Database/Seeds/InitialSeeder.php` | `backend/app/Database/Seeds/InitialSeeder.php` |
| `app/Database/Seeds/SuperAdminSeeder.php` | `backend/app/Database/Seeds/SuperAdminSeeder.php` |

### backend/app/Exceptions

| Before | Now |
|---|---|
| `app/Exceptions/BusinessException.php` | `backend/app/Exceptions/BusinessException.php` |

### backend/app/Filters

| Before | Now |
|---|---|
| `app/Filters/.gitkeep` | `backend/app/Filters/.gitkeep` |

### backend/app/Language

| Before | Now |
|---|---|
| `app/Language/.gitkeep` | `backend/app/Language/.gitkeep` |
| `app/Language/en/Security.php` | `backend/app/Language/en/Security.php` |
| `app/Language/en/Validation.php` | `backend/app/Language/en/Validation.php` |

### backend/app/Models

| Before | Now |
|---|---|
| `app/Models/AllocationModel.php` | `backend/app/Models/AllocationModel.php` |
| `app/Models/AssetHistoryModel.php` | `backend/app/Models/AssetHistoryModel.php` |
| `app/Models/AssetModel.php` | `backend/app/Models/AssetModel.php` |
| `app/Models/AuditLogModel.php` | `backend/app/Models/AuditLogModel.php` |
| `app/Models/BaseModel.php` | `backend/app/Models/BaseModel.php` |
| `app/Models/BranchModel.php` | `backend/app/Models/BranchModel.php` |
| `app/Models/CategoryModel.php` | `backend/app/Models/CategoryModel.php` |
| `app/Models/Concerns/SeesTickets.php` | `backend/app/Models/Concerns/SeesTickets.php` |
| `app/Models/DepartmentModel.php` | `backend/app/Models/DepartmentModel.php` |
| `app/Models/EquipmentRequestModel.php` | `backend/app/Models/EquipmentRequestModel.php` |
| `app/Models/LocationModel.php` | `backend/app/Models/LocationModel.php` |
| `app/Models/MaintenanceAssignmentModel.php` | `backend/app/Models/MaintenanceAssignmentModel.php` |
| `app/Models/MaintenanceChecklistModel.php` | `backend/app/Models/MaintenanceChecklistModel.php` |
| `app/Models/MaintenanceExpenseModel.php` | `backend/app/Models/MaintenanceExpenseModel.php` |
| `app/Models/MaintenanceHistoryModel.php` | `backend/app/Models/MaintenanceHistoryModel.php` |
| `app/Models/MaintenanceInspectionModel.php` | `backend/app/Models/MaintenanceInspectionModel.php` |
| `app/Models/MaintenanceModel.php` | `backend/app/Models/MaintenanceModel.php` |
| `app/Models/MaintenanceRequestModel.php` | `backend/app/Models/MaintenanceRequestModel.php` |
| `app/Models/MaintenanceScheduleModel.php` | `backend/app/Models/MaintenanceScheduleModel.php` |
| `app/Models/NotificationModel.php` | `backend/app/Models/NotificationModel.php` |
| `app/Models/PermissionModel.php` | `backend/app/Models/PermissionModel.php` |
| `app/Models/PurchaseModel.php` | `backend/app/Models/PurchaseModel.php` |
| `app/Models/ReturnModel.php` | `backend/app/Models/ReturnModel.php` |
| `app/Models/RoleModel.php` | `backend/app/Models/RoleModel.php` |
| `app/Models/SparePartUsageModel.php` | `backend/app/Models/SparePartUsageModel.php` |
| `app/Models/StockItemModel.php` | `backend/app/Models/StockItemModel.php` |
| `app/Models/StockTransactionModel.php` | `backend/app/Models/StockTransactionModel.php` |
| `app/Models/SupplierModel.php` | `backend/app/Models/SupplierModel.php` |
| `app/Models/TicketAssignmentModel.php` | `backend/app/Models/TicketAssignmentModel.php` |
| `app/Models/TicketAttachmentModel.php` | `backend/app/Models/TicketAttachmentModel.php` |
| `app/Models/TicketCategoryModel.php` | `backend/app/Models/TicketCategoryModel.php` |
| `app/Models/TicketCommentModel.php` | `backend/app/Models/TicketCommentModel.php` |
| `app/Models/TicketFeedbackModel.php` | `backend/app/Models/TicketFeedbackModel.php` |
| `app/Models/TicketHistoryModel.php` | `backend/app/Models/TicketHistoryModel.php` |
| `app/Models/TicketModel.php` | `backend/app/Models/TicketModel.php` |
| `app/Models/TicketSlaModel.php` | `backend/app/Models/TicketSlaModel.php` |
| `app/Models/TicketTransitionModel.php` | `backend/app/Models/TicketTransitionModel.php` |
| `app/Models/TransferModel.php` | `backend/app/Models/TransferModel.php` |
| `app/Models/UserModel.php` | `backend/app/Models/UserModel.php` |
| `app/Models/WorkOrderModel.php` | `backend/app/Models/WorkOrderModel.php` |

### backend/app/Services

| Before | Now |
|---|---|
| `app/Services/AllocationService.php` | `backend/app/Services/AllocationService.php` |
| `app/Services/AnalyticsService.php` | `backend/app/Services/AnalyticsService.php` |
| `app/Services/AssetService.php` | `backend/app/Services/AssetService.php` |
| `app/Services/AuditService.php` | `backend/app/Services/AuditService.php` |
| `app/Services/BackupService.php` | `backend/app/Services/BackupService.php` |
| `app/Services/BaseService.php` | `backend/app/Services/BaseService.php` |
| `app/Services/DashboardService.php` | `backend/app/Services/DashboardService.php` |
| `app/Services/EmailNotificationService.php` | `backend/app/Services/EmailNotificationService.php` |
| `app/Services/ExportService.php` | `backend/app/Services/ExportService.php` |
| `app/Services/InspectionService.php` | `backend/app/Services/InspectionService.php` |
| `app/Services/InventoryDashboardService.php` | `backend/app/Services/InventoryDashboardService.php` |
| `app/Services/MaintenanceCostService.php` | `backend/app/Services/MaintenanceCostService.php` |
| `app/Services/MaintenanceDashboardService.php` | `backend/app/Services/MaintenanceDashboardService.php` |
| `app/Services/MaintenanceRequestService.php` | `backend/app/Services/MaintenanceRequestService.php` |
| `app/Services/MaintenanceScheduleService.php` | `backend/app/Services/MaintenanceScheduleService.php` |
| `app/Services/MaintenanceService.php` | `backend/app/Services/MaintenanceService.php` |
| `app/Services/NotificationService.php` | `backend/app/Services/NotificationService.php` |
| `app/Services/ReportService.php` | `backend/app/Services/ReportService.php` |
| `app/Services/SchedulerService.php` | `backend/app/Services/SchedulerService.php` |
| `app/Services/SettingsService.php` | `backend/app/Services/SettingsService.php` |
| `app/Services/SlaService.php` | `backend/app/Services/SlaService.php` |
| `app/Services/StockService.php` | `backend/app/Services/StockService.php` |
| `app/Services/TicketDashboardService.php` | `backend/app/Services/TicketDashboardService.php` |
| `app/Services/TicketService.php` | `backend/app/Services/TicketService.php` |
| `app/Services/TicketWorkflowService.php` | `backend/app/Services/TicketWorkflowService.php` |
| `app/Services/TransferService.php` | `backend/app/Services/TransferService.php` |
| `app/Services/WorkOrderService.php` | `backend/app/Services/WorkOrderService.php` |

### backend/app/ThirdParty

| Before | Now |
|---|---|
| `app/ThirdParty/.gitkeep` | `backend/app/ThirdParty/.gitkeep` |

### backend/app/Validation

| Before | Now |
|---|---|
| `app/Validation/PasswordRules.php` | `backend/app/Validation/PasswordRules.php` |

### backend/app/Views

| Before | Now |
|---|---|
| `app/Views/emails/message.php` | `backend/app/Views/emails/message.php` |
| `app/Views/errors/cli/error_404.php` | `backend/app/Views/errors/cli/error_404.php` |
| `app/Views/errors/cli/error_exception.php` | `backend/app/Views/errors/cli/error_exception.php` |
| `app/Views/errors/cli/production.php` | `backend/app/Views/errors/cli/production.php` |
| `app/Views/reports/_table.php` | `backend/app/Views/reports/_table.php` |
| `app/Views/reports/_totals.php` | `backend/app/Views/reports/_totals.php` |
| `app/Views/reports/pdf.php` | `backend/app/Views/reports/pdf.php` |

### backend/app/index.html

| Before | Now |
|---|---|
| `app/index.html` | `backend/app/index.html` |

### backend

| Before | Now |
|---|---|
| `composer.json` | `backend/composer.json` |
| `composer.lock` | `backend/composer.lock` |
| `phpunit.dist.xml` | `backend/phpunit.dist.xml` |
| `preload.php` | `backend/preload.php` |
| `spark` | `backend/spark` |

### backend/public

| Before | Now |
|---|---|
| `public/.htaccess` | `backend/public/.htaccess` |
| `public/index.php` | `backend/public/index.php` |

### backend/tests

| Before | Now |
|---|---|
| `tests/.htaccess` | `backend/tests/.htaccess` |
| `tests/_support/concurrent_worker.php` | `backend/tests/_support/concurrent_worker.php` |
| `tests/feature/PagesAdministrationTest.php` | `backend/tests/feature/PagesAdministrationTest.php` |
| `tests/feature/PagesOtherRolesTest.php` | `backend/tests/feature/PagesOtherRolesTest.php` |
| `tests/index.html` | `backend/tests/index.html` |
| `tests/run-parallel.sh` | `backend/tests/run-parallel.sh` |

### backend/writable

| Before | Now |
|---|---|
| `writable/.htaccess` | `backend/writable/.htaccess` |
| `writable/cache/index.html` | `backend/writable/cache/index.html` |
| `writable/debugbar/index.html` | `backend/writable/debugbar/index.html` |
| `writable/index.html` | `backend/writable/index.html` |
| `writable/logs/index.html` | `backend/writable/logs/index.html` |
| `writable/session/index.html` | `backend/writable/session/index.html` |
| `writable/uploads/index.html` | `backend/writable/uploads/index.html` |

### docker/backend

| Before | Now |
|---|---|
| `docker/entrypoint.sh` | `docker/backend/entrypoint.sh` |
| `docker/php-production.ini` | `docker/backend/php-production.ini` |
| `docker/php.ini` | `docker/backend/php.ini` |

### frontend/assets/icons

| Before | Now |
|---|---|
| `public/static/…` | `frontend/assets/icons/…` (2 files) |

### frontend/assets/images

| Before | Now |
|---|---|
| `public/favicon.ico` | `frontend/assets/images/favicon.ico` |

### frontend/assets/libraries

| Before | Now |
|---|---|
| `public/static/…` | `frontend/assets/libraries/…` (4 files) |

## Moved and changed

### backend/app/Config (changed)

| Before | Now |
|---|---|
| `app/Config/Exceptions.php` | `backend/app/Config/Exceptions.php` |
| `app/Config/Filters.php` | `backend/app/Config/Filters.php` |
| `app/Config/Routes.php` | `backend/app/Config/Routes.php` |
| `app/Config/Security.php` | `backend/app/Config/Security.php` |
| `app/Config/Session.php` | `backend/app/Config/Session.php` |

### backend/app/Controllers/Api (changed)

| Before | Now |
|---|---|
| `app/Controllers/AllocationController.php` | `backend/app/Controllers/Api/AllocationController.php` |
| `app/Controllers/AnalyticsController.php` | `backend/app/Controllers/Api/AnalyticsController.php` |
| `app/Controllers/AnnouncementController.php` | `backend/app/Controllers/Api/AnnouncementController.php` |
| `app/Controllers/AssetController.php` | `backend/app/Controllers/Api/AssetController.php` |
| `app/Controllers/AuditLogController.php` | `backend/app/Controllers/Api/AuditLogController.php` |
| `app/Controllers/Auth/AuthController.php` | `backend/app/Controllers/Api/AuthController.php` |
| `app/Controllers/BaseController.php` | `backend/app/Controllers/Api/BaseController.php` |
| `app/Controllers/BranchController.php` | `backend/app/Controllers/Api/BranchController.php` |
| `app/Controllers/CategoryController.php` | `backend/app/Controllers/Api/CategoryController.php` |
| `app/Controllers/Concerns/FindsTicket.php` | `backend/app/Controllers/Api/Concerns/FindsTicket.php` |
| `app/Controllers/DashboardController.php` | `backend/app/Controllers/Api/DashboardController.php` |
| `app/Controllers/DepartmentController.php` | `backend/app/Controllers/Api/DepartmentController.php` |
| `app/Controllers/EquipmentRequestController.php` | `backend/app/Controllers/Api/EquipmentRequestController.php` |
| `app/Controllers/FileController.php` | `backend/app/Controllers/Api/FileController.php` |
| `app/Controllers/InventoryController.php` | `backend/app/Controllers/Api/InventoryController.php` |
| `app/Controllers/LocationController.php` | `backend/app/Controllers/Api/LocationController.php` |
| `app/Controllers/MaintenanceAssignmentController.php` | `backend/app/Controllers/Api/MaintenanceAssignmentController.php` |
| `app/Controllers/MaintenanceChecklistController.php` | `backend/app/Controllers/Api/MaintenanceChecklistController.php` |
| `app/Controllers/MaintenanceController.php` | `backend/app/Controllers/Api/MaintenanceController.php` |
| `app/Controllers/MaintenanceExpenseController.php` | `backend/app/Controllers/Api/MaintenanceExpenseController.php` |
| `app/Controllers/MaintenanceInspectionController.php` | `backend/app/Controllers/Api/MaintenanceInspectionController.php` |
| `app/Controllers/MaintenanceReportController.php` | `backend/app/Controllers/Api/MaintenanceReportController.php` |
| `app/Controllers/MaintenanceRequestController.php` | `backend/app/Controllers/Api/MaintenanceRequestController.php` |
| `app/Controllers/MaintenanceScheduleController.php` | `backend/app/Controllers/Api/MaintenanceScheduleController.php` |
| `app/Controllers/MasterController.php` | `backend/app/Controllers/Api/MasterController.php` |
| `app/Controllers/NotificationController.php` | `backend/app/Controllers/Api/NotificationController.php` |
| `app/Controllers/NotificationSettingsController.php` | `backend/app/Controllers/Api/NotificationSettingsController.php` |
| `app/Controllers/ProfileController.php` | `backend/app/Controllers/Api/ProfileController.php` |
| `app/Controllers/PurchaseController.php` | `backend/app/Controllers/Api/PurchaseController.php` |
| `app/Controllers/ReportController.php` | `backend/app/Controllers/Api/ReportController.php` |
| `app/Controllers/ReturnController.php` | `backend/app/Controllers/Api/ReturnController.php` |
| `app/Controllers/RoleController.php` | `backend/app/Controllers/Api/RoleController.php` |
| `app/Controllers/SearchController.php` | `backend/app/Controllers/Api/SearchController.php` |
| `app/Controllers/SettingsController.php` | `backend/app/Controllers/Api/SettingsController.php` |
| `app/Controllers/SparePartUsageController.php` | `backend/app/Controllers/Api/SparePartUsageController.php` |
| `app/Controllers/StockController.php` | `backend/app/Controllers/Api/StockController.php` |
| `app/Controllers/SupplierController.php` | `backend/app/Controllers/Api/SupplierController.php` |
| `app/Controllers/HealthController.php` | `backend/app/Controllers/Api/SystemController.php` |
| `app/Controllers/TicketAssignmentController.php` | `backend/app/Controllers/Api/TicketAssignmentController.php` |
| `app/Controllers/TicketAttachmentController.php` | `backend/app/Controllers/Api/TicketAttachmentController.php` |
| `app/Controllers/TicketCategoryController.php` | `backend/app/Controllers/Api/TicketCategoryController.php` |
| `app/Controllers/TicketCommentController.php` | `backend/app/Controllers/Api/TicketCommentController.php` |
| `app/Controllers/TicketController.php` | `backend/app/Controllers/Api/TicketController.php` |
| `app/Controllers/TicketFeedbackController.php` | `backend/app/Controllers/Api/TicketFeedbackController.php` |
| `app/Controllers/TicketSlaController.php` | `backend/app/Controllers/Api/TicketSlaController.php` |
| `app/Controllers/TransferController.php` | `backend/app/Controllers/Api/TransferController.php` |
| `app/Controllers/UserController.php` | `backend/app/Controllers/Api/UserController.php` |
| `app/Controllers/WorkOrderController.php` | `backend/app/Controllers/Api/WorkOrderController.php` |

### backend/app/Filters (changed)

| Before | Now |
|---|---|
| `app/Filters/AuthFilter.php` | `backend/app/Filters/AuthFilter.php` |
| `app/Filters/PermissionFilter.php` | `backend/app/Filters/PermissionFilter.php` |
| `app/Filters/SecurityHeadersFilter.php` | `backend/app/Filters/SecurityHeadersFilter.php` |

### backend/app/Helpers (changed)

| Before | Now |
|---|---|
| `app/Helpers/ui_helper.php` | `backend/app/Helpers/ui_helper.php` |

### backend/app/Services (changed)

| Before | Now |
|---|---|
| `app/Services/AuthService.php` | `backend/app/Services/AuthService.php` |
| `app/Services/UploadService.php` | `backend/app/Services/UploadService.php` |

### backend/tests (changed)

| Before | Now |
|---|---|
| `tests/_support/AppTestCase.php` | `backend/tests/_support/AppTestCase.php` |
| `tests/_support/MaintenanceTestCase.php` | `backend/tests/_support/MaintenanceTestCase.php` |
| `tests/_support/PageTestCase.php` | `backend/tests/_support/PageTestCase.php` |
| `tests/feature/AccessTest.php` | `backend/tests/feature/AccessTest.php` |
| `tests/feature/AuthTest.php` | `backend/tests/feature/AuthTest.php` |
| `tests/feature/DashboardTest.php` | `backend/tests/feature/DashboardTest.php` |
| `tests/feature/InputTest.php` | `backend/tests/feature/InputTest.php` |
| `tests/feature/IntegrationTest.php` | `backend/tests/feature/IntegrationTest.php` |
| `tests/feature/InventoryTest.php` | `backend/tests/feature/InventoryTest.php` |
| `tests/feature/InventoryWorkflowTest.php` | `backend/tests/feature/InventoryWorkflowTest.php` |
| `tests/feature/MaintenancePlanningTest.php` | `backend/tests/feature/MaintenancePlanningTest.php` |
| `tests/feature/MaintenanceTest.php` | `backend/tests/feature/MaintenanceTest.php` |
| `tests/feature/MigrationTest.php` | `backend/tests/feature/MigrationTest.php` |
| `tests/feature/NotificationTest.php` | `backend/tests/feature/NotificationTest.php` |
| `tests/feature/ReportTest.php` | `backend/tests/feature/ReportTest.php` |
| `tests/feature/RouteProtectionTest.php` | `backend/tests/feature/RouteProtectionTest.php` |
| `tests/feature/SupportTest.php` | `backend/tests/feature/SupportTest.php` |
| `tests/feature/SystemTest.php` | `backend/tests/feature/SystemTest.php` |
| `tests/feature/TicketPolicyTest.php` | `backend/tests/feature/TicketPolicyTest.php` |
| `tests/feature/TicketTest.php` | `backend/tests/feature/TicketTest.php` |

### project folder (changed)

| Before | Now |
|---|---|
| `compose.production.yaml` | `docker-compose.production.yml` |
| `compose.yaml` | `docker-compose.yml` |

### docker/backend (changed)

| Before | Now |
|---|---|
| `Dockerfile` | `docker/backend/Dockerfile` |
| `docker/apache-vhost.conf` | `docker/backend/apache-vhost.conf` |

### docker/production (changed)

| Before | Now |
|---|---|
| `docker/Caddyfile` | `docker/production/Caddyfile` |

### frontend/assets/css (changed)

| Before | Now |
|---|---|
| `public/static/css/app.css` | `frontend/assets/css/style.css` |

### frontend/assets/js (changed)

| Before | Now |
|---|---|
| `public/static/js/app.js` | `frontend/assets/js/app.js` |

### frontend/components (changed)

| Before | Now |
|---|---|
| `app/Views/partials/footer.php` | `frontend/components/footer.html` |
| `app/Views/partials/topbar.php` | `frontend/components/navbar.html` |
| `app/Views/partials/sidebar.php` | `frontend/components/sidebar.html` |

### frontend (changed)

| Before | Now |
|---|---|
| `app/Views/layouts/main.php` | `frontend/index.html` |
| `app/Views/layouts/auth.php` | `frontend/login.html` |
| `public/robots.txt` | `frontend/robots.txt` |

### frontend/pages/allocations (changed)

| Before | Now |
|---|---|
| `app/Views/allocations/form.php` | `frontend/pages/allocations/form.js` |
| `app/Views/allocations/index.php` | `frontend/pages/allocations/index.js` |
| `app/Views/allocations/show.php` | `frontend/pages/allocations/show.js` |

### frontend/pages/analytics (changed)

| Before | Now |
|---|---|
| `app/Views/analytics/index.php` | `frontend/pages/analytics/index.js` |

### frontend/pages/assets (changed)

| Before | Now |
|---|---|
| `app/Views/assets/catalogue.php` | `frontend/pages/assets/catalogue.js` |
| `app/Views/assets/_counts.php` | `frontend/pages/assets/counts.js` |
| `app/Views/assets/form.php` | `frontend/pages/assets/form.js` |
| `app/Views/assets/history.php` | `frontend/pages/assets/history.js` |
| `app/Views/assets/index.php` | `frontend/pages/assets/index.js` |
| `app/Views/assets/_list.php` | `frontend/pages/assets/list.js` |
| `app/Views/assets/show.php` | `frontend/pages/assets/show.js` |

### frontend/pages/audit (changed)

| Before | Now |
|---|---|
| `app/Views/audit/index.php` | `frontend/pages/audit/index.js` |

### frontend/pages/categories (changed)

| Before | Now |
|---|---|
| `app/Views/categories/show.php` | `frontend/pages/categories/show.js` |

### frontend/pages/dashboard (changed)

| Before | Now |
|---|---|
| `app/Views/dashboard/_feed.php` | `frontend/pages/dashboard/feed.js` |
| `app/Views/dashboard/index.php` | `frontend/pages/dashboard/index.js` |
| `app/Views/dashboard/_maintenance.php` | `frontend/pages/dashboard/maintenance.js` |
| `app/Views/dashboard/_requests.php` | `frontend/pages/dashboard/requests.js` |
| `app/Views/dashboard/_tickets.php` | `frontend/pages/dashboard/tickets.js` |

### frontend/pages/inventory (changed)

| Before | Now |
|---|---|
| `app/Views/inventory/index.php` | `frontend/pages/inventory/index.js` |

### frontend/pages/maintenance (changed)

| Before | Now |
|---|---|
| `app/Views/maintenance/assignments.php` | `frontend/pages/maintenance/assignments.js` |
| `app/Views/maintenance/calendar.php` | `frontend/pages/maintenance/calendar.js` |
| `app/Views/maintenance/checklist_form.php` | `frontend/pages/maintenance/checklist-form.js` |
| `app/Views/maintenance/checklists.php` | `frontend/pages/maintenance/checklists.js` |
| `app/Views/maintenance/dashboard.php` | `frontend/pages/maintenance/dashboard.js` |
| `app/Views/maintenance/_expense_fields.php` | `frontend/pages/maintenance/expense-fields.js` |
| `app/Views/maintenance/expense_form.php` | `frontend/pages/maintenance/expense-form.js` |
| `app/Views/maintenance/expenses.php` | `frontend/pages/maintenance/expenses.js` |
| `app/Views/maintenance/form.php` | `frontend/pages/maintenance/form.js` |
| `app/Views/maintenance/history.php` | `frontend/pages/maintenance/history.js` |
| `app/Views/maintenance/index.php` | `frontend/pages/maintenance/index.js` |
| `app/Views/maintenance/inspection.php` | `frontend/pages/maintenance/inspection.js` |
| `app/Views/maintenance/inspections.php` | `frontend/pages/maintenance/inspections.js` |
| `app/Views/maintenance/parts.php` | `frontend/pages/maintenance/parts.js` |
| `app/Views/maintenance/request_form.php` | `frontend/pages/maintenance/request-form.js` |
| `app/Views/maintenance/request.php` | `frontend/pages/maintenance/request.js` |
| `app/Views/maintenance/requests.php` | `frontend/pages/maintenance/requests.js` |
| `app/Views/maintenance/_rows.php` | `frontend/pages/maintenance/rows.js` |
| `app/Views/maintenance/schedule_form.php` | `frontend/pages/maintenance/schedule-form.js` |
| `app/Views/maintenance/schedule.php` | `frontend/pages/maintenance/schedule.js` |
| `app/Views/maintenance/schedules.php` | `frontend/pages/maintenance/schedules.js` |
| `app/Views/maintenance/settings.php` | `frontend/pages/maintenance/settings.js` |
| `app/Views/maintenance/show.php` | `frontend/pages/maintenance/show.js` |
| `app/Views/maintenance/_timeline.php` | `frontend/pages/maintenance/timeline.js` |
| `app/Views/maintenance/work_order_print.php` | `frontend/pages/maintenance/work-order-print.js` |
| `app/Views/maintenance/work_order.php` | `frontend/pages/maintenance/work-order.js` |
| `app/Views/maintenance/work_orders.php` | `frontend/pages/maintenance/work-orders.js` |

### frontend/pages/notifications (changed)

| Before | Now |
|---|---|
| `app/Views/notifications/announcements.php` | `frontend/pages/notifications/announcements.js` |
| `app/Views/notifications/index.php` | `frontend/pages/notifications/index.js` |
| `app/Views/notifications/_items.php` | `frontend/pages/notifications/items.js` |
| `app/Views/notifications/preferences.php` | `frontend/pages/notifications/preferences.js` |
| `app/Views/notifications/settings.php` | `frontend/pages/notifications/settings.js` |
| `app/Views/notifications/show.php` | `frontend/pages/notifications/show.js` |
| `app/Views/notifications/template.php` | `frontend/pages/notifications/template.js` |

### frontend/pages/profile (changed)

| Before | Now |
|---|---|
| `app/Views/profile/index.php` | `frontend/pages/profile/index.js` |
| `app/Views/profile/password.php` | `frontend/pages/profile/password.js` |

### frontend/pages/reports (changed)

| Before | Now |
|---|---|
| `app/Views/reports/index.php` | `frontend/pages/reports/index.js` |
| `app/Views/reports/print.php` | `frontend/pages/reports/print.js` |
| `app/Views/reports/show.php` | `frontend/pages/reports/show.js` |

### frontend/pages/requests (changed)

| Before | Now |
|---|---|
| `app/Views/requests/form.php` | `frontend/pages/requests/form.js` |
| `app/Views/requests/index.php` | `frontend/pages/requests/index.js` |
| `app/Views/requests/show.php` | `frontend/pages/requests/show.js` |

### frontend/pages/returns (changed)

| Before | Now |
|---|---|
| `app/Views/returns/index.php` | `frontend/pages/returns/index.js` |
| `app/Views/returns/show.php` | `frontend/pages/returns/show.js` |

### frontend/pages/roles (changed)

| Before | Now |
|---|---|
| `app/Views/roles/form.php` | `frontend/pages/roles/form.js` |
| `app/Views/roles/index.php` | `frontend/pages/roles/index.js` |

### frontend/pages/search (changed)

| Before | Now |
|---|---|
| `app/Views/search/index.php` | `frontend/pages/search/index.js` |

### frontend/pages/settings (changed)

| Before | Now |
|---|---|
| `app/Views/settings/index.php` | `frontend/pages/settings/index.js` |

### frontend/pages/shared (changed)

| Before | Now |
|---|---|
| `app/Views/partials/decision.php` | `frontend/pages/shared/decision.js` |
| `app/Views/partials/files.php` | `frontend/pages/shared/files.js` |
| `app/Views/master/form.php` | `frontend/pages/shared/form.js` |
| `app/Views/master/index.php` | `frontend/pages/shared/list.js` |

### frontend/pages/stock (changed)

| Before | Now |
|---|---|
| `app/Views/stock/form.php` | `frontend/pages/stock/form.js` |
| `app/Views/stock/index.php` | `frontend/pages/stock/index.js` |
| `app/Views/stock/low.php` | `frontend/pages/stock/low.js` |
| `app/Views/stock/move.php` | `frontend/pages/stock/move.js` |
| `app/Views/stock/purchase_form.php` | `frontend/pages/stock/purchase-form.js` |
| `app/Views/stock/purchase.php` | `frontend/pages/stock/purchase.js` |
| `app/Views/stock/purchases.php` | `frontend/pages/stock/purchases.js` |
| `app/Views/stock/show.php` | `frontend/pages/stock/show.js` |
| `app/Views/stock/_transactions.php` | `frontend/pages/stock/transaction-table.js` |
| `app/Views/stock/transaction.php` | `frontend/pages/stock/transaction.js` |
| `app/Views/stock/transactions.php` | `frontend/pages/stock/transactions.js` |

### frontend/pages/suppliers (changed)

| Before | Now |
|---|---|
| `app/Views/suppliers/show.php` | `frontend/pages/suppliers/show.js` |

### frontend/pages/tickets (changed)

| Before | Now |
|---|---|
| `app/Views/tickets/_comment.php` | `frontend/pages/tickets/comment.js` |
| `app/Views/tickets/dashboard.php` | `frontend/pages/tickets/dashboard.js` |
| `app/Views/tickets/feedback.php` | `frontend/pages/tickets/feedback.js` |
| `app/Views/tickets/form.php` | `frontend/pages/tickets/form.js` |
| `app/Views/tickets/history.php` | `frontend/pages/tickets/history.js` |
| `app/Views/tickets/index.php` | `frontend/pages/tickets/index.js` |
| `app/Views/tickets/policies.php` | `frontend/pages/tickets/policies.js` |
| `app/Views/tickets/_rows.php` | `frontend/pages/tickets/rows.js` |
| `app/Views/tickets/show.php` | `frontend/pages/tickets/show.js` |
| `app/Views/tickets/workload.php` | `frontend/pages/tickets/workload.js` |

### frontend/pages/transfers (changed)

| Before | Now |
|---|---|
| `app/Views/transfers/form.php` | `frontend/pages/transfers/form.js` |
| `app/Views/transfers/index.php` | `frontend/pages/transfers/index.js` |
| `app/Views/transfers/show.php` | `frontend/pages/transfers/show.js` |

### frontend/pages/users (changed)

| Before | Now |
|---|---|
| `app/Views/users/form.php` | `frontend/pages/users/form.js` |
| `app/Views/users/index.php` | `frontend/pages/users/index.js` |
| `app/Views/users/show.php` | `frontend/pages/users/show.js` |

## Changed in place

**project folder**: `.dockerignore`, `.env.example`, `.env.production.example`, `.gitignore`

**docker**: `setup-production.ps1`, `setup-production.sh`

## Removed

| File | Now done by |
|---|---|
| `app/Views/auth/forgot.php` | `frontend/login.html`, `assets/js/login.js` |
| `app/Views/auth/login.php` | `frontend/login.html`, `assets/js/login.js` |
| `app/Views/auth/reset.php` | `frontend/login.html`, `assets/js/login.js` |
| `app/Views/errors/forbidden.php` | JSON answers of `ApiExceptionHandler`; pages for errors in `router.js` |
| `app/Views/errors/html/debug.css` | JSON answers of `ApiExceptionHandler`; pages for errors in `router.js` |
| `app/Views/errors/html/debug.js` | JSON answers of `ApiExceptionHandler`; pages for errors in `router.js` |
| `app/Views/errors/html/error_400.php` | JSON answers of `ApiExceptionHandler`; pages for errors in `router.js` |
| `app/Views/errors/html/error_404.php` | JSON answers of `ApiExceptionHandler`; pages for errors in `router.js` |
| `app/Views/errors/html/error_exception.php` | JSON answers of `ApiExceptionHandler`; pages for errors in `router.js` |
| `app/Views/errors/html/production.php` | JSON answers of `ApiExceptionHandler`; pages for errors in `router.js` |
| `app/Views/partials/brand.php` | `frontend/assets/js/ui.js`, `router.js`, `index.html` |
| `app/Views/partials/flash.php` | `frontend/assets/js/ui.js`, `router.js`, `index.html` |
| `app/Views/partials/head.php` | `frontend/assets/js/ui.js`, `router.js`, `index.html` |
| `app/Views/partials/pager.php` | `frontend/assets/js/ui.js`, `router.js`, `index.html` |
| `docker/apache-production.conf` | `docker/backend/apache-vhost.conf`, one file for both environments |
| `public/static/errors/403.html` | Messages of the frontend and JSON from Nginx |
| `public/static/errors/404.html` | Messages of the frontend and JSON from Nginx |
