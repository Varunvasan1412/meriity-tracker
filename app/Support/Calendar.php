<?php

namespace App\Support;

use App\Models\Task;
use App\Models\User;

/** A person's task due dates as a calendar file that Google, Outlook and Apple calendars can follow. Read-only. */
class Calendar
{
    public static function for(User $u): string
    {
        $tasks = Task::visibleTo($u)->live()->whereNotNull('due_date')->where('due_date', '>=', Dates::inDays(-60))->with('project')->orderBy('due_date')->limit(1000)
            ->where($u->isClient() ? fn ($q) => $q : fn ($q) => $q->where('assignee_id', $u->id)->orWhere('reviewer_id', $u->id))->get();
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'teams';
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Meriity//Teams//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:Meriity Teams', 'REFRESH-INTERVAL;VALUE=DURATION:PT1H', 'X-PUBLISHED-TTL:PT1H'];
        foreach ($tasks as $t) {
            $mine = $t->assignee_id === $u->id || $u->isClient();
            array_push($lines, 'BEGIN:VEVENT', "UID:task-{$t->id}@$host", 'DTSTAMP:'.$t->updated_at->utc()->format('Ymd\THis\Z'),
                'DTSTART;VALUE=DATE:'.$t->due_date->format('Ymd'), 'DTEND;VALUE=DATE:'.$t->due_date->copy()->addDay()->format('Ymd'),
                self::fold('SUMMARY:'.self::esc(($t->status === 'completed' ? 'Done: ' : ($mine ? '' : 'Review: ')).$t->title)),
                self::fold('DESCRIPTION:'.self::esc($t->project->name.($u->isClient() ? '' : "\n".config("teams.priorities.{$t->priority}").' priority, '.mb_strtolower(config("teams.task_statuses.{$t->status}"))))),
                self::fold('URL:'.($u->isClient() ? url("portal/work/{$t->id}") : url("tasks/{$t->id}"))), 'TRANSP:TRANSPARENT', 'END:VEVENT');
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", $lines)."\r\n";
    }

    private static function esc(string $v): string
    {
        return str_replace(["\r", "\n"], ['', '\n'], addcslashes($v, '\\;,'));
    }

    /** Lines longer than 75 bytes continue on the next line after a space, without cutting a letter in half. */
    private static function fold(string $line): string
    {
        $out = '';
        while (strlen($line) > 73) {
            $part = mb_strcut($line, 0, 73, 'UTF-8');
            $out .= $part."\r\n ";
            $line = substr($line, strlen($part));
        }

        return $out.$line;
    }
}
