<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\ClientUpdate;
use App\Models\SavedReport;
use App\Support\Approvals;
use App\Support\Dates;
use App\Support\TaskService;
use Tests\TestCase;

/** Things that were lost, shown to the wrong person or didn't add up, found by testing every step of the guides. */
class CareTest extends TestCase
{
    public function test_a_lead_reports_only_on_projects_they_can_open(): void
    {
        $o = $this->person('owner');
        $lead = $this->person('lead');
        $a = $this->client();
        $mine = $this->makeProject([$lead], $a, 'Website');
        $other = $this->makeProject([], $a, 'Secret launch');
        foreach ([[$mine, 'Open work'], [$other, 'Hidden work']] as [$p, $title]) {
            $t = $this->makeTask($p, ['title' => $title, 'client_visible' => true], $o);
            app(Approvals::class)->ask($t, ['title' => "Approve $title", 'then_status' => 'completed'], $o);
        }
        $this->makeIssue($a, ['project_id' => $other->id, 'title' => 'Hidden request', 'status' => 'resolved', 'resolved_at' => now()]);
        $url = route('reports.client', ['client' => $a->id]);
        $this->as($lead)->get($url)->assertOk()->assertSee('Approve Open work')->assertSee('This covers Website')->assertDontSee('Hidden')->assertDontSee('Secret launch');
        $this->as($o)->get($url)->assertOk()->assertSee('Approve Hidden work')->assertDontSee('This covers');

        $share = fn ($who, $project = null) => tap($this->as($who)->post(route('reports.share'), ['client' => $a->id, 'project' => $project, 'from' => Dates::today(), 'to' => Dates::today()])->assertSessionHasNoErrors(), fn () => null) ? SavedReport::latest('id')->first() : null;
        $own = $share($lead);
        $this->assertStringStartsWith('Website, ', $own->title);
        $all = $share($o);
        $hidden = $share($o, $other->id);
        $shown = $share($o, $mine->id);
        foreach ([[$own, 200], [$all, 404], [$hidden, 404], [$shown, 200]] as [$r, $code]) {
            $this->as($lead)->get(route('reports.saved', $r->id))->assertStatus($code);
            $this->as($o)->get(route('reports.saved', $r->id))->assertOk();
        }
        $this->as($lead)->get($url)->assertDontSee('Secret launch');
        $this->as($lead)->delete(route('reports.unshare', $hidden->id))->assertNotFound();

        $news = ClientUpdate::create(['organization_id' => $a->id, 'project_id' => $other->id, 'user_id' => $o->id, 'body' => 'Hidden news']);
        ClientUpdate::create(['organization_id' => $a->id, 'user_id' => $o->id, 'body' => 'News for all']);
        $this->as($lead)->get(route('clients.show', $a->id))->assertSee('News for all')->assertDontSee('Hidden news');
        $this->as($lead)->delete(route('clients.untell', [$a->id, $news->id]))->assertNotFound();
        $other->members()->attach($lead);
        $this->as($lead)->get(route('reports.saved', $all->id))->assertOk();
    }

    /** What the task page would send back for a form that was opened now. */
    private function opened($who, $task): string
    {
        return $this->as($who)->get(route('tasks.show', $task->id))->viewData('opened');
    }

    public function test_an_old_page_does_not_undo_someone_elses_change(): void
    {
        $o = $this->person('owner');
        $e = $this->person();
        $t = $this->makeTask($this->makeProject([$e]), ['title' => 'First', 'assignee_id' => $e->id, 'priority' => 2], $o);
        $opened = $this->opened($o, $t);
        $this->as($o)->patch(route('tasks.update', $t->id), ['title' => 'Better', 'priority' => 0, 'description' => "One\r\nTwo"])->assertSessionHasNoErrors();

        // "Work done" from the old page: nothing but the work is saved.
        $this->as($o)->patch(route('tasks.update', $t->id), ['opened' => $opened, 'evidence' => 'https://example.com/done', 'actual_hours' => '1.5'])->assertSessionHasNoErrors();
        $this->assertSame(['Better', 0, 'https://example.com/done', 1.5], [$t->refresh()->title, $t->priority, $t->evidence, (float) $t->actual_hours]);

        // The whole edit form from the old page: only the field that was changed there.
        $form = ['full' => 1, 'opened' => $opened, 'title' => 'First', 'description' => '', 'priority' => 2, 'category' => '', 'start_date' => '', 'due_date' => Dates::inDays(3), 'estimate_hours' => '', 'client_visible' => 0, 'assignee_id' => $e->id, 'reviewer_id' => ''];
        $this->as($o)->patch(route('tasks.update', $t->id), $form)->assertSessionHasNoErrors();
        $this->assertSame(['Better', 0, "One\nTwo", Dates::inDays(3), $e->id], [$t->refresh()->title, $t->priority, $t->description, $t->due_date->format('Y-m-d'), $t->assignee_id]);

        // Both changed the same field: say so, and let the second person decide.
        $this->as($o)->from(route('tasks.show', $t->id))->patch(route('tasks.update', $t->id), ['title' => 'Mine'] + $form)->assertSessionHasErrors('title');
        $this->assertSame('Better', $t->refresh()->title);
        $this->as($o)->patch(route('tasks.update', $t->id), ['title' => 'Mine', 'opened' => $this->opened($o, $t)] + $form)->assertSessionHasNoErrors();
        $this->assertSame('Mine', $t->refresh()->title);
    }

    public function test_a_status_button_takes_unsaved_work_along(): void
    {
        $o = $this->person('owner');
        $e = $this->person();
        $p = $this->makeProject([$e]);
        $t = $this->makeTask($p, ['assignee_id' => $e->id, 'status' => 'in_progress'], $o);
        $this->as($e)->get(route('tasks.show', $t->id))->assertSee('data-carry="work"', false)->assertSee('data-draft="'.$e->id.'/tasks/'.$t->id.'"', false);
        $work = ['opened' => $this->opened($e, $t), 'evidence' => 'Checked on a phone', 'actual_hours' => '2'];
        $this->as($e)->post(route('tasks.move', $t->id), ['status' => 'completed', 'actual_hours' => 'many'] + $work)->assertSessionHasErrors('actual_hours');
        $this->assertSame('in_progress', $t->refresh()->status);
        $this->as($e)->post(route('tasks.move', $t->id), ['status' => 'completed'] + $work)->assertSessionHasNoErrors();
        $this->assertSame(['completed', 'Checked on a phone', 2.0], [$t->refresh()->status, $t->evidence, (float) $t->actual_hours]);
    }

    public function test_work_of_someone_switched_off_is_work_nobody_has(): void
    {
        $o = $this->person('owner');
        $e = $this->person('employee', ['name' => 'Leaving Person']);
        $p = $this->makeProject([$e]);
        $t = $this->makeTask($p, ['title' => 'Left behind', 'assignee_id' => $e->id], $o);
        $i = $this->makeIssue($this->client(), ['title' => 'Left request', 'status' => 'accepted', 'owner_id' => $e->id, 'acknowledged_at' => now()]);
        $this->assertCount(0, $this->as($o)->get(route('workload'))->viewData('free'));
        $this->as($o)->get(route('team.edit', $e->id))->assertSee('Leaving Person has 1 open task.');
        $this->as($o)->followingRedirects()->put(route('team.update', $e->id), ['name' => $e->name, 'role' => 'employee', 'is_active' => 0])->assertSee('is switched off. 1 open task now needs someone else.')->assertSee('See it');
        $this->assertSame([$t->id], $this->as($o)->get(route('workload'))->assertSee('who is switched off')->viewData('free')->pluck('id')->all());
        $attention = $this->as($o)->get(route('overview'))->viewData('attention');
        $this->assertSame([[$t->id], [$i->id]], [$attention['unassigned']->pluck('id')->all(), $attention['unowned']->pluck('id')->all()]);
        $this->as($o)->get(route('tasks.index', ['assignee' => 'none']))->assertSee('Left behind');
        $this->as($o)->get(route('tasks.index', ['assignee' => $e->id]))->assertSee('Left behind')->assertSee('value="'.$e->id.'" selected', false);
        $this->as($o)->get(route('issues.index', ['status' => 'unowned']))->assertSee('Left request');
    }

    public function test_a_member_with_open_work_is_not_taken_off_a_project(): void
    {
        $o = $this->person('owner');
        $e = $this->person('employee', ['name' => 'Busy Person']);
        $p = $this->makeProject([$e, $o]);
        $t = $this->makeTask($p, ['assignee_id' => $e->id], $o);
        $save = fn (array $members) => $this->as($o)->put(route('projects.update', $p->id), ['name' => 'Renamed', 'services' => ['website'], 'status' => 'active', 'members' => $members]);
        $save([$o->id])->assertSessionHasErrors(['members' => 'Busy Person still has 1 open task to do or review in this project. Give it to someone else first, or keep Busy Person as a member.']);
        $this->assertSame('Website', $p->refresh()->name);
        $save([$e->id])->assertSessionHasNoErrors(); // an owner sees every project anyway
        $e->update(['is_active' => false]); // not in the form any more, so saving must not lose them
        $save([])->assertSessionHasNoErrors();
        $this->assertTrue($p->members()->whereKey($e->id)->exists());
        $t->forceFill(['status' => 'completed'])->save();
        $save([])->assertSessionHasNoErrors();
        $this->assertFalse($p->members()->whereKey($e->id)->exists());
    }

    public function test_client_review_means_the_client_was_asked(): void
    {
        $o = $this->person('owner');
        $e = $this->person();
        $p = $this->makeProject([$e], $this->client());
        $t = $this->makeTask($p, ['assignee_id' => $e->id, 'status' => 'in_progress'], $o);
        foreach ([$o, $e] as $who) {
            $this->as($who)->post(route('tasks.move', $t->id), ['status' => 'client_review'])->assertSessionHasErrors('status');
        }
        $this->as($o)->post(route('approvals.store', $t->id), ['title' => 'The page', 'then_status' => 'completed', 'link' => 'www.example.com/page'])->assertSessionHasNoErrors();
        $ap = Approval::latest('id')->first();
        $this->assertSame(['client_review', 'https://www.example.com/page'], [$t->refresh()->status, $ap->link]);
        $this->as($e)->get(route('tasks.show', $t->id))->assertDontSee('Mark completed');
        foreach (['completed', 'in_progress'] as $status) {
            $this->as($e)->post(route('tasks.move', $t->id), ['status' => $status])->assertSessionHasErrors('status');
        }
        $this->as($o)->postJson(route('tasks.move', $t->id), ['status' => 'completed'])->assertOk()->assertJson(['message' => 'Moved to Completed. The client no longer has to approve it.']);
        $this->assertSame(['completed', 'withdrawn'], [$t->refresh()->status, $ap->refresh()->status]);

        $u = $this->makeTask($p, ['assignee_id' => $e->id], $o);
        app(Approvals::class)->ask($u, ['title' => 'Again', 'then_status' => 'completed'], $o);
        app(Approvals::class)->answer($u->approvals()->first(), 'changes', 'Use the blue photo', $o);
        $this->as($e)->get(route('tasks.show', $u->id))->assertSee('Changes requested by '.$o->name)->assertSee(': Use the blue photo');
        app(Approvals::class)->ask($u, ['title' => 'Third', 'then_status' => 'completed'], $o);
        $this->as($o)->delete(route('tasks.destroy', $u->id));
        $this->assertSame(0, Approval::open()->count());
    }

    public function test_overview_numbers_match_the_lists_they_open(): void
    {
        $o = $this->person('owner');
        $a = $this->client();
        $p = $this->makeProject([], $a);
        $this->makeTask($p, ['title' => 'Urgent task', 'priority' => 0, 'assignee_id' => $o->id], $o);
        $b = $this->makeTask($p, ['title' => 'Blocked by client', 'assignee_id' => $o->id], $o);
        app(\App\Support\TaskService::class)->move($b, 'blocked', $o, reason: 'client');
        $c = $this->makeTask($p, ['title' => 'Asked client', 'assignee_id' => $o->id], $o);
        app(Approvals::class)->ask($c, ['title' => 'Look', 'then_status' => 'completed'], $o);
        $this->makeIssue($a, ['title' => 'Critical request', 'severity' => 0, 'status' => 'triage', 'owner_id' => $o->id, 'acknowledged_at' => now(), 'project_id' => $p->id]);

        $page = $this->as($o)->get(route('overview'))->assertSee('1 critical client request')->assertSee('Requests to decide');
        $stats = $page->viewData('stats');
        $this->assertSame([1, 1, 2], [$stats['critical'], $stats['critical_requests'], $stats['waiting']]);
        $this->assertSame($stats['critical'], $this->get(route('tasks.index', ['priority' => 0]))->viewData('tasks')->total());
        $this->assertSame($stats['waiting'], $this->get(route('tasks.index', ['status' => 'waiting']))->viewData('tasks')->total());
        $this->assertSame(1, $this->get(route('issues.index', ['severity' => 0]))->viewData('issues')->total());
        $waiting = $this->get(route('issues.index', ['status' => 'waiting']));
        $this->assertSame([1, 1], [$page->viewData('attention')['new']->count(), $waiting->viewData('issues')->total()]);
    }

    public function test_altered_links_odd_years_and_short_web_addresses(): void
    {
        $o = $this->person('owner');
        $p = $this->makeProject();
        foreach (['issues?type[]=1', 'issues?status[]=x', 'issues?client[]=1', 'projects?status[]=1', 'tasks?q[]=1&status[]=x', 'tasks?view=calendar&month[]=1', 'activity?project[]=1', 'reports?period[]=x', 'tasks?q=%ff', 'issues?page[]=2'] as $url) {
            $this->as($o)->get($url)->assertOk();
        }
        foreach (['0002-01-01' => false, '9999-01-01' => false, '2026-02-30' => false, '2027-02-28' => true] as $day => $ok) {
            $r = $this->as($o)->post(route('tasks.store'), ['title' => "Due $day", 'project_id' => $p->id, 'priority' => 2, 'due_date' => $day]);
            $ok ? $r->assertSessionHasNoErrors() : $r->assertSessionHasErrors('due_date', null, 'quick');
        }
        foreach (['www.webco.com' => 'https://www.webco.com', 'http://webco.com' => 'http://webco.com', '' => null] as $typed => $kept) {
            $this->as($o)->post(route('clients.store'), ['name' => "Client $typed", 'website' => $typed])->assertSessionHasNoErrors();
            $this->assertSame($kept, \App\Models\Organization::latest('id')->first()->website);
        }
        foreach (['not a site', 'javascript:alert(1)', 'ftp://webco.com'] as $bad) {
            $this->as($o)->post(route('clients.store'), ['name' => 'Bad', 'website' => $bad])->assertSessionHasErrors('website');
        }
    }

    public function test_the_client_page_answers_where_things_stand(): void
    {
        $this->at('2026-03-10 12:00');
        $o = $this->person('owner');
        $lead = $this->person('lead');
        $a = $this->client();
        $a->update(['contact_name' => 'Asha']);
        $p = $this->makeProject([$lead], $a, 'Website');
        $s = app(TaskService::class);
        foreach ([['Logo', 'completed', true], ['Home page', 'in_progress', true], ['Fix our mess', 'in_progress', false], ['Contact page', 'ready', true]] as [$title, $to, $shared]) {
            $s->move($this->makeTask($p, ['title' => $title, 'client_visible' => $shared, 'assignee_id' => $lead->id, 'due_date' => '2026-03-20'], $o), $to, $o);
        }
        $text = fn ($who = null) => $this->as($who ?? $o)->get(route('clients.show', $a->id))->assertOk()->viewData('standing')['message'];

        $m = $text();
        foreach (['Hello Asha,', 'Done so far: 1 of 3 pieces of work.', 'Working on now: Home page.', 'Coming next: Contact page.', 'Finish date: not set yet.'] as $line) {
            $this->assertStringContainsString($line, $m);
        }
        $this->assertStringNotContainsString('mess', $m);
        $this->assertStringNotContainsString($lead->name, $m); // who is on it stays with the team

        $p->update(['due_date' => '2026-04-15']);
        $this->assertStringContainsString('planning for 15 April 2026', $text());
        $this->at('2026-03-22 12:00'); // work is overdue, so no date is promised
        $this->assertStringContainsString('we are checking it', $text());
        $this->assertStringNotContainsString('15 April', $text());
        $p->update(['due_date' => '2026-03-15']);
        $this->assertStringNotContainsString('15 March', $text());
        $p->update(['status' => 'on_hold']);
        $this->assertStringContainsString('on hold for now', $text());
        $this->assertStringNotContainsString('Working on now', $text());

        $p->update(['status' => 'active']);
        $this->makeProject([], $a, 'Secret launch');
        $this->assertStringContainsString('Secret launch', $text());
        $this->assertStringNotContainsString('Secret launch', $text($lead));
        $a->projects()->update(['status' => 'planning']); // the client can't see these yet
        $this->assertSame('', $text());
    }
}
