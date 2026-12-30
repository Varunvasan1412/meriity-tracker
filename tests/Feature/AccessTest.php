<?php

namespace Tests\Feature;

use App\Models\Issue;
use App\Models\Project;
use App\Models\Task;
use App\Models\WorkEvent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

/** Who can see and do what. */
class AccessTest extends TestCase
{
    public function test_every_page_needs_a_sign_in(): void
    {
        foreach (['/my-day', '/overview', '/projects', '/tasks', '/issues', '/clients', '/activity', '/team', '/security-log', '/account', '/files/1', '/tasks/1'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_someone_outside_a_project_cannot_reach_anything_in_it(): void
    {
        Storage::fake('local');
        $in = $this->person();
        $project = $this->makeProject([$in], $this->client());
        $task = $this->makeTask($project, ['title' => 'Secret launch', 'assignee_id' => $in->id]);
        $issue = $this->makeIssue($project->organization, ['project_id' => $project->id, 'title' => 'Secret bug']);
        $this->as($in)->post("/tasks/{$task->id}/files", ['files' => [UploadedFile::fake()->image('a.png')]])->assertSessionHasNoErrors();
        $file = $task->attachments()->first();
        $this->as($in)->get("/files/{$file->id}")->assertOk();

        foreach (['employee', 'lead', 'manager'] as $role) {
            $out = $this->person($role);
            foreach (["/projects/{$project->id}", "/tasks/{$task->id}", "/issues/{$issue->id}", "/files/{$file->id}"] as $url) {
                $this->as($out)->get($url)->assertNotFound();
            }
            $this->as($out)->patch("/tasks/{$task->id}", ['title' => 'x', 'priority' => 0])->assertNotFound();
            $this->as($out)->post("/tasks/{$task->id}/move", ['status' => 'completed'])->assertNotFound();
            $this->as($out)->delete("/tasks/{$task->id}")->assertNotFound();
            $this->as($out)->delete("/files/{$file->id}")->assertNotFound();
            $this->as($out)->post("/tasks/{$task->id}/comments", ['body' => 'hi', 'visibility' => 'internal'])->assertNotFound();
            $this->as($out)->post('/tasks', ['title' => 'x', 'project_id' => $project->id, 'priority' => 2])->assertNotFound();
            foreach (['/tasks?status=all', '/tasks?q=Secret&status=all', '/issues?status=all', '/activity', '/projects?status=all', "/tasks?project={$project->id}&status=all"] as $url) {
                $this->as($out)->get($url)->assertOk()->assertDontSee('Secret launch')->assertDontSee('Secret bug');
            }
        }
        $this->assertSame('ready', $task->refresh()->status);
    }

    public function test_roles_limit_what_people_can_do(): void
    {
        $e = $this->person();
        $lead = $this->person('lead');
        $m = $this->person('manager');
        $admin = $this->person('admin');
        $p = $this->makeProject([$e, $lead, $m], $this->client());
        $issue = $this->makeIssue($p->organization, ['project_id' => $p->id]);

        foreach (['/overview', '/projects/new', "/projects/{$p->id}/edit", '/clients/new', '/team', '/security-log'] as $url) {
            $this->as($e)->get($url)->assertForbidden();
        }
        $this->as($e)->patch("/issues/{$issue->id}", [])->assertForbidden();
        $this->as($e)->post("/issues/{$issue->id}/convert", [])->assertForbidden();
        $this->as($lead)->get('/overview')->assertOk();
        $this->as($lead)->get('/projects/new')->assertForbidden();
        $this->as($m)->get('/projects/new')->assertOk();
        $this->as($m)->get('/team')->assertForbidden();
        $this->as($admin)->get('/team')->assertOk();
    }

    public function test_an_employee_can_work_on_their_task_but_not_reassign_or_reschedule_it(): void
    {
        $e = $this->person();
        $other = $this->person();
        $p = $this->makeProject([$e, $other]);
        $mine = $this->makeTask($p, ['assignee_id' => $e->id, 'due_date' => '2030-01-10']);
        $theirs = $this->makeTask($p, ['assignee_id' => $other->id]);

        $this->as($e)->patch("/tasks/{$mine->id}", ['title' => 'Hacked', 'due_date' => '2031-01-01', 'priority' => 0, 'assignee_id' => $other->id, 'evidence' => 'https://x.test', 'actual_hours' => 2])->assertRedirect();
        $mine->refresh();
        $this->assertSame(['A task', '2030-01-10', 2, $e->id, 'https://x.test', '2.00'], [$mine->title, $mine->due_date->format('Y-m-d'), $mine->priority, $mine->assignee_id, $mine->evidence, $mine->actual_hours]);
        $this->as($e)->patch("/tasks/{$theirs->id}", ['evidence' => 'x'])->assertForbidden();
        $this->as($e)->post("/tasks/{$theirs->id}/move", ['status' => 'completed'])->assertForbidden();
        $this->as($e)->delete("/tasks/{$mine->id}")->assertForbidden();
        $this->as($e)->get("/tasks/{$theirs->id}")->assertOk();
    }

    public function test_add_a_task_under_a_board_column(): void
    {
        $e = $this->person();
        $other = $this->person();
        $p = $this->makeProject([$e, $other]);
        $body = ['title' => 'Quick <one>', 'project_id' => $p->id, 'priority' => 2, 'assignee_id' => $other->id];
        foreach (['backlog', 'ready', 'in_progress'] as $status) {
            $r = $this->as($e)->postJson('/tasks', $body + ['status' => $status])->assertOk();
            $t = Task::latest('id')->first();
            $this->assertSame([$status, $e->id], [$t->status, $t->assignee_id]);
            $this->assertStringContainsString('Quick &lt;one&gt;', $r->json('card'));
            $this->assertStringContainsString('data-id="'.$t->id.'"', $r->json('card'));
            $this->assertSame([], $r->json('before'));
        }
        foreach (['under_review', 'client_review', 'blocked', 'completed', 'nonsense'] as $status) {
            $this->as($e)->postJson('/tasks', $body + ['status' => $status])->assertUnprocessable();
        }
        $this->as($e)->postJson('/tasks', ['title' => ''] + $body)->assertUnprocessable();
        // It goes above less urgent work, and the page is told where.
        $low = Task::where('status', 'ready')->first();
        $low->forceFill(['priority' => 3])->save();
        $this->assertSame([$low->id], $this->as($e)->postJson('/tasks', $body + ['status' => 'ready'])->json('before'));
        // Someone else's project stays closed.
        $this->as($this->person())->postJson('/tasks', $body + ['status' => 'ready'])->assertNotFound();
        $this->assertSame(4, Task::count());
        $this->assertSame(3, substr_count($this->as($e)->get("/projects/{$p->id}")->getContent(), 'data-adder '));
    }

    public function test_an_employee_creates_tasks_only_for_themselves(): void
    {
        $e = $this->person();
        $other = $this->person();
        $p = $this->makeProject([$e, $other]);
        $this->as($e)->post('/tasks', ['title' => 'Mine', 'project_id' => $p->id, 'priority' => 2, 'assignee_id' => $other->id])->assertSessionHasNoErrors();
        $t = Task::first();
        $this->assertSame($e->id, $t->assignee_id);
        $this->as($e)->patch("/tasks/{$t->id}", ['title' => 'Mine, renamed', 'priority' => 1, 'assignee_id' => $other->id])->assertSessionHasNoErrors();
        $this->assertSame(['Mine, renamed', $e->id], [$t->refresh()->title, $t->assignee_id]);
    }

    /** The portal is off, but the rules it will rely on are checked now. */
    public function test_clients_are_refused_now_and_isolated_later(): void
    {
        Storage::fake('local');
        $a = $this->client('A');
        $b = $this->client('B');
        $user = $this->person('client_member', ['organization_id' => $a->id]);
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertSessionHas('error');
        $this->assertGuest();
        $this->as($user)->get('/projects')->assertRedirect('/login');

        $pa = $this->makeProject([], $a, 'PA');
        $pb = $this->makeProject([], $b, 'PB');
        $internal = $this->makeProject([], null, 'PI');
        $shown = $this->makeTask($pa, ['client_visible' => true]);
        $this->makeTask($pa);
        $this->makeTask($pb, ['client_visible' => true]);
        $this->makeIssue($a);
        $this->makeIssue($b);
        $this->assertSame([$pa->id], Project::visibleTo($user)->pluck('id')->all());
        $this->assertSame([$shown->id], Task::visibleTo($user)->pluck('id')->all());
        $this->assertSame([$a->id], Issue::visibleTo($user)->pluck('organization_id')->all());
        $this->assertSame(0, WorkEvent::visibleTo($user)->count());
        $orphan = $this->person('client_member');
        $this->assertSame(0, Project::visibleTo($orphan)->count() + Task::visibleTo($orphan)->count() + Issue::visibleTo($orphan)->count());
        $this->assertNotNull($internal);
    }

    public function test_an_issue_without_a_project_is_not_shown_to_other_employees(): void
    {
        $e = $this->person();
        $c = $this->client();
        $this->makeProject([$e], $c);
        $issue = $this->makeIssue($c);
        $this->as($e)->get("/issues/{$issue->id}")->assertNotFound();
        $this->as($this->person('manager'))->get("/issues/{$issue->id}")->assertOk();
    }

    public function test_history_cannot_be_changed(): void
    {
        $this->makeTask($this->makeProject());
        $this->expectException(LogicException::class);
        WorkEvent::first()->update(['new_value' => 'x']);
    }

    public function test_uploads_are_checked_and_served_safely(): void
    {
        Storage::fake('local');
        $u = $this->person('owner');
        $t = $this->makeTask($this->makeProject());
        foreach (['shell.php', 'page.html', 'logo.svg', 'run.exe'] as $bad) {
            $this->as($u)->post("/tasks/{$t->id}/files", ['files' => [UploadedFile::fake()->create($bad, 5)]])->assertSessionHasErrors('files.0');
        }
        $this->as($u)->post("/tasks/{$t->id}/files", ['files' => [UploadedFile::fake()->create('big.pdf', 11 * 1024)]])->assertSessionHasErrors('files.0');
        // HTML dressed up as a text file downloads; it never opens as a page.
        $this->as($u)->post("/tasks/{$t->id}/files", ['files' => [UploadedFile::fake()->createWithContent('n.txt', '<html><script>alert(1)</script></html>')]])->assertSessionHasNoErrors();
        $r = $this->as($u)->get('/files/'.$t->attachments()->first()->id)->assertOk();
        $this->assertStringStartsWith('attachment', $r->headers->get('Content-Disposition'));
        $this->assertSame('application/octet-stream', $r->headers->get('Content-Type'));
        $this->assertSame('nosniff', $r->headers->get('X-Content-Type-Options'));
    }

    public function test_what_people_type_is_escaped(): void
    {
        $u = $this->person('owner');
        $t = $this->makeTask($this->makeProject(), ['title' => '<img src=x onerror=1>', 'description' => 'See https://a.test/?q="><script>alert(1)</script> now']);
        $this->as($u)->post("/tasks/{$t->id}/comments", ['body' => '<script>bad()</script>', 'visibility' => 'internal']);
        $this->as($u)->get("/tasks/{$t->id}")->assertOk()->assertDontSee('<script>alert', false)->assertDontSee('<script>bad', false)->assertDontSee('<img src=x', false)->assertSee('<a href="https://a.test/?q=', false);
    }
}
