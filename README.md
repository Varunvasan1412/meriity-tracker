# Meriity Teams

Projects, tasks and client requests for the Meriity team, at teams.meriity.com, with a separate portal for clients. Laravel 13 and MySQL, with server-rendered pages and a little plain JavaScript, so there is no build step. It is separate from the website, its API and the admin panel: its own folder, database and accounts.

Installing, updating and the optional extras: see [SETUP.md](SETUP.md). How it should look: [DESIGN.md](DESIGN.md).

## Where things are

| What | Where |
|---|---|
| Roles, statuses, phases, priorities, scoring rules, limits | `config/teams.php` |
| Groups, sub-groups, standard tasks and checklists | The database, edited by an owner under Master list. `database/data/work-list.php` is only the starting list |
| Moving a project between phases | `app/Support/Phases.php` |
| Who can see a record | `scopeVisibleTo()` in `app/Models/*` (every lookup goes through it) |
| Who can change a task | `Task::canManage()` and `Task::canWork()` |
| Task rules, board order and history | `app/Support/TaskService.php` |
| Staff pages and client pages kept apart | `app/Http/Middleware/Side.php`, `routes/web.php` |
| Approvals | `app/Support/Approvals.php` |
| Alerts, email and WhatsApp | `app/Support/Alerts.php` |
| The number beside Requests, and who has seen what | `Issue::badge()` and `Issue::markSeen()` in `app/Models/Issue.php` |
| What runs on its own | `app/Console/Commands/Tick.php` (recurring tasks, alerts, morning email) |
| Suggested order in My day, project health, workload | `app/Support/Priority.php`, `app/Support/Workload.php` |
| Calendar on the Tasks page | `TaskController::month()`, `resources/views/tasks/calendar.blade.php` |
| Reports | `app/Support/Report.php` |
| Clear your head | `app/Support/Notes.php` (built in), `app/Support/Ai.php` (Claude, optional) |
| Pages | `resources/views`, `public/css/app.css`, `public/js/app.js` |
| Database | `database/migrations` |

- **History:** `work_events` rows are only ever added. Alerts are made from them.
- **Requests** are never resolved automatically. When the last task made from one is completed, its owner gets an alert and a **Mark as resolved** button on the request. With no owner, or an owner who can't resolve it, the project manager is asked, then everyone who can.
- **Clients** see only their own company, and only tasks, comments and files marked client-visible. `tests/Feature/PortalTest.php` checks this.
- **Dates:** stored in UTC, shown in `TEAMS_TIMEZONE`. The India and Melbourne clocks (`clocks` in `config/teams.php`) only show the time; they never decide a date.

## Run it on your computer

Needs PHP 8.3+, Composer and MySQL. (For just trying it on Windows, use `TRY-LOCALLY.bat` instead.)

```bash
composer install
cp .env.example .env
# In .env: APP_ENV=local, APP_DEBUG=true, APP_URL=http://localhost:8000, SESSION_SECURE_COOKIE=false,
#          your local DB_ details, TEAMS_SETUP_KEY=dev
php artisan key:generate
php artisan migrate
php artisan serve        # then open http://localhost:8000/setup
php artisan teams:tick   # what the cron job does
```

Tests use a separate MySQL database called `teams_test`: `php vendor/bin/phpunit`
