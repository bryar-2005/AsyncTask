# AsyncTask — Application Overview

**AsyncTask** is a **Laravel 12** (PHP `^8.2`) REST API project designed to demonstrate **asynchronous background PDF report generation** using Laravel's **database-backed queue** and **MySQL**.

Instead of making an HTTP client wait while a PDF is generated, the API accepts a request, records a report entry in MySQL, dispatches a job to the database queue, and lets a background worker process the job and update the report status.

---

## Tech Stack

| Component | Details |
| --- | --- |
| **Framework** | Laravel 12 (`laravel/framework: ^12.0`) |
| **Language** | PHP `^8.2` |
| **Authentication Package** | Laravel Sanctum `^4.0` |
| **Database** | MySQL (`async_task_db`) |
| **Queue Driver** | `database` (`QUEUE_CONNECTION=database`) |
| **Testing** | PHPUnit `^11.5.50` (configured with SQLite `:memory:` in `phpunit.xml`) |

---

## How It Works

### 1. API Layer
- `bootstrap/app.php` loads `routes/api.php` (automatically prefixed with `/api` by Laravel) and registers a built-in `/up` health route.
- `routes/api.php` groups versioned endpoints under `/v1` and currently provides:
  - `GET /api/v1/health` — returns:
    ```json
    {
      "success": true,
      "message": "AsyncTask API is running."
    }
    ```

### 2. Database Queue (`QUEUE_CONNECTION=database`)
- Configured in `.env` and `config/queue.php`, queued jobs are stored in the MySQL `jobs` table, batches in `job_batches`, and failed jobs in `failed_jobs` (created by `database/migrations/0001_01_01_000002_create_jobs_table.php`).
- A separate queue worker (`php artisan queue:work`) polls the `jobs` table and executes queued jobs in the background without blocking HTTP requests.

### 3. Report Lifecycle Tracking
- Because Laravel removes a job from the `jobs` table once it finishes, the `reports` table (`database/migrations/2026_11_24_210000_create_reports_table.php`) stores persistent status and metadata for each report:
  - `id` — unique report identifier
  - `status` — defaults to `pending` (string, max 20 chars)
  - `file_path` — nullable path to the generated PDF
  - `error_message` — nullable error details if generation fails
  - `created_at` / `updated_at` — timestamps
- `app/Models/Report.php` defines the status constants used across the API and worker:
  - `STATUS_PENDING` (`'pending'`)
  - `STATUS_PROCESSING` (`'processing'`)
  - `STATUS_COMPLETED` (`'completed'`)
  - `STATUS_FAILED` (`'failed'`)

---

## Project Structure

| File / Directory | Purpose |
| --- | --- |
| `routes/api.php` | Defines `/api/v1` REST routes (currently `GET /api/v1/health`). |
| `bootstrap/app.php` | Configures routing, middleware, and exception handling. |
| `app/Models/Report.php` | Eloquent model for `reports` with status constants and default `pending` state. |
| `app/Models/User.php` | Default Laravel `User` model. |
| `database/migrations/` | Schema migrations for `users`, `cache`, `jobs`/`job_batches`/`failed_jobs`, `personal_access_tokens`, and `reports`. |
| `config/database.php` | Database connections (defaulting to `mysql`). |
| `config/queue.php` | Queue connections (`database` driver, `job_batches`, and `failed_jobs` defaulting to `mysql`). |
| `.env` / `.env.example` | Environment variables (`DB_CONNECTION=mysql`, `DB_DATABASE=async_task_db`, `QUEUE_CONNECTION=database`). |
| `tests/Feature/HealthTest.php` | Feature test verifying `GET /api/v1/health`. |
| `postman/AsyncTask.postman_collection.json` | Postman collection (`base_url` = `http://127.0.0.1:8000`) with the health check request. |
| `README.md` | Setup instructions, phase-by-phase progress, and MySQL/Postman guide. |

---

## Current Development Status

### Implemented
- Laravel 12 project skeleton and API routing (`GET /api/v1/health`)
- MySQL and database queue configuration (`jobs`, `job_batches`, `failed_jobs`)
- `reports` database migration and `Report` Eloquent model
- Feature test for the health endpoint and Postman collection

### Planned (Not Yet Implemented)
- `ReportController` and report API endpoints
- `GenerateReportJob` queued job class
- PDF generation logic
- Worker status transitions (`pending` -> `processing` -> `completed` / `failed`)
- Postman requests for the report endpoints

---

## Running Locally

1. **Install dependencies and generate app key:**
   ```powershell
   composer install
   php artisan key:generate
   ```
2. **Ensure MySQL is running** (e.g., via XAMPP) and create the `async_task_db` database:
   ```powershell
   & 'C:\xampp\mysql\bin\mysql.exe' --host=127.0.0.1 --port=3306 --user=root --password --execute="CREATE DATABASE IF NOT EXISTS async_task_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   ```
3. **Run migrations:**
   ```powershell
   php artisan migrate
   ```
4. **Start the API server and queue worker** (in separate terminals):
   ```powershell
   php artisan serve --host=127.0.0.1 --port=8000
   php artisan queue:work
   ```
