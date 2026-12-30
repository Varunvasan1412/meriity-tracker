<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Approval;
use App\Models\Attachment;
use App\Models\ClientUpdate;
use App\Models\Issue;
use App\Models\SavedReport;
use App\Models\User;
use App\Support\Approvals;
use App\Support\Report;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PortalTest extends TestCase
{
    private array $s;

    protected function setUp(): void
    {
        parent::setUp();
        config(['teams.client_portal' => true]);
        Storage::fake('local');
        [$a, $b] = [$this->client('Aye Co'), $this->client('Bee Co')];
        $manager = $this->person('manager');
        $worker = $this->person();
        $pa = $this->makeProject([$manager, $worker], $a, 'Aye site');
        $pa->update(['manager_id' => $manager->id]);
        $pb = $this->makeProject([$manager], $b, 'Bee site');
        $this->s = [
            'a' => $a, 'b' => $b, 'manager' => $manager, 'worker' => $worker, 'pa' => $pa, 'pb' => $pb,
            'admin' => $this->person('client_admin', ['organization_id' => $a->id]),
            'member' => $this->person('client_member', ['organization_id' => $a->id]),
            'other' => $this->person('client_admin', ['organization_id' => $b->id]),
            'shown' => $this->makeTask($pa, ['title' => 'Shown work', 'description' => 'SECRET-DESCRIPTION', 'client_visible' => true, 'assignee_id' => $worker->id], $manager),
            'hidden' => $this->makeTask($pa, ['title' => 'HIDDEN-WORK'], $manager),
        ];
    }

    public function test_clients_reach_only_the_portal(): void
    {
        extract($this->s);
        $this->post('/login', ['email' => $member->email, 'password' => self::PASSWORD]);
        $this->assertAuthenticatedAs($member);
        $this->as($member)->get('/')->assertRedirect('/portal');

        // Every page of the team's side, whatever it is called now or later.
        $team = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => in_array('side:staff', $r->gatherMiddleware(), true));
        $this->assertGreaterThan(60, $team->count());
        foreach ($team as $r) {
            $uri = '/'.str_replace(['{id}', '{rule}', '{person}', '{update}'], [$pa->id, 1, $member->id, 1], $r->uri());
            foreach (array_diff($r->methods(), ['HEAD']) as $method) {
                $res = $this->as($member)->call($method, $uri);
                $method === 'GET' ? $res->assertRedirect('/portal') : $this->assertSame(404, $res->status(), "$method $uri");
            }
        }
        foreach (['portal', 'portal/projects', 'portal/requests', 'portal/people'] as $u) {
            $this->as($manager)->get("/$u")->assertNotFound();
        }
        // The only doors that need no client check are these.
        $open = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => in_array('signed-in', $r->gatherMiddleware(), true) && ! array_intersect(['side:staff', 'side:client'], $r->gatherMiddleware()))->map->uri()->unique()->sort()->values()->all();
        $this->assertSame(['account', 'account/alerts', 'account/sessions', 'account/two-step', 'account/two-step/confirm', 'alerts', 'alerts/read', 'alerts/{id}', 'files/{id}', 'logout', 'password', '{type}/{id}/comments', '{type}/{id}/files'], $open);

        $a->update(['is_active' => false]);
        $this->as($member->refresh())->get('/portal')->assertRedirect('/login');
        auth()->logout();
        $this->post('/login', ['email' => $member->email, 'password' => self::PASSWORD])->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_clients_see_their_own_shared_work_and_nothing_internal(): void
    {
        extract($this->s);
        $issue = $this->makeIssue($a, ['title' => 'Our request']);
        $theirs = $this->makeIssue($b, ['title' => 'BEE-REQUEST']);
        foreach ([$shown, $issue] as $x) {
            $x->comments()->create(['user_id' => $manager->id, 'body' => 'SECRET-NOTE', 'is_internal' => true]);
            $x->comments()->create(['user_id' => $manager->id, 'body' => 'Hello client', 'is_internal' => false]);
            $x->attachments()->create(['user_id' => $manager->id, 'path' => 'x', 'name' => 'SECRET-FILE.png', 'mime' => 'image/png', 'size' => 1, 'is_internal' => true]);
        }
        foreach (['/portal', '/portal/projects', "/portal/projects/{$pa->id}", "/portal/work/{$shown->id}", '/portal/requests', "/portal/requests/{$issue->id}", '/portal/requests/new', '/portal/reports', '/account', '/alerts'] as $u) {
            $html = $this->as($member)->get($u)->assertOk()->getContent();
            foreach (['SECRET', 'HIDDEN-WORK', 'BEE-REQUEST', 'Bee site', 'Under review'] as $no) {
                $this->assertStringNotContainsString($no, $html, "$u shows $no");
            }
        }
        $this->as($member)->get("/portal/work/{$shown->id}")->assertSee('Hello client')->assertSee('Planned');
        $this->as($member)->get('/portal')->assertSee('0 of 1 done'); // the hidden task isn't counted
        foreach (["/portal/work/{$hidden->id}", "/portal/projects/{$pb->id}", "/portal/requests/{$theirs->id}", '/files/'.Attachment::first()->id] as $u) {
            $this->as($member)->get($u)->assertNotFound();
        }
        $pa->update(['status' => 'planning']);
        $this->as($member)->get("/portal/projects/{$pa->id}")->assertNotFound();
        $this->as($member)->get("/portal/work/{$shown->id}")->assertNotFound();
        $this->as($member)->get('/portal/people')->assertForbidden();
    }

    public function test_a_client_raises_a_request_and_follows_it(): void
    {
        extract($this->s);
        $send = ['type' => 'bug', 'title' => 'Form is broken', 'description' => 'Nothing happens', 'severity' => 0, 'project_id' => $pa->id];
        $this->as($member)->post('/portal/requests', ['type' => 'scope'] + $send)->assertSessionHasErrors('type');
        $this->as($member)->post('/portal/requests', ['project_id' => $pb->id] + $send)->assertSessionHasErrors('project_id');
        $this->as($member)->post('/portal/requests', $send + ['files' => [UploadedFile::fake()->create('x.exe', 5)]])->assertSessionHasErrors('files.0');
        $this->assertSame(0, Issue::count()); // a refused file must not leave half a request behind
        $this->as($member)->post('/portal/requests', $send + ['organization_id' => $b->id, 'status' => 'resolved', 'files' => [UploadedFile::fake()->create('shot.png', 5, 'image/png')]])->assertSessionHasNoErrors();
        $i = Issue::sole();
        $this->assertSame([$a->id, 'new', $member->id], [$i->organization_id, $i->status, $i->created_by]);
        $this->assertFalse($i->attachments()->sole()->is_internal);
        $this->assertSame(1, Alert::where('user_id', $manager->id)->where('is_urgent', true)->count());

        // We ask, they answer, and it comes back to us.
        $this->as($manager)->patch("/issues/{$i->id}", ['type' => 'bug', 'severity' => 0, 'status' => 'needs_info', 'project_id' => $pa->id])->assertSessionHasNoErrors();
        $this->as($admin)->get('/portal')->assertSee('We need more information');
        $this->as($member)->post("/issues/{$i->id}/comments", ['body' => 'On my phone', 'visibility' => 'internal']);
        $this->assertFalse($i->comments()->sole()->is_internal);
        $this->assertSame('triage', $i->fresh()->status);
        $this->as($other)->post("/issues/{$i->id}/comments", ['body' => 'x'])->assertNotFound();
        $this->as($other)->post("/tasks/{$shown->id}/files", ['files' => [UploadedFile::fake()->create('a.pdf', 1)]])->assertNotFound();

        $this->as($manager)->patch("/issues/{$i->id}", ['type' => 'bug', 'severity' => 0, 'status' => 'declined', 'note' => 'Out of scope', 'project_id' => $pa->id]);
        $this->as($member)->get("/portal/requests/{$i->id}")->assertSee('Not going ahead')->assertSee('Out of scope');
        $this->as($member)->get('/portal/requests?show=closed')->assertSee('Form is broken');
    }

    public function test_approvals(): void
    {
        extract($this->s);
        $ask = ['title' => 'Home page', 'message' => 'Please look', 'link' => 'https://example.test/x', 'then_status' => 'in_progress'];
        $this->as($worker)->post("/tasks/{$hidden->id}/approvals", $ask)->assertForbidden();
        $this->as($manager)->post("/tasks/{$hidden->id}/approvals", ['link' => 'javascript:alert(1)'] + $ask)->assertSessionHasErrorsIn('approval', 'link');
        $this->as($manager)->post("/tasks/{$hidden->id}/approvals", $ask)->assertSessionHasNoErrors();
        $ap = Approval::sole();
        $this->assertTrue($hidden->fresh()->client_visible);
        $this->assertSame('client_review', $hidden->fresh()->status);
        $this->as($manager)->post("/tasks/{$hidden->id}/approvals", $ask)->assertSessionHasErrors();
        $this->assertSame(2, Alert::where('type', 'approval_requested')->whereIn('user_id', [$admin->id, $member->id])->count());
        $this->as($manager)->get("/tasks/{$hidden->id}")->assertOk()->assertSee('They approved');

        $this->as($member)->get("/portal/approvals/{$ap->id}")->assertOk()->assertSee('Please look');
        $this->as($other)->get("/portal/approvals/{$ap->id}")->assertNotFound();
        $this->as($other)->post("/portal/approvals/{$ap->id}", ['answer' => 'approved'])->assertNotFound();
        $this->as($member)->post("/portal/approvals/{$ap->id}", ['answer' => 'changes'])->assertSessionHasErrors('words');
        $this->as($member)->post("/portal/approvals/{$ap->id}", ['answer' => 'clarify', 'words' => 'Which font?'])->assertSessionHasNoErrors();
        $this->assertSame(['clarify', 'client_review'], [$ap->fresh()->status, $hidden->fresh()->status]);
        $this->as($admin)->post("/portal/approvals/{$ap->id}", ['answer' => 'approved']);
        $this->assertSame(['approved', $admin->id, 'in_progress'], [$ap->fresh()->status, $ap->fresh()->decided_by, $hidden->fresh()->status]);
        $this->as($member)->post("/portal/approvals/{$ap->id}", ['answer' => 'changes', 'words' => 'x'])->assertSessionHasErrors('answer');
        $this->as($member)->get("/portal/approvals/{$ap->id}")->assertOk()->assertSee('Approved');

        // By phone, then withdrawn.
        $second = app(Approvals::class)->ask($shown->load('project.organization'), $ask, $manager);
        $this->as($manager)->post("/approvals/{$second->id}/answer", ['answer' => 'changes'])->assertSessionHasErrors('words');
        $this->as($manager)->post("/approvals/{$second->id}/answer", ['answer' => 'changes', 'words' => 'Dana called: bigger logo']);
        $this->assertSame('changes_requested', $shown->fresh()->status);
        $this->assertSame(0, $shown->comments()->count());
        $third = app(Approvals::class)->ask($shown->fresh()->load('project.organization'), $ask, $manager);
        $this->as($manager)->delete("/approvals/{$third->id}");
        $this->as($member)->get("/portal/approvals/{$third->id}")->assertOk()->assertSee('No longer needed');
        $internal = $this->makeTask($this->makeProject([$manager], null, 'Inside'), [], $manager);
        $this->as($manager)->post("/tasks/{$internal->id}/approvals", $ask)->assertSessionHasErrorsIn('approval', 'title');
    }

    public function test_client_sign_ins(): void
    {
        extract($this->s);
        $new = ['name' => 'New Person', 'email' => 'New@Client.test', 'role' => 'client_member'];
        $this->as($worker)->post("/clients/{$a->id}/people", $new)->assertForbidden();
        $this->as($member)->post('/portal/people', $new)->assertForbidden();
        $this->as($manager)->post("/clients/{$a->id}/people", ['role' => 'owner'] + $new)->assertSessionHasErrorsIn('person', 'role');
        $this->as($admin)->post('/portal/people', ['role' => 'admin', 'organization_id' => $b->id] + $new)->assertSessionHasErrorsIn('person', 'role');
        $password = $this->as($admin)->post('/portal/people', $new + ['organization_id' => $b->id])->assertSessionHasNoErrors()->getSession()->get('temp_password');
        $made = User::where('email', 'new@client.test')->sole();
        $this->assertSame([$a->id, true], [$made->organization_id, $made->must_change_password]);
        $this->as($admin)->get('/portal/people')->assertOk()->assertSee('New Person');
        $this->as($manager)->get("/clients/{$a->id}")->assertOk()->assertSee('New Person');
        auth()->logout();
        $this->post('/login', ['email' => $made->email, 'password' => $password]);
        $this->get('/portal')->assertRedirect('/password');

        // Nobody outside the company, no staff, and not yourself.
        foreach ([$other, $worker] as $x) {
            $this->as($admin)->patch("/portal/people/{$x->id}", ['role' => 'client_member', 'is_active' => 0])->assertNotFound();
            $this->as($admin)->post("/portal/people/{$x->id}/reset")->assertNotFound();
            $this->as($manager)->post("/clients/{$a->id}/people/{$x->id}/reset")->assertNotFound();
        }
        $this->as($admin)->patch("/portal/people/{$admin->id}", ['role' => 'client_member', 'is_active' => 1])->assertSessionHas('error');
        $this->as($admin)->patch("/portal/people/{$made->id}", ['role' => 'client_member', 'is_active' => 0]);
        $this->assertFalse($made->fresh()->is_active);
        $this->as($made->fresh())->get('/portal')->assertRedirect('/login');
        $this->assertSame(0, User::staff()->whereNotNull('organization_id')->count());
    }

    public function test_news_and_shared_reports(): void
    {
        extract($this->s);
        $this->as($worker)->post("/clients/{$a->id}/updates", ['body' => 'x'])->assertForbidden();
        $this->as($manager)->post("/clients/{$a->id}/updates", ['body' => 'Home page is done', 'project_id' => $pb->id])->assertNotFound();
        $this->as($manager)->post("/clients/{$a->id}/updates", ['body' => 'Home page is done', 'project_id' => $pa->id])->assertSessionHasNoErrors();
        $this->as($member)->get('/portal')->assertSee('Home page is done');
        $this->as($other)->get('/portal')->assertDontSee('Home page is done');
        $this->as($manager)->delete("/clients/{$a->id}/updates/".ClientUpdate::sole()->id);
        $this->as($member)->get('/portal')->assertDontSee('Home page is done');

        $this->as($manager)->get("/reports/client?client={$a->id}")->assertOk()->assertDontSee('HIDDEN-WORK');
        $this->as($manager)->post('/reports/client', ['client' => $a->id, 'from' => '2026-01-01', 'to' => '2026-01-31', 'note' => 'A good month'])->assertSessionHasNoErrors();
        $r = SavedReport::sole();
        $this->assertStringNotContainsString('HIDDEN-WORK', json_encode($r->data));
        $this->assertStringNotContainsString($worker->name, json_encode($r->data));
        $this->as($member)->get("/portal/reports/{$r->id}")->assertOk()->assertSee('A good month');
        $this->assertStringStartsWith('%PDF', $this->as($member)->get("/portal/reports/{$r->id}/pdf")->assertOk()->getContent());
        $this->as($other)->get("/portal/reports/{$r->id}")->assertNotFound();
        $this->as($other)->get("/portal/reports/{$r->id}/pdf")->assertNotFound();
    }
}
