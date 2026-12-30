<?php

namespace App\Support;

use App\Mail\Notice;
use App\Models\Issue;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** The morning email, and the reminder that a week's or month's report is ready. */
class Briefing
{
    /** Once a day per person, in the first 4 hours after the briefing hour, on the team's working days. */
    public function morning(): int
    {
        $now = Dates::now();
        $hour = config('teams.briefing_hour');
        if (! Alerts::mailIsOn() || ! in_array($now->isoWeekday(), config('teams.briefing_days'), true) || $now->hour < $hour || $now->hour >= $hour + 4) {
            return 0;
        }
        $sent = 0;
        $due = User::staff()->active()->where('email_alerts', true)->where('must_change_password', false)
            ->where(fn ($q) => $q->whereNull('briefed_on')->orWhere('briefed_on', '<', $now->toDateString()))->orderBy('id')->limit(40)->get();
        foreach ($due as $u) {
            // Marked first: if the mail server fails half way, nobody gets the same email twice.
            $u->forceFill(['briefed_on' => $now->toDateString()])->save();
            if ($mail = $this->letter($u)) {
                Mail::to($u->email)->send($mail);
                $sent++;
            }
        }

        return $sent;
    }

    /** Null when there is nothing worth an email. */
    public function letter(User $u): ?Notice
    {
        $day = new MyDay($u);
        $items = $day->focus->take(5)->map(fn ($t) => ['title' => $t->title, 'body' => implode('. ', array_filter([$t->smart['why'], $t->project->name])), 'url' => route('tasks.show', $t->id)])->values()->all();
        $reviews = Task::visibleTo($u)->live()->where('reviewer_id', $u->id)->where('status', 'under_review')->count();
        if ($reviews) {
            $items[] = ['title' => $reviews === 1 ? '1 task is waiting for your review' : "$reviews tasks are waiting for your review", 'url' => route('my-day')];
        }
        if ($u->allows('assign')) {
            $overdue = Task::visibleTo($u)->live()->open()->where('due_date', '<', Dates::today())->count();
            $new = Issue::visibleTo($u)->open()->whereNull('acknowledged_at')->count();
            $facts = array_filter([$overdue ? "$overdue overdue" : null, $new ? $new.' new '.Str::plural('request', $new) : null]);
            if ($facts) {
                $items[] = ['title' => 'Across your projects: '.implode(', ', $facts), 'url' => route('overview')];
            }
        }

        return $items ? new Notice('Your day, '.Dates::now()->format('D j M'), 'Good morning '.Str::before($u->name, ' ').'. '.($day->must ? 'Here is what to do first.' : 'Nothing is urgent. Here is what is next.'), $items) : null;
    }

    /** On Monday for last week, and on the 1st for last month, tells leads and managers that the report is ready. */
    public function reports(): int
    {
        $now = Dates::now();
        if ($now->hour < config('teams.briefing_hour')) {
            return 0;
        }
        $n = 0;
        foreach (['weekly' => $now->isoWeekday() === 1, 'monthly' => $now->day === 1] as $kind => $today) {
            if (! $today || State::get("report.$kind") === $now->toDateString()) {
                continue;
            }
            State::set("report.$kind", $now->toDateString());
            $people = User::staff()->active()->get()->filter->allows('assign');
            Alerts::add($people, 'report', $kind === 'weekly' ? "Last week's report is ready" : 'The report for '.$now->copy()->subMonthNoOverflow()->format('F').' is ready', 'What was finished, what is late and what comes next.', 'reports?period='.($kind === 'weekly' ? 'last_week' : 'last_month'));
            $n += $people->count();
        }

        return $n;
    }
}
