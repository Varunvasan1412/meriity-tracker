<?php

namespace Tests\Feature;

use App\Models\Issue;
use App\Models\Project;
use App\Models\Task;
use App\Models\WorkEvent;
use App\Support\Dates;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Projects, the task workflow, the board, dashboards and client issues. */
class WorkTest extends TestCase
{
    private function order(Project $p, string $status = 'ready'): array
    {
        return Task::where('project_id', $p->id)->where('status', $status)->orderBy('position')->orderBy('id')->pluck('title')->all();
    }

    public function test_a_new_project_gets_its_standard_tasks(): void
    {
        $m = $this->person('manager');
        $e = $this->person();
        $this->as($m)->post('/projects', ['name' => 'Site', 'services' => ['website'], 'status' => 'active', 'manager_id' => $m->id, 'members' => [$e->id], 'starter_tasks' => 1])->assertSessionHasNoErrors();
        $p = Project::first();
        $this->assertSame(['Requirement gathering', 'Wireframes', 'UI design', 'Development', 'Responsive testing', 'QA', 'Client approval', 'Deployment'], $this->order($p, 'backlog'));
        $this->assertEqualsCanonicalizing([$m->id, $e->id], $p->members()->pluck('users.id')->all());
        foreach (['', '?tab=list', '?tab=issues', '?tab=activity'] as $tab) {
            $this->as($e)->get("/projects/{$p->id}$tab")->assertOk();
        }
        $this->as($m)->get("/projects/{$p->id}/edit")->assertOk();
        $this->as($m)->put("/projects/{$p->id}", ['name' => 'Site 2', 'services' => ['website'], 'status' => 'on_hold', 'manager_id' => $m->id, 'start_date' => '2027-02-01', 'due_date' => '2027-01-01'])->assertSessionHasErrors('due_date');
    }

    public function test_assigning_someone_makes_them_a_member_and_is_recorded(): void
    {
        $lead = $this->person('lead');
        $e = $this->person();
        $p = $this->makeProject([$lead]);
        $this->as($lead)->post('/tasks', ['title' => 'Fix menu', 'project_id' => $p->id, 'priority' => 1, 'assignee_id' => $e->id])->assertSessionHasNoErrors();
        $t = Task::first();
        $this->as($e)->get("/tasks/{$t->id}")->assertOk()->assertSee('assigned this to '.$e->name);
        $this->as($e)->get('/my-day')->assertOk()->assertSee('Fix menu');
        $this->as($lead)->patch("/tasks/{$t->id}", ['title' => 'Fix menu', 'priority' => 0, 'due_date' => '2030-05-01', 'assignee_id' => $lead->id, 'note' => 'Client called', 'full' => 1])->assertSessionHasNoErrors();
        $e1 = WorkEvent::where('type', 'priority')->first();
        $this->assertSame(['1', '0', 'Client called'], [$e1->old_value, $e1->new_value, $e1->note]);
        $this->assertSame(1, WorkEvent::where('type', 'due_date')->count());
        $this->assertSame(["old_value" => $e->name, "new_value" => $lead->name], WorkEvent::where('type', 'assignee')->latest('id')->first()->only(['old_value', 'new_value']));
    }

    public function test_saving_without_changes_records_nothing(): void
    {
        $u = $this->person('owner');
        $t = $this->makeTask($this->makeProject(), ['estimate_hours' => 2, 'due_date' => '2030-01-01', 'description' => "Line one\nLine two", 'category' => 'seo']);
        $before = WorkEvent::count();
        $this->as($u)->patch("/tasks/{$t->id}", ['title' => 'A task', 'priority' => 2, 'estimate_hours' => '2', 'due_date' => '2030-01-01', 'description' => "Line one\r\nLine two", 'category' => 'seo', 'client_visible' => 0, 'full' => 1])->assertSessionHasNoErrors();
        $this->assertSame($before, WorkEvent::count());
    }

    public function test_review_dependency_and_blocked_rules(): void
    {
        $lead = $this->person('lead');
        $e = $this->person();
        $p = $this->makeProject([$lead, $e]);
        $t = $this->makeTask($p, ['assignee_id' => $e->id, 'reviewer_id' => $lead->id]);
        $first = $this->makeTask($p, ['title' => 'First']);
        $t->dependencies()->sync([$first->id]);
        $go = fn ($who, $status, $more = []) => $this->as($who)->post("/tasks/{$t->id}/move", ['status' => $status] + $more);

        $go($e, 'in_progress')->assertSessionHasErrors('status');
        $this->as($lead)->post("/tasks/{$first->id}/move", ['status' => 'completed'])->assertSessionHasNoErrors();
        $go($e, 'in_progress')->assertSessionHasNoErrors();
        $go($e, 'blocked')->assertSessionHasErrors('status');
        $go($e, 'blocked', ['reason' => 'access', 'note' => 'cPanel login'])->assertSessionHasNoErrors();
        $this->as($e)->get("/tasks/{$t->id}")->assertSee('cPanel login');
        $go($e, 'in_progress')->assertSessionHasNoErrors();
        $this->assertNull($t->refresh()->blocked_reason);
        $go($e, 'completed')->assertSessionHasErrors('status');
        $go($e, 'under_review')->assertSessionHasNoErrors();
        $this->as($lead)->get('/my-day')->assertSee('Waiting for your review');
        $go($lead, 'completed')->assertSessionHasNoErrors();
        $this->assertNotNull($t->refresh()->completed_at);
        $go($lead, 'changes_requested');
        $this->assertNull($t->refresh()->completed_at);
    }

    public function test_dependencies_cannot_go_in_a_circle_or_leave_the_project(): void
    {
        $u = $this->person('owner');
        $p = $this->makeProject();
        [$a, $b, $c] = [$this->makeTask($p), $this->makeTask($p), $this->makeTask($p)];
        $other = $this->makeTask($this->makeProject([], null, 'Other'));
        $set = fn ($t, $ids) => $this->as($u)->patch("/tasks/{$t->id}", ['title' => 'A task', 'priority' => 2, 'dependencies' => $ids, 'full' => 1]);
        $set($a, [$b->id])->assertSessionHasNoErrors();
        $set($b, [$c->id])->assertSessionHasNoErrors();
        $set($c, [$a->id])->assertSessionHasErrors('dependencies');
        $this->assertSame(0, $c->dependencies()->count());
        $set($c, [$other->id])->assertSessionHasErrors('dependencies.0');
        $set($a, [])->assertSessionHasNoErrors();
        $this->assertSame(0, $a->dependencies()->count());
    }

    public function test_the_board_sorts_by_priority_and_keeps_manual_order(): void
    {
        $u = $this->person('owner');
        $e = $this->person();
        $p = $this->makeProject([$e]);
        $low = $this->makeTask($p, ['title' => 'Low', 'priority' => 3]);
        $normal = $this->makeTask($p, ['title' => 'Normal']);
        $high = $this->makeTask($p, ['title' => 'High', 'priority' => 1]);
        $this->assertSame(['High', 'Normal', 'Low'], $this->order($p));

        $this->as($u)->postJson("/tasks/{$low->id}/move", ['status' => 'ready', 'before' => $high->id])->assertOk();
        $this->assertSame(['Low', 'High', 'Normal'], $this->order($p));
        $this->makeTask($p, ['title' => 'Last', 'priority' => 3]);
        $this->assertSame(['Low', 'High', 'Normal', 'Last'], $this->order($p)); // the manual order survives
        $this->assertSame(1, WorkEvent::where('type', 'reordered')->count());

        $this->as($u)->postJson("/tasks/{$normal->id}/move", ['status' => 'in_progress', 'before' => 0])->assertOk();
        $this->assertSame(['Low', 'High', 'Last'], $this->order($p));
        $this->as($u)->postJson("/tasks/{$high->id}/move", ['status' => 'blocked', 'before' => 0])->assertStatus(422)->assertJsonPath('message', 'Choose why this task is blocked.');
        $this->as($e)->postJson("/tasks/{$low->id}/move", ['status' => 'completed', 'before' => 0])->assertForbidden();
        $this->as($u)->patch("/tasks/{$low->id}", ['title' => 'Low', 'priority' => 2]);
        $this->assertSame(['High', 'Low', 'Last'], $this->order($p));
    }

    public function test_due_today_follows_the_team_time_zone(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-05 20:00', 'UTC')); // already 6 January in Melbourne
        $this->assertSame('2027-01-06', Dates::today());
        $t = $this->makeTask($this->makeProject(), ['due_date' => '2027-01-05']);
        $this->assertTrue($t->isOverdue());
        $this->assertSame('1 day late', Dates::due($t->due_date));
        $this->assertSame('Tomorrow', Dates::due(Carbon::parse('2027-01-07')));
    }

    public function test_overview_and_my_day_show_what_needs_attention(): void
    {
        $m = $this->person('manager');
        $e = $this->person();
        $c = $this->client();
        $p = $this->makeProject([$m, $e], $c, 'Shop');
        $this->makeTask($p, ['title' => 'Late one', 'due_date' => Dates::inDays(-2), 'priority' => 0, 'assignee_id' => $e->id]);
        $this->makeTask($p, ['title' => 'Nobody has this']);
        $this->makeTask($p, ['title' => 'Coming up', 'due_date' => Dates::inDays(3), 'assignee_id' => $e->id]);
        $this->makeIssue($c, ['project_id' => $p->id]);
        $hidden = $this->makeTask($this->makeProject([], null, 'Not mine'), ['title' => 'Hidden late', 'due_date' => Dates::inDays(-5)]);
        $this->as($m)->get('/overview')->assertOk()->assertSee('Late one')->assertSee('Nobody has this')->assertSee('Checkout broken')->assertSee('At risk')->assertDontSee('Hidden late');
        $this->as($e)->get('/my-day')->assertOk()->assertSeeInOrder(['Do this next', 'Late one', 'Coming up']);
        $this->as($this->person('owner'))->get('/overview')->assertSee('Hidden late');
        $this->assertNotNull($hidden);
    }

    public function test_an_issue_is_triaged_and_converted(): void
    {
        $lead = $this->person('lead');
        $e = $this->person();
        $c = $this->client();
        $other = $this->client('Other');
        $p = $this->makeProject([$lead, $e], $c);
        $elsewhere = $this->makeProject([$lead], $other, 'Elsewhere');

        $this->as($e)->post('/issues', ['organization_id' => $c->id, 'project_id' => $elsewhere->id, 'type' => 'bug', 'title' => 'x', 'severity' => 1])->assertSessionHasErrors('project_id');
        $this->as($e)->post('/issues', ['organization_id' => $other->id, 'type' => 'bug', 'title' => 'x', 'severity' => 1])->assertNotFound();
        $this->as($e)->post('/issues', ['organization_id' => $c->id, 'project_id' => $p->id, 'type' => 'bug', 'title' => 'Cart fails', 'description' => 'It spins', 'page_url' => 'https://shop.test/cart', 'severity' => 0])->assertSessionHasNoErrors();
        $i = Issue::first();
        $this->assertSame('MER-ISS-'.str_pad((string) $i->id, 5, '0', STR_PAD_LEFT), $i->ref());
        $this->assertNull($i->acknowledged_at);

        $this->as($lead)->get("/issues/{$i->id}")->assertOk()->assertSee('Convert to task');
        $base = ['type' => 'bug', 'severity' => 0, 'project_id' => $p->id];
        $this->as($lead)->patch("/issues/{$i->id}", $base + ['status' => 'declined'])->assertSessionHasErrors('note');
        $this->as($lead)->post("/issues/{$i->id}/convert", ['title' => 'Cart fails', 'project_id' => $elsewhere->id, 'priority' => 0])->assertSessionHasErrors('project_id');
        $this->as($lead)->post("/issues/{$i->id}/convert", ['title' => 'Cart fails', 'project_id' => $p->id, 'priority' => 0, 'assignee_id' => $e->id])->assertSessionHasNoErrors();
        $t = Task::first();
        $this->assertSame([$i->id, 0, $e->id], [$t->issue_id, $t->priority, $t->assignee_id]);
        $this->assertStringContainsString('https://shop.test/cart', $t->description);
        $i->refresh();
        $this->assertSame(['accepted', $lead->id], [$i->status, $i->owner_id]);
        $this->assertNotNull($i->acknowledged_at);
        $this->as($e)->get("/tasks/{$t->id}")->assertSee($i->ref());

        // Once converted, the page leads to the task. Sending the same form again makes nothing.
        $this->as($lead)->get("/issues/{$i->id}")->assertDontSee('Convert to task')->assertSee('Open task')->assertSee('Add another task');
        $again = ['title' => 'Cart fails', 'project_id' => $p->id, 'priority' => 0];
        $this->as($lead)->post("/issues/{$i->id}/convert", $again + ['after' => 0])->assertRedirect("/issues/{$i->id}")->assertSessionHas('info');
        $this->assertSame(1, Task::where('issue_id', $i->id)->count());
        $this->as($lead)->post("/issues/{$i->id}/convert", $again + ['after' => $t->id])->assertSessionHas('ok');
        $this->assertSame(2, Task::where('issue_id', $i->id)->count());
        $this->as($lead)->get("/issues/{$i->id}")->assertSee('See its 2 tasks')->assertDontSee('Open task');
        $this->as($lead)->patch("/issues/{$i->id}", $base + ['status' => 'resolved', 'owner_id' => $lead->id])->assertSessionHasNoErrors();
        $this->assertNotNull($i->refresh()->resolved_at);
        $this->as($lead)->get("/issues/{$i->id}")->assertSee('Reopen with another task')->assertDontSee('Add another task');
        $this->as($e)->get("/issues/{$i->id}")->assertOk()->assertDontSee('Convert to task');
    }

    public function test_a_project_keeps_a_client_that_is_no_longer_active(): void
    {
        $m = $this->person('manager');
        $c = $this->client('Old Client');
        $gone = $this->client('Also Gone');
        $p = $this->makeProject([$m], $c);
        $c->update(['is_active' => false]);
        $gone->update(['is_active' => false]);
        $this->as($this->person('owner'))->get("/projects/{$p->id}/edit")->assertOk()->assertSee('value="'.$c->id.'" selected', false)->assertDontSee('Also Gone');
        $this->get('/projects/new')->assertDontSee('Old Client');
    }

    public function test_projects_can_be_searched_and_filtered_by_client(): void
    {
        [$o, $a] = [$this->person('owner'), $this->person()];
        $one = \App\Models\Organization::create(['name' => 'First Client']);
        $two = \App\Models\Organization::create(['name' => 'Second Client']);
        $this->makeProject([$a], $one, 'Shop site');
        $this->makeProject([], $two, 'Law pages');
        $this->makeProject([], null, 'Own handbook');

        $this->as($o)->get('/projects')->assertSee('Search projects or clients')->assertSee('Any client')->assertSee('value="internal"', false)->assertDontSee('>Clear<', false);
        // The project names in the list itself; the New task window on every page names them all.
        $rows = fn ($who, string $url) => \Illuminate\Support\Str::betweenFirst($this->as($who)->get($url)->assertOk()->getContent(), 'class="panel', '</main>');
        $shows = function ($who, string $url, array $names) use ($rows) {
            $html = $rows($who, $url);
            $this->assertSame($names, array_values(array_filter(['Law pages', 'Own handbook', 'Shop site'], fn ($n) => str_contains($html, $n))), $url);
        };
        $shows($o, "/projects?client={$one->id}", ['Shop site']);
        $shows($o, '/projects?client=internal', ['Own handbook']);
        $shows($o, "/projects?client={$one->id}&q=law", []);
        $shows($o, '/projects?q=second', ['Law pages']);
        $shows($o, '/projects?q[]=x&client[]=1', ['Law pages', 'Own handbook', 'Shop site']);
        $this->as($o)->get("/projects?client={$one->id}")->assertSee('>Clear<', false);

        // Only the clients of a person's own projects are offered, and asking for another one is ignored.
        $shows($a, "/projects?client={$two->id}", ['Shop site']);
        $this->as($a)->get('/projects')->assertSee('First Client')->assertDontSee('Second Client')->assertDontSee('value="internal"', false);
        $this->as($o)->get('/tasks')->assertSee('Search task name or number');
    }

    public function test_the_calendar_shows_tasks_on_their_due_dates(): void
    {
        [$m, $e, $out] = [$this->person('manager'), $this->person(), $this->person()];
        $p = $this->makeProject([$m, $e]);
        $new = fn (string $title, ?string $due, array $d = []) => $this->makeTask($p, $d + ['title' => $title, 'due_date' => $due], $m);
        $new('First of month', '2027-02-01', ['assignee_id' => $e->id]);
        $new('Last of month', '2027-02-28');
        $new('Spare day before', '2027-03-01');
        $new('No date', null);
        $done = $new('Finished one', '2027-02-10');
        $done->forceFill(['status' => 'completed'])->save();
        foreach (range(1, 6) as $i) {
            $new("Busy $i", '2027-02-17');
        }
        $url = '/tasks?view=calendar&month=2027-02';
        $page = $this->as($m)->get($url)->assertOk()->assertSee('February 2027')->assertSee('First of month')->assertSee('Last of month')
            ->assertDontSee('Finished one')->assertDontSee('Spare day before')->assertSee('2 more')->assertSee('1 task without a due date is not shown')
            ->assertSee('month=2027-01', false)->assertSee('month=2027-03', false)->assertSee('draggable="true"', false);
        $this->assertSame(28, substr_count($page->getContent(), 'data-day=')); // that February is exactly four weeks
        $this->assertMatchesRegularExpression('/data-day="2027-02-01".*?First of month.*?data-day="2027-02-02"/s', $page->getContent());
        $this->as($m)->get('/tasks?view=calendar&month=2027-03')->assertSee('Spare day before')->assertDontSee('Last of month');

        // The page's filters apply, and are kept when the month or the view changes.
        $this->as($m)->get("$url&status=all&assignee={$e->id}")->assertSee('First of month')->assertDontSee('Last of month')->assertSee("assignee={$e->id}", false);
        $this->as($m)->get("$url&status=completed")->assertSee('Finished one')->assertDontSee('Busy 1');
        $this->as($m)->get("$url&due=none")->assertSee('First of month');

        // The same people see the same tasks as in the list, and only what they may change can be dragged.
        $this->as($e)->get($url)->assertSee('Last of month')->assertDontSee('draggable="true"', false)->assertDontSee('Drag a task');
        $this->as($out)->get($url)->assertOk()->assertDontSee('First of month')->assertSee('No tasks are due');
        foreach (['', '2027-13', 'x', '2027-2', '1999-01'] as $bad) {
            $this->as($m)->get("/tasks?view=calendar&month=$bad")->assertOk()->assertSee(\App\Support\Dates::now()->format('F Y'));
        }
        $this->as($m)->get('/tasks?view=calendar&month[]=2027-02')->assertOk();
    }

    public function test_each_day_of_the_week_ahead_opens_the_calendar_at_that_day(): void
    {
        [$m, $e] = [$this->person('manager'), $this->person()];
        foreach ([0, 6] as $i) {
            $d = \App\Support\Dates::now()->addDays($i);
            $link = fn (string $filter) => e("/tasks?view=calendar&month={$d->format('Y-m')}&day={$d->toDateString()}$filter#day-{$d->toDateString()}");
            $this->as($e)->get('/my-day')->assertSee($link('&assignee=me'), false);
            $this->as($m)->get('/overview?service=seo')->assertSee($link(array_key_exists('seo', config('teams.services')) ? '&service=seo' : ''), false);
            $page = $this->as($e)->get("/tasks?view=calendar&month={$d->format('Y-m')}&day={$d->toDateString()}&assignee=me")->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/class="lane[^"]* asked" id="day-'.$d->toDateString().'"/', $page);
            $this->assertSame(1, substr_count($page, ' asked"'));
        }
        $this->as($e)->get('/tasks?view=calendar&day[]=x')->assertOk();
    }

    public function test_the_requests_number_can_be_cleared(): void
    {
        [$lead, $e, $e2] = [$this->person('lead'), $this->person(), $this->person()];
        $c = $this->client();
        $p = $this->makeProject([$lead, $e, $e2], $c);
        $n = fn ($u) => Issue::badge($u)[0];
        $this->as($e)->post('/issues', ['organization_id' => $c->id, 'project_id' => $p->id, 'type' => 'bug', 'title' => 'Cart fails', 'severity' => 1])->assertSessionHasNoErrors();
        $i = Issue::sole();
        $this->assertSame([0, 1, 1], [$n($e), $n($e2), $n($lead)]); // their own request isn't news to them

        // Opening it clears it, for that person only.
        $this->as($e2)->get('/issues')->assertSeeText('1 open, 1 new or changed')->assertSee('Mark all as seen')->assertSee('trow unseen', false);
        $this->as($e2)->get("/issues/{$i->id}")->assertOk()->assertSee('data-first-look', false);
        $this->as($e2)->get("/issues/{$i->id}")->assertDontSee('data-first-look', false);
        $this->assertSame([0, 1], [$n($e2), $n($lead)]);
        $this->as($e2)->get('/issues')->assertDontSee('new or changed')->assertDontSee('Mark all as seen');

        // A decision clears it for the lead and is news for the others. Looking changes nothing for a lead.
        $this->as($lead)->get("/issues/{$i->id}");
        $this->assertSame(1, $n($lead));
        $this->as($lead)->patch("/issues/{$i->id}", ['type' => 'bug', 'severity' => 1, 'project_id' => $p->id, 'status' => 'accepted'])->assertSessionHasNoErrors();
        $this->assertSame([1, 1, 0], [$n($e), $n($e2), $n($lead)]);
        $this->as($e)->post("/issues/{$i->id}/comments", ['body' => 'Thanks', 'visibility' => 'internal']);
        $this->as($e)->post('/issues/seen')->assertRedirect();
        $this->assertSame([0, 1], [$n($e), $n($e2)]);

        // The rows with a dot are exactly the ones the number counts, for both kinds of people.
        $this->makeIssue($c, ['project_id' => $p->id, 'title' => 'In triage', 'status' => 'triage', 'created_by' => $e2->id]);
        $this->makeIssue($c, ['project_id' => $p->id, 'title' => 'Being done', 'status' => 'in_progress', 'created_by' => $e2->id]);
        $this->makeIssue($c, ['project_id' => $p->id, 'title' => 'Brand new', 'created_by' => $e2->id]);
        $dots = fn ($u, string $q = '') => substr_count($this->as($u)->get("/issues$q")->assertOk()->getContent(), 'trow unseen');
        $this->assertSame([2, 2, 2], [$n($lead), $dots($lead), $dots($lead, '?status=waiting')]);
        $this->as($lead)->get('/issues')->assertSeeInOrder(['Brand new', 'Waiting for your decision', 'In triage', 'Waiting for your decision', 'Being done']);
        $this->as($lead)->get('/issues?status=waiting')->assertDontSee('Being done');
        $this->assertSame([3, 3, 3], [$n($e), $dots($e), $dots($e, '?status=unseen')]);
        $this->as($e)->get('/issues')->assertDontSee('Waiting for your decision');
        $this->as($e)->post('/issues/seen');
        $this->assertSame([0, 0], [$n($e), $dots($e)]);

        // Requests someone can't open are never counted.
        $this->makeIssue($this->client('Other'), ['created_by' => $lead->id]);
        $this->assertSame([0, 1], [$n($e), $n($e2)]);
    }

    public function test_finished_work_asks_for_the_request_to_be_resolved(): void
    {
        [$lead, $m, $e] = [$this->person('lead'), $this->person('manager'), $this->person()];
        $c = $this->client();
        $p = $this->makeProject([$lead, $m, $e], $c);
        $i = $this->makeIssue($c, ['title' => 'Privacy page', 'project_id' => $p->id, 'status' => 'accepted', 'owner_id' => $lead->id]);
        $new = fn () => tap($this->makeTask($p, ['assignee_id' => $e->id, 'title' => 'Part'], $lead), fn ($t) => $t->forceFill(['issue_id' => $i->id])->save());
        [$a, $b] = [$new(), $new()];
        $asked = fn () => \App\Models\Alert::where('type', 'work_finished')->orderBy('id')->pluck('user_id')->all();
        $done = fn ($t, $u) => $this->as($u)->postJson("/tasks/{$t->id}/move", ['status' => 'completed'])->assertOk();

        $done($a, $e);
        $this->assertSame([], $asked()); // one task is still open
        $this->as($lead)->get("/issues/{$i->id}")->assertDontSee('Mark as resolved');
        $this->as($lead)->post("/issues/{$i->id}/resolve")->assertSessionHas('error');
        $done($b, $e);
        $this->assertSame([$lead->id], $asked());
        $this->assertSame(1, \App\Models\Alert::where('user_id', $lead->id)->where('title', 'like', '%finished%')->count());
        $this->assertSame(1, \App\Models\Alert::where('user_id', $lead->id)->where('title', 'Completed: Part')->count()); // for the first task only
        $this->assertSame('accepted', $i->refresh()->status); // never by itself

        $this->as($e)->get("/issues/{$i->id}")->assertDontSee('Mark as resolved');
        $this->as($e)->post("/issues/{$i->id}/resolve")->assertForbidden();
        $this->as($lead)->get('/issues')->assertSee('Work finished');
        $this->as($lead)->get("/issues/{$i->id}")->assertSee('Mark as resolved');
        $this->as($lead)->post("/issues/{$i->id}/resolve")->assertSessionHas('ok');
        $this->assertSame('resolved', $i->refresh()->status);
        $this->assertNotNull($i->resolved_at);

        // Finished by the owner, still asked. An owner who can't resolve: the manager is asked. No manager: whoever can.
        $again = function (array $issue, ?int $manager, $by) use ($i, $p, $b, $done, $asked) {
            $i->forceFill($issue + ['status' => 'accepted'])->save();
            $p->forceFill(['manager_id' => $manager])->save();
            $b->refresh()->forceFill(['status' => 'in_progress'])->save();
            \App\Models\Alert::query()->delete();
            $done($b, $by);

            return $asked();
        };
        $this->assertSame([$lead->id], $again(['owner_id' => $lead->id], null, $lead));
        $this->assertSame([$m->id], $again(['owner_id' => $e->id], $m->id, $e));
        $this->assertEqualsCanonicalizing([$lead->id, $m->id], $again(['owner_id' => null], null, $e));
        $this->assertSame([], $again(['owner_id' => $lead->id, 'status' => 'resolved'], null, $e));
    }

    public function test_every_other_page_opens(): void
    {
        $o = $this->person('owner');
        $c = $this->client();
        $p = $this->makeProject([$o], $c);
        $t = $this->makeTask($p, ['assignee_id' => $o->id]);
        $this->as($o)->post("/tasks/{$t->id}/comments", ['body' => 'Hello', 'visibility' => 'client']);
        $this->as($o)->delete('/tasks/'.$this->makeTask($p, ['title' => 'Gone'])->id)->assertRedirect("/projects/{$p->id}");
        $this->makeIssue($c, ['project_id' => $p->id, 'owner_id' => $o->id]);
        foreach (['/projects', '/projects/new', '/tasks', '/tasks?q=MER-'.$t->id.'&status=all', '/tasks?due=late&assignee=none&priority=0', '/issues', '/issues/new', '/clients', "/clients/{$c->id}", "/clients/{$c->id}/edit", '/clients/new',
            '/activity', "/activity?project={$p->id}&person={$o->id}", '/team', '/team/new', "/team/{$o->id}", '/security-log', '/account', '/password', "/tasks/{$t->id}"] as $url) {
            $this->as($o)->get($url)->assertOk();
        }
        $this->as($o)->get('/activity')->assertSee('deleted this task');
        $this->as($o)->post('/clients', ['name' => 'Client A'])->assertSessionHasErrors('name');
        $this->as($o)->get('/nope')->assertNotFound()->assertSee('find that');
    }

    public function test_the_service_filter_narrows_every_list(): void
    {
        $o = $this->person('owner');
        $a = $this->person('employee', ['name' => 'Asha Seo']);
        $b = $this->person('employee', ['name' => 'Bala Site']);
        $client = $this->client();
        $seo = $this->makeProject([$a], $client, 'Alpha project');
        $seo->update(['service' => 'seo']);
        $site = $this->makeProject([$b], $client, 'Beta project');
        $site->update(['service' => 'website']);
        $yesterday = \App\Support\Dates::inDays(-1);
        $this->makeTask($seo, ['title' => 'Alpha task', 'due_date' => $yesterday]);
        $this->makeTask($site, ['title' => 'Beta task', 'due_date' => $yesterday]);
        $this->makeIssue($client, ['title' => 'Alpha request', 'project_id' => $seo->id]);
        $this->makeIssue($client, ['title' => 'Beta request', 'project_id' => $site->id]);

        $main = fn (string $url) => \Illuminate\Support\Str::betweenFirst($this->as($o)->get($url)->assertOk()->getContent(), 'class="panel', '</main>');
        foreach (['/projects' => ['project'], '/tasks' => ['task'], '/issues' => ['request'], '/overview' => ['project', 'task', 'request'], '/workload' => ['task']] as $url => $kinds) {
            $all = $main($url);
            $only = $main("$url?service=seo");
            foreach ($kinds as $kind) {
                $this->assertStringContainsString("Beta $kind", $all, $url);
                $this->assertStringContainsString("Alpha $kind", $only, $url);
                $this->assertStringNotContainsString("Beta $kind", $only, $url);
            }
            $this->assertStringContainsString('Beta', $main("$url?service=nonsense"), $url);
        }
        $this->assertStringNotContainsString('Bala Site', $main('/workload?service=seo'));

        // The list offers only services this person's projects use.
        $this->as($a)->get('/projects')->assertSee('SEO and digital marketing')->assertDontSee('value="website"', false);
    }

    public function test_the_due_date_filters_include_today_and_the_seventh_day(): void
    {
        $o = $this->person('owner');
        $p = $this->makeProject();
        $this->makeTask($p, ['title' => 'Due now', 'due_date' => Dates::today()]);
        $this->makeTask($p, ['title' => 'Day seven', 'due_date' => Dates::inDays(7)]);
        $this->as($o)->get('/tasks?due=today')->assertSee('Due now')->assertDontSee('Day seven');
        $this->as($o)->get('/tasks?due=week')->assertSee('Due now')->assertSee('Day seven');
        $this->as($o)->get('/tasks?due=late')->assertDontSee('Due now');
    }

    public function test_a_project_can_have_several_services_and_each_task_has_one(): void
    {
        $o = $this->person('owner');
        $form = ['name' => 'Law site', 'status' => 'active', 'manager_id' => $o->id];
        $this->as($o)->post('/projects', $form)->assertSessionHasErrors('services');
        $this->as($o)->post('/projects', $form + ['services' => ['website', 'made-up']])->assertSessionHasErrors('services.1');
        $this->as($o)->post('/projects', $form + ['services' => ['website', 'seo'], 'starter_tasks' => 1])->assertSessionHasNoErrors();
        $p = Project::where('name', 'Law site')->firstOrFail();
        $this->assertSame([['website', 'seo'], 'website'], [$p->services, $p->service]);
        $this->assertEquals(['seo' => 7, 'website' => 8], $p->tasks()->get()->countBy('service')->sortKeys()->all());

        // New work takes the service that was chosen, or the main one.
        $new = fn (array $d) => $this->as($o)->post('/tasks', $d + ['project_id' => $p->id, 'priority' => 2])->assertSessionHasNoErrors();
        $new(['title' => 'Write titles', 'service' => 'seo']);
        $new(['title' => 'Build header']);
        $new(['title' => 'Odd one', 'service' => 'social']);
        $service = fn (string $title) => Task::where('title', $title)->value('service');
        $this->assertSame(['seo', 'website', 'website'], [$service('Write titles'), $service('Build header'), $service('Odd one')]);

        // The same project shows only that service's tasks.
        $board = "/projects/{$p->id}";
        $this->as($o)->get($board)->assertSee('Write titles')->assertSee('Build header');
        foreach (["$board?service=seo", '/tasks?service=seo', "$board?tab=list&service=seo", '/workload?service=seo'] as $url) {
            $this->as($o)->get($url)->assertOk()->assertSee('Write titles')->assertDontSee('Build header');
        }
        $this->as($o)->get('/projects?service=seo')->assertSee('Law site');

        $edit = Task::where('title', 'Odd one')->firstOrFail();
        $this->as($o)->patch("/tasks/{$edit->id}", ['title' => 'Odd one', 'priority' => 2, 'service' => 'social'])->assertSessionHasErrors('service');
        $this->as($o)->patch("/tasks/{$edit->id}", ['title' => 'Odd one', 'priority' => 2, 'service' => 'seo'])->assertSessionHasNoErrors();
        $this->as($o)->get("/tasks/{$edit->id}")->assertSee('changed the service from Website development to SEO and digital marketing');

        // Recurring work for both, and the tasks it makes keep their service.
        $this->as($o)->post("/projects/{$p->id}/recurring/standard")->assertSessionHasNoErrors();
        $this->assertEquals(['seo' => 4, 'website' => 1], $p->recurring()->get()->countBy('service')->sortKeys()->all());
        $p->recurring()->where('title', 'Keyword rank check')->update(['next_on' => Dates::today()]);
        app(\App\Support\Recurring::class)->run();
        $this->assertSame('seo', $service('Keyword rank check'));

        // The first service stays the main one when another is added; work for one that is taken off moves over.
        $this->as($o)->put($board, $form + ['services' => ['seo', 'social', 'website']]);
        $this->assertSame('website', $p->fresh()->service);
        $this->as($o)->put($board, $form + ['services' => ['seo']])->assertSessionHas('ok', fn ($m) => str_contains($m, 'moved to SEO'));
        $this->assertSame([['seo'], 'seo'], [$p->fresh()->services, $p->fresh()->service]);
        $this->assertSame(['seo'], $p->tasks()->distinct()->pluck('service')->all());
        $this->assertSame(['seo'], $p->recurring()->distinct()->pluck('service')->unique()->values()->all());
    }

    public function test_reports_count_a_task_under_its_own_service(): void
    {
        $o = $this->person('owner');
        $p = $this->makeProject();
        $p->update(['services' => ['website', 'seo']]);
        foreach (['website' => 'Site work', 'seo' => 'Search work'] as $service => $title) {
            $t = $this->makeTask($p, ['title' => $title, 'service' => $service]);
            Task::whereKey($t->id)->update(['status' => 'completed', 'completed_at' => now()]);
        }
        $r = \App\Support\Report::team($o, Dates::inDays(-1), Dates::today(), ['service' => 'seo']);
        $this->assertSame(['Search work'], array_column($r['done'], 'title'));
    }

    public function test_every_shortcut_key_is_shown(): void
    {
        $this->as($this->person())->get('/projects')->assertSee('<kbd aria-hidden="true">N</kbd>', false)->assertSee('Keyboard shortcuts')->assertDontSee('Needs a decision');
        $page = $this->as($this->person('lead'))->get('/projects')->assertSee('Needs a decision');
        foreach (['M', 'P', 'T', 'R'] as $key) {
            $page->assertSee('data-key="'.strtolower($key).'"', false)->assertSee("<dd><kbd>$key</kbd></dd>", false);
        }
    }
}
