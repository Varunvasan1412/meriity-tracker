<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Project;
use App\Models\WorkEvent;
use Illuminate\Http\Request;

class ActivityController extends Controller
{
    public function index(Request $request)
    {
        $me = $this->me();

        return view('activity', [
            'events' => WorkEvent::visibleTo($me)->with('user', 'task', 'issue', 'project')
                ->when($request->query('project'), fn ($q, $v) => $q->where('project_id', $v))
                ->when($request->query('person'), fn ($q, $v) => $q->where('user_id', $v))
                ->orderByDesc('id')->simplePaginate(60)->withQueryString(),
            'projects' => Project::visibleTo($me)->orderBy('name')->get(['id', 'name']),
            'people' => $this->people(),
        ]);
    }

    public function security()
    {
        return view('security-log', ['logs' => AuditLog::with('user')->orderByDesc('id')->simplePaginate(60)]);
    }
}
