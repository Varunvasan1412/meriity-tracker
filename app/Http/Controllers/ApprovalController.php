<?php

namespace App\Http\Controllers;

use App\Models\Approval;
use App\Support\Approvals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The team's side of approvals: ask, record an answer given another way, withdraw. */
class ApprovalController extends Controller
{
    public function store(Request $request, int $id, Approvals $approvals): RedirectResponse
    {
        $task = $this->task($id);
        $d = $request->validateWithBag('approval', [
            'title' => ['required', 'string', 'max:200'],
            'message' => ['nullable', 'string', 'max:5000'],
            'link' => $this->webAddress($request, 'link'),
            'then_status' => ['required', 'in:completed,in_progress'],
        ]);
        if (! $task->project->organization_id || in_array($task->project->status, ['planning', 'archived'], true)) {
            throw ValidationException::withMessages(['title' => $task->project->organization_id ? 'The client can\'t see this project while it is '.mb_strtolower(config("teams.project_statuses.{$task->project->status}")).'.' : 'This is an internal project, so there is no client to ask.'])->errorBag('approval');
        }
        $approvals->ask($task, $d, $this->me());
        $people = $task->project->organization->users()->active()->count();

        return redirect()->route('tasks.show', $id)->with('ok', $people ? 'Sent to '.$task->project->organization->name.'.' : 'Saved, but '.$task->project->organization->name.' has no sign-in yet. Add one on the client\'s page, or record their answer here.');
    }

    public function answer(Request $request, int $id, Approvals $approvals): RedirectResponse
    {
        $approval = $this->approval($id);
        $d = $request->validate(['answer' => ['required', 'in:approved,changes'], 'words' => ['required', 'string', 'max:5000']], ['words.required' => 'Say who told you, and what they said.']);
        $approvals->answer($approval, $d['answer'], $d['words'], $this->me());

        return redirect()->route('tasks.show', $approval->task_id)->with('ok', 'Answer recorded.');
    }

    public function withdraw(int $id, Approvals $approvals): RedirectResponse
    {
        $approval = $this->approval($id);
        $approvals->withdraw($approval, $this->me());

        return redirect()->route('tasks.show', $approval->task_id)->with('ok', 'Request withdrawn.');
    }

    private function approval(int $id): Approval
    {
        return Approval::visibleTo($this->me())->findOrFail($id);
    }
}
