<?php

// Fills an empty local trial. The people, clients and projects are Meriity's own; every task, date, request and figure is
// made up. The addresses end in .test, so nothing can be emailed to anyone. This file never goes to Hostinger.

use App\Models\Alert;
use App\Models\ClientUpdate;
use App\Models\Issue;
use App\Models\Organization;
use App\Models\Project;
use App\Models\SavedReport;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkEvent;
use App\Support\Approvals;
use App\Support\Dates;
use App\Support\Recurring;
use App\Support\Report;
use App\Support\TaskService;
use Illuminate\Support\Facades\DB;

$root = $argv[1];
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('app.env') !== 'local' || config('database.default') !== 'sqlite' || User::query()->exists()) {
    fwrite(STDERR, "Sample data only goes into an empty local trial.\n");
    exit(1);
}

$password = 'Meriity-Trial-2026!';

DB::transaction(function () use ($password) {
    $person = fn ($name, $email, $role, $more = []) => User::create(['name' => $name, 'email' => "$email@example.test", 'password' => $password, 'role' => $role, 'is_active' => true] + $more)->refresh();
    $owner = $person('Deepesh Edappara', 'deepesh', 'owner');
    $varun = $person('Varun', 'varun', 'employee');
    $santhosh = $person('Santhosh Kumar', 'santhosh', 'employee');
    $ravindhar = $person('Ravindhar', 'ravindhar', 'employee');

    $project = function ($name, $who, $service, $client, $due) use ($owner) {
        $org = $client ? Organization::create(['name' => $name]) : null;
        $p = Project::create(['name' => $name, 'organization_id' => $org?->id, 'services' => (array) $service, 'status' => 'active', 'manager_id' => $owner->id,
            'start_date' => Dates::inDays(-50), 'due_date' => $due === null ? null : Dates::inDays($due), 'description' => 'Sample project for the trial. The tasks, dates and figures are made up.']);
        $p->members()->sync([$owner->id, $who->id]);

        return $p;
    };
    $lawyers = $project('Bombay Lawyers', $varun, ['website', 'seo'], true, 20);
    $meriity = $project('Meriity', $varun, 'internal', false, null);
    $opsnav = $project('Opsnav', $varun, 'automation', true, 34);
    $elite = $project('Elite Accounting', $santhosh, 'seo', true, null);
    $mibike = $project('Mibike', $ravindhar, 'ecommerce', true, 26);

    $service = app(TaskService::class);

    // Two months of finished work, so the charts and reports have something to show.
    $done = [
        [$lawyers, $varun, ['Requirement gathering', 'Wireframes', 'Home page design', 'Practice area page layout', 'Attorney profile page', 'Menu on tablets', 'Speed check', 'Redirect map']],
        [$elite, $santhosh, ['Keyword research', 'Write page titles', 'Backlink review', 'Alt text for images', 'Blog outline', 'Local listing check', 'Internal links', 'Rank check']],
        [$mibike, $ravindhar, ['Product photos, first batch', 'Size guide', 'Category filters', 'Stock check', 'Product descriptions', 'Delivery page', 'Cart reminders', 'Compress the images']],
        [$opsnav, $varun, ['Map the current process', 'Connect the contact form', 'Test the alerts', 'Weekly check']],
        [$meriity, $varun, ['Update plugins', 'Case study draft', 'Team page copy', 'Footer links']],
    ];
    $n = 0;
    foreach ([5, 3, 6, 7, 4, 8, 6] as $week => $count) {
        for ($i = 0; $i < $count; $i++, $n++) {
            [$p, $who, $titles] = $done[$n % count($done)];
            $due = Dates::now()->startOfWeek()->subWeeks(7 - $week)->addDays($n % 5);
            $t = $service->create($p, ['title' => $titles[intdiv($n, count($done)) % count($titles)], 'assignee_id' => $who->id, 'priority' => 2, 'due_date' => $due->toDateString(), 'estimate_hours' => 1 + $n % 4, 'client_visible' => $n % 3 !== 1], $owner);
            Task::whereKey($t->id)->update(['status' => 'completed', 'completed_at' => $due->copy()->addDays($n % 6 === 0 ? 2 : 0)->setTime(10 + $n % 7, 20)->utc(), 'created_at' => $due->copy()->subDays(6)->utc()]);
        }
    }

    // [project, title, person, priority, days until due, status, hours, client-visible]
    $work = [
        [$lawyers, 'Fix the contact form on mobile', $varun, 0, 0, 'in_progress', 3, false],
        [$lawyers, 'Home page: second round of changes', $varun, 1, -2, 'changes_requested', 4, true],
        [$lawyers, 'Practice area template', $varun, 2, 3, 'ready', 6, true],
        [$lawyers, 'Keywords for the practice area pages', $varun, 2, 6, 'ready', 3, true, 'seo'],
        [$lawyers, 'Set up the Google business listing', $varun, 2, 9, 'backlog', 2, true, 'seo'],
        [$lawyers, 'About page design', $varun, 2, 1, 'under_review', 4, true],
        [$lawyers, 'Point the domain at the new site', $varun, 1, 5, 'blocked', 1, false],
        [$meriity, 'New case study page', $varun, 2, 4, 'ready', 5, false],
        [$meriity, 'Refresh the services page copy', null, 3, null, 'backlog', 2, false],
        [$opsnav, 'Set up the weekly summary email', $varun, 2, 2, 'ready', 3, true],
        [$opsnav, 'Test with real data', $varun, 2, 8, 'backlog', 4, true],
        [$elite, 'Technical SEO audit', $santhosh, 1, 0, 'in_progress', 6, true],
        [$elite, 'Fix duplicate page titles', $santhosh, 2, -1, 'ready', 2, false],
        [$elite, 'Write the tax season landing page', $santhosh, 1, 3, 'ready', 5, true],
        [$elite, 'Monthly report', $santhosh, 2, 6, 'backlog', 2, false],
        [$mibike, 'Upload the new bike models', $ravindhar, 1, 0, 'in_progress', 5, true],
        [$mibike, 'Correct the delivery prices', $ravindhar, 0, 1, 'ready', 2, false],
        [$mibike, 'Spare parts category', $ravindhar, 2, 4, 'ready', 6, true],
        [$mibike, 'New year offer banner', $ravindhar, 1, 5, 'under_review', 2, true],
    ];
    foreach ($work as $w) {
        [$p, $title, $who, $priority, $days, $status, $hours, $shown] = $w;
        $t = $service->create($p, ['title' => $title, 'assignee_id' => $who?->id, 'reviewer_id' => $status === 'under_review' ? $owner->id : null, 'priority' => $priority, 'due_date' => $days === null ? null : Dates::inDays($days), 'estimate_hours' => $hours, 'client_visible' => $shown, 'service' => $w[8] ?? null], $owner);
        if ($status !== 'ready') {
            $service->move($t, $status, $owner, null, $status === 'blocked' ? 'client' : null, $status === 'blocked' ? 'Need the domain login' : null);
        }
    }
    $copy = $service->create($lawyers, ['title' => 'Practice area page copy', 'assignee_id' => $varun->id, 'priority' => 1, 'due_date' => Dates::inDays(4), 'estimate_hours' => 3, 'client_visible' => true], $owner);

    // The client's side.
    $law = $lawyers->organization;
    $law->update(['is_key' => true, 'contact_name' => 'Sample Client', 'contact_email' => 'client@example.test']);
    $person('Sample Client', 'client', 'client_admin', ['organization_id' => $law->id]);
    app(Approvals::class)->ask($copy->load('project.organization'), ['title' => 'Practice area page copy', 'message' => "Please read the practice area pages.\nThe property law page is the one we changed most.", 'link' => 'https://example.test/draft', 'then_status' => 'completed'], $owner);
    $request = Issue::create(['organization_id' => $law->id, 'project_id' => $lawyers->id, 'type' => 'feature', 'title' => 'Add a booking calendar', 'description' => 'Visitors should be able to book a first call.', 'severity' => 2, 'status' => 'needs_info', 'created_by' => $varun->id, 'acknowledged_at' => now()]);
    WorkEvent::record($request, $varun, 'status', 'new', 'needs_info');
    $request->comments()->create(['user_id' => $varun->id, 'body' => 'Which calendar do you use now, Google or Outlook?', 'is_internal' => false]);
    // One request that already has its task, and one still waiting for a decision.
    $price = Issue::create(['organization_id' => $mibike->organization_id, 'project_id' => $mibike->id, 'type' => 'bug', 'title' => 'Checkout shows the wrong delivery price', 'description' => 'It charges express delivery for standard orders.', 'severity' => 0, 'status' => 'accepted', 'owner_id' => $owner->id, 'created_by' => $ravindhar->id, 'acknowledged_at' => now()]);
    $fix = Task::where('project_id', $mibike->id)->where('title', 'Correct the delivery prices')->firstOrFail();
    $fix->forceFill(['issue_id' => $price->id])->save();
    WorkEvent::record($price, $owner, 'status', 'new', 'accepted');
    WorkEvent::record($price, $owner, 'converted', null, $fix->ref(), null, ['task_id' => $fix->id]);
    Issue::create(['organization_id' => $mibike->organization_id, 'project_id' => $mibike->id, 'type' => 'feature', 'title' => 'Let buyers compare two bikes', 'description' => 'Show two bikes side by side with their sizes and prices.', 'severity' => 2, 'status' => 'new', 'created_by' => $ravindhar->id]);
    ClientUpdate::create(['organization_id' => $law->id, 'project_id' => $lawyers->id, 'user_id' => $owner->id, 'body' => 'The new home page design is done. Next week we build the practice area pages, then test everything on phones.']);
    $from = Dates::now()->startOfMonth()->subMonth();
    $to = $from->copy()->endOfMonth();
    SavedReport::create(['organization_id' => $law->id, 'user_id' => $owner->id, 'title' => 'All projects, '.$from->format('F Y'), 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'data' => Report::client($law, null, $from->toDateString(), $to->toDateString())]);
    foreach ([$elite, $mibike] as $p) {
        app(Recurring::class)->addStandard($p, $owner);
    }
});

// Alerts are written once the work above is saved. Leave each person the last few, not one for every made-up task.
foreach (User::staff()->pluck('id') as $id) {
    $keep = Alert::where('user_id', $id)->latest('id')->limit(3)->pluck('id');
    Alert::where('user_id', $id)->whereNotIn('id', $keep)->delete();
}

file_put_contents(__DIR__.'/data/sample.txt', "Sample accounts, all with the password $password\n  Owner:     deepesh@example.test\n  Employee:  varun@example.test\n  Employee:  santhosh@example.test\n  Employee:  ravindhar@example.test\n  Client:    client@example.test (sees the client portal for Bombay Lawyers)\nThe tasks, dates and figures are made up.");
