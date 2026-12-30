<?php

namespace Tests\Feature;

use App\Mail\Notice;
use App\Models\Alert;
use App\Models\RecurringRule;
use App\Models\Task;
use App\Support\Dates;
use App\Support\Notes;
use App\Support\State;
use App\Support\TaskService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AutomationTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_recurring_work_creates_each_task_once(): void
    {
        $this->at('2026-01-31 09:00');
        [$m, $e] = [$this->person('manager'), $this->person()];
        $p = $this->makeProject([$m, $e]);
        $rule = ['title' => 'Monthly report', 'priority' => 1, 'frequency' => 'monthly', 'next_on' => '2026-01-31', 'due_days' => 3, 'assignee_id' => $e->id];
        $this->as($e)->post("/projects/{$p->id}/recurring", $rule)->assertForbidden();
        $this->as($m)->post("/projects/{$p->id}/recurring", ['next_on' => '2026-01-30'] + $rule)->assertSessionHasErrorsIn('recurring', 'next_on');
        $this->as($m)->post("/projects/{$p->id}/recurring", $rule)->assertSessionHasNoErrors();
        $this->as($m)->get("/projects/{$p->id}?tab=recurring")->assertOk()->assertSee('Monthly report');
        $r = RecurringRule::sole();

        $this->artisan('teams:tick')->assertSuccessful();
        $this->artisan('teams:tick')->assertSuccessful();
        $t = Task::sole();
        $this->assertSame(['Monthly report', '2026-02-03', $e->id], [$t->title, $t->due_date->toDateString(), $t->assignee_id]);
        $this->assertSame('2026-02-28', $r->fresh()->next_on->toDateString());
        $this->assertSame(1, Alert::where('user_id', $e->id)->count());

        // The 31st comes back after February, a long gap makes one task, a paused project makes none.
        $this->at('2026-06-15 09:00');
        $this->artisan('teams:tick');
        $this->assertSame(2, Task::count());
        $this->assertSame('2026-05-31', Task::latest('id')->first()->recurring_on->toDateString());
        $this->assertSame('2026-06-30', $r->fresh()->next_on->toDateString());
        $p->update(['status' => 'on_hold']);
        $this->at('2026-07-01 09:00');
        $this->artisan('teams:tick');
        $this->assertSame(2, Task::count());
        $p->update(['status' => 'active']);
        $e->update(['is_active' => false]);
        $this->at('2026-07-31 09:00');
        $this->artisan('teams:tick');
        $this->assertNull(Task::latest('id')->first()->assignee_id); // someone who left gets no work
        $this->assertSame('ok', State::get('tick'));
    }

    public function test_the_clocks_show_india_and_melbourne(): void
    {
        $o = $this->person('owner');
        $text = function (string $utc) use ($o) {
            Carbon::setTestNow($utc);
            preg_match('/<dl class="clocks".*?<\/dl>/s', $this->as($o)->get('/my-day')->assertOk()->getContent(), $m);

            return trim(preg_replace('/\s+/', ' ', strip_tags(str_replace(['</dt>', '</div>'], ' ', $m[0]))));
        };
        $this->assertSame('India 6:07 pm Melbourne 11:37 pm', $text('2026-12-26 12:37:00')); // summer time there: 5½ hours apart
        $this->assertSame('India 6:07 pm Melbourne 10:37 pm', $text('2026-07-01 12:37:00')); // winter: 4½
        $this->assertSame('India Sat 8:30 pm Melbourne Sun 2:00 am', $text('2026-12-26 15:00:00'));
        foreach (['/overview', '/projects'] as $url) {
            $this->get($url)->assertSee('Australia/Melbourne', false);
        }
        config(['teams.client_portal' => true]);
        $client = $this->person('client_admin', ['organization_id' => $this->client()->id]);
        $this->as($client)->get('/portal')->assertOk()->assertDontSee('Australia/Melbourne', false);
    }

    public function test_alerts_reach_the_right_people_and_are_emailed_once(): void
    {
        config(['mail.default' => 'array']);
        Mail::fake();
        $this->at('2026-03-04 14:00');
        [$m, $e, $out] = [$this->person('manager'), $this->person(), $this->person()];
        $p = $this->makeProject([$m, $e]);
        $t = $this->makeTask($p, ['title' => 'Fix menu', 'assignee_id' => $e->id, 'priority' => 0], $m);
        $this->assertSame([$e->id], Alert::pluck('user_id')->all()); // not the person who did it
        $this->artisan('teams:tick');
        Mail::assertNothingSent(); // waits two minutes
        $this->as($e)->get('/alerts')->assertSee('Fix menu');
        $this->at('2026-03-04 14:03');
        $this->artisan('teams:tick');
        $this->artisan('teams:tick');
        Mail::assertSent(Notice::class, 1);
        Mail::assertSent(Notice::class, fn ($n) => $n->hasTo($e->email) && str_contains($n->render(), 'Fix menu'));

        // Read ones and switched-off ones aren't emailed.
        $p->update(['manager_id' => $m->id]);
        $this->as($e)->post("/tasks/{$t->id}/move", ['status' => 'blocked', 'reason' => 'access', 'note' => 'No login']);
        $this->assertSame('Blocked: Fix menu', Alert::where('user_id', $m->id)->sole()->title);
        $this->as($m)->post('/alerts/read');
        $t2 = $this->makeTask($p, ['title' => 'Two', 'assignee_id' => $e->id], $m);
        $mine = Alert::where('user_id', $e->id)->latest('id')->first();
        $this->as($out)->get("/alerts/{$mine->id}")->assertNotFound();
        $this->as($e)->get("/alerts/{$mine->id}")->assertRedirect("/tasks/{$t2->id}");
        $e->update(['email_alerts' => false]);
        $this->makeTask($p, ['title' => 'Three', 'assignee_id' => $e->id], $m);
        $this->at('2026-03-04 14:20');
        $this->artisan('teams:tick');
        Mail::assertSent(Notice::class, 1);
    }

    public function test_the_morning_email_and_report_reminders(): void
    {
        config(['mail.default' => 'array', 'teams.briefing_hour' => 8, 'teams.briefing_days' => [1, 2, 3, 4, 5]]);
        Mail::fake();
        $this->at('2026-03-01 09:00'); // a Sunday, and the 1st
        [$m, $e] = [$this->person('manager'), $this->person()];
        $p = $this->makeProject([$m, $e]);
        $this->makeTask($p, ['title' => 'Write copy', 'assignee_id' => $e->id, 'due_date' => '2026-03-02'], $e);
        $this->artisan('teams:tick');
        Mail::assertNothingSent();
        $this->assertSame(1, Alert::where('user_id', $m->id)->where('type', 'report')->count());
        $this->assertSame(0, Alert::where('user_id', $e->id)->where('type', 'report')->count());
        $this->at('2026-03-02 07:50');
        $this->artisan('teams:tick');
        Mail::assertNotSent(Notice::class, fn ($n) => str_starts_with($n->heading, 'Your day'));
        $this->at('2026-03-02 08:05');
        $this->artisan('teams:tick');
        $this->artisan('teams:tick');
        $this->assertCount(1, Mail::sent(Notice::class, fn ($n) => str_starts_with($n->heading, 'Your day') && $n->hasTo($e->email) && str_contains($n->render(), 'Write copy')));
        $this->assertSame(2, Alert::where('user_id', $m->id)->where('type', 'report')->count()); // the week's too
    }

    public function test_whatsapp_only_for_urgent_work_and_only_when_asked_for(): void
    {
        config(['services.whatsapp' => ['token' => 't', 'phone_id' => '1', 'template' => 'x', 'language' => 'en', 'version' => 'v1']]);
        [$m, $e] = [$this->person('manager'), $this->person()];
        $p = $this->makeProject([$m, $e]);
        $this->as($e)->patch('/account/alerts', ['whatsapp_alerts' => 1, 'phone' => '98765'])->assertSessionHasErrors('phone');
        $this->as($e)->patch('/account/alerts', ['whatsapp_alerts' => 1, 'phone' => '+91 98765 43210', 'email_alerts' => 1])->assertSessionHasNoErrors();
        $this->makeTask($p, ['title' => 'Normal one', 'assignee_id' => $e->id], $m);
        $this->makeTask($p, ['title' => 'Site is down', 'assignee_id' => $e->id, 'priority' => 0], $m);
        $this->artisan('teams:tick');
        $this->artisan('teams:tick');
        $sent = Http::recorded(fn ($r) => str_contains($r->url(), 'graph.facebook.com'));
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('Site is down', $sent[0][0]->body());
        $this->as($m)->get('/tasks/'.Task::first()->id)->assertSee('https://wa.me/?text=', false);
    }

    public function test_notes_become_drafts_and_only_ticked_ones_become_tasks(): void
    {
        $this->at('2026-03-02 09:00'); // Monday
        $m = $this->person('manager', ['name' => 'Mara Boss']);
        $e = $this->person('employee', ['name' => 'Ethan Cole']);
        $p = $this->makeProject([$m, $e], null, 'Shop site');
        $d = Notes::read("Actions:\n- Ethan to fix the menu by Friday, urgent\n2. Send the Shop site draft tomorrow (2h)\n* Review images 14 March", $m, collect([$p]), collect([$m, $e]), null);
        $this->assertSame(['Fix the menu', $e->id, 0, '2026-03-06'], [$d[0]['title'], $d[0]['assignee_id'], $d[0]['priority'], $d[0]['due_date']]);
        $this->assertSame([$p->id, '2026-03-03', 2.0], [$d[1]['project_id'], $d[1]['due_date'], $d[1]['estimate_hours']]);
        $this->assertSame('2026-03-14', $d[2]['due_date']);
        $this->as($m)->post('/notes', ['text' => 'Ethan to fix the menu by Friday'])->assertOk()->assertSee('Fix the menu');
        $this->assertSame(0, Task::count());
        $row = ['title' => 'A', 'project_id' => $p->id, 'priority' => 2, 'assignee_id' => $m->id];
        $this->as($e)->post('/notes/create', ['tasks' => [$row + ['on' => 1], ['title' => 'B'] + $row]])->assertSessionHasNoErrors();
        $this->assertSame(['A', $e->id], [Task::sole()->title, Task::sole()->assignee_id]); // employees only add their own
        $elsewhere = $this->makeProject([], null, 'Private');
        $this->as($e)->post('/notes/create', ['tasks' => [['project_id' => $elsewhere->id, 'on' => 1] + $row]])->assertSessionHasErrors();
    }

    public function test_a_list_says_what_it_could_not_use_without_giving_projects_away(): void
    {
        $e = $this->person('employee', ['name' => 'Ethan Cole']);
        $this->person('employee', ['name' => 'Ravi Nair']);
        $mine = $this->makeProject([$e], null, 'Shop site');
        $this->makeProject([], null, 'Secret deal');
        $said = function (string $text) use ($e) {
            $html = $this->as($e)->post('/notes', ['text' => $text])->assertOk()->getContent();
            preg_match_all('/<p class="hint ask">(.*?)<\/p>/', $html, $m);

            return array_map('html_entity_decode', $m[1]);
        };
        // The same words for a project that exists elsewhere and one that doesn't exist at all.
        $hidden = $said('Secret deal: Ravi to check stock');
        $this->assertSame($hidden, str_replace('Made up co', 'Secret deal', $said('Made up co: Ravi to check stock')));
        $this->assertStringContainsString('"Secret deal" isn\'t in your list', $hidden[0]);
        $this->assertStringContainsString('added to you, not Ravi Nair', $hidden[1]);
        foreach (['Shop site: check stock', 'Reminder: check stock', 'Ethan to check stock', 'We need to check stock', 'Call the client at 10:30'] as $plain) {
            $this->assertSame([], $said($plain), $plain);
        }
        $lead = $this->person('lead', ['name' => 'Lena Lead']);
        $mine->members()->attach($lead);
        $this->as($lead)->post('/notes', ['text' => 'Zubin to check stock'])->assertSee('find "Zubin" on your team', false);

        $this->assertStringContainsString('added to you, not Zubin', $said('Zubin to check stock')[0]);

        // A missing project brings the filled-in tasks back.
        $row = ['on' => 1, 'title' => 'Kept title', 'project_id' => '', 'priority' => 1];
        $this->as($e)->from('/notes')->followingRedirects()->post('/notes/create', ['text' => 'My words', 'tasks' => [$row]])->assertSee('Kept title')->assertSee('My words')->assertSee('Choose a project for every task');
        $this->as($e)->followingRedirects()->post('/notes/create', ['tasks' => [['project_id' => $mine->id] + $row]])->assertSee('Task created.');
    }

    public function test_the_examples_for_writing_a_list_work_and_use_no_real_names(): void
    {
        $lead = $this->person('manager', ['name' => 'Mara Boss']);
        $e = $this->person('employee', ['name' => 'Ethan Cole']);
        $this->makeProject([$lead, $e], null, 'Shop site');
        $help = fn (string $page) => \Illuminate\Support\Str::betweenFirst($page, '<dialog id="how"', '</dialog>');
        foreach ([$lead, $e] as $who) {
            foreach (['/my-day', '/notes'] as $page) {
                $text = $help($this->as($who)->get($page)->assertOk()->assertSee('How to write this')->getContent());
                $this->assertStringContainsString('made-up names', $text);
                $this->assertDoesNotMatchRegularExpression('/Shop site|Mara|Ethan/', $text);
            }
        }
        $this->assertStringNotContainsString('Asha', $help($this->as($e)->get('/notes')->getContent()));

        // Written with projects and people of those names, every example is read in full.
        $projects = collect(\App\Support\NotesHelp::PROJECTS)->map(fn ($n) => $this->makeProject([], null, $n));
        $people = collect(\App\Support\NotesHelp::PEOPLE)->map(fn ($n) => $this->person('employee', ['name' => "$n Example"]));
        foreach ([true, false] as $assigns) {
            foreach (\App\Support\NotesHelp::for($assigns)['examples'] as $line) {
                $d = Notes::read($line, $lead, $projects, $people, null)[0];
                $this->assertNotNull($d['project_id'], $line);
                $this->assertSame($assigns, $d['assignee_id'] !== null, $line);
                $this->assertTrue($d['due_date'] || $d['estimate_hours'], $line);
            }
        }
    }

    public function test_calendar_address(): void
    {
        $e = $this->person();
        $p = $this->makeProject([$e]);
        $this->makeTask($p, ['title' => 'Mine, dated', 'assignee_id' => $e->id, 'due_date' => Dates::inDays(2)]);
        $this->makeTask($p, ['title' => 'Someone else', 'due_date' => Dates::inDays(2)]);
        $this->as($e)->post('/account/calendar');
        $url = "/calendar/{$e->fresh()->calendar_key}.ics";
        auth()->logout();
        $this->get($url)->assertOk()->assertSee('SUMMARY:Mine\, dated', false)->assertDontSee('Someone else');
        $this->get('/calendar/'.str_repeat('a', 48).'.ics')->assertNotFound();
        $e->update(['is_active' => false]);
        $this->get($url)->assertNotFound();
    }

    public function test_drag_to_another_day_workload_and_order(): void
    {
        [$m, $lead, $e] = [$this->person('manager'), $this->person('lead'), $this->person('employee', ['weekly_hours' => 10])];
        $p = $this->makeProject([$m, $lead, $e]);
        $t = $this->makeTask($p, ['title' => 'Big', 'assignee_id' => $e->id, 'due_date' => Dates::inDays(2), 'estimate_hours' => 12, 'start_date' => Dates::today()], $m);
        $this->as($e)->postJson("/tasks/{$t->id}/due", ['due_date' => Dates::inDays(3)])->assertForbidden();
        $this->as($lead)->postJson("/tasks/{$t->id}/due", ['due_date' => Dates::inDays(-3)])->assertStatus(422);
        $this->as($lead)->postJson("/tasks/{$t->id}/due", ['due_date' => Dates::inDays(3)])->assertOk();
        $this->assertSame(Dates::inDays(3), $t->fresh()->due_date->toDateString());
        $this->as($e)->get('/workload')->assertForbidden();
        $this->as($lead)->get('/workload')->assertOk()->assertSee('120%')->assertSee('Overbooked');
        $this->as($lead)->post("/workload/{$t->id}", ['assignee_id' => $lead->id])->assertSessionHasNoErrors();
        $this->assertSame($lead->id, $t->fresh()->assignee_id);

        $a = $this->makeTask($p, ['title' => 'First', 'assignee_id' => $e->id, 'priority' => 0], $m);
        $b = $this->makeTask($p, ['title' => 'Second', 'assignee_id' => $e->id, 'priority' => 3], $m);
        $this->as($e)->get('/my-day')->assertSeeInOrder(['First', 'Second']);
        $this->as($e)->post('/my-day/order', ['id' => $b->id, 'to' => 'up']);
        $this->as($e)->get('/my-day')->assertSeeInOrder(['Second', 'First']);
        $this->as($m)->post('/my-day/order', ['id' => $a->id, 'to' => 'up']);
        $this->assertSame(1, (int) $a->fresh()->focus_rank); // someone else can't reorder your day
    }

    public function test_team_reports(): void
    {
        $this->at('2026-03-10 12:00');
        [$m, $e] = [$this->person('manager'), $this->person()];
        $p = $this->makeProject([$m, $e]);
        $private = $this->makeProject([], null, 'Private');
        $s = app(TaskService::class);
        foreach ([['On time', $p, '2026-03-12'], ['=Late one', $p, '2026-03-01'], ['PRIVATE', $private, null]] as [$title, $in, $due]) {
            $s->move($this->makeTask($in, ['title' => $title, 'assignee_id' => $e->id, 'due_date' => $due], $this->person('owner')), 'completed', $m);
        }
        foreach (['today', 'this_week', 'this_month', 'last_90'] as $period) {
            $this->as($m)->get("/reports?period=$period")->assertOk()->assertDontSee('PRIVATE');
        }
        $this->as($m)->get('/reports?period=this_month')->assertSee('50%')->assertSee('On time');
        $this->as($m)->get('/reports?period=custom&from=2026-02-01&to=2026-02-28')->assertOk()->assertDontSee('On time');
        $book = $this->sheets($this->as($m)->get('/reports/excel?period=this_month')->assertOk()->getContent());
        $this->assertStringContainsString('<t xml:space="preserve">=Late one</t>', $book); // text, so a formula in a task name can't run
        $this->assertStringNotContainsString('<f>=', $book);
        $this->assertStringNotContainsString('PRIVATE', $book);
        $this->sheets($this->as($m)->get('/reports/excel?period=custom&from=2026-02-01&to=2026-02-28')->assertOk()->getContent());
        $this->assertStringStartsWith('%PDF', $this->as($m)->get('/reports/pdf?period=this_month')->assertOk()->getContent());
        $other = $this->person();
        $p->members()->attach($other->id);
        $this->as($other)->get('/reports?period=this_month')->assertOk()->assertDontSee('Late one'); // employees report on themselves
        $this->as($other)->get('/reports/client')->assertForbidden();
        $this->as($this->person('owner'))->get('/settings')->assertOk()->assertSee('Scheduled job');
        $this->as($m)->get('/settings')->assertForbidden();
    }

    /** Everything inside a workbook, after checking that each part unpacks and is valid XML. */
    private function sheets(string $xlsx): string
    {
        $all = '';
        for ($at = 0; substr($xlsx, $at, 4) === "PK\x03\x04"; $at += 30 + $h['name'] + $h['small']) {
            $h = unpack('Vcrc/Vsmall/Vsize/vname', substr($xlsx, $at + 14, 14));
            $part = gzinflate(substr($xlsx, $at + 30 + $h['name'], $h['small']));
            $this->assertSame($h['crc'], crc32($part));
            $this->assertNotFalse(simplexml_load_string($part));
            $all .= $part;
        }
        $this->assertStringContainsString('<worksheet', $all);

        return $all;
    }
}
