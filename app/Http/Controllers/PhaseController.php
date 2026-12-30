<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\WorkEvent;
use App\Support\Phases;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** A project's phase and its checklists, on the Checklist tab. The rules are in App\Support\Phases. */
class PhaseController extends Controller
{
    public function __construct(private Phases $phases) {}

    /** Anyone in the project may tick. */
    public function tick(Request $request, int $id, int $check): RedirectResponse
    {
        $this->phases->tick($this->project($id)->checks()->findOrFail($check), $this->me(), $request->boolean('done'));

        return $this->back($id);
    }

    public function move(Request $request, int $id): RedirectResponse
    {
        $project = $this->movable($id);
        $d = $request->validate([
            'from' => ['required', Rule::in(array_keys(config('teams.project_phases')))],
            'back' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:400'],
        ]);
        $this->phases->move($project, $this->me(), $d['from'], $request->boolean('back'), $d['reason'] ?? null);

        return $this->back($id, 'The project is now in '.config("teams.project_phases.{$project->phase}").'.');
    }

    public function state(Request $request, int $id): RedirectResponse
    {
        $project = $this->movable($id);
        $d = $request->validate(['state' => ['required', 'in:on_hold,archived,resume']]);
        $this->phases->state($project, $this->me(), $d['state']);

        return $this->back($id, match ($project->status) {
            'on_hold' => 'On hold. No new recurring tasks until you start it again.',
            'archived' => 'Archived. You can find it under Projects, Archived.',
            default => 'The project is back in '.config("teams.project_phases.{$project->phase}").'.',
        });
    }

    /** One project's own checklist for one phase, all lines at once. An emptied line is removed. Owners only. */
    public function edit(Request $request, int $id): RedirectResponse
    {
        $project = $this->project($id);
        $d = $request->validateWithBag('checklist', [
            'phase' => ['required', Rule::in(array_keys(config('teams.project_phases')))],
            'items' => ['nullable', 'array'],
            'items.*' => ['nullable', 'string', 'max:200'],
            'new' => ['nullable', 'string', 'max:5000'],
        ], [], ['items.*' => 'line']);
        $new = array_values(array_filter(array_map(fn ($l) => mb_substr(trim($l), 0, 200), preg_split('/\R/', $d['new'] ?? ''))));
        DB::transaction(function () use ($project, $d, $new) {
            $changed = $new !== [];
            foreach ($project->checks()->where('phase', $d['phase'])->get() as $c) {
                if (! array_key_exists($c->id, $d['items'] ?? [])) {
                    continue; // added by someone else since this window was opened
                }
                $title = trim((string) $d['items'][$c->id]);
                if ($title === '') {
                    $c->delete();
                } elseif ($title !== $c->title) {
                    $c->update(['title' => $title]);
                } else {
                    continue;
                }
                $changed = true;
            }
            $last = (int) $project->checks()->max('position');
            foreach ($new as $i => $title) {
                $project->checks()->create(['phase' => $d['phase'], 'title' => $title, 'position' => $last + $i + 1]);
            }
            if ($changed) {
                WorkEvent::onProject($project, $this->me(), 'checklist', null, null, config("teams.project_phases.{$d['phase']}"));
            }
        });

        return $this->back($id, 'Checklist saved for this project.');
    }

    private function movable(int $id): Project
    {
        $project = $this->project($id);
        abort_unless($project->canMove($this->me()), 403, 'Only the project manager, an admin or an owner can do this.');

        return $project;
    }

    private function back(int $id, ?string $message = null): RedirectResponse
    {
        $to = redirect()->route('projects.show', ['id' => $id, 'tab' => 'checklist']);

        return $message ? $to->with('ok', $message) : $to;
    }
}
