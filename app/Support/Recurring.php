<?php

namespace App\Support;

use App\Models\Project;
use App\Models\RecurringRule;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Turns recurring work into tasks when its day comes. Safe to run as often as you like. */
class Recurring
{
    public function __construct(private TaskService $tasks) {}

    public function run(): int
    {
        $made = 0;
        foreach (RecurringRule::where('is_active', true)->where('next_on', '<=', Dates::today())->pluck('id') as $id) {
            $made += DB::transaction(fn () => $this->one($id)) ? 1 : 0;
        }

        return $made;
    }

    private function one(int $id): bool
    {
        $rule = RecurringRule::whereKey($id)->where('is_active', true)->lockForUpdate()->with('project')->first();
        $today = Dates::today();
        if (! $rule || $rule->next_on->toDateString() > $today) {
            return false; // another run got here first
        }
        // After a gap (the job was off, or the project was on hold) make only the latest one, not a pile of old ones.
        $on = $rule->next_on->toDateString();
        while (($next = $rule->after($on)) <= $today) {
            $on = $next;
        }
        $rule->update(['next_on' => $next]);
        if ($rule->project->status !== 'active' || Task::withTrashed()->where('recurring_rule_id', $rule->id)->where('recurring_on', $on)->exists()) {
            return false;
        }
        $active = User::staff()->active()->whereKey(array_filter([$rule->assignee_id, $rule->reviewer_id]))->pluck('id')->all();
        $this->tasks->create($rule->project, [
            'title' => $rule->title, 'description' => $rule->description, 'category' => $rule->category, 'service' => $rule->service, 'priority' => $rule->priority,
            'assignee_id' => in_array($rule->assignee_id, $active, true) ? $rule->assignee_id : null,
            'reviewer_id' => in_array($rule->reviewer_id, $active, true) ? $rule->reviewer_id : null,
            'estimate_hours' => $rule->estimate_hours, 'client_visible' => $rule->client_visible,
            'due_date' => date('Y-m-d', strtotime("$on +{$rule->due_days} days")),
            'recurring_rule_id' => $rule->id, 'recurring_on' => $on,
        ], null);

        return true;
    }

    /** The usual repeating work for each of the project's services: unassigned, starting next Monday or on the 1st. */
    public function addStandard(Project $project, User $by): int
    {
        $have = RecurringRule::where('project_id', $project->id)->get(['title', 'service'])->map(fn ($r) => "{$r->service}: {$r->title}")->all();
        $n = 0;
        foreach ($project->services as $service) {
            foreach (config("teams.services.$service.recurring", []) as [$title, $category, $frequency, $days]) {
                if (in_array("$service: $title", $have, true)) {
                    continue;
                }
                $weekly = isset(config("teams.frequencies.$frequency")['days']);
                RecurringRule::create(['project_id' => $project->id, 'title' => $title, 'category' => $category, 'service' => $service, 'frequency' => $frequency, 'due_days' => $days, 'created_by' => $by->id,
                    'next_on' => $weekly ? Dates::now()->next(1)->toDateString() : Dates::now()->startOfMonth()->addMonth()->toDateString(), 'month_day' => $weekly ? null : 1]);
                $n++;
            }
        }

        return $n;
    }
}
