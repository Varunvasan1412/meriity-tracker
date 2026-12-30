<?php

namespace App\Support;

use App\Models\Approval;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Answers a client who asks where their work stands: what is done, what we're on now, when it will be finished.
 * The team sees the reasons and names. message() uses only what the client may see, as in the portal and the client
 * report, and gives a finish date only when there is one and nothing says it will be missed.
 */
class Standing
{
    /** @param Collection<int, Project> $projects the client's projects this person can open, from withCounts() */
    public static function of(User $me, Organization $client, Collection $projects): array
    {
        $shown = $projects->whereIn('status', ['active', 'offboarding', 'on_hold'])->filter->isShownToClient();
        $shown = ($shown->isEmpty() ? $projects->where('status', 'closed') : $shown)->values();
        $tasks = Task::visibleTo($me)->whereIn('project_id', $shown->modelKeys())->with('assignee')
            ->orderByRaw('due_date IS NULL')->orderBy('due_date')->orderBy('priority')->orderBy('id')->get()->groupBy('project_id');
        $doing = fn (Task $t) => config("teams.client_task_statuses.{$t->status}") === 'In progress';

        $rows = $shown->map(function (Project $p) use ($tasks, $doing) {
            $all = $tasks->get($p->id, collect());
            $theirs = $all->where('client_visible', true);
            [$level, $label, $why] = $p->health();
            $late = $p->due_date && $p->due_date->format('Y-m-d') < Dates::today();

            return [
                'project' => $p, 'level' => $level, 'label' => $label, 'why' => $why,
                'done' => $theirs->where('status', 'completed')->count(), 'total' => $theirs->count(),
                'now' => $theirs->filter($doing)->values(), 'next' => $theirs->where('status', 'ready')->values(),
                'internal' => $all->where('client_visible', false)->filter($doing)->count(),
                'finish' => match (true) {
                    $p->status === 'closed' => 'finished', $p->status === 'on_hold' => 'on_hold', ! $p->due_date => 'none',
                    $late, $level === 'risk', $p->overdue_count > 0 => 'unsure', default => 'date',
                },
            ];
        })->all();

        $needs = Approval::visibleTo($me)->open()->whereIn('project_id', $shown->modelKeys())->where('organization_id', $client->id)->oldest('id')->pluck('title')->map(fn ($t) => "your approval of \"$t\"")
            ->concat($client->issues()->visibleTo($me)->where('status', 'needs_info')->where(fn ($q) => $q->whereNull('project_id')->orWhereIn('project_id', $shown->modelKeys()))->oldest('id')->pluck('title')->map(fn ($t) => "more information about \"$t\""))->all();

        return ['rows' => $rows, 'message' => $rows ? self::message($me, $client, $rows, $needs) : '', 'only' => Report::only($me, $client), 'planning' => $projects->where('phase', 'onboarding')->count()];
    }

    /** Plain text, so it reads the same in an email and in WhatsApp. */
    private static function message(User $me, Organization $client, array $rows, array $needs): string
    {
        $parts = ['Hello'.($client->contact_name ? " {$client->contact_name}" : '').",\n\nHere is where ".(count($rows) === 1 ? $rows[0]['project']->name.' stands' : 'your projects stand').' today, '.Dates::now()->format('j F Y').'.'];
        foreach ($rows as $r) {
            $lines = count($rows) > 1 ? [$r['project']->name] : [];
            if ($r['total'] && $r['finish'] !== 'finished') {
                $lines[] = "Done so far: {$r['done']} of {$r['total']} ".($r['total'] === 1 ? 'piece' : 'pieces').' of work.';
            }
            if (! in_array($r['finish'], ['finished', 'on_hold'], true)) {
                if ($r['now']->isNotEmpty()) {
                    $lines[] = 'Working on now: '.self::names($r['now']).'.';
                }
                if ($r['next']->isNotEmpty()) {
                    $lines[] = 'Coming next: '.self::names($r['next'], 2).'.';
                }
            }
            $lines[] = match ($r['finish']) {
                'finished' => 'Status: finished.',
                'on_hold' => 'Status: on hold for now.',
                'none' => 'Finish date: not set yet. We will tell you as soon as it is.',
                'unsure' => 'Finish date: we are checking it and will confirm it with you.',
                default => 'Finish date: we are planning for '.$r['project']->due_date->format('j F Y').'.',
            };
            $parts[] = implode("\n", $lines);
        }
        if ($needs) {
            $parts[] = "What we need from you:\n".implode("\n", array_map(fn ($n) => "- $n", array_slice($needs, 0, 6))).(count($needs) > 6 ? "\n- and ".(count($needs) - 6).' more' : '');
        }

        return implode("\n\n", $parts)."\n\nThank you,\n{$me->name}, Meriity";
    }

    private static function names(Collection $tasks, int $max = 4): string
    {
        $names = $tasks->take($max)->map(fn (Task $t) => rtrim($t->title, '. '));

        return $tasks->count() > $max ? $names->join(', ').' and '.($tasks->count() - $max).' more' : $names->join(', ', ' and ');
    }
}
