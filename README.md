# Tasklane API

Laravel 12, Laravel Sanctum 4 and MySQL 8. Laravel owns migrations, sign-in, permissions, project and task operations. The separate Django command marks unfinished tasks overdue. The public deployment URL is still required for submission.

## Start locally

Use PHP 8.3 with pdo_mysql, pdo_sqlite (tests), mbstring, XML/DOM, tokenizer, fileinfo, OpenSSL, ctype, curl and zip, Composer 2 and a dedicated MySQL 8 database. Check with `php -m`. Do not use another application's schema. Open a MySQL administrator console with `mysql -u root -p` and use a fresh database. With MySQL 8.0.18 or newer you can generate local passwords inside MySQL.

```sql
CREATE DATABASE tasklane CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'task_api'@'127.0.0.1' IDENTIFIED BY RANDOM PASSWORD;
GRANT SELECT,INSERT,UPDATE,DELETE,CREATE,ALTER,INDEX,DROP,REFERENCES ON tasklane.* TO 'task_api'@'127.0.0.1';
```

Save the generated password privately in the local `.env` only. These privileges allow migrations on this database. Use a separate migration identity for a hosted deployment. From this repository in Windows PowerShell run the lines below. On Linux use `cp .env.example .env` instead of Copy-Item. Only copy when no environment file exists.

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

Open `http://127.0.0.1:8019/up` to check the process. `GET /api/me` returns 401 until authenticated. The CLI server is local only. PHPUnit uses a private in-memory SQLite database. A separate HTTP integration test against MySQL and the Django command is in the combined handoff. Local demo emails are `admin@tasklane.test`, `sam@tasklane.test` and `jo@tasklane.test`. The shared throwaway seed password is `DemoOnly!2026`. The seeder rejects production and leaves existing users untouched.

## JSON contract

Every route below begins with `/api`. Send `Accept: application/json` and `Content-Type: application/json` for JSON bodies. Except for registration and login, send `Authorization: Bearer <token>`. Tokens expire after 480 minutes. On logout the current token is revoked. To clear expired rows periodically run `php artisan sanctum:prune-expired --hours=24`.

```json
{"data":{"id":1,"name":"Alex Morgan","email":"admin@tasklane.test","role":"ADMIN"},"message":"OK","errors":{}}
```

This is an abbreviated example of `GET /me`. Responses may include timestamps. A failure has `data: null` and errors keyed by field for validation failures. Successful creations return 201, other successes 200. Errors include 401 invalid credentials/token, 403 role denied, 404 missing or outside scope, 405 method, 409 conflict, 422 invalid input and 429 throttling. Login and registration share a throttle of 12 requests per minute per IP.

| Method and path | Access | Body or result |
|---|---|---|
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

## Rules and code map

- `routes/api.php` and `app/Http/Middleware/AdminOnly.php` enforce authentication and admin operations. A user sees only projects containing their own tasks. Counts, direct links, task detail and project detail use the same scopes. Relationships are eager loaded in the controllers.
- `app/Services/TaskService.php` locks the row in a transaction and checks ownership, current state and the UTC cutoff before writing. A project lock serializes task creation with deletion. The database also restricts non-empty project deletion.
- TODO and IN_PROGRESS may move between each other or to DONE. DONE and CLOSED are terminal. A task stays actionable throughout its due date in UTC. Once the next date starts, Laravel blocks edits even before Django writes OVERDUE. The admin can close it after the sweep. No Laravel cron changes overdue status.
- For production create a **new** account privately via `php artisan tasklane:admin` with the prompts on a trusted terminal. It refuses existing emails. Public sign-up always creates USER. Never deploy the local demo fixtures.

## Hosting

Run `composer install --no-dev --optimize-autoloader`. Supply dedicated production environment variables, a single saved random APP_KEY, APP_ENV=production, APP_DEBUG=false, HTTPS origins and verified MySQL TLS. Point PHP-FPM and your web server at `public/` only, forward Authorization and route requests to index.php. Allow writes to storage and bootstrap/cache. Run `php artisan migrate --force` with the migration account, switch to runtime credentials, then `php artisan config:cache` and `php artisan route:cache`. Keep private files and logs outside the document root. Set up Django against this same schema. Verify the public API, token login, browser CORS and worker before submission.
