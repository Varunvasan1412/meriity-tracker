<?php

namespace App\Support;

use App\Models\Project;
use App\Models\RecurringRule;
use App\Models\User;
use App\Models\WorkGroup;
use App\Models\WorkTemplate;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** The master list as the project form uses it: what can be picked, and what a pick adds to the project. */
class WorkList
{
    public function __construct(private TaskService $tasks) {}

    /**
     * Groups with their sub-groups and tasks. Each group and sub-group gets `types`: where it is offered. A group with
     * no tasks at all is offered in both. Groups the project already has are always there, even hidden ones.
     */
    public static function groups(?Project $project = null): Collection
    {
        $own = $project?->exists ? $project->services : [];

        return WorkGroup::with(['subgroups' => fn ($q) => $q->active(), 'subgroups.templates' => fn ($q) => $q->active()])
            ->where(fn ($q) => $q->active()->orWhereIn('slug', $own))->orderBy('position')->get()
            ->each(function ($g) use ($own) {
                $g->subgroups->each(fn ($s) => $s->types = $s->templates->pluck('type')->unique()->values()->all());
                $g->setRelation('subgroups', $g->subgroups->filter(fn ($s) => $s->types)->values());
                $types = $g->subgroups->flatMap(fn ($s) => $s->types)->unique()->values()->all();
                $g->types = $types && ! in_array($g->slug, $own, true) ? $types : array_keys(config('teams.project_types'));
            });
    }

    /**
     * Checks a choice from the form and returns the sub-groups that belong to it. A new group needs at least one
     * sub-group when it has any for this type; a group the project already had may stay as it is.
     */
    public static function check(string $type, array $services, array $subgroups, ?Project $project = null): array
    {
        $groups = self::groups($project)->keyBy('slug');
        $keep = [];
        foreach ($services as $slug) {
            $g = $groups[$slug];
            if (! in_array($type, $g->types, true)) {
                throw ValidationException::withMessages(['services' => "{$g->name} has no ".mb_strtolower(config("teams.project_types.$type")).' tasks. Take it off, or choose the other type.']);
            }
            $offered = $g->subgroups->filter(fn ($s) => in_array($type, $s->types, true));
            $picked = $offered->whereIn('id', $subgroups)->pluck('id')->all();
            if (! $picked && $offered->isNotEmpty() && ! in_array($slug, $project?->services ?? [], true)) {
                throw ValidationException::withMessages(['subgroups' => "Choose at least one sub-group of {$g->name}."]);
            }
            array_push($keep, ...$picked);
        }

        return $keep;
    }

    /** Ids of the master tasks this project already has. */
    public static function has(Project $project): array
    {
        return $project->exists ? $project->tasks()->whereNotNull('work_template_id')->pluck('work_template_id')
            ->merge($project->recurring()->whereNotNull('work_template_id')->pluck('work_template_id'))->unique()->values()->all() : [];
    }

    /**
     * Adds the ticked master tasks that fit the project's type and sub-groups and aren't in it yet. Recurring ones
     * become repeating work, the others go in the backlog. Nobody is assigned: a manager goes through the list first.
     */
    public function add(Project $project, array $templates, User $by): int
    {
        $list = WorkTemplate::active()->where('type', $project->type)->whereIn('subgroup_id', $project->subgroups ?? [])
            ->whereKey(array_diff($templates, self::has($project)))->with('subgroup.group')->orderBy('position')->get()
            ->filter(fn ($t) => in_array($t->subgroup->group->slug, $project->services, true));
        foreach ($list as $t) {
            $common = ['title' => $t->title, 'description' => $t->description, 'category' => $t->category, 'service' => $t->subgroup->group->slug, 'work_template_id' => $t->id];
            if ($project->type === 'recurring') {
                // Not active yet, or on hold: it waits, and starts on the day the project becomes active.
                RecurringRule::create($common + ['project_id' => $project->id, 'frequency' => $t->frequency, 'due_days' => $t->due_days, 'created_by' => $by->id,
                    'waiting' => $project->status !== 'active'] + RecurringRule::from($t->frequency, Dates::today()));
            } else {
                $this->tasks->create($project, $common + ['status' => 'backlog'], $by);
            }
        }

        return $list->count();
    }
}
