<?php

namespace App\Models;

use App\Support\Dates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    protected $fillable = ['organization_id', 'name', 'type', 'service', 'services', 'subgroups', 'status', 'phase', 'description', 'manager_id', 'start_date', 'due_date', 'created_by'];

    protected $casts = ['services' => 'array', 'subgroups' => 'array', 'start_date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d'];

    /** `services` is every group the project covers, by slug. `service` is the main one, always the first of them. */
    protected static function booted(): void
    {
        static::saving(function (self $p) {
            if (! $p->services || ($p->isDirty('service') && ! $p->isDirty('services'))) {
                $p->services = [$p->service ?? 'internal'];
            }
            $p->service = $p->services[0];
            // `phase` stays what it was while the project is on hold or archived.
            if (isset(config('teams.project_phases')[$p->status])) {
                $p->phase = $p->status;
            }
        });
    }

    /** The project's groups with their names, the main one first. */
    public function serviceLabels(): array
    {
        return collect($this->services)->mapWithKeys(fn ($s) => [$s => WorkGroup::label($s)])->all();
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_members')->orderBy('name');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class)->orderByDesc('id');
    }

    public function checks(): HasMany
    {
        return $this->hasMany(ProjectCheck::class)->orderBy('position')->orderBy('id');
    }

    /** 0 for Onboarding to 3 for Closed. */
    public function phaseNumber(): int
    {
        return (int) array_search($this->phase, array_keys(config('teams.project_phases')), true);
    }

    /** Moves it to another phase or puts it on hold: its own manager, and everyone who may manage projects. */
    public function canMove(User $user): bool
    {
        return ! $user->isClient() && ($user->allows('manage') || $this->manager_id === $user->id);
    }

    public function recurring(): HasMany
    {
        return $this->hasMany(RecurringRule::class)->orderBy('next_on')->orderBy('id');
    }

    /** The one rule for who can open a project. Every project, task, issue and file lookup goes through it. */
    public function scopeVisibleTo(Builder $q, User $user): void
    {
        if ($user->isClient()) {
            $q->where('projects.organization_id', $user->organization_id ?? 0)->shownToClient();
        } elseif (! $user->allows('all_projects')) {
            $q->where(fn ($w) => $w->where('projects.manager_id', $user->id)
                ->orWhereHas('members', fn ($m) => $m->whereKey($user->id)));
        }
    }

    /** Clients don't see a project before it is active, also when it is put on hold before that, or once it is archived. */
    public function scopeShownToClient(Builder $q): void
    {
        $q->where('projects.phase', '<>', 'onboarding')->where('projects.status', '<>', 'archived');
    }

    public function isShownToClient(): bool
    {
        return $this->phase !== 'onboarding' && $this->status !== 'archived';
    }

    /** Projects that cover this group, or all of them when none is given. Tasks have their own: Task::inService(). */
    public function scopeInService(Builder $q, ?string $service): void
    {
        $q->when($service, fn ($w) => $w->whereJsonContains('projects.services', $service));
    }

    public function scopeOpen(Builder $q): void
    {
        $q->whereIn('projects.status', ['onboarding', 'active', 'offboarding', 'on_hold']);
    }

    /** Adds the counts that health() and the progress bars use. */
    public function scopeWithCounts(Builder $q): void
    {
        $today = Dates::today();
        $q->withCount([
            'tasks',
            'tasks as done_count' => fn ($t) => $t->where('status', 'completed'),
            'tasks as overdue_count' => fn ($t) => $t->where('status', '<>', 'completed')->where('due_date', '<', $today),
            'tasks as urgent_overdue_count' => fn ($t) => $t->where('status', '<>', 'completed')->where('due_date', '<', $today)->where('priority', '<=', 1),
            'tasks as blocked_count' => fn ($t) => $t->where('status', 'blocked'),
            'issues as critical_issues_count' => fn ($i) => $i->open()->where('severity', 0),
            'approvals as slow_approvals_count' => fn ($a) => $a->open()->where('created_at', '<', now()->subDays(config('teams.health.slow_approval_days'))),
        ]);
    }

    public function progress(): int
    {
        return $this->tasks_count ? (int) round($this->done_count / $this->tasks_count * 100) : 0;
    }

    /**
     * [level, label, why, score, parts]. Needs withCounts(). Starts at 100 and takes points off by the rules in
     * config/teams.php; parts lists every rule that applied, so the number is always explained.
     */
    public function health(): array
    {
        if (in_array($this->status, ['closed', 'archived', 'on_hold'], true)) {
            return ['idle', config("teams.project_statuses.{$this->status}"), '', null, []];
        }
        $c = config('teams.health');
        $n = fn (int $count, string $what) => $count.' '.$what.($count === 1 ? '' : 's');
        $step = function (array $steps, int $value): int {
            $points = 0;
            foreach ($steps as $from => $p) {
                $points = $value >= $from ? $p : $points;
            }

            return $points;
        };
        $open = $this->tasks_count - $this->done_count;
        $parts = [];
        if ($this->due_date && $this->due_date->format('Y-m-d') < Dates::today() && ($open > 0 || $this->tasks_count === 0)) {
            $parts['The project is past its due date'] = $c['past_due'];
        }
        if ($this->urgent_overdue_count > 0) {
            $parts[$n($this->urgent_overdue_count, 'critical or high priority task').' overdue'] = $c['urgent_overdue'];
        }
        if ($normal = $this->overdue_count - $this->urgent_overdue_count) {
            $parts[$n($normal, $this->urgent_overdue_count ? 'other task' : 'task').' overdue'] = $step($c['overdue'], $normal);
        }
        if ($this->blocked_count > 0) {
            $parts[$n($this->blocked_count, 'task').' blocked'] = $step($c['blocked'], $this->blocked_count);
        }
        if ($this->critical_issues_count > 0) {
            $parts[$n($this->critical_issues_count, 'critical client request').' open'] = $step($c['critical_issue'], $this->critical_issues_count);
        }
        if ($this->slow_approvals_count > 0) {
            $parts[$n($this->slow_approvals_count, 'approval').' waiting more than '.$c['slow_approval_days'].' days'] = $step($c['slow_approval'], $this->slow_approvals_count);
        }
        if ($this->start_date && $this->due_date && $this->tasks_count) {
            $length = max(1, $this->start_date->diffInDays($this->due_date));
            $used = min(100, max(0, (int) round($this->start_date->diffInDays(Dates::today()) / $length * 100)));
            if ($points = $step($c['behind'], $used - $this->progress())) {
                $parts["$used% of the time used, {$this->progress()}% of the tasks done"] = $points;
            }
        }
        arsort($parts);
        $score = max(5, 100 - array_sum($parts));

        return match (true) {
            $score < $c['risk_below'] => ['risk', 'At risk', array_key_first($parts), $score, $parts],
            $score < $c['watch_below'] => ['watch', 'Needs attention', array_key_first($parts), $score, $parts],
            default => ['good', 'On track', 'Nothing overdue or blocked', $score, $parts],
        };
    }
}
