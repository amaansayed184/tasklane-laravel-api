# Tasklane · Laravel API

[Live workspace](https://tasklane-malta.up.railway.app) · [API overview](https://tasklane-malta.up.railway.app/api) · [Health check](https://tasklane-malta.up.railway.app/up)

Use the separate reviewer credentials provided privately. The app and database can sleep between visits. Allow a little extra time on the first request.

Project and task management for a team with two roles. An admin creates projects and assigns work. Each member sees only their assignments and updates their own progress. Once work becomes overdue, only an admin can close it.

**Laravel 12.78 · Sanctum 4.5 · PHP 8.3 · MySQL 8**
[React workspace](https://github.com/amaansayed184/tasklane-react-frontend) · [Django worker](https://github.com/amaansayed184/tasklane-django-overdue) · [API contract](#json-contract) · [Integration tests](#integration-tests)

## Architecture

```mermaid
flowchart LR
    UI[React workspace] -->|JSON and bearer token| API[Laravel API]
    API -->|Migrations and transactions| DB[(MySQL 8)]
    JOB[Django worker] -->|Scheduled conditional update| DB
```

Laravel owns the tables, sign-in, validation and authorization. Django reads the same UTC due dates and changes eligible tasks in a single SQL update. The browser refreshes its scoped view after changes, on focus and every minute while visible.

| Operation | Admin | Member |
|---|---|---|
| View projects, counts and tasks | All projects | Own tasks and the projects containing them |
| Create and edit projects | Yes, delete only when empty | No |
| Create, edit or reassign a task | While active and within its due date | No |
| Change normal status | No | Own active assignments only |
| Close an overdue task | Yes | No |

### Deadlines and concurrency

- New work starts in `TODO`. The assignee can move between `TODO` and `IN_PROGRESS` or complete either as `DONE`.
- The UTC due date is inclusive. At the start of the following day, [TaskService](app/Services/TaskService.php) rejects edits with 409, including while Django is still waiting for its next run. The worker changes only late active tasks to `OVERDUE`.
- An admin can move `OVERDUE` to `CLOSED`. Both `DONE` and `CLOSED` are final.
- Each mutation locks and checks the current row inside a transaction. The optional `expected_status` prevents a stale client from overwriting a newer status. The [project](app/Models/Project.php) and [task](app/Models/Task.php) scopes also protect detail views and counts. The controllers eager load related records.

## Clone the complete workspace

For the API alone, clone the first repository and enter `laravel-api`. For the full system, run all three commands from an empty directory with GitHub access. Keep these local names so the integration tests can locate both services.

```sh
git clone https://github.com/amaansayed184/tasklane-laravel-api.git laravel-api
git clone https://github.com/amaansayed184/tasklane-django-overdue.git django-overdue
git clone https://github.com/amaansayed184/tasklane-react-frontend.git react-frontend
cd laravel-api
```

## Start locally

Use PHP 8.3 with pdo_mysql, pdo_sqlite (tests), mbstring, XML/DOM, tokenizer, fileinfo, OpenSSL, ctype, curl and zip, Composer 2 and a dedicated MySQL 8 database. Check with `php -m`. Do not use another application's schema. Open a MySQL administrator console with `mysql -u root -p` and use a fresh database. With MySQL 8.0.18 or newer you can generate local passwords inside MySQL.

```sql
CREATE DATABASE tasklane CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'task_api'@'127.0.0.1' IDENTIFIED BY RANDOM PASSWORD;
GRANT SELECT,INSERT,UPDATE,DELETE,CREATE,ALTER,INDEX,DROP,REFERENCES ON tasklane.* TO 'task_api'@'127.0.0.1';
```

Save the generated password privately in the local `.env` only. These privileges allow migrations on this database. Use a separate migration identity for a hosted deployment. Copy [the environment template](.env.example) only for a fresh installation. Use the following commands from this repository.

**Linux**

```bash
cp .env.example .env
composer install
php artisan key:generate
# Edit .env before migrating.
```

**Windows PowerShell**

```powershell
Copy-Item .env.example .env
composer install
php artisan key:generate
notepad .env
```

Set `DB_PASSWORD`, quoting special characters for dotenv. Check host 127.0.0.1, port 3306, schema tasklane and user task_api. Keep `APP_ENV=local` for the isolated demo and `APP_DEBUG=false`. `FRONTEND_URL` is one origin, normally `http://127.0.0.1:5179` with no trailing slash. `APP_URL` is `http://127.0.0.1:8019`. Set `MYSQL_ATTR_SSL_CA` for a remote TLS connection. After changing cached configuration run `php artisan config:clear`.

```sh
php artisan migrate --seed
php vendor/bin/phpunit --colors=never
php -S 127.0.0.1:8019 -t public public/index.php
```

Open [the health check](http://127.0.0.1:8019/up). An unauthenticated request to `GET /api/me` returns JSON with HTTP 401. Keep the development server local. Use the [worker setup](https://github.com/amaansayed184/tasklane-django-overdue#setup) after migrations and the [frontend setup](https://github.com/amaansayed184/tasklane-react-frontend#local-setup) for the browser.

### Local demo accounts

The [seeder](database/seeders/DatabaseSeeder.php) creates fictional records in local or test environments. The shared **local demo only** password is `DemoOnly!2026`. Never use these accounts on a hosted service.

| Role | Email |
|---|---|
| Administrator | `admin@tasklane.test` |
| Assigned member | `sam@tasklane.test` |
| Second member for scope checks | `jo@tasklane.test` |

## JSON contract

Every route below begins with `/api`. Send `Accept: application/json` and `Content-Type: application/json` for JSON bodies. Except for registration and login, send `Authorization: Bearer <token>`. Tokens expire after 480 minutes. On logout the current token is revoked. To clear expired rows periodically run `php artisan sanctum:prune-expired --hours=24`.

```json
{"data":{"id":1,"name":"Alex Morgan","email":"admin@tasklane.test","role":"ADMIN"},"message":"OK","errors":{}}
```

This is an abbreviated example of `GET /me`. Responses may include timestamps. A failure has `data: null` and errors keyed by field for validation failures. Successful creations return 201, other successes 200. Errors include 401 invalid credentials/token, 403 role denied, 404 missing or outside scope, 405 method, 409 conflict, 422 invalid input and 429 throttling. Login and registration share a throttle of 12 requests per minute per IP.

| Method and path | Access | Body or result |
|---|---|---|
| GET / | Public | API overview at the /api base URL |
| POST /register | Public | name up to 100, email up to 255, password 10–72. Rejects role. Returns user with USER role and token. |
| POST /login | Public | email and password. Returns user and token. |
| GET /me · POST /logout | Signed in | Current user · revoke current token. |
| GET /users | Admin | Assignable USER records with id, name, email. |
| GET /projects | Signed in | Scoped projects with tasks_count, done_count (DONE + CLOSED) and overdue_count. |
| GET /projects/{id} | Signed in | Scoped project, tasks and their assignees. |
| POST /projects · PUT /projects/{id} | Admin | Required name up to 120 and description up to 3000. Returns project. |
| DELETE /projects/{id} | Admin | Empty projects only. |
| GET /tasks | Signed in | Scoped tasks and related project and assignee names. Optional project_id, status and priority filters. |
| GET /tasks/{id} | Signed in | One scoped task. |
| POST /projects/{id}/tasks | Admin | Full task fields below. Initial status TODO. |
| PUT /tasks/{id} | Admin | Full task fields below. Can reassign before expiry while active. |
| PATCH /tasks/{id}/status | Assignee | status TODO, IN_PROGRESS or DONE. Optional expected_status TODO or IN_PROGRESS for stale-write protection. |
| POST /tasks/{id}/close | Admin | Empty body. Only OVERDUE can become CLOSED. |

Example task payload. Replace the ID with an ID from `GET /users` and pick a current or future UTC date.

```json
{
  "title": "Review mobile navigation",
  "description": "Check focus order and tap targets.",
  "priority": "HIGH",
  "due_date": "2030-07-15",
  "assigned_user_id": 2
}
```

All five fields are required. Title limit 160, description limit 5000, priority LOW/MEDIUM/HIGH, date YYYY-MM-DD, assignee must have USER role. The project comes from the create URL. Task metadata endpoints reject status and project_id.

### Example status change

Send `PATCH /api/tasks/{id}/status` with the assignee's bearer token and the following JSON.

```json
{"status":"IN_PROGRESS","expected_status":"TODO"}
```

A stale status returns 409. Someone else's task returns 404. Use the [route declarations](routes/api.php) for the complete list of HTTP verbs and paths.

## Integration tests

Run against a **fresh, disposable local MySQL database**. The [test helpers](tests/system) create uniquely named temporary projects, move test dates back through a local-only PHP fixture and clean up afterward. A sweep processes every eligible row in that database. Keep the fixture outside the public web root.

First install the [Django environment](https://github.com/amaansayed184/tasklane-django-overdue#setup) in its repository. Leave the API running on port 8019. Pause any repeating worker for the concurrent test. From the **parent directory containing all three clones**, copy the shared test helpers once.

**Linux**

```bash
cp -R laravel-api/tests/system checks
django-overdue/.venv/bin/python checks/workflow.py
# Start the 60-second worker in another terminal, then verify its next cycle.
django-overdue/.venv/bin/python checks/scheduled.py
```

**Windows PowerShell**

```powershell
Copy-Item .\laravel-api\tests\system .\checks -Recurse
.\django-overdue\.venv\Scripts\python.exe .\checks\workflow.py
# Start the 60-second worker in another terminal before this last command.
.\django-overdue\.venv\Scripts\python.exe .\checks\scheduled.py
```

The [React browser suite](https://github.com/amaansayed184/tasklane-react-frontend#test-the-production-build) uses the same `checks` directory. Use PHP on PATH. If repeated logins trigger rate limiting, allow the one-minute window to expire.

### Local results

| Check | Verified result |
|---|---|
| PHPUnit with in-memory SQLite | 8 tests, 66 assertions passed, including registration, ownership, final states, the API overview and worker authentication |
| Fresh MySQL 8.0.46 install | Both migrations ran and the seed created 3 users, 3 projects and 7 tasks |
| HTTP and Django integration | Two concurrent sweeps updated 2 and 0 rows. Laravel returned OVERDUE for both late active tasks, DONE for the completed task and TODO for the task due today |
| Permissions | A member could neither reopen nor close late work. Admin close succeeded, a second close failed and logout revoked the token |
| CORS | The configured frontend origin was accepted and an unrelated origin was excluded |

The original Linux checks were repeated on Windows with MySQL 8.4. The hosted checks below used Railway.

## Deployment

### Hosted assessment

The API base is [https://tasklane-malta.up.railway.app/api](https://tasklane-malta.up.railway.app/api). Sign in by sending JSON with `email` and `password` to `POST /api/login`. Use `data.token` as a bearer token on `GET /api/me`, `GET /api/projects` and `GET /api/tasks`. Send `POST /api/logout` to revoke it.

The [Dockerfile](deploy/Dockerfile) builds React with `VITE_API_URL=/api`. Apache serves the built files and Laravel on port 8080. The same image includes the Django command. MySQL runs as a separate private Railway service with persistent storage. [GitHub Actions](https://github.com/amaansayed184/tasklane-django-overdue/actions/workflows/deadlines.yml) sends an authenticated POST to `/api/jobs/overdue`. Only the dedicated scheduler token can start that fixed command. Laravel uses a different MySQL account from Django.

The live check covered both logins, assignment, a member status change, admin readback, a scheduled workflow triggered manually, a locked overdue task and an admin close. The first successful sweep changed two tasks. The next sweep changed zero.

### Redeploy on Railway

1. Clone all three repositories with the names above. Commit any changes first. Run `python deploy/package.py` from this repository. It prints a temporary directory containing the committed application files from all three clones. GitHub pushes alone do not redeploy the app.
2. For the existing project, keep the current private variables. To provision a new instance, create a private MySQL service with the default `railway` schema and a volume. Set the web service port to 8080, health path to `/up`, and `APP_URL` and `FRONTEND_URL` to the HTTPS origin. Set `DB_HOST` to the private database hostname, `DB_PORT=3306`, `DB_DATABASE=railway` and `DB_USERNAME=task_api`.
3. Generate a stable Laravel `APP_KEY`. Generate independent random 32-byte values encoded as lowercase hex for `DB_PASSWORD`, `WORKER_DB_PASSWORD` and `OVERDUE_TRIGGER_TOKEN`. Save the trigger token as the matching Actions secret in the Django repository and check the workflow's hostname.
4. Only for first setup on an empty database, supply `PROVISION_PASSWORD` from MySQL's root password and two different random passwords of at least 20 characters in `REVIEW_ADMIN_PASSWORD` and `REVIEW_MEMBER_PASSWORD`. The [provisioning script](deploy/provision.php) creates the two database identities and reviewer records. Remove all three temporary variables and redeploy after setup. Run future migrations with a dedicated migration identity.
5. From a Railway CLI directory linked to this project, run `railway up <printed-directory> --path-as-root --service web --environment production`. Check the health URL, sign in, and dispatch the Django workflow to verify the connection. Keep private configuration out of the printed directory.

### Other hosting environments

1. Use a persistent MySQL database with verified TLS. Store private values in the hosting environment. Set `APP_ENV=production`, `APP_DEBUG=false`, a stable random `APP_KEY`, `APP_URL` and the exact `FRONTEND_URL`. Use separate migration, API and worker identities.
2. Run `composer install --no-dev --optimize-autoloader`. Configure PHP-FPM with only `public/` as the document root. Forward Authorization and route requests to index.php. Allow writes to storage and bootstrap/cache.
3. Run `php artisan migrate --force` with the migration account. Switch to runtime credentials before `php artisan config:cache` and `php artisan route:cache`. Never seed the public instance with local demo data.
4. In a private interactive console, run `php artisan tasklane:admin` to create a new admin. The command refuses existing emails. Create a separate reviewer member through registration and share temporary credentials privately.
5. Configure the [Django schedule](https://github.com/amaansayed184/tasklane-django-overdue#scheduling), set the frontend API URL, then verify `/up`, token login, CORS, task assignments, overdue handling and close over HTTPS.
