<?php

namespace App\Support;

use App\Models\Task;
use Illuminate\Support\Collection;

/**
 * Suggests what to do first. Points come from config/teams.php ("smart_priority") and every suggestion says why.
 * It only suggests: people can put their day in their own order, and nothing here changes a task.
 */
class Priority
{
    /** [points, the two strongest reasons]. Uses the project.organization and dependents relations. */
    public static function score(Task $t): array
    {
        $p = config('teams.smart_priority');
        $why = [];
        $add = function (int $points, string $reason) use (&$why) {
            if ($points > 0) {
                $why[$reason] = $points;
            }
        };
        $add($p['priority'][$t->priority] ?? 0, config("teams.priorities.{$t->priority}").' priority');
        if ($t->due_date) {
            $days = (int) round((strtotime($t->due_date->format('Y-m-d').' UTC') - strtotime(Dates::today().' UTC')) / 86400);
            foreach ($p['due'] as $within => $points) {
                if ($days <= $within) {
                    $add($points, $days < 0 ? 'overdue' : ($days === 0 ? 'due today' : ($days === 1 ? 'due tomorrow' : "due in $days days")));
                    break;
                }
            }
        }
        $blocking = $t->dependents->where('status', '<>', 'completed')->count();
        $add(min($blocking * $p['blocks_each'], $p['blocks_max']), $blocking === 1 ? 'another task is waiting for it' : "$blocking tasks are waiting for it");
        $add($t->status === 'changes_requested' ? $p['changes_requested'] : 0, 'changes were requested');
        $add($t->status === 'in_progress' ? $p['started'] : 0, 'already started');
        $add($t->issue_id ? $p['client_issue'] : 0, 'a client raised it');
        $add($t->project->organization?->is_key ? $p['key_client'] : 0, 'key client');
        $add($t->estimate_hours && $t->estimate_hours <= 1 ? $p['quick'] : 0, 'quick to finish');
        arsort($why);
        $reasons = array_diff(array_keys($why), ['Normal priority', 'Low priority']);

        return [array_sum($why), ucfirst(implode(', ', array_slice($reasons, 0, 2)))];
    }

    /** Your own order for today first, then the suggested order. Sets ->why on each task. */
    public static function sort(Collection $tasks): Collection
    {
        $today = Dates::today();

        return $tasks->each(function ($t) {
            [$points, $why] = self::score($t);
            $t->setRelation('smart', collect(['points' => $points, 'why' => $why]));
        })->sortBy(fn ($t) => [$t->focus_on?->format('Y-m-d') === $today ? $t->focus_rank : 9999, -$t->smart['points'], $t->due_date?->format('Y-m-d') ?? '9999', $t->id])->values();
    }
}
