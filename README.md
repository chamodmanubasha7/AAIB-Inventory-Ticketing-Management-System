# AAIB Inventory & Ticketing Management System

One web application for the Agriculture and Agrarian Insurance Board (AAIB): assets, stock, equipment
requests, allocation, returns, branch transfers, support tickets, maintenance with work orders, inspections and cost, dashboards,
notifications, analytics, reports and audit log.

## How it is built

| Part | Folder | Technology |
|---|---|---|
| Frontend: everything the browser shows | `frontend` | HTML5, CSS3, Bootstrap 5.3, plain JavaScript (Fetch), Chart.js, Bootstrap Icons, served by Nginx |
| Backend: REST API with all rules, rights and data access | `backend` | PHP 8.4, CodeIgniter 4.7, Apache |
| Database | Docker volume | MySQL 8.4 |

```mermaid
flowchart LR
    B[Browser] -->|"localhost:8080"| N["frontend: Nginx"]
    N -->|"pages, CSS, JavaScript"| B
    N -->|"/api/"| P["backend: CodeIgniter 4"]
    P --> D[(MySQL)]
```

The browser has one address for pages and API. The frontend never reaches the database, and the backend is not reachable directly. People sign in with a session cookie that
scripts cannot read; every change needs a CSRF token; the backend checks the role and the record of every request. There are 7 roles and 49 permissions.
All styles, icons and scripts are stored in the project, so it also works without an internet connection. Node.js is not needed.

## Documents

| Document | Content |
|---|---|
| [docs/INSTALLATION.md](docs/INSTALLATION.md) | Docker setup on Windows, commands, settings, e-mail, Git, troubleshooting |
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | Installing on a real server, HTTPS, updates |
| [docs/BACKUP.md](docs/BACKUP.md) | Backup, restore, restore test |
| [docs/USER_GUIDE.md](docs/USER_GUIDE.md) | Modules, roles, and how to do each task |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Frontend and backend, business logic, sign-in and roles, folders, open questions |
| [docs/API.md](docs/API.md) | REST API: all 257 endpoints with permission, fields, answer and errors |
| [docs/RESTRUCTURING.md](docs/RESTRUCTURING.md) | Division into frontend and backend: plan, decisions, problems, [files](docs/RESTRUCTURING_FILES.md) |
| [docs/DATABASE.md](docs/DATABASE.md) | ER diagrams by area, main relationships, business rules |
| [docs/DATA_DICTIONARY.md](docs/DATA_DICTIONARY.md) | Every table and column, complete ER diagram |
| [docs/TESTING.md](docs/TESTING.md) | How to run the tests, what they cover |
| [docs/CLEANUP_REPORT.md](docs/CLEANUP_REPORT.md) | Audit and cleanup: what was removed, what stays and why, results |
| [docs/INTEGRATION_REPORT.md](docs/INTEGRATION_REPORT.md) | Inspection of the whole project, problems found and corrected, changed files |
| [docs/TEST_REPORT.md](docs/TEST_REPORT.md) | Test cases with results |
| [docs/DATABASE_INTEGRITY.md](docs/DATABASE_INTEGRITY.md), [SECURITY_AUDIT.md](docs/SECURITY_AUDIT.md), [PERFORMANCE.md](docs/PERFORMANCE.md) | Audit reports |
| [docs/UAT_PLAN.md](docs/UAT_PLAN.md) | Test plan and forms for the people at AAIB |
| [docs/ACCEPTANCE.md](docs/ACCEPTANCE.md) | Final checklist, known limitations |

**State:** complete and tested in the development system. Not in production yet: server, domain, mail account and the acceptance test by AAIB are missing.

## Quick start (Windows PowerShell)

Needs only Docker Desktop.

```powershell
powershell -ExecutionPolicy Bypass -File docker\setup.ps1
docker compose up -d --build
docker compose exec backend php spark migrate
docker compose exec backend php spark db:seed InitialSeeder
docker compose exec backend php spark db:seed SuperAdminSeeder
```

`SuperAdminSeeder` asks for the details of the first administrator. Then open <http://localhost:8080>. phpMyAdmin is at <http://localhost:8081>.
Port already in use? Add `-AppPort 8082` to the first command.

**Never use `docker compose down -v`.** It deletes the database and all uploaded files.

## Settings

`docker\setup.ps1` creates `.env` with random passwords. The most important values:

| Setting | Meaning |
|---|---|
| `APP_PORT`, `PMA_PORT`, `DB_HOST_PORT` | Ports on your computer: application, phpMyAdmin, MySQL Workbench |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Database; only the backend uses them |
| `CI_ENVIRONMENT` | `development` or `production` |
| `AAIB_SCHEDULER` | Automatic reminders, e-mails and backup |

All settings: [INSTALLATION.md](docs/INSTALLATION.md#4-settings-and-passwords). `.env` and `docker/secrets` never go to GitHub.

## Daily work

```powershell
docker compose up -d                                       # start
docker compose ps                                          # state
docker compose logs --tail 50 backend                      # messages
docker compose exec backend bash tests/run-parallel.sh     # all tests, about 3 minutes
docker compose exec backend php spark aaib:backup          # backup
docker compose down                                        # stop, data stays
```

## Where things are

| Folder | Content |
|---|---|
| `frontend/pages` | One module for each page |
| `frontend/assets/js/api.js` | The only place that calls the backend |
| `frontend/assets/js/routes.js` | Address of a page → module and endpoint |
| `frontend/components` | Menu, header, footer, bell, dialog |
| `backend/app/Config/Routes.php` | Every endpoint, with the permission it needs |
| `backend/app/Controllers/Api` | Receive the request, check the input, call a service, answer with JSON |
| `backend/app/Services` | Business rules and database transactions |
| `backend/app/Models`, `Database` | Searches and lists; migrations and first data |
| `backend/tests` | Automated tests |
| `backend/writable` | In Docker a volume: uploads, logs, sessions, backups. Not reachable from the web |
| `docker` | Settings of Nginx, Apache, PHP, MySQL, HTTPS; setup scripts |

## Problems?

| What you see | What to do |
|---|---|
| Port already in use | Another number for `APP_PORT` in `.env`, then `docker compose up -d` |
| "The system is not available right now" | `docker compose ps`; the backend must be `healthy`. Otherwise `docker compose logs backend` |
| Page looks old after a change | Ctrl+F5 |

More: [INSTALLATION.md](docs/INSTALLATION.md#10-problems).
