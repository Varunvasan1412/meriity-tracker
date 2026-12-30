<?php

namespace Tests;

use App\Models\Issue;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\TaskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    public const PASSWORD = 'Correct-Horse-42!';

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(); // the breached-password check
        config(['teams.timezone' => 'Australia/Melbourne', 'teams.client_portal' => false, 'teams.setup_key' => 'test-key']);
    }

    protected function at(string $local): void
    {
        Carbon::setTestNow(Carbon::parse($local, 'Australia/Melbourne')->utc());
    }

    protected function person(string $role = 'employee', array $with = []): User
    {
        static $n = 0;
        $n++;

        return User::create($with + ['name' => ucfirst($role)." $n", 'email' => "p$n@example.test", 'password' => self::PASSWORD, 'role' => $role, 'is_active' => true])->refresh();
    }

    protected function client(string $name = 'Client A'): Organization
    {
        return Organization::create(['name' => $name]);
    }

    protected function makeProject(array $members = [], ?Organization $client = null, string $name = 'Website'): Project
    {
        $p = Project::create(['name' => $name, 'organization_id' => $client?->id, 'service' => 'website', 'status' => 'active']);
        $p->members()->sync(collect($members)->pluck('id'));

        return $p;
    }

    protected function makeTask(Project $p, array $with = [], ?User $by = null): Task
    {
        return app(TaskService::class)->create($p, $with + ['title' => 'A task'], $by ?? $this->person('owner'));
    }

    protected function makeIssue(Organization $client, array $with = []): Issue
    {
        return Issue::create($with + ['organization_id' => $client->id, 'type' => 'bug', 'title' => 'Checkout broken', 'severity' => 1, 'status' => 'new'])->refresh();
    }

    /** Signed in the way the login page leaves you. */
    protected function as(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth.at' => time(), 'auth.seen' => time(), 'auth.version' => $user->session_version]);
    }
}
