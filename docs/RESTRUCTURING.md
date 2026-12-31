# Division into frontend and backend

31 December 2026. The project was one CodeIgniter application that produced HTML. Now `frontend` holds everything the browser shows, `backend` everything the server does,
and they talk through a REST API. For the people who continue the development.

## 1. Inspection

| Part before | What it was | Decision |
|---|---|---|
| Services (29), models (40), migrations (11), seeders, commands | Business rules, queries, tables | Keep. They know nothing about pages |
| Controllers (48) | Read input, call a service, return a view or a redirect | Keep the logic, answer with JSON |
| Views (123) | HTML with PHP | Rewrite as page modules for the browser; keep those for PDF, e-mail and command line |
| `public/static` | CSS, JavaScript, Bootstrap, Chart.js, icons, font | Move to `frontend/assets`; divide the one CSS and the one JavaScript file by task |
| Sign-in, CSRF, permission filters | Session cookie, 49 permissions, 7 roles | Keep; refuse with JSON instead of a redirect |
| Database | 55 tables with data | **No change.** No migration was needed |
| Docker | One container for pages and PHP | Nginx for the frontend in front of the PHP container |

**Risks seen in advance:** pages that lose a detail; rules that were only in a view; values sent to the browser that a view had hidden; sign-out while several requests run at once; data in
Docker volumes. Answers: comparison of every page with the former system, tests by role on the API itself, and the same project and volume names.

## 2. Plan and how it went

| Step | Done | Check |
|---|---|---|
| 1. Back up code, database and uploads | Yes | Backup restored in a separate database |
| 2. Work in a copy, leave the running system alone | Yes | – |
| 3. Move the backend, turn controllers into an API | Yes | Existing tests changed to the new addresses, none dropped |
| 4. Build the shared scripts, then every page | Yes | 100 page modules (some are parts used by several pages); each address of a page is the same as before |
| 5. Compare old and new with the same data, for all 7 roles | Yes | 1,439 pages, 0 differences at the end |
| 6. Click through all modules | Yes | Chrome, partly Edge and Firefox |
| 7. Remove old views only after that | Yes | All tests again |
| 8. Docker from nothing, production setup | Yes | [TEST_REPORT.md](TEST_REPORT.md), section 2 |

## 3. What changed for whom

| Who | What |
|---|---|
| Employees | Nothing to learn: same address, same pages, same rights. Lists and pages change without loading the whole page. Everybody signs in once again |
| Administrators | Service `app` is now `frontend` and `backend`: commands are `docker compose exec backend …`. `.env`, passwords, database and uploads stay |
| Developers | [ARCHITECTURE.md](ARCHITECTURE.md) (layers, folders), [API-CONTRACT.md](API-CONTRACT.md) (every endpoint) |

## 4. Decisions

| Decision | Reason |
|---|---|
| Session cookie, no tokens in `localStorage` | Scripts cannot read an HttpOnly cookie; sign-out works at once |
| One address for pages and API | No cross-origin rules, `SameSite` cookie works |
| Page modules in JavaScript instead of one HTML file for each page | Every page depends on data and permissions. No example data can stay in a page by mistake |
| No Node.js, no build step | The files are used as they are |
| `can()` in the frontend only hides buttons | The backend checks each request, and leaves out what somebody may not see |
| Steps such as *approve* are POST `/approve`, switches are PATCH | Clear names; a switch can be repeated without harm |
| `mysql` image without own Dockerfile | Nothing has to be added to it |

## 5. Problems found and corrected on the way

| Problem | Correction |
|---|---|
| Several requests at once could sign a person out, because the session number changed every five minutes | It changes at sign-in, sign-out and password change |
| Views had hidden costs that the API first sent along | Left out in the backend; tests for it |
| Back button after paging led to the wrong page | Address and page are kept together |
| A page of the stock history was overwritten by a part with the same name | Own names, check for lost pages |
| Stopped backend: message after 60 seconds | After 3 seconds |
| Production frontend refused to start (setting in a read-only container) | Setting is made from a template |
| 41 endpoints were tested only for refusal | `EndpointTest` uses each of them |

## 6. Files

28 created, 174 moved unchanged, 191 moved and changed, 6 changed in place, 17 removed. Complete list: [RESTRUCTURING_FILES.md](RESTRUCTURING_FILES.md).

| Before | Now |
|---|---|
| `app/Controllers/…` | `backend/app/Controllers/Api/…` |
| `app/Services`, `Models`, `Filters`, `Database`, … | `backend/app/…` |
| `app/Views/<module>/<page>.php` | `frontend/pages/<module>/<page>.js` |
| `app/Views/layouts`, `partials` | `frontend/index.html`, `login.html`, `components` |
| `public/static/css/app.css` | `frontend/assets/css/` style, components, dashboard, responsive |
| `public/static/js/app.js` | `frontend/assets/js/`, 13 files |
| `public/static/vendor` | `frontend/assets/libraries`, `icons` |
| `public/index.php`, `writable`, `tests`, `composer.json`, `spark` | `backend/…` |
| `Dockerfile`, `docker/apache-vhost.conf`, `php.ini`, `entrypoint.sh` | `docker/backend/…` |
| `compose.yaml`, `compose.production.yaml` | `docker-compose.yml`, `docker-compose.production.yml` |

## 7. Going back

The former files are in `backups/2026-12-31-before-restructuring` of the project folder, the database and uploads of that moment in the volume (`writable/backups`). The database did not change,
so only the code has to be put back:

```powershell
docker compose down
# move frontend, backend, docker, docs and the docker-compose files away, and the former files back; .env and docker/secrets stay
docker compose up -d --build --remove-orphans
```

The folder `backups` is not part of Git. Delete it when it is no longer needed.
