# AsyncTask

AsyncTask is a Laravel 12 university mini project by Bryar Pshtewan Ubed for the Information System Engineering department at Erbil Polytechnic University. It will demonstrate how a database-backed Laravel queue lets an API accept a PDF request while a separate worker generates the file.

## Project overview

| Item | Value |
| --- | --- |
| Project name | AsyncTask — Document Processing REST API Using Laravel Queues |
| Purpose | Demonstrate background PDF report generation with Laravel database queues |
| Laravel | 12.x |
| PHP | 8.2 or newer (`composer.json` requires `^8.2`) |
| Database | MySQL, database name `async_task_db` |
| Queue driver | `database` (`QUEUE_CONNECTION=database`) |
| Expected location | `C:\xampp\htdocs\AsyncTask` |

## Current development progress

| Item | Status |
| --- | --- |
| Laravel 12 project, API routes, health endpoint (`GET /api/v1/health`) | Done |
| MySQL and database queue configuration (`jobs`, `job_batches`, `failed_jobs` tables) | Done |
| `reports` migration and `Report` model | Done |
| Postman collection with the health request | Done |
| `ReportController` and the three report API endpoints | Not started |
| `GenerateReportJob` queued job | Not started |
| PDF generation | Not started |
| Report status updates by the worker (`pending` → `processing` → `completed` / `failed`) | Not started |
| Postman requests for the report endpoints | Not started |

## Phase 1 — Environment and API setup

This phase gives the project a working health route and prepares a MySQL database for the queue tables. The project is expected to live in `C:\xampp\htdocs\AsyncTask`.

### Check PowerShell's PHP and Composer

Run these commands in PowerShell from the project directory. If XAMPP is installed elsewhere, substitute its PHP directory on the first line. Changing PATH this way affects only the current PowerShell session.

```powershell
Set-Location 'C:\xampp\htdocs\AsyncTask'
$env:Path = 'C:\xampp\php;' + $env:Path
Get-Command php | Select-Object Source
php -v
php --ini
php -m | Select-String 'pdo_mysql'
composer --version
```

Expect PHP 8.2.x from the XAMPP PHP directory and a listed `pdo_mysql` extension. Composer resolves the locked dependencies for PHP 8.2.

### Create the MySQL database

Start the database server before running this command. If the client is installed elsewhere, use the full path to its `mysql.exe`. Enter the configured root password at the prompt, or press Enter if the password is blank.

```powershell
& 'C:\xampp\mysql\bin\mysql.exe' --host=127.0.0.1 --port=3306 --user=root --password --execute="CREATE DATABASE IF NOT EXISTS async_task_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

In the project directory, install the dependencies and prepare Laravel's local configuration. The `.env` file is private to your machine and is not committed to Git; only `.env.example` (placeholder values) is. Open `.env` in the editor and set `DB_PASSWORD` if your database uses a password. The application uses these values:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=async_task_db
DB_USERNAME=root
DB_PASSWORD=

QUEUE_CONNECTION=database
```

The `vendor/` directory is also not committed. Always recreate it with `composer install`. Laravel's default migration already creates `jobs`, `job_batches`, and `failed_jobs`.

```powershell
composer install
if (-not (Test-Path -LiteralPath .env)) { Copy-Item .env.example .env }
php artisan key:generate
php artisan config:clear
php artisan migrate
php artisan migrate:status
php artisan route:list --path=api/v1
```

`key:generate` creates the key used by Laravel's encryption services. Run it only on initial setup for a fresh local `.env`. `migrate` applies the schema, and `migrate:status` should show `Ran` for the queue migration. `route:list` should list `GET|HEAD api/v1/health`.

If Laravel reports `SQLSTATE[HY000] [2002]` with a refused connection, check whether the database server is running and whether `.env` has its actual port. You can check the configured default port from PowerShell with `Test-NetConnection 127.0.0.1 -Port 3306`.

### Verify the health route in Postman

From the project directory, start the server and leave the terminal open.

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

Import `postman/AsyncTask.postman_collection.json`, open **Phase 1 - API health**, and click **Send**. Expect HTTP 200, two passing Postman assertions, and this body:

```json
{
  "success": true,
  "message": "AsyncTask API is running."
}
```

Laravel's `install:api` command registered [routes/api.php](routes/api.php) in [bootstrap/app.php](bootstrap/app.php). Laravel adds the `/api` prefix when it loads that file. The route adds the `/v1` version and returns a JSON response. This endpoint checks the HTTP application. Use `php artisan migrate:status` to check the database separately.

## Phase 2 — Reports table and model

The [reports migration](database/migrations/2026_11_24_210000_create_reports_table.php) adds a record that the API can look up throughout the PDF's lifecycle, including after Laravel removes the finished job from `jobs`.

- `id` identifies the report returned to the client.
- `status` starts at `pending`. The worker will set it to `processing`, `completed`, or `failed` in later phases.
- `file_path` and `error_message` start empty. They can hold the PDF location or a failure message when applicable.
- `created_at` and `updated_at` record when the report was created and last changed.

The [Report model](app/Models/Report.php) maps to `reports` by Eloquent convention. Its status constants give the API and job the same names for each state. The model supplies `pending` as soon as a `Report` object is made. The migration also supplies that default for inserts made directly into the table.

With MySQL running and `.env` configured, run these commands in PowerShell from the project directory.

```powershell
Set-Location 'C:\xampp\htdocs\AsyncTask'
php artisan migrate
php artisan migrate:status
php artisan tinker
```

`migrate:status` should show `Ran` for `2026_11_24_210000_create_reports_table`. In the Tinker prompt, these lines save one sample row and read it back.

```php
$report = App\Models\Report::create();
$report->refresh()->only(['id', 'status', 'file_path', 'error_message']);
```

Expect a numeric `id`, a `status` of `pending`, and `null` for both `file_path` and `error_message`. The next phase uses the report ID to dispatch its first queue job.

## Running the queue worker

AsyncTask uses the database queue driver, so queued jobs are stored in the `jobs` table and wait there until a worker picks them up. Open a second PowerShell window in `C:\xampp\htdocs\AsyncTask` (leave `php artisan serve` running in the first) and start the worker:

```powershell
php artisan queue:work
```

The queue worker must be running to process queued jobs. Without it, dispatched jobs stay in the `jobs` table and are never executed. Stop the worker with `Ctrl+C`. Restart it after changing job code, because a running worker keeps the old code in memory.

No job is dispatched yet. `GenerateReportJob` is planned for a later phase (see [Current development progress](#current-development-progress)).

## API testing

Use Postman with `postman/AsyncTask.postman_collection.json`. The collection variable `base_url` is `http://127.0.0.1:8000`. Currently the collection contains only the health request (`GET /api/v1/health`). Requests for the report endpoints will be added when those endpoints are implemented.

## References

- [Laravel 12 installation](https://laravel.com/docs/12.x/installation)
- [Laravel 12 API routes](https://laravel.com/docs/12.x/routing#api-routes)
- [Laravel 12 database queues](https://laravel.com/docs/12.x/queues#database)
- [Laravel 12 migrations](https://laravel.com/docs/12.x/migrations)
- [Laravel 12 Eloquent models](https://laravel.com/docs/12.x/eloquent)
