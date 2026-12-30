<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** Everything is stored in UTC. These show it, and decide what "today" is, in the team's time zone. */
class Dates
{
    public static function now(): Carbon
    {
        return Carbon::now(config('teams.timezone'));
    }

    public static function today(): string
    {
        return self::now()->toDateString();
    }

    public static function inDays(int $days): string
    {
        return self::now()->addDays($days)->toDateString();
    }

    /** Monday 00:00 in the team's time zone, as UTC, for comparing with stored timestamps. */
    public static function weekStart(): Carbon
    {
        return self::now()->startOfWeek(CarbonInterface::MONDAY)->utc();
    }

    /** "Today", "Tomorrow", "3 days late", "Fri 2 Jan". */
    public static function due(?CarbonInterface $date, bool $done = false): string
    {
        if (! $date) {
            return 'No date';
        }
        $days = (int) round((strtotime($date->format('Y-m-d').' UTC') - strtotime(self::today().' UTC')) / 86400);

        return match (true) {
            $done => $date->format('j M'),
            $days === -1 => '1 day late',
            $days < 0 => abs($days).' days late',
            $days === 0 => 'Today',
            $days === 1 => 'Tomorrow',
            $days < 7 => $date->format('D j M'),
            $date->format('Y') === self::now()->format('Y') => $date->format('j M'),
            default => $date->format('j M Y'),
        };
    }

    public static function stamp(?CarbonInterface $at): string
    {
        if (! $at) {
            return 'Never';
        }
        $local = $at->copy()->setTimezone(config('teams.timezone'));

        return match ($local->toDateString()) {
            self::today() => 'Today, '.$local->format('g:i a'),
            self::now()->subDay()->toDateString() => 'Yesterday, '.$local->format('g:i a'),
            default => $local->format('j M Y, g:i a'),
        };
    }
}
