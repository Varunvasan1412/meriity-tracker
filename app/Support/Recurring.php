<?php

namespace App\Support;

use App\Models\RecurringRule;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Turns recurring work into tasks when its day comes. Safe to run as often as you like. */
class Recurring
{
    public function __construct(private TaskService $tasks) {}

    /** All projects, or one: work that starts today shouldn't have to wait for the next scheduled run. */
    public function run(?int $projectId = null): int
    {
        $made = 0;
        foreach (RecurringRule::where('is_active', true)->where('waiting', false)->when($projectId, fn ($q) => $q->where('project_id', $projectId))->where('next_on', '<=', Dates::today())->pluck('id') as $id) {
            $made += DB::transaction(fn () => $this->one($id)) ? 1 : 0;
        }

        return $made;
    }

    private function one(int $id): bool
    {
        $rule = RecurringRule::whereKey($id)->where('is_active', true)->where('waiting', false)->lockForUpdate()->with('project')->first();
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
        // Daily work that isn't finished is already on someone's list. A second copy every morning would only bury it.
        if ($rule->frequency === 'daily' && Task::where('recurring_rule_id', $rule->id)->open()->exists()) {
            return false;
        }
        $active = User::staff()->active()->whereKey(array_filter([$rule->assignee_id, $rule->reviewer_id]))->pluck('id')->all();
        $this->tasks->create($rule->project, [
            'title' => $rule->title, 'description' => $rule->description, 'category' => $rule->category, 'service' => $rule->service, 'priority' => $rule->priority,
            'assignee_id' => in_array($rule->assignee_id, $active, true) ? $rule->assignee_id : null,
            'reviewer_id' => in_array($rule->reviewer_id, $active, true) ? $rule->reviewer_id : null,
            'estimate_hours' => $rule->estimate_hours, 'client_visible' => $rule->client_visible,
            'due_date' => date('Y-m-d', strtotime("$on +{$rule->due_days} days")),
            'recurring_rule_id' => $rule->id, 'recurring_on' => $on, 'work_template_id' => $rule->work_template_id,
        ], null);

        return true;
    }
}
