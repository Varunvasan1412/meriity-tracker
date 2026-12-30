<?php

namespace App\Support;

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * How booked people are for the next 7 days, in hours: what is left of the estimate on open work that is late, due by
 * then or already started. Work waiting for a review, a client or something else doesn't count. A task without an
 * estimate counts as a fixed number of hours, and the page says how many of those there are.
 */
class Workload
{
    /** @return array<int, array{hours: float, capacity: float, percent: int, level: string, label: string, guessed: int, tasks: int}> */
    public static function of(Collection $people): array
    {
        $c = config('teams.workload');
        $tasks = Task::open()->live()->whereIn('assignee_id', $people->pluck('id'))->whereIn('status', ['ready', 'in_progress', 'changes_requested'])
            ->where(fn ($q) => $q->where('due_date', '<=', Dates::inDays(7))->orWhere(fn ($w) => $w->whereNull('due_date')->whereIn('status', ['in_progress', 'changes_requested'])))
            ->get(['id', 'assignee_id', 'estimate_hours', 'actual_hours'])->groupBy('assignee_id');
        $out = [];
        foreach ($people as $u) {
            $own = $tasks->get($u->id, collect());
            $hours = $own->sum(fn ($t) => $t->estimate_hours === null ? $c['no_estimate_hours'] : max((float) $t->estimate_hours - (float) $t->actual_hours, 0.25));
            $capacity = max((float) $u->weekly_hours, 0);
            $percent = $capacity > 0 ? (int) round($hours / $capacity * 100) : ($hours > 0 ? 999 : 0);
            [$level, $label] = match (true) {
                $percent > 100 => ['risk', 'Overbooked'],
                $percent >= $c['high'] => ['watch', 'High workload'],
                default => ['good', 'Has room'],
            };
            $out[$u->id] = ['hours' => round($hours, 1), 'capacity' => $capacity, 'percent' => $percent, 'level' => $level, 'label' => $label, 'guessed' => $own->whereNull('estimate_hours')->count(), 'tasks' => $own->count()];
        }

        return $out;
    }

    /** A line for the manager when giving someone work fills their week. Null when there is nothing to say. */
    public static function warning(?User $person): ?string
    {
        if (! $person) {
            return null;
        }
        $w = self::of(collect([$person]))[$person->id];

        return $w['percent'] > 100 ? "{$person->name} now has {$w['hours']} hours of work for the next 7 days and {$w['capacity']} available." : null;
    }

    /**
     * Who could take this task: people on the project with room this week, preferring those who have finished the same
     * kind of work. Returns [user, reason] or null. A manager still makes the assignment.
     */
    public static function suggest(Task $t, Collection $members, array $load, array $experience): ?array
    {
        $fit = $members->filter(fn ($u) => isset($load[$u->id]) && $load[$u->id]['percent'] < config('teams.workload.high'))
            ->sortBy(fn ($u) => [-min($experience[$u->id][$t->category ?? ''] ?? 0, 3), $load[$u->id]['percent'], $u->name])->first();
        if (! $fit) {
            return null;
        }
        $done = $t->category ? ($experience[$fit->id][$t->category] ?? 0) : 0;

        return [$fit, "{$load[$fit->id]['percent']}% booked".($done ? ", finished $done ".mb_strtolower(config("teams.categories.{$t->category}")).' '.($done === 1 ? 'task' : 'tasks') : '')];
    }
}
