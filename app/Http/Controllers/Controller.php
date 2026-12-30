<?php

namespace App\Http\Controllers;

use App\Models\Issue;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkGroup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Records are always looked up through visibleTo(), so an id from another project or client is simply "not found".
 */
abstract class Controller
{
    protected function me(): User
    {
        /** @var User */
        return Auth::user();
    }

    protected function project(int|string $id): Project
    {
        return Project::visibleTo($this->me())->findOrFail($id);
    }

    protected function task(int|string $id): Task
    {
        return Task::visibleTo($this->me())->with('project.organization', 'collaborators', 'assignee', 'reviewer')->findOrFail($id);
    }

    protected function issue(int|string $id): Issue
    {
        return Issue::visibleTo($this->me())->with('organization', 'project')->findOrFail($id);
    }

    /** Active employees, for "assign to" lists. */
    protected function people()
    {
        return User::staff()->active()->orderBy('name')->get();
    }

    protected function personRule(): array
    {
        return ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)->whereIn('role', array_keys(User::staffRoles()))];
    }

    /** People type "www.example.com". Adds the https:// they left out, so the field takes it. */
    protected function webAddress(Request $request, string $field): array
    {
        $v = $request->input($field);
        if (is_string($v) && trim($v) !== '' && ! preg_match('~^[a-z][a-z0-9+.-]*://~i', trim($v))) {
            $request->merge([$field => 'https://'.ltrim(trim($v), '/')]);
        }

        return ['nullable', 'url:http,https', 'max:500'];
    }

    /** For new tasks. TaskService makes sure it is one of the project's. */
    protected function serviceRule(): array
    {
        return ['nullable', Rule::in(array_keys(WorkGroup::names()))];
    }

    /** The group chosen in a page's filter, or null for any. */
    protected function service(): ?string
    {
        $service = request()->query('service');

        return is_string($service) && array_key_exists($service, WorkGroup::names()) ? $service : null;
    }
}
