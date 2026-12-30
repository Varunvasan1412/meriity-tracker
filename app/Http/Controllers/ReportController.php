<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\Project;
use App\Models\SavedReport;
use App\Models\User;
use App\Models\WorkGroup;
use App\Rules\Day;
use App\Support\Alerts;
use App\Support\Audit;
use App\Support\Pdf;
use App\Support\Report;
use App\Support\ReportBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        [$f, $r] = $this->build($request);
        $me = $this->me();

        return view('reports.index', [
            'f' => $f, 'r' => $r, 'all' => $me->allows('assign'),
            'projects' => Project::visibleTo($me)->orderBy('name')->get(['id', 'name']),
            'clients' => Organization::visibleTo($me)->orderBy('name')->get(['id', 'name']),
            'people' => $this->people(),
        ]);
    }

    public function pdf(Request $request): Response
    {
        [$f, $r] = $this->build($request, true);
        $for = $this->about($f);

        return Pdf::download('reports.pdf', ['r' => $r, 'for' => $for, 'by' => $this->me()->name], 'meriity report '.$r['from'].' to '.$r['to'], "Team report, {$r['label']}. For internal use.");
    }

    public function excel(Request $request): Response
    {
        [$f, $r] = $this->build($request, true);

        return response(ReportBook::make($r, $this->about($f), $this->me()->name), 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => "attachment; filename=\"meriity-report-{$r['from']}-to-{$r['to']}.xlsx\""]);
    }

    /** What the client would get, before it is shared. */
    public function client(Request $request)
    {
        $me = $this->me();
        $clients = Organization::visibleTo($me)->orderBy('name')->get(['id', 'name']);
        $f = $this->filters($request) + ['client' => null];
        $org = $f['client'] ? Organization::visibleTo($me)->findOrFail($f['client']) : null;
        $projects = $org ? Project::visibleTo($me)->where('organization_id', $org->id)->orderBy('name')->get(['id', 'name']) : collect();
        $project = $projects->firstWhere('id', $f['project'] ?? 0);

        return view('reports.client', [
            'f' => $f, 'clients' => $clients, 'projects' => $projects, 'org' => $org, 'project' => $project,
            'only' => $org && ! $project ? Report::only($me, $org) : null,
            'r' => $org ? Report::client($me, $org, $project, $f['from'], $f['to']) : null,
            'saved' => $org ? SavedReport::visibleTo($me)->where('organization_id', $org->id)->with('user')->latest('id')->limit(12)->get() : collect(),
        ]);
    }

    /** Keeps a copy for the client exactly as it is now, and tells them. */
    public function share(Request $request): RedirectResponse
    {
        $d = $request->validate(['client' => ['required', 'integer'], 'project' => ['nullable', 'integer'], 'from' => ['required', new Day], 'to' => ['required', new Day, 'after_or_equal:from'], 'note' => ['nullable', 'string', 'max:2000']]);
        $org = Organization::visibleTo($this->me())->findOrFail($d['client']);
        $project = ! empty($d['project']) ? Project::visibleTo($this->me())->where('organization_id', $org->id)->findOrFail($d['project']) : null;
        $data = Report::client($this->me(), $org, $project, $d['from'], $d['to']) + ['note' => $d['note'] ?? null];
        $report = SavedReport::create(['organization_id' => $org->id, 'project_id' => $project?->id, 'user_id' => $this->me()->id, 'title' => Str::limit($data['project'] ?? 'All projects', 150).', '.$data['label'], 'from' => $d['from'], 'to' => $d['to'], 'data' => $data]);
        $people = $org->users()->active()->get();
        if (config('teams.client_portal')) {
            Alerts::add($people, 'report', "New report: {$report->title}", $d['note'] ?? null, "portal/reports/{$report->id}");
        }
        Audit::log('report shared', $org->name, ['report' => $report->title]);

        return redirect()->route('reports.saved', $report->id)->with('ok', $people->isEmpty() ? 'Saved. This client has no sign-in yet, so download the PDF and send it to them.' : 'Shared. '.($people->count() === 1 ? $people->first()->name.' has' : $people->count().' people have').' been told.');
    }

    public function saved(int $id)
    {
        $report = $this->report($id);

        return view('reports.saved', ['report' => $report, 'r' => $report->data]);
    }

    public function savedPdf(int $id): Response
    {
        $report = $this->report($id);

        return Pdf::download('reports.client-pdf', ['r' => $report->data], "meriity {$report->organization->name} {$report->from->format('Y-m-d')} to {$report->to->format('Y-m-d')}", "Meriity, report for {$report->organization->name}");
    }

    public function unshare(int $id): RedirectResponse
    {
        $report = $this->report($id);
        $report->delete();
        Audit::log('shared report removed', $report->organization->name, ['report' => $report->title]);

        return redirect()->route('reports.client', ['client' => $report->organization_id])->with('ok', 'Removed. The client can no longer open it.');
    }

    /* ---------- helpers ---------- */

    private function report(int $id): SavedReport
    {
        return SavedReport::visibleTo($this->me())->with('organization')->findOrFail($id);
    }

    private function filters(Request $request): array
    {
        $d = validator($request->query(), [
            'period' => ['nullable', Rule::in(array_keys(Report::PERIODS))],
            'from' => ['nullable', 'date_format:Y-m-d', 'after:2000-01-01'], 'to' => ['nullable', 'date_format:Y-m-d', 'before:2100-01-01'],
            'project' => ['nullable', 'integer'], 'client' => ['nullable', 'integer'], 'person' => ['nullable', 'integer'],
            'service' => ['nullable', Rule::in(array_keys(WorkGroup::names()))], 'category' => ['nullable', Rule::in(array_keys(config('teams.categories')))], 'priority' => ['nullable', Rule::in(array_keys(config('teams.priorities')))],
        ])->valid(); // a filter that makes no sense is ignored
        $d = array_filter($d, fn ($v) => $v !== null && $v !== '');
        $d['period'] ??= 'this_week';
        [$d['from'], $d['to']] = Report::range($d['period'], $d['from'] ?? null, $d['to'] ?? null);
        foreach (['project', 'client', 'person', 'priority'] as $k) {
            if (isset($d[$k])) {
                $d[$k] = (int) $d[$k];
            }
        }

        return $d;
    }

    private function build(Request $request, bool $full = false): array
    {
        $f = $this->filters($request);

        return [$f, Report::team($this->me(), $f['from'], $f['to'], $f, $full)];
    }

    /** The filters in words, for the top of the PDF. */
    private function about(array $f): string
    {
        $me = $this->me();

        return implode(', ', array_filter([
            isset($f['client']) ? Organization::visibleTo($me)->find($f['client'])?->name : null,
            isset($f['project']) ? Project::visibleTo($me)->find($f['project'])?->name : null,
            ! $me->allows('assign') ? $me->name : (isset($f['person']) ? User::staff()->find($f['person'])?->name : null),
            isset($f['service']) ? WorkGroup::label($f['service']) : null,
            isset($f['category']) ? config("teams.categories.{$f['category']}") : null,
            isset($f['priority']) ? config("teams.priorities.{$f['priority']}").' priority' : null,
        ])) ?: 'All work';
    }
}
