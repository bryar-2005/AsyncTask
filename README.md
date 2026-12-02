# AsyncTask

AsyncTask is a Laravel 12 university mini project by Bryar Pshtewan Ubed for the Information System Engineering department at Erbil Polytechnic University. It demonstrates how a database-backed Laravel queue lets a REST API accept a PDF report request immediately while a separate background worker generates the file.

## Project overview

| Item | Value |
| --- | --- |
| Project name | AsyncTask — Document Processing REST API Using Laravel Queues |
| Purpose | Demonstrate asynchronous background PDF report generation with Laravel database queues |
| Laravel | 12.x (`laravel/framework: ^12.0`) |
| PHP | 8.2 or newer (`composer.json` requires `^8.2`) |
| Database | MySQL (`async_task_db`) |
| Queue driver | `database` (`QUEUE_CONNECTION=database`) |

## Implemented features

| Item | Status |
| --- | --- |
| Laravel 12 project, API routes, health endpoint (`GET /api/v1/health`) | Done |
| MySQL and database queue configuration (`jobs`, `job_batches`, `failed_jobs` tables) | Done |
| `reports` migration and `Report` model | Done |
| `ReportController` and report API endpoints (`POST`, `GET`, `download`) | Done |
| `GenerateReportJob` queued job (`$tries = 3`) | Done |
| PDF 1.4 generation stored on the `local` filesystem disk | Done |
| Worker status updates (`pending` -> `processing` -> `completed` / `failed`) | Done |
| Postman collection for health and all report endpoints | Done |
| Feature tests (`HealthTest`, `ReportTest`) | Done |

## How it works

1. A client sends `POST /api/v1/reports`.
2. [`ReportController::store`](app/Http/Controllers/Api/V1/ReportController.php) creates a record in `reports` with `status = pending`, dispatches [`GenerateReportJob`](app/Jobs/GenerateReportJob.php) to the `jobs` table, and returns `202 Accepted`.
3. A background worker (`php artisan queue:work`) picks up the job, updates `status` to `processing`, builds a valid PDF 1.4 document, and saves it via `Storage::disk('local')` at `reports/report-{id}.pdf` (under `storage/app/private/reports/`).
4. On success, the worker sets `status` to `completed` and populates `file_path`. If an exception occurs (or the job fails after 3 attempts), `status` is set to `failed` and `error_message` records the reason.
5. The client polls `GET /api/v1/reports/{report}` until `status` is `completed`, then downloads the file from `GET /api/v1/reports/{report}/download`.

## Setup and installation

### 1. Check PHP and Composer (Windows / XAMPP example)

Run these commands in PowerShell from the project root directory. If PHP/XAMPP is installed elsewhere, adjust the path accordingly.

```powershell
$env:Path = 'C:\xampp\php;' + $env:Path
Get-Command php | Select-Object Source
php -v
php -m | Select-String 'pdo_mysql'
composer --version
```

Expect PHP 8.2+ with the `pdo_mysql` extension enabled.

### 2. Create the MySQL database

Start MySQL, then create `async_task_db`:

```powershell
& 'C:\xampp\mysql\bin\mysql.exe' --host=127.0.0.1 --port=3306 --user=root --password --execute="CREATE DATABASE IF NOT EXISTS async_task_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

### 3. Configure environment and dependencies

Copy `.env.example` to `.env` if it does not exist yet (`.env` is gitignored and never committed). In `.env`, uncomment and configure the MySQL `DB_*` settings and verify `QUEUE_CONNECTION=database`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=async_task_db
DB_USERNAME=root
DB_PASSWORD=

QUEUE_CONNECTION=database
```

Install Composer dependencies, generate the application key, and run migrations:

```powershell
composer install
if (-not (Test-Path -LiteralPath .env)) { Copy-Item .env.example .env }
php artisan key:generate
php artisan config:clear
php artisan migrate
php artisan migrate:status
php artisan route:list --path=api/v1
```

`migrate:status` should show `Ran` for all migrations (including `0001_01_01_000002_create_jobs_table` and `2026_11_24_210000_create_reports_table`), and `route:list` should display the four `/api/v1` routes.

> If Laravel reports `SQLSTATE[HY000] [2002]`, verify that MySQL is running and that `DB_HOST` / `DB_PORT` in `.env` match your MySQL server (you can test connectivity in PowerShell with `Test-NetConnection 127.0.0.1 -Port 3306`).

## Running the API and queue worker

Start the API server in one terminal:

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

Start the queue worker in a second terminal:

```powershell
php artisan queue:work
```

Without a running worker, dispatched jobs remain in the `jobs` table with `pending` status. Restart `queue:work` (`Ctrl+C`, then run it again) whenever you modify job code, as workers cache loaded classes in memory.

> Tip: [`GenerateReportJob`](app/Jobs/GenerateReportJob.php#L35) includes a commented `// sleep(5);` line that you can uncomment during a live demo to observe the `pending` -> `processing` -> `completed` transition.

## API endpoints

All API routes are defined in [routes/api.php](routes/api.php) and registered under `/api` in [bootstrap/app.php](bootstrap/app.php).

| Method | Endpoint | Description | Responses |
| --- | --- | --- | --- |
| `GET` | `/api/v1/health` | Health check for the API | `200 OK` |
| `POST` | `/api/v1/reports` | Create a report record (`pending`) and queue PDF generation | `202 Accepted` |
| `GET` | `/api/v1/reports/{report}` | Fetch report status (`pending`, `processing`, `completed`, `failed`) and metadata | `200 OK`, `404 Not Found` |
| `GET` | `/api/v1/reports/{report}/download` | Download the generated PDF file | `200 OK` (`application/pdf`), `409 Conflict` (not ready), `404 Not Found` |

### Example responses

**`GET /api/v1/health`** (`200 OK`):
```json
{
  "success": true,
  "message": "AsyncTask API is running."
}
```

**`POST /api/v1/reports`** (`202 Accepted`):
```json
{
  "success": true,
  "message": "Report generation queued.",
  "data": {
    "id": 1,
    "status": "pending",
    "file_path": null,
    "error_message": null,
    "created_at": "2026-12-02T18:00:00.000000Z",
    "updated_at": "2026-12-02T18:00:00.000000Z"
  }
}
```

**`GET /api/v1/reports/1`** (`200 OK`, after worker finishes):
```json
{
  "success": true,
  "data": {
    "id": 1,
    "status": "completed",
    "file_path": "reports/report-1.pdf",
    "error_message": null,
    "created_at": "2026-12-02T18:00:00.000000Z",
    "updated_at": "2026-12-02T18:00:01.000000Z"
  }
}
```

## Testing

### Postman

Import [postman/AsyncTask.postman_collection.json](postman/AsyncTask.postman_collection.json) (default `base_url`: `http://127.0.0.1:8000`). The collection includes test scripts for all four endpoints and automatically saves `report_id` when running **Create report (Queue PDF job)**:

1. **Phase 1 - API health** (`GET /api/v1/health`)
2. **Create report (Queue PDF job)** (`POST /api/v1/reports`)
3. **Get report status** (`GET /api/v1/reports/{{report_id}}`)
4. **Download report PDF** (`GET /api/v1/reports/{{report_id}}/download`)

### Automated tests (PHPUnit)

The test suite uses SQLite `:memory:` and the `sync` queue driver as configured in [phpunit.xml](phpunit.xml):

```powershell
composer test
```

or:

```powershell
php artisan test
```

Feature tests are located in [tests/Feature/HealthTest.php](tests/Feature/HealthTest.php) and [tests/Feature/ReportTest.php](tests/Feature/ReportTest.php).

## References

- [Laravel 12 installation](https://laravel.com/docs/12.x/installation)
- [Laravel 12 API routes](https://laravel.com/docs/12.x/routing#api-routes)
- [Laravel 12 database queues](https://laravel.com/docs/12.x/queues#database)
- [Laravel 12 migrations](https://laravel.com/docs/12.x/migrations)
- [Laravel 12 Eloquent models](https://laravel.com/docs/12.x/eloquent)
