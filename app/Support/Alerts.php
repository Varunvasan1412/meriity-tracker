<?php

namespace App\Support;

use App\Mail\Notice;
use App\Models\Alert;
use App\Models\Approval;
use App\Models\Comment;
use App\Models\Issue;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkEvent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Decides who hears about what. Every change already writes a WorkEvent, so this reads those: no controller has to
 * remember to tell anyone. Nobody is told about their own action, or about something they can't open.
 */
class Alerts
{
    public static function fromEvent(WorkEvent $e): void
    {
        try {
            $e->loadMissing('user', 'task.project', 'issue.project');
            if ($e->task) {
                self::aboutTask($e, $e->task);
            } elseif ($e->issue) {
                self::aboutIssue($e, $e->issue);
            }
        } catch (Throwable $x) {
            report($x); // the change itself is saved; a missed alert must not undo it
        }
    }

    private static function aboutTask(WorkEvent $e, Task $t): void
    {
        $who = $e->user?->name ?? 'Meriity Teams';
        $about = "{$t->ref()} {$t->title}";
        $due = $t->due_date ? ' Due '.Dates::due($t->due_date, true).'.' : '';
        $tell = fn (array $ids, string $title, ?string $body = null, bool $urgent = false) => self::send($e, $t, $ids, $title, $body, $urgent);
        $team = [$t->assignee_id, $t->reviewer_id, ...$t->collaborators()->pluck('users.id')->all()];

        $told = self::workFinished($e, $t);

        switch ($e->type) {
            case 'assignee':
                $tell([$e->meta['to'] ?? null], "$who gave you a task: {$t->title}", "{$t->project->name}. ".config("teams.priorities.{$t->priority}")." priority.$due", $t->priority === 0);
                $tell([$e->meta['from'] ?? null], "$who moved a task off your list: {$t->title}", $e->new_value ? "It's now with {$e->new_value}." : 'Nobody has it at the moment.');
                break;
            case 'reviewer':
                $tell([$e->meta['to'] ?? null], "$who asked you to review: {$t->title}", "You'll hear when it is ready for review.$due");
                break;
            case 'priority':
                $tell([$t->assignee_id], "{$t->title} is now ".mb_strtolower(config("teams.priorities.{$t->priority}")).' priority', $e->note ?? "Changed by $who.", $t->priority === 0);
                break;
            case 'due_date':
                $tell([$t->assignee_id], $t->due_date ? "{$t->title} is now due {$t->due_date->format('D j M')}" : "{$t->title} no longer has a due date", $e->note ?? "Changed by $who.");
                break;
            case 'status':
                match ($e->new_value) {
                    'under_review' => $tell([$t->reviewer_id], "Ready for your review: {$t->title}", "Sent by $who.$due"),
                    'changes_requested' => $tell([$t->assignee_id], "Changes requested: {$t->title}", $e->note ?? "By $who."),
                    'blocked' => $tell([$t->project->manager_id, $t->assignee_id], "Blocked: {$t->title}", $e->note),
                    'completed' => $tell(array_diff([$t->assignee_id, $t->created_by], $told), "Completed: {$t->title}", "By $who."),
                    default => null,
                };
                break;
            case 'deleted':
                $tell([$t->assignee_id], "$who deleted a task you had: {$t->title}");
                break;
            case 'comment':
                $words = Str::limit((string) Comment::find($e->meta['comment_id'] ?? 0)?->body, 240);
                $tell(self::talkers($t, [...$team, $t->created_by]), "$who commented on $about", $words);
                if ($e->new_value === 'client') {
                    self::toClient($e, $t, "$who commented on {$t->title}", $words);
                }
                break;
            case 'attachment':
                if ($e->user?->isClient() && isset($e->meta['count'])) {
                    $tell([$t->assignee_id, $t->project->manager_id], "$who sent ".self::files($e)." for {$t->title}", $e->new_value);
                }
                break;
            case 'approval_requested':
                self::toClient($e, $t, "Please approve: {$e->new_value}", $e->note, 'portal/approvals/'.($e->meta['approval_id'] ?? ''));
                break;
            case 'approval_decided':
                $label = config("teams.approval_statuses.{$e->new_value}");
                $asked = Approval::find($e->meta['approval_id'] ?? 0)?->requested_by;
                $tell([$asked, $t->assignee_id, $t->project->manager_id], "$who answered \"$label\" on {$t->title}", $e->note, $e->new_value !== 'approved');
                break;
        }
    }

    /**
     * The last open task of a request is done: ask its owner to check the work and resolve the request. Goes to someone
     * who may do that, even if they finished the task themselves. Returns who was told.
     */
    private static function workFinished(WorkEvent $e, Task $t): array
    {
        $done = ($e->type === 'status' && $e->new_value === 'completed') || $e->type === 'deleted';
        $i = $done && $t->issue_id ? Issue::workDone()->with('project')->find($t->issue_id) : null;
        if (! $i) {
            return [];
        }
        $can = User::staff()->active()->get()->filter(fn ($u) => $u->allows('assign') && Issue::visibleTo($u)->whereKey($i->id)->exists());
        $people = $can->where('id', $i->owner_id);
        $people = $people->isNotEmpty() ? $people : $can->where('id', $i->project?->manager_id);
        $people = $people->isNotEmpty() ? $people : $can;
        self::add($people, 'work_finished', "The work for \"{$i->title}\" is finished. Mark this request as resolved?", 'Check the work first. The request stays open until you mark it.', "issues/{$i->id}");

        return $people->pluck('id')->all();
    }

    private static function aboutIssue(WorkEvent $e, Issue $i): void
    {
        $who = $e->user?->name ?? 'Meriity Teams';
        $about = "{$i->ref()} {$i->title}";
        $tell = fn (array $ids, string $title, ?string $body = null, bool $urgent = false) => self::send($e, $i, $ids, $title, $body, $urgent);
        $handlers = fn () => $i->owner_id ? [$i->owner_id] : ($i->project?->manager_id ? [$i->project->manager_id] : User::staff()->active()->get()->filter->allows('all_projects')->pluck('id')->all());

        switch ($e->type) {
            case 'created':
                $i->loadMissing('organization');
                $tell($handlers(), "New from {$i->organization->name}: {$i->title}", config("teams.issue_types.{$i->type}").', '.mb_strtolower(config("teams.priorities.{$i->severity}")).' severity.', $i->severity === 0);
                break;
            case 'owner':
                $tell([$e->meta['to'] ?? null], "$who made you the owner of $about");
                break;
            case 'status':
                self::toClient($e, $i, "{$i->title}: ".mb_strtolower(config("teams.client_issue_statuses.{$e->new_value}")), $e->new_value === 'declined' ? $e->note : null);
                break;
            case 'attachment':
                if ($e->user?->isClient() && isset($e->meta['count']) && $i->created_at < now()->subMinute()) { // not the ones sent with a new request
                    $tell($handlers(), "$who sent ".self::files($e)." for $about", $e->new_value);
                }
                break;
            case 'comment':
                $words = Str::limit((string) Comment::find($e->meta['comment_id'] ?? 0)?->body, 240);
                $tell(self::talkers($i, $handlers()), "$who replied on $about", $words);
                if ($e->new_value === 'client') {
                    self::toClient($e, $i, "$who replied to: {$i->title}", $words);
                }
                break;
        }
    }

    private static function files(WorkEvent $e): string
    {
        return $e->meta['count'] === 1 ? 'a file' : "{$e->meta['count']} files";
    }

    /** Whoever is given, plus everyone who has already commented. */
    private static function talkers(Task|Issue $s, array $ids): array
    {
        return [...$ids, ...$s->comments()->whereNotNull('user_id')->pluck('user_id')->all()];
    }

    private static function send(WorkEvent $e, Task|Issue $s, array $ids, string $title, ?string $body, bool $urgent): void
    {
        $type = $s instanceof Task ? 'tasks' : 'issues';
        $people = User::staff()->active()->whereKey(array_diff(array_filter(array_unique($ids)), [$e->user_id]))->get()
            ->filter(fn ($u) => $e->type === 'deleted' || $s::visibleTo($u)->whereKey($s->id)->exists());
        self::add($people, $e->type, $title, $body, $e->type === 'deleted' ? "projects/{$s->project_id}" : "$type/{$s->id}", $urgent);
    }

    private static function toClient(WorkEvent $e, Task|Issue $s, string $title, ?string $body, ?string $path = null): void
    {
        $org = $s instanceof Issue ? $s->organization_id : $s->project->organization_id;
        if (! $org || ! config('teams.client_portal')) {
            return;
        }
        $people = User::where('organization_id', $org)->active()->whereKeyNot($e->user_id ?? 0)->get()
            ->filter(fn ($u) => $u->isClient() && $s::visibleTo($u)->whereKey($s->id)->exists());
        self::add($people, $e->type, $title, $body, $path ?? 'portal/'.($s instanceof Task ? 'work' : 'requests')."/{$s->id}");
    }

    /** @param iterable<User> $people */
    public static function add(iterable $people, string $type, string $title, ?string $body, string $path, bool $urgent = false): void
    {
        foreach ($people as $u) {
            Alert::create(['user_id' => $u->id, 'type' => $type, 'title' => Str::limit($title, 290), 'body' => $body ? Str::limit($body, 590) : null, 'path' => $path,
                'is_urgent' => $urgent, 'emailed_at' => $u->email_alerts ? null : now(), 'whatsapp_at' => $urgent && $u->whatsapp_alerts && $u->phone ? null : now()]);
        }
    }

    public static function mailIsOn(): bool
    {
        return config('mail.default') !== 'log';
    }

    /**
     * Emails what people haven't read yet, one email per person. Waits two minutes so a burst of changes arrives
     * together, and so anything already seen on screen isn't sent. Gives up on alerts older than a day.
     */
    public static function email(): int
    {
        if (! self::mailIsOn()) {
            return 0;
        }
        $sent = 0;
        $failed = [];
        $waiting = Alert::whereNull('emailed_at')->whereNull('read_at')->whereBetween('created_at', [now()->subDay(), now()->subMinutes(2)])->with('user')->orderBy('id')->limit(500)->get();
        foreach ($waiting->groupBy('user_id') as $alerts) {
            $user = $alerts->first()->user;
            if ($user?->is_active && $user->email_alerts) {
                $items = $alerts->take(15)->map(fn ($a) => ['title' => $a->title, 'body' => $a->body, 'url' => url($a->path)])->all();
                $more = $alerts->count() - 15;
                $mail = new Notice(
                    $alerts->count() === 1 ? $alerts->first()->title : $alerts->count().' updates in Meriity Teams',
                    'Hello '.Str::before($user->name, ' ').',', $items, $more > 0 ? "And $more more in the app." : null, $user->isClient());
                try {
                    Mail::to($user->email)->send($mail);
                    $sent++;
                } catch (Throwable $e) { // tried again next time; one bad address must not hold up the others
                    $failed[] = $e;
                    if (count($failed) === 3) {
                        break; // the mail server itself is down
                    }

                    continue;
                }
            }
            Alert::whereKey($alerts->pluck('id'))->update(['emailed_at' => now()]);
        }

        if ($failed) {
            throw $failed[0];
        }

        return $sent;
    }

    /** Urgent alerts only, to people who gave a number and asked for it. */
    public static function whatsApp(): int
    {
        if (! WhatsApp::isOn()) {
            return 0;
        }
        $sent = 0;
        foreach (Alert::where('is_urgent', true)->whereNull('whatsapp_at')->whereNull('read_at')->where('created_at', '>', now()->subHours(6))->with('user')->limit(50)->get() as $a) {
            $a->forceFill(['whatsapp_at' => now()])->save(); // marked first: a repeat message costs money
            if ($a->user?->is_active && $a->user->whatsapp_alerts && $a->user->phone && WhatsApp::send($a->user->phone, $a->title, url($a->path))) {
                $sent++;
            }
        }

        return $sent;
    }
}
