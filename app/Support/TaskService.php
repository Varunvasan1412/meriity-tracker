<?php

namespace App\Support;

use App\Models\Approval;
use App\Models\Issue;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Every change to a task happens here, so every change is recorded and the same rules always apply. */
class TaskService
{
    /** Fields that are recorded one by one, with their event type. */
    private const TRACKED = [
        'title' => 'title', 'category' => 'category', 'service' => 'service', 'priority' => 'priority', 'start_date' => 'start_date',
        'due_date' => 'due_date', 'estimate_hours' => 'estimate', 'actual_hours' => 'actual',
    ];

    public function create(Project $project, array $data, ?User $by, ?Issue $issue = null): Task
    {
        return DB::transaction(function () use ($project, $data, $by, $issue) {
            $this->lockBoard($project->id);
            $task = new Task([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'category' => $data['category'] ?? null,
                // Always one of the project's groups; the main one unless another was chosen.
                'service' => in_array($data['service'] ?? null, $project->services, true) ? $data['service'] : $project->service,
                'priority' => (int) ($data['priority'] ?? 2),
                'assignee_id' => $data['assignee_id'] ?? null,
                'reviewer_id' => $data['reviewer_id'] ?? null,
                'status' => $data['status'] ?? 'ready',
                'start_date' => $data['start_date'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'estimate_hours' => $data['estimate_hours'] ?? null,
                'client_visible' => (bool) ($data['client_visible'] ?? false),
                'recurring_rule_id' => $data['recurring_rule_id'] ?? null,
                'recurring_on' => $data['recurring_on'] ?? null,
                'work_template_id' => $data['work_template_id'] ?? null,
            ]);
            $task->project_id = $project->id;
            $task->issue_id = $issue?->id;
            $task->created_by = $by?->id; // null when a recurring rule made it
            $task->assigned_at = $task->assignee_id ? now() : null;
            $task->save();
            $this->placeByPriority($task);
            $this->ensureMembers($project, [$task->assignee_id, $task->reviewer_id]);

            WorkEvent::record($task, $by, 'created', null, null, null, ['status' => $task->status, 'priority' => $task->priority]);
            if ($task->assignee_id) {
                WorkEvent::record($task, $by, 'assignee', null, $task->assignee->name, null, ['to' => $task->assignee_id]);
            }
            if ($issue) {
                WorkEvent::record($task, $by, 'from_issue', null, $issue->ref(), null, ['issue_id' => $issue->id]);
            }

            return $task;
        });
    }

    /** Edits the details. $note is the optional "why", kept with priority, date and assignee changes. */
    public function update(Task $task, array $data, User $by, ?string $note = null): void
    {
        DB::transaction(function () use ($task, $data, $by, $note) {
            $this->lockBoard($task->project_id);
            $priorityBefore = $task->priority;

            foreach (['assignee_id' => 'assignee', 'reviewer_id' => 'reviewer'] as $field => $type) {
                if (array_key_exists($field, $data) && (int) $data[$field] !== (int) $task->$field) {
                    $from = $task->$field;
                    $to = $data[$field] ?: null;
                    $names = User::whereKey(array_filter([$from, $to]))->pluck('name', 'id');
                    $task->$field = $to;
                    if ($field === 'assignee_id') {
                        $task->assigned_at = $to ? now() : null;
                    }
                    WorkEvent::record($task, $by, $type, $names[$from] ?? null, $names[$to] ?? null, $note, ['from' => $from, 'to' => $to]);
                }
            }

            foreach (self::TRACKED as $field => $type) {
                if (! array_key_exists($field, $data)) {
                    continue;
                }
                $old = $this->plain($task->$field);
                $new = $this->plain($data[$field]);
                if ($old !== $new) {
                    $task->$field = $data[$field] === '' ? null : $data[$field];
                    WorkEvent::record($task, $by, $type, $old, $new, in_array($type, ['priority', 'due_date', 'start_date'], true) ? $note : null);
                }
            }

            foreach (['description', 'evidence'] as $field) {
                if (! array_key_exists($field, $data)) {
                    continue;
                }
                $text = trim(str_replace("\r\n", "\n", (string) $data[$field])); // browsers send Windows line breaks
                if (trim(str_replace("\r\n", "\n", (string) $task->$field)) !== $text) {
                    $task->$field = $text === '' ? null : $text;
                    WorkEvent::record($task, $by, $field);
                }
            }

            if (array_key_exists('client_visible', $data) && (bool) $data['client_visible'] !== $task->client_visible) {
                $task->client_visible = (bool) $data['client_visible'];
                WorkEvent::record($task, $by, 'client_visible', null, $task->client_visible ? 'yes' : 'no');
            }
            $task->save();

            if (array_key_exists('collaborators', $data)) {
                $this->syncNames($task, 'collaborators', array_diff($data['collaborators'] ?? [], [$task->assignee_id]), $by, fn ($u) => $u->name);
            }
            if (array_key_exists('dependencies', $data)) {
                $ids = array_diff($data['dependencies'] ?? [], [$task->id]);
                $this->refuseLoops($task, $ids);
                $this->syncNames($task, 'dependencies', $ids, $by, fn ($t) => $t->ref());
            }
            $this->ensureMembers($task->project, [$task->assignee_id, $task->reviewer_id, ...($data['collaborators'] ?? [])]);

            // A new priority re-sorts this one card. Everyone else's manual order stays as it was.
            if ($task->priority !== $priorityBefore) {
                $this->placeByPriority($task);
            }
        });
    }

    /**
     * Moves a task to a status and, from the board, to a place in that column: before the card $beforeId, or last
     * when it is 0. Null means "place it by priority". $force skips the workflow rules: an approval request and the
     * client's answer decide the status themselves. True when this took back an open question to the client.
     */
    public function move(Task $task, string $status, User $by, ?int $beforeId = null, ?string $reason = null, ?string $note = null, bool $force = false): bool
    {
        return DB::transaction(function () use ($task, $status, $by, $beforeId, $reason, $note, $force) {
            $this->lockBoard($task->project_id);
            $task->refresh();
            $from = $task->status;

            if ($from === $status) {
                $sameBlock = $status !== 'blocked' || $reason === null || ($reason === $task->blocked_reason && (string) $note === (string) $task->blocked_note);
                if (! $sameBlock) {
                    $task->forceFill(['blocked_reason' => $reason, 'blocked_note' => $note])->save();
                    WorkEvent::record($task, $by, 'details', null, null, config("teams.blocked_reasons.$reason").($note ? ": $note" : ''));
                }
                if ($beforeId !== null && $task->canManage($by) && $this->placeBefore($task, $beforeId)) {
                    WorkEvent::record($task, $by, 'reordered');
                }

                return false;
            }

            if (! $force) {
                $this->checkMove($task, $status, $by, $reason);
            }
            $task->status = $status;
            $task->blocked_reason = $status === 'blocked' ? $reason : null;
            $task->blocked_note = $status === 'blocked' ? $note : null;
            $task->completed_at = $status === 'completed' ? now() : null;
            $task->save();

            $why = $status === 'blocked' ? config("teams.blocked_reasons.$reason").($note ? ": $note" : '') : $note;
            WorkEvent::record($task, $by, 'status', $from, $status, $why, array_filter([
                'reason' => $task->blocked_reason,
                'on_time' => $status === 'completed' && $task->due_date ? ($task->due_date->format('Y-m-d') >= Dates::today() ? 'yes' : 'no') : null,
            ]));

            $beforeId === null || ! $task->canManage($by) ? $this->placeByPriority($task) : $this->placeBefore($task, $beforeId);

            return ! $force && $by->allows('assign') && $this->withdrawApprovals($task, $by);
        });
    }

    public function delete(Task $task, User $by): void
    {
        DB::transaction(function () use ($task, $by) {
            $this->withdrawApprovals($task, $by);
            WorkEvent::record($task, $by, 'deleted', $task->title);
            $task->delete();
        });
    }

    /** The team went on without the answer, so the client is no longer asked. */
    private function withdrawApprovals(Task $task, User $by): bool
    {
        $open = Approval::open()->where('task_id', $task->id)->get();
        foreach ($open as $a) {
            $a->update(['status' => 'withdrawn', 'decided_at' => now()]);
            WorkEvent::record($task, $by, 'approval_withdrawn', $a->title);
        }

        return $open->isNotEmpty();
    }

    /** The workflow rules. Each refusal says what to do instead. */
    private function checkMove(Task $task, string $status, User $by, ?string $reason): void
    {
        $refuse = fn (string $m) => throw ValidationException::withMessages(['status' => $m]);

        if ($status === 'blocked' && ! array_key_exists((string) $reason, config('teams.blocked_reasons'))) {
            $refuse('Choose why this task is blocked.');
        }
        if ($status === 'client_review') {
            $refuse($by->allows('assign') ? 'Open the task and choose "Ask the client to approve". That asks them and moves the task here.' : 'Ask your lead to send this to the client. The task moves here when the client has been asked.');
        }
        if (($task->status === 'client_review' || $status === 'completed') && ! $by->allows('assign') && Approval::open()->where('task_id', $task->id)->exists()) {
            $refuse('The client has been asked to approve this. It moves on when they answer. Your lead can go on without them.');
        }
        if ($status === 'under_review' && ! $task->reviewer_id && ! $by->allows('assign')) {
            $refuse('This task has no reviewer. Ask your lead to set one, or mark it completed.');
        }
        if ($status === 'completed' && $task->reviewer_id && $task->reviewer_id !== $by->id && ! $by->allows('assign')) {
            $refuse('This task needs a review. Move it to Under review and '.$task->reviewer->name.' can complete it.');
        }
        if (in_array($status, ['in_progress', 'under_review', 'completed'], true) && ! $by->allows('assign')) {
            $waiting = $task->dependencies()->where('tasks.status', '<>', 'completed')->first();
            if ($waiting) {
                $refuse("This task depends on {$waiting->ref()} ({$waiting->title}), which isn't finished yet.");
            }
        }
    }

    /* ---------- board order ---------- */

    /** Changes to one project's board happen one at a time, so two people dragging at once can't scramble it. */
    private function lockBoard(int $projectId): void
    {
        DB::table('projects')->where('id', $projectId)->lockForUpdate()->value('id');
    }

    private function columnIds(Task $task): array
    {
        return Task::where('project_id', $task->project_id)->where('status', $task->status)->whereKeyNot($task->id)
            ->orderBy('position')->orderBy('id')->pluck('id')->all();
    }

    /** Above the first card that is less urgent, otherwise last. */
    private function placeByPriority(Task $task): void
    {
        $next = Task::where('project_id', $task->project_id)->where('status', $task->status)->whereKeyNot($task->id)
            ->where('priority', '>', $task->priority)->orderBy('position')->orderBy('id')->value('id');
        $this->placeBefore($task, (int) $next);
    }

    private function placeBefore(Task $task, int $beforeId): bool
    {
        $ids = $this->columnIds($task);
        $at = $beforeId ? array_search($beforeId, $ids, true) : false;
        array_splice($ids, $at === false ? count($ids) : $at, 0, [$task->id]);
        $now = Task::whereKey($ids)->pluck('position', 'id');
        $moved = false;
        foreach ($ids as $i => $id) {
            if ((int) $now[$id] !== $i + 1) {
                DB::table('tasks')->where('id', $id)->update(['position' => $i + 1]);
                $moved = true;
            }
        }
        $task->position = array_search($task->id, $ids, true) + 1;
        $task->syncOriginalAttribute('position');

        return $moved;
    }

    /* ---------- helpers ---------- */

    /** Being given work in a project makes you a member of it; otherwise you couldn't open the task. */
    private function ensureMembers(Project $project, array $userIds): void
    {
        $project->members()->syncWithoutDetaching(array_values(array_unique(array_filter(array_map('intval', $userIds)))));
    }

    private function syncNames(Task $task, string $relation, array $ids, User $by, callable $name): void
    {
        $before = $task->$relation()->get()->map($name)->sort()->values()->implode(', ');
        $task->$relation()->sync(array_map('intval', $ids));
        $task->unsetRelation($relation);
        $after = $task->$relation()->get()->map($name)->sort()->values()->implode(', ');
        if ($before !== $after) {
            WorkEvent::record($task, $by, $relation, $before, $after);
        }
    }

    /** A can't wait for B while B waits (directly or not) for A. */
    private function refuseLoops(Task $task, array $ids): void
    {
        $seen = [];
        $queue = array_map('intval', $ids);
        while ($queue) {
            $id = array_pop($queue);
            if ($id === $task->id) {
                throw ValidationException::withMessages(['dependencies' => 'Those tasks would end up waiting for each other. Remove one of the dependencies.']);
            }
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            array_push($queue, ...DB::table('task_dependencies')->where('task_id', $id)->pluck('depends_on_id')->map(fn ($v) => (int) $v)->all());
        }
    }

    private function plain(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d');
        }

        return is_numeric($v) ? (string) (float) $v : (string) $v;
    }
}
