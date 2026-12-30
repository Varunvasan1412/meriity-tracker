<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientPeopleController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\IssueController;
use App\Http\Controllers\NotesController;
use App\Http\Controllers\PhaseController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\RecurringController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\WorkListController;
use App\Http\Controllers\WorkloadController;
use Illuminate\Support\Facades\Route;

Route::pattern('id', '[0-9]{1,18}');
Route::pattern('rule', '[0-9]{1,18}');
Route::pattern('person', '[0-9]{1,18}');
Route::pattern('update', '[0-9]{1,18}');
Route::pattern('check', '[0-9]{1,18}');
Route::pattern('type', 'tasks|issues');
Route::pattern('kind', 'group|sub-group');

// Visitors get the landing page. Anyone signed in goes straight to their own start page.
Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('login', [AuthController::class, 'show'])->name('login');
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::get('login/code', [AuthController::class, 'showCode'])->name('login.code');
Route::post('login/code', [AuthController::class, 'code'])->middleware('throttle:two-factor');
Route::get('setup', [AuthController::class, 'showSetup'])->name('setup');
Route::post('setup', [AuthController::class, 'setup'])->middleware('throttle:setup');

// Calendar programs can't sign in: the secret in the address is the key.
Route::get('calendar/{key}.ics', [CalendarController::class, 'feed'])->where('key', '[A-Za-z0-9]{48}')->middleware('throttle:calendar')->name('calendar');

// Who may see which record is decided by visibleTo() in the models; "role:" below is what a role may do.
Route::middleware(['signed-in', 'throttle:app'])->group(function () {
    // Both the team and clients.
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('password', [AccountController::class, 'editPassword'])->name('password.edit');
    Route::post('password', [AccountController::class, 'password'])->middleware('throttle:sensitive')->name('password.update');

    Route::get('alerts', [AlertController::class, 'index'])->name('alerts');
    Route::get('alerts/{id}', [AlertController::class, 'open'])->name('alerts.open');
    Route::post('alerts/read', [AlertController::class, 'read'])->name('alerts.read');

    Route::get('account', [AccountController::class, 'show'])->name('account');
    Route::patch('account/alerts', [AccountController::class, 'alerts'])->name('account.alerts');
    Route::patch('account', [AccountController::class, 'update'])->name('account.update');
    Route::middleware('throttle:sensitive')->group(function () {
        Route::post('account/sessions', [AccountController::class, 'revoke'])->name('account.revoke');
        Route::post('account/two-step', [AccountController::class, 'twoFactorStart'])->name('two-step.start');
        Route::post('account/two-step/confirm', [AccountController::class, 'twoFactorConfirm'])->name('two-step.confirm');
        Route::delete('account/two-step', [AccountController::class, 'twoFactorDisable'])->name('two-step.off');
    });

    Route::post('{type}/{id}/comments', [CommentController::class, 'store'])->name('comments.store');
    Route::post('{type}/{id}/files', [FileController::class, 'store'])->name('files.store');
    Route::get('files/{id}', [FileController::class, 'show'])->name('files.show');
    Route::delete('files/{id}', [FileController::class, 'destroy'])->name('files.destroy');

    // The client portal.
    Route::middleware('side:client')->prefix('portal')->name('portal.')->group(function () {
        Route::get('/', [PortalController::class, 'home'])->name('home');
        Route::get('projects', [PortalController::class, 'projectList'])->name('projects');
        Route::get('projects/{id}', [PortalController::class, 'showProject'])->name('project');
        Route::get('work/{id}', [PortalController::class, 'work'])->name('work');
        Route::get('approvals/{id}', [PortalController::class, 'approval'])->name('approval');
        Route::post('approvals/{id}', [PortalController::class, 'answer'])->name('answer');
        Route::get('requests', [PortalController::class, 'requests'])->name('requests');
        Route::get('requests/new', [PortalController::class, 'newRequest'])->name('request.new');
        Route::post('requests', [PortalController::class, 'storeRequest'])->name('request.store');
        Route::get('requests/{id}', [PortalController::class, 'showRequest'])->name('request');
        Route::get('reports', [PortalController::class, 'reportList'])->name('reports');
        Route::get('reports/{id}', [PortalController::class, 'report'])->name('report');
        Route::get('reports/{id}/pdf', [PortalController::class, 'reportPdf'])->middleware('throttle:sensitive')->name('report.pdf');
        Route::get('people', [ClientPeopleController::class, 'index'])->name('people');
        Route::post('people', [ClientPeopleController::class, 'store'])->middleware('throttle:sensitive')->name('people.store');
        Route::patch('people/{person}', [ClientPeopleController::class, 'update'])->name('people.update');
        Route::post('people/{person}/reset', [ClientPeopleController::class, 'reset'])->middleware('throttle:sensitive')->name('people.reset');
    });

    // The team only.
    Route::middleware('side:staff')->group(function () {
        Route::post('account/calendar', [CalendarController::class, 'create'])->name('calendar.create');
        Route::delete('account/calendar', [CalendarController::class, 'destroy'])->name('calendar.destroy');

        Route::get('my-day', [HomeController::class, 'myDay'])->name('my-day');
        Route::get('overview', [HomeController::class, 'overview'])->middleware('role:assign')->name('overview');

        Route::post('my-day/order', [HomeController::class, 'order'])->name('my-day.order');
        Route::get('notes', [NotesController::class, 'show'])->name('notes');
        Route::post('notes', [NotesController::class, 'read'])->middleware('throttle:sensitive')->name('notes.read');
        Route::post('notes/create', [NotesController::class, 'store'])->name('notes.store');

        Route::get('reports', [ReportController::class, 'index'])->name('reports');
        Route::get('reports/excel', [ReportController::class, 'excel'])->middleware('throttle:sensitive')->name('reports.excel');
        Route::get('reports/pdf', [ReportController::class, 'pdf'])->middleware('throttle:sensitive')->name('reports.pdf');
        Route::middleware('role:assign')->group(function () {
            Route::get('reports/client', [ReportController::class, 'client'])->name('reports.client');
            Route::post('reports/client', [ReportController::class, 'share'])->name('reports.share');
            Route::get('reports/shared/{id}', [ReportController::class, 'saved'])->name('reports.saved');
            Route::get('reports/shared/{id}/pdf', [ReportController::class, 'savedPdf'])->middleware('throttle:sensitive')->name('reports.saved-pdf');
            Route::delete('reports/shared/{id}', [ReportController::class, 'unshare'])->name('reports.unshare');
            Route::get('workload', [WorkloadController::class, 'index'])->name('workload');
            Route::post('workload/{id}', [WorkloadController::class, 'assign'])->name('workload.assign');
            Route::post('projects/{id}/recurring', [RecurringController::class, 'store'])->name('recurring.store');
            Route::put('projects/{id}/recurring/{rule}', [RecurringController::class, 'update'])->name('recurring.update');
            Route::post('projects/{id}/recurring/{rule}/toggle', [RecurringController::class, 'toggle'])->name('recurring.toggle');
            Route::delete('projects/{id}/recurring/{rule}', [RecurringController::class, 'destroy'])->name('recurring.destroy');
        });

        Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
        Route::get('projects/{id}', [ProjectController::class, 'show'])->name('projects.show');
        Route::middleware('role:manage')->group(function () {
            Route::get('projects/new', [ProjectController::class, 'create'])->name('projects.create');
            Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
            Route::get('projects/{id}/edit', [ProjectController::class, 'edit'])->name('projects.edit');
            Route::put('projects/{id}', [ProjectController::class, 'update'])->name('projects.update');
        });

        // Who may move a project is Project::canMove(): also a project's own manager with a smaller role.
        Route::post('projects/{id}/checks/{check}', [PhaseController::class, 'tick'])->name('checks.tick');
        Route::post('projects/{id}/phase', [PhaseController::class, 'move'])->name('phase.move');
        Route::post('projects/{id}/state', [PhaseController::class, 'state'])->name('phase.state');

        Route::middleware('role:owners')->group(function () {
            Route::put('projects/{id}/checks', [PhaseController::class, 'edit'])->name('checks.edit');
            Route::get('master-list', [WorkListController::class, 'index'])->name('work-list');
            Route::get('master-list/tasks/new', [WorkListController::class, 'editTask'])->name('work-list.task.new');
            Route::get('master-list/tasks/{id}', [WorkListController::class, 'editTask'])->name('work-list.task');
            Route::post('master-list/tasks/{id?}', [WorkListController::class, 'saveTask'])->name('work-list.task.save');
            Route::get('master-list/checklists', [WorkListController::class, 'checklists'])->name('work-list.checklists');
            Route::get('master-list/checklists/new', [WorkListController::class, 'editItem'])->name('work-list.item.new');
            Route::get('master-list/checklists/{id}', [WorkListController::class, 'editItem'])->name('work-list.item');
            Route::post('master-list/checklists/{id?}', [WorkListController::class, 'saveItem'])->name('work-list.item.save');
            Route::get('master-list/{kind}/new', [WorkListController::class, 'editName'])->name('work-list.name.new');
            Route::get('master-list/{kind}/{id}', [WorkListController::class, 'editName'])->name('work-list.name');
            Route::post('master-list/{kind}/{id?}', [WorkListController::class, 'saveName'])->name('work-list.name.save');
        });

        Route::get('tasks', [TaskController::class, 'index'])->name('tasks.index');
        Route::post('tasks', [TaskController::class, 'store'])->name('tasks.store');
        Route::get('tasks/{id}', [TaskController::class, 'show'])->name('tasks.show');
        Route::patch('tasks/{id}', [TaskController::class, 'update'])->name('tasks.update');
        Route::post('tasks/{id}/due', [TaskController::class, 'due'])->name('tasks.due');
        Route::post('tasks/{id}/move', [TaskController::class, 'move'])->name('tasks.move');
        Route::delete('tasks/{id}', [TaskController::class, 'destroy'])->name('tasks.destroy');

        Route::get('issues', [IssueController::class, 'index'])->name('issues.index');
        Route::get('issues/new', [IssueController::class, 'create'])->name('issues.create');
        Route::post('issues', [IssueController::class, 'store'])->name('issues.store');
        Route::post('issues/seen', [IssueController::class, 'seen'])->name('issues.seen');
        Route::get('issues/{id}', [IssueController::class, 'show'])->name('issues.show');
        Route::middleware('role:assign')->group(function () {
            Route::patch('issues/{id}', [IssueController::class, 'update'])->name('issues.update');
            Route::post('issues/{id}/resolve', [IssueController::class, 'resolve'])->name('issues.resolve');
            Route::post('issues/{id}/convert', [IssueController::class, 'convert'])->name('issues.convert');
        });

        Route::get('clients', [ClientController::class, 'index'])->name('clients.index');
        Route::get('clients/{id}', [ClientController::class, 'show'])->name('clients.show');
        Route::middleware('role:manage')->group(function () {
            Route::get('clients/new', [ClientController::class, 'create'])->name('clients.create');
            Route::post('clients', [ClientController::class, 'store'])->name('clients.store');
            Route::get('clients/{id}/edit', [ClientController::class, 'edit'])->name('clients.edit');
            Route::put('clients/{id}', [ClientController::class, 'update'])->name('clients.update');
            Route::post('clients/{id}/people', [ClientPeopleController::class, 'store'])->middleware('throttle:sensitive')->name('clients.people.store');
            Route::patch('clients/{id}/people/{person}', [ClientPeopleController::class, 'update'])->name('clients.people.update');
            Route::post('clients/{id}/people/{person}/reset', [ClientPeopleController::class, 'reset'])->middleware('throttle:sensitive')->name('clients.people.reset');
        });

        Route::middleware('role:assign')->group(function () {
            Route::post('clients/{id}/updates', [ClientController::class, 'tell'])->name('clients.tell');
            Route::delete('clients/{id}/updates/{update}', [ClientController::class, 'untell'])->name('clients.untell');
            Route::post('tasks/{id}/approvals', [ApprovalController::class, 'store'])->name('approvals.store');
            Route::post('approvals/{id}/answer', [ApprovalController::class, 'answer'])->name('approvals.answer');
            Route::delete('approvals/{id}', [ApprovalController::class, 'withdraw'])->name('approvals.withdraw');
        });

        Route::get('activity', [ActivityController::class, 'index'])->name('activity');

        Route::middleware('role:admin')->group(function () {
            Route::get('team', [TeamController::class, 'index'])->name('team.index');
            Route::get('team/new', [TeamController::class, 'create'])->name('team.create');
            Route::post('team', [TeamController::class, 'store'])->name('team.store');
            Route::get('team/{id}', [TeamController::class, 'edit'])->name('team.edit');
            Route::put('team/{id}', [TeamController::class, 'update'])->name('team.update');
            Route::post('team/{id}/reset', [TeamController::class, 'reset'])->middleware('throttle:sensitive')->name('team.reset');
            Route::get('settings', [SettingsController::class, 'show'])->name('settings');
            Route::post('settings/mail', [SettingsController::class, 'testMail'])->middleware('throttle:sensitive')->name('settings.mail');
            Route::get('security-log', [ActivityController::class, 'security'])->name('security-log');
        });
    });
});
