<?php

namespace App\Support;

use App\Models\PhaseItem;
use App\Models\Project;
use App\Models\ProjectCheck;
use App\Models\RecurringRule;
use App\Models\User;
use App\Models\WorkEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Onboarding, Active, Offboarding, Closed. A project moves on when everything in the phase's checklist is ticked.
 * On hold and archived are not phases: the project keeps its phase and `status` says it is paused or put away.
 */
class Phases
{
    public function __construct(private Recurring $recurring) {}

    /** The groups whose lines a project gets: its own, and null, the general lines, when there is a client. */
    public static function groupsOf(Project $project): array
    {
        return [...$project->services, ...($project->organization_id ? [null] : [])];
    }

    /** The lines meant for the old type go, unless they were ticked, and the ones for the new type come in. */
    public static function changeType(Project $project, string $old, array $groups): void
    {
        foreach (PhaseItem::where('type', $old)->with('group')->get() as $i) {
            $project->checks()->whereNull('done_at')->where('phase', $i->phase)->where('service', $i->group?->slug)->where('title', $i->title)->delete();
        }
        self::addChecks($project, $groups, true);
    }

    /** Copies the master checklists into the project, from the phase it is in onwards. $typed: only lines for one type. */
    public static function addChecks(Project $project, array $groups, bool $typed = false): void
    {
        $ahead = array_slice(array_keys(config('teams.project_phases')), $project->phaseNumber());
        $items = PhaseItem::active()->whereIn('phase', $ahead)->where(fn ($q) => $q->where('type', $project->type)->when(! $typed, fn ($w) => $w->orWhereNull('type')))->with('group')->orderBy('position')->get();
        foreach ($items->filter(fn ($i) => in_array($i->group?->slug, $groups, true)) as $i) {
            $project->checks()->create(['phase' => $i->phase, 'service' => $i->group?->slug, 'title' => $i->title, 'position' => $i->position]);
        }
    }

    /** One phase on, or one back. $from is the phase on the person's screen, so a second click can't skip one. */
    public function move(Project $project, User $by, string $from, bool $back = false, ?string $reason = null): void
    {
        DB::transaction(function () use ($project, $by, $from, $back, $reason) {
            $this->lock($project);
            $phases = array_keys(config('teams.project_phases'));
            $to = $phases[$project->phaseNumber() + ($back ? -1 : 1)] ?? null;
            if ($project->phase !== $from || ! $to) {
                $this->refuse('The project has already moved. This page now shows where it is.');
            }
            if ($project->status !== $project->phase) {
                $this->refuse($project->status === 'archived' ? 'Bring the project back from the archive first.' : 'The project is on hold. Start it again first.');
            }
            $left = $back ? 0 : $project->checks()->where('phase', $project->phase)->whereNull('done_at')->count();
            if ($left && ! $by->allows('owners')) {
                $this->refuse('Tick everything in the checklist first. '.$left.' '.($left === 1 ? 'item is' : 'items are').' left. Only an owner can move on without them.');
            }
            if ($left && blank($reason)) {
                $this->refuse('Say why the project moves on with '.$left.' '.($left === 1 ? 'item' : 'items').' left.');
            }
            $project->update(['status' => $to]);
            $note = $left ? "$left left in the checklist: $reason" : null;
            WorkEvent::onProject($project, $by, 'phase', $from, $to, $note);
            Audit::log('project phase changed', $project->name, array_filter(['from' => $from, 'to' => $to, 'note' => $note]));
            $this->startWaiting($project);
        });
        $this->recurring->run($project->id);
    }

    /** On hold, running again, archived, or back from the archive. */
    public function state(Project $project, User $by, string $state): void
    {
        DB::transaction(function () use ($project, $by, $state) {
            $this->lock($project);
            $ok = match ($state) {
                'on_hold' => $project->status === $project->phase && $project->phase !== 'closed',
                'archived' => $project->status === 'closed',
                default => $project->status !== $project->phase,
            };
            if (! $ok) {
                $this->refuse('That has changed since you opened this page. It now shows how the project is.');
            }
            $old = $project->status;
            $project->update(['status' => $state === 'resume' ? $project->phase : $state]);
            WorkEvent::onProject($project, $by, 'project_state', $old, $project->status);
            $this->startWaiting($project);
        });
        $this->recurring->run($project->id);
    }

    public function tick(ProjectCheck $check, User $by, bool $done): void
    {
        DB::transaction(function () use ($check, $by, $done) {
            $project = $check->project;
            $this->lock($project);
            if ($check->phase !== $project->phase) {
                $this->refuse('Only the checklist of the phase the project is in can be changed.');
            }
            if ($check->refresh()->done_at ? $done : ! $done) {
                return; // someone else was first
            }
            $check->update(['done_at' => $done ? now() : null, 'done_by' => $done ? $by->id : null]);
            WorkEvent::onProject($project, $by, $done ? 'check' : 'uncheck', null, $check->title, null, ['phase' => $check->phase]);
        });
    }

    /** Work chosen before the project was running starts today. */
    private function startWaiting(Project $project): void
    {
        if ($project->status === 'active') {
            RecurringRule::where('project_id', $project->id)->where('waiting', true)->get()
                ->each(fn ($r) => $r->update(['waiting' => false] + RecurringRule::from($r->frequency, Dates::today())));
        }
    }

    private function lock(Project $project): void
    {
        Project::whereKey($project->id)->lockForUpdate()->value('id');
        $project->refresh();
    }

    private function refuse(string $why): never
    {
        throw ValidationException::withMessages(['phase' => $why]);
    }
}
