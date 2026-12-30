<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Work that repeats. App\Support\Recurring turns it into tasks. */
class RecurringRule extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['next_on' => 'date:Y-m-d', 'is_active' => 'boolean', 'waiting' => 'boolean', 'client_visible' => 'boolean', 'priority' => 'integer', 'due_days' => 'integer', 'month_day' => 'integer'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /** The dates of work that starts on this day: daily work on the first working day from then. */
    public static function from(string $frequency, string $day): array
    {
        $on = $frequency === 'daily' ? self::workDay(Carbon::parse($day)) : Carbon::parse($day);

        return ['next_on' => $on->toDateString(), 'month_day' => isset(config("teams.frequencies.$frequency")['months']) ? $on->day : null];
    }

    private static function workDay(Carbon $date): Carbon
    {
        for ($i = 0; $i < 7 && ! in_array($date->dayOfWeekIso, config('teams.work_days'), true); $i++) {
            $date->addDay();
        }

        return $date;
    }

    /** The date after $on. Monthly work set for the 31st falls on the last day of shorter months, then returns to the 31st. */
    public function after(string $on): string
    {
        $date = Carbon::parse($on);
        $step = config("teams.frequencies.{$this->frequency}");
        if ($this->frequency === 'daily') {
            return self::workDay($date->addDay())->toDateString();
        }
        if (isset($step['days'])) {
            return $date->addDays($step['days'])->toDateString();
        }
        $next = $date->copy()->startOfMonth()->addMonths($step['months']);

        return $next->day(min($this->month_day ?: $date->day, $next->daysInMonth))->toDateString();
    }
}
