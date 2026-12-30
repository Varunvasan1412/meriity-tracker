<?php

namespace App\Http\Controllers;

use App\Models\Approval;
use App\Models\ClientUpdate;
use App\Models\Issue;
use App\Models\Project;
use App\Models\SavedReport;
use App\Models\Task;
use App\Models\WorkEvent;
use App\Support\Approvals;
use App\Support\Dates;
use App\Support\Files;
use App\Support\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * What a client sees. Everything is looked up through visibleTo(), then narrowed to what was marked client-visible.
 * Internal descriptions, notes, hours, priorities and the working stages never reach these pages.
 */
class PortalController extends Controller
{
    /** The four things a client can ask for, in their words. */
    public const ASKS = ['bug' => 'Something is wrong', 'change' => 'Change something', 'feature' => 'Something new', 'question' => 'Ask a question'];

    public const URGENCY = [2 => 'It can wait its turn', 1 => "It's important", 0 => "We can't work without it"];

    public function home()
    {
        $me = $this->me();
        $tasks = fn () => Task::visibleTo($me)->live()->with('project');

        return view('portal.home', [
            'me' => $me,
            'approvals' => $this->openApprovals()->get(),
            'questions' => Issue::visibleTo($me)->where('status', 'needs_info')->latest('updated_at')->get(),
            'projects' => $this->projects()->open()->get(),
            'updates' => $this->updates()->limit(4)->get(),
            'done' => Task::visibleTo($me)->with('project')->where('completed_at', '>=', now()->subDays(14))->latest('completed_at')->limit(6)->get(),
            'next' => $tasks()->open()->where('due_date', '>=', Dates::today())->orderBy('due_date')->limit(6)->get(),
            'requests' => Issue::visibleTo($me)->open()->latest('id')->limit(6)->get(),
            'report' => $this->reports()->first(),
        ]);
    }

    public function projectList()
    {
        return view('portal.projects', ['projects' => $this->projects()->orderByRaw("CASE WHEN status = 'completed' THEN 1 ELSE 0 END")->get()]);
    }

    public function showProject(int $id)
    {
        $project = $this->projects()->with('manager')->findOrFail($id);
        $tasks = Task::visibleTo($this->me())->where('project_id', $id)->orderByRaw('due_date IS NULL')->orderBy('due_date')->orderBy('id')->get();
        $approvals = $this->openApprovals()->where('project_id', $id)->get();
        $groups = $tasks->whereNotIn('id', $approvals->pluck('task_id'))->groupBy(fn ($t) => config("teams.client_task_statuses.{$t->status}"));

        return view('portal.project', [
            'project' => $project,
            'groups' => collect(['Waiting for you', 'In progress', 'Planned'])->mapWithKeys(fn ($g) => [$g => $groups[$g] ?? collect()])->filter->isNotEmpty(),
            'done' => ($groups['Done'] ?? collect())->sortByDesc('completed_at')->values(),
            'approvals' => $approvals,
            'updates' => $this->updates()->where(fn ($q) => $q->where('project_id', $id))->limit(10)->get(),
            'requests' => Issue::visibleTo($this->me())->where('project_id', $id)->open()->latest('id')->get(),
        ]);
    }

    public function work(int $id)
    {
        $task = Task::visibleTo($this->me())->with(['project', 'approvals.requester', 'comments' => fn ($q) => $q->where('is_internal', false)->with('user'), 'attachments' => fn ($q) => $q->where('is_internal', false)->with('user')])->findOrFail($id);

        return view('portal.work', ['task' => $task, 'open' => $task->approvals->first->isOpen()]);
    }

    /* ---------- approvals ---------- */

    public function approval(int $id)
    {
        $approval = Approval::visibleTo($this->me())->with(['project', 'requester', 'decider', 'task.comments' => fn ($q) => $q->where('is_internal', false)->with('user'), 'task.attachments' => fn ($q) => $q->where('is_internal', false)->with('user')])->findOrFail($id);

        return view('portal.approval', ['approval' => $approval]);
    }

    public function answer(Request $request, int $id, Approvals $approvals): RedirectResponse
    {
        $approval = Approval::visibleTo($this->me())->findOrFail($id);
        $d = $request->validate([
            'answer' => ['required', 'in:approved,changes,clarify'],
            'words' => ['nullable', 'string', 'max:5000', 'required_unless:answer,approved'],
        ], ['answer.required' => 'Choose an answer first.', 'words.required_unless' => $request->input('answer') === 'clarify' ? 'Write your question.' : 'Say what should change.']);
        $approvals->answer($approval, $d['answer'], $d['words'] ?? null, $this->me());

        return redirect()->route('portal.approval', $id)->with('ok', ['approved' => 'Approved. Thank you.', 'changes' => "Thanks. We'll make the changes and come back to you.", 'clarify' => "Your question is with the team. You'll hear when they reply."][$d['answer']]);
    }

    /* ---------- requests ---------- */

    public function requests(Request $request)
    {
        $closed = $request->query('show') === 'closed';
        $q = Issue::visibleTo($this->me())->with(['project' => fn ($p) => $p->visibleTo($this->me())]);

        return view('portal.requests', [
            'closed' => $closed,
            'counts' => [(clone $q)->open()->count(), (clone $q)->whereIn('status', Issue::CLOSED)->count()],
            'requests' => ($closed ? $q->whereIn('status', Issue::CLOSED) : $q->open()->orderByRaw("CASE WHEN status = 'needs_info' THEN 0 ELSE 1 END"))->orderByDesc('id')->paginate(30)->withQueryString(),
        ]);
    }

    public function newRequest()
    {
        return view('portal.request-new', ['projects' => Project::visibleTo($this->me())->orderBy('name')->get(['id', 'name'])]);
    }

    public function storeRequest(Request $request): RedirectResponse
    {
        $me = $this->me();
        $d = $request->validate([
            'type' => ['required', Rule::in(array_keys(self::ASKS))],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:20000'],
            'expected' => ['nullable', 'string', 'max:5000'],
            'page_url' => $this->webAddress($request, 'page_url'),
            'project_id' => ['nullable', 'integer', Rule::in(Project::visibleTo($me)->pluck('id'))],
            'severity' => ['required', Rule::in(array_keys(self::URGENCY))],
        ], ['page_url.url' => 'Paste the whole address, starting with https://', 'project_id.in' => 'Choose one of your projects.'], ['title' => 'summary', 'description' => 'details', 'page_url' => 'page address']);
        Files::check($request, required: false);

        $issue = DB::transaction(function () use ($d, $me, $request) {
            $issue = Issue::create([...$d, 'organization_id' => $me->organization_id, 'status' => 'new', 'created_by' => $me->id, 'raised_by' => $me->name]);
            WorkEvent::record($issue, $me, 'created', null, null, null, ['type' => $issue->type, 'severity' => $issue->severity]);
            Files::attach($issue, $request, $me, internal: false);

            return $issue;
        });

        return redirect()->route('portal.request', $issue->id)->with('ok', 'Thanks, we have it. You can follow it here.');
    }

    public function showRequest(int $id)
    {
        $me = $this->me();
        $issue = Issue::visibleTo($me)->with(['creator', 'project' => fn ($p) => $p->visibleTo($me), 'comments' => fn ($q) => $q->where('is_internal', false)->with('user'), 'attachments' => fn ($q) => $q->where('is_internal', false)->with('user'), 'tasks' => fn ($t) => $t->visibleTo($me)])->findOrFail($id);

        return view('portal.request', [
            'issue' => $issue,
            // Status changes in the client's words, skipping steps that look the same to them.
            'steps' => $issue->events()->where('type', 'status')->reorder('id')->get()
                ->map(fn ($e) => ['label' => config("teams.client_issue_statuses.{$e->new_value}", $e->new_value), 'at' => $e->created_at, 'note' => $e->new_value === 'declined' ? $e->note : null])
                ->prepend(['label' => config('teams.client_issue_statuses.new'), 'at' => $issue->created_at, 'note' => null]),
        ]);
    }

    /* ---------- reports ---------- */

    public function reportList()
    {
        return view('portal.reports', ['reports' => $this->reports()->paginate(30)]);
    }

    public function report(int $id)
    {
        $report = $this->reports()->findOrFail($id);

        return view('portal.report', ['report' => $report, 'r' => $report->data]);
    }

    public function reportPdf(int $id): Response
    {
        $report = $this->reports()->findOrFail($id);

        return Pdf::download('reports.client-pdf', ['r' => $report->data], "meriity {$report->organization->name} {$report->from->format('Y-m-d')} to {$report->to->format('Y-m-d')}", "Meriity, report for {$report->organization->name}");
    }

    /* ---------- helpers ---------- */

    /** Counts only the work they can see, so the percentage matches the list under it. */
    private function projects()
    {
        return Project::visibleTo($this->me())->orderBy('name')->withCount([
            'tasks as shared_count' => fn ($t) => $t->where('client_visible', true),
            'tasks as shared_done_count' => fn ($t) => $t->where('client_visible', true)->where('status', 'completed'),
        ]);
    }

    private function openApprovals()
    {
        return Approval::visibleTo($this->me())->open()->with('project', 'task')->oldest('id');
    }

    private function updates()
    {
        return ClientUpdate::where('organization_id', $this->me()->organization_id)
            ->where(fn ($q) => $q->whereNull('project_id')->orWhereHas('project', fn ($p) => $p->visibleTo($this->me())))
            ->with('user', 'project')->latest('id');
    }

    private function reports()
    {
        return SavedReport::where('organization_id', $this->me()->organization_id)->with('organization')->latest('id');
    }
}
