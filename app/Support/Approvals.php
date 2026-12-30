<?php

namespace App\Support;

use App\Models\Approval;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Asking a client to approve work, and recording their answer. */
class Approvals
{
    public function __construct(private TaskService $tasks) {}

    /** Shows the task to the client, moves it to Client review and asks. One open request per task. */
    public function ask(Task $task, array $d, User $by): Approval
    {
        return DB::transaction(function () use ($task, $d, $by) {
            Task::whereKey($task->id)->lockForUpdate()->first();
            if (Approval::open()->where('task_id', $task->id)->exists()) {
                throw ValidationException::withMessages(['title' => 'The client already has an open approval request for this task.']);
            }
            $approval = Approval::create([...$d, 'task_id' => $task->id, 'project_id' => $task->project_id, 'organization_id' => $task->project->organization_id, 'status' => 'pending', 'requested_by' => $by->id]);
            if (! $task->client_visible) {
                $this->tasks->update($task, ['client_visible' => true], $by);
            }
            $this->tasks->move($task, 'client_review', $by, force: true);
            WorkEvent::record($task, $by, 'approval_requested', null, $approval->title, $d['message'] ?? null, ['approval_id' => $approval->id]);

            return $approval;
        });
    }

    /** approved, changes or clarify, from the client or recorded by the team after a call. A clarify stays open so the client can still decide once it is answered. */
    public function answer(Approval $approval, string $answer, ?string $words, User $by): void
    {
        DB::transaction(function () use ($approval, $answer, $words, $by) {
            $approval = Approval::whereKey($approval->id)->lockForUpdate()->with('task.project')->firstOrFail();
            if (! $approval->isOpen()) {
                throw ValidationException::withMessages(['answer' => 'This was already answered. Reload the page to see it.']);
            }
            $approval->update(['status' => $answer, 'answer' => $words, 'decided_by' => $by->id, 'decided_at' => $answer === 'clarify' ? null : now()]);
            $task = $approval->task;
            if (filled($words) && $by->isClient()) {
                $task->comments()->create(['user_id' => $by->id, 'body' => $words, 'is_internal' => false]);
            }
            WorkEvent::record($task, $by, 'approval_decided', null, $answer, $words, ['approval_id' => $approval->id, 'waited_hours' => (int) $approval->created_at->diffInHours(now())]);
            if (! $task->trashed() && $task->status === 'client_review' && $answer !== 'clarify') {
                $this->tasks->move($task, $answer === 'approved' ? $approval->then_status : 'changes_requested', $by, note: $answer === 'changes' ? $words : null, force: true);
            }
        });
    }

    public function withdraw(Approval $approval, User $by): void
    {
        DB::transaction(function () use ($approval, $by) {
            $approval = Approval::whereKey($approval->id)->lockForUpdate()->with('task.project')->firstOrFail();
            if ($approval->isOpen()) {
                $approval->update(['status' => 'withdrawn', 'decided_at' => now()]);
                WorkEvent::record($approval->task, $by, 'approval_withdrawn', $approval->title);
            }
        });
    }
}
