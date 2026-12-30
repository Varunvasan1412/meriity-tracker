<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Turns a few lines of notes into task drafts without any outside service: names, dates, urgency, hours and the project.
 * It only drafts. A person checks every one before a task exists.
 */
class Notes
{
    /** Openings that look like "Project: …" or "Name to …" but name nothing. */
    private const NOT_A_PROJECT = ['note', 'notes', 'todo', 'to do', 'to-do', 'task', 'action', 'reminder', 'remember', 'urgent', 'important', 'asap', 'next', 'high priority', 'low priority', 'critical', 'today', 'tomorrow', 'fyi', 'idea', 'http', 'https'];

    private const NOT_A_PERSON = ['i', 'we', 'you', 'they', 'he', 'she', 'it', 'this', 'that', 'need', 'needs', 'want', 'have', 'has', 'remember', 'try', 'client', 'customer', 'team', 'someone', 'everyone', 'talk', 'speak', 'reply', 'go', 'back', 'due', 'ready', 'how', 'what', 'who'];

    private const DAYS = ['monday' => 1, 'tuesday' => 2, 'wednesday' => 3, 'thursday' => 4, 'friday' => 5, 'saturday' => 6, 'sunday' => 7,
        'mon' => 1, 'tue' => 2, 'tues' => 2, 'wed' => 3, 'thu' => 4, 'thurs' => 4, 'fri' => 5, 'sat' => 6, 'sun' => 7];

    private const MONTH = '(jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec)[a-z]*';

    /** @return array<int, array{title: string, description: ?string, project_id: ?int, assignee_id: ?int, priority: int, due_date: ?string, estimate_hours: ?float, unknown_project: ?string, named: ?string}> */
    public static function read(string $text, User $me, Collection $projects, Collection $people, ?int $projectId): array
    {
        $lines = array_values(array_filter(array_map(fn ($l) => trim(preg_replace('/^\s*(?:[-*•·–]|\d{1,2}[.)]|\[[ x]?\])\s*/u', '', $l)), preg_split('/\R/u', $text))));
        if (count($lines) === 1) {
            $lines = preg_split('/(?<=[.!?;])\s+(?=\p{Lu})/u', $lines[0]);
        }
        $out = [];
        foreach (array_slice($lines, 0, 40) as $line) {
            if (str_ends_with($line, ':') || mb_strlen($line) < 3) {
                continue; // a heading, not something to do
            }
            $out[] = self::line($line, $me, $projects, $people, $projectId);
        }

        return $out;
    }

    private static function line(string $line, User $me, Collection $projects, Collection $people, ?int $projectId): array
    {
        [$due, $rest] = self::date($line);
        $priority = 2;
        foreach ([['/[,(]?\s*\b(?:urgent(?:ly)?|asap|critical|emergency|as soon as possible)\b\)?!*/iu', 0], ['/[,(]?\s*\b(?:high priority|important)\b\)?!*/iu', 1], ['/[,(]?\s*\b(?:low priority|when(?:ever)? you (?:can|have time)|no rush)\b\)?/iu', 3]] as [$find, $level]) {
            if (preg_match($find, $rest)) {
                $priority = $level;
                $rest = preg_replace($find, '', $rest);
                break;
            }
        }
        $hours = null;
        if (preg_match('/[,(]?\s*\b(\d{1,2}(?:\.\d+)?)\s?(?:h|hrs?|hours?)\b\)?/iu', $rest, $m)) {
            $hours = (float) $m[1];
            $rest = str_replace($m[0], '', $rest);
        }
        foreach ($projects->sortByDesc(fn ($p) => mb_strlen($p->name)) as $p) {
            foreach (array_filter([$p->name, $p->organization?->name]) as $name) {
                if (mb_stripos($line, $name) !== false && ($name === $p->name || $projects->where('organization_id', $p->organization_id)->count() === 1)) {
                    $projectId = $p->id;
                    $rest = preg_replace('/^\s*'.preg_quote($name, '/').'\s*[:\-–]\s*/iu', '', $rest); // "Mibike: check the stock"
                    break 2;
                }
            }
        }
        // "Mibike: …" that is none of the writer's projects or people. Decided from the line and their own lists alone, so
        // the answer is the same whether or not a project of that name exists somewhere they can't see.
        $unknown = null;
        $lead = '';
        if (preg_match('/^\s*([^:]{2,60}?)\s*:\s+/u', $rest, $m) && ! isset(self::DAYS[mb_strtolower($m[1])]) && ! in_array(mb_strtolower($m[1]), self::NOT_A_PROJECT, true)
            && ! $people->contains(fn ($u) => in_array(mb_strtolower($m[1]), [mb_strtolower($u->name), mb_strtolower(Str::before($u->name, ' '))], true))) {
            $unknown = $m[1];
            $projectId = null; // they named another one, so no project is a better guess
            $lead = $m[0]; // stays in the title, so nothing they wrote is lost
            $rest = mb_substr($rest, mb_strlen($lead));
        }
        $who = null;
        $named = null;
        foreach ($people as $u) {
            $first = Str::before($u->name, ' ');
            $same = $people->filter(fn ($x) => strcasecmp(Str::before($x->name, ' '), $first) === 0)->count();
            $name = '(?:'.preg_quote($u->name, '/').($same === 1 ? '|'.preg_quote($first, '/') : '').')';
            // "Ethan to fix…", "Ethan: fix…", "ask Ethan to fix…", "…(Ethan)", "… for Ethan", "@Ethan"
            foreach (["/^(?:(?:ask|get|tell)\s+)?@?$name\s*(?:[:\-–]|to\b|will\b|should\b|needs? to\b|must\b|can\b)\s*/iu", "/\s*[,(]?\s*(?:assign(?:ed)? to|for|by|with)\s+@?$name\)?(?=[\s.,;!]*$)/iu", "/\s*[(@]\s*@?$name\)?/iu"] as $find) {
                if (preg_match($find, $rest)) {
                    $who = $u->id;
                    $named = $u->name;
                    $rest = preg_replace($find, ' ', $rest, 1);
                    break 2;
                }
            }
        }
        if (! $who && preg_match('/^(?:(?:ask|get|tell)\s+)?@?(\p{Lu}[\p{L}\'’-]+(?:\s\p{Lu}[\p{L}\'’-]+)?)\s+(?:to|will|should|needs? to|must)\s/u', $rest, $m) && ! in_array(mb_strtolower(Str::before($m[1], ' ')), self::NOT_A_PERSON, true)) {
            $named = $m[1]; // nobody on the team
        }
        $title = trim(preg_replace(['/\s+/u', '/\s+([,.;!])/u', '/^(?:please|need to|needs to|we (?:need|have) to|i (?:need|have) to|to)\s+/iu'], [' ', '$1', ''], trim($rest)), " \t,.;-–");
        $title = $title !== '' ? $lead.Str::ucfirst($title) : Str::ucfirst($line);

        return [
            'title' => mb_substr($title, 0, 200), 'description' => mb_strlen($title) > 200 ? $line : null, 'project_id' => $projectId,
            'assignee_id' => $me->allows('assign') ? $who : $me->id, 'priority' => $priority, 'due_date' => $due, 'estimate_hours' => $hours,
            'unknown_project' => $unknown, 'named' => $named,
        ];
    }

    /** [Y-m-d or null, the line without the words that said when]. */
    private static function date(string $line): array
    {
        $now = Dates::now()->startOfDay();
        $lead = '[,(]?\s*\b(?:(?:due|by|on|before|until|due by|due on)\s+)?(?:the\s+)?';
        $days = implode('|', array_keys(self::DAYS));
        $soon = function (int $day, int $month, ?int $year) use ($now): ?Carbon {
            if (! checkdate($month, $day, $year ?? (int) $now->format('Y'))) {
                return null;
            }
            $d = $now->copy()->setDate($year ?? (int) $now->format('Y'), $month, $day);

            return $year === null && $d->lt($now->copy()->subDays(30)) ? $d->addYear() : $d;
        };
        $month = fn (string $m) => (int) date('n', strtotime('1 '.substr($m, 0, 3).' 2000'));
        $year = fn (?string $y) => $y ? (int) (strlen($y) === 2 ? "20$y" : $y) : null;
        $rules = [
            '(\d{4})-(\d{2})-(\d{2})\b' => fn ($m) => $soon((int) $m[3], (int) $m[2], (int) $m[1]),
            '(\d{1,2})(?:st|nd|rd|th)?\s+(?:of\s+)?'.self::MONTH.'(?:\s+(\d{4}))?\b' => fn ($m) => $soon((int) $m[1], $month($m[2]), $year($m[3] ?? null)),
            self::MONTH.'\s+(\d{1,2})(?:st|nd|rd|th)?(?:,?\s+(\d{4}))?\b' => fn ($m) => $soon((int) $m[2], $month($m[1]), $year($m[3] ?? null)),
            '(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?\b' => fn ($m) => $soon((int) $m[1], (int) $m[2], $year($m[3] ?? null)),
            'today\b|tonight\b|end of (?:the )?day\b|eod\b' => fn () => $now->copy(),
            '(?:tomorrow|tmrw?)\b' => fn () => $now->copy()->addDay(),
            'in (\d{1,2}) (day|week)s?\b' => fn ($m) => $now->copy()->addDays((int) $m[1] * (strtolower($m[2]) === 'week' ? 7 : 1)),
            'end of (?:the |this )?week\b|this week\b' => fn () => $now->copy()->isoWeekday() >= 5 ? $now->copy() : $now->copy()->next(5),
            'next week\b' => fn () => $now->copy()->next(1)->addDays(4),
            'end of (?:the |this )?month\b' => fn () => $now->copy()->endOfMonth(),
            "(next|this)?\s*($days)\b" => function ($m) use ($now) {
                $iso = self::DAYS[strtolower($m[2])];
                $d = $now->isoWeekday() === $iso ? $now->copy()->addWeek() : $now->copy()->next($iso % 7);

                // "next Friday" said on a Monday means the Friday of next week.
                return strtolower($m[1]) === 'next' && $d->isSameWeek($now) ? $d->addWeek() : $d;
            },
        ];
        foreach ($rules as $find => $make) {
            if (preg_match("/$lead(?:$find)\)?/iu", $line, $m) && ($d = $make($m))) {
                return [$d->toDateString(), str_replace($m[0], ' ', $line)];
            }
        }

        return [null, $line];
    }
}
