<?php

namespace App\Support;

use Illuminate\Support\Collection;

/** Places a project's dated tasks on one scale, as positions from 0 to 1000 for the drawing. */
class Timeline
{
    /** @return array{from: string, to: string, today: ?int, weeks: list<array{int, string}>, bars: list<array{task: \App\Models\Task, x: int, w: int}>} */
    public static function rows(Collection $tasks): array
    {
        $day = fn (string $d) => (int) (strtotime("$d UTC") / 86400);
        // A task without a start date is drawn from the day it was created.
        $start = fn ($t) => min(($t->start_date ?? $t->created_at->copy()->setTimezone(config('teams.timezone')))->format('Y-m-d'), $t->due_date->format('Y-m-d'));
        $today = Dates::today();
        $from = $day(min($tasks->map($start)->push($today)->all())) - 1;
        $to = $day(max($tasks->map(fn ($t) => $t->due_date->format('Y-m-d'))->push($today)->all())) + 2;
        $from = max($from, $to - 240); // very old tasks would squash everything else
        $span = max($to - $from, 14);
        $at = fn (int $d) => max(0, min(1000, (int) round(($d - $from) / $span * 1000)));
        $weeks = [];
        $step = max(7, (int) ceil($span / 8 / 7) * 7);
        for ($d = $from + (4 - $from % 7 + 7) % 7; $d < $from + $span; $d += $step) { // day 4 after 1 Jan 1970 was a Monday
            $weeks[] = [$at($d), gmdate('j M', $d * 86400)];
        }

        return [
            'from' => gmdate('j M', $from * 86400), 'to' => gmdate('j M', $to * 86400), 'today' => $at($day($today)), 'weeks' => $weeks,
            'bars' => $tasks->map(fn ($t) => ['task' => $t, 'x' => $x = $at($day($start($t))), 'w' => max(8, $at($day($t->due_date->format('Y-m-d')) + 1) - $x)])->values()->all(),
        ];
    }
}
