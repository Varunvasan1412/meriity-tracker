<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\RecurringRule;
use App\Rules\Day;
use App\Support\Recurring;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Work that repeats, on a project's Recurring tab. */
class RecurringController extends Controller
{
    public function store(Request $request, int $id): RedirectResponse
    {
        $project = $this->project($id);
        RecurringRule::create($this->validated($request, $project) + ['project_id' => $project->id, 'created_by' => $this->me()->id]);

        return $this->back($id, 'Added. The first task is created on its start date.');
    }

    public function update(Request $request, int $id, int $rule): RedirectResponse
    {
        $project = $this->project($id);
        RecurringRule::where('project_id', $id)->findOrFail($rule)->update($this->validated($request, $project));

        return $this->back($id, 'Saved. Tasks already created stay as they are.');
    }

    public function toggle(int $id, int $rule): RedirectResponse
    {
        $this->project($id);
        $r = RecurringRule::where('project_id', $id)->findOrFail($rule);
        $r->update(['is_active' => ! $r->is_active]);

        return $this->back($id, $r->is_active ? 'Running again.' : 'Paused. No new tasks until you start it again.');
    }

    public function destroy(int $id, int $rule): RedirectResponse
    {
        $this->project($id);
        RecurringRule::where('project_id', $id)->findOrFail($rule)->delete();

        return $this->back($id, 'Removed. Tasks already created stay.');
    }

    public function standard(int $id, Recurring $recurring): RedirectResponse
    {
        $n = $recurring->addStandard($this->project($id), $this->me());

        return $this->back($id, $n ? "$n added. Choose who does each one." : 'The usual work for this project is already here.');
    }

    private function back(int $id, string $message): RedirectResponse
    {
        return redirect()->route('projects.show', ['id' => $id, 'tab' => 'recurring'])->with('ok', $message);
    }

    private function validated(Request $request, Project $project): array
    {
        $d = $request->validateWithBag('recurring', [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:20000'],
            'category' => ['nullable', Rule::in(array_keys(config('teams.categories')))],
            'service' => ['sometimes', Rule::in($project->services)],
            'assignee_id' => $this->personRule(),
            'reviewer_id' => $this->personRule(),
            'priority' => ['required', Rule::in(array_keys(config('teams.priorities')))],
            'estimate_hours' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'frequency' => ['required', Rule::in(array_keys(config('teams.frequencies')))],
            'next_on' => ['required', new Day, 'after_or_equal:'.\App\Support\Dates::today()],
            'due_days' => ['required', 'integer', 'min:0', 'max:90'],
        ], ['next_on.after_or_equal' => 'The next date can\'t be in the past.'], ['next_on' => 'next date', 'due_days' => 'days to finish', 'assignee_id' => 'assignee', 'reviewer_id' => 'reviewer']);
        $monthly = isset(config("teams.frequencies.{$d['frequency']}")['months']);

        return $d + ['service' => $project->service, 'client_visible' => $request->boolean('client_visible'), 'month_day' => $monthly ? (int) substr($d['next_on'], 8) : null];
    }
}
