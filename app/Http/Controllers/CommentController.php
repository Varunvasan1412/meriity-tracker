<?php

namespace App\Http\Controllers;

use App\Models\Issue;
use App\Models\WorkEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Comments on tasks and issues. Internal unless the writer chooses "client-visible"; a client's own are always visible to them. */
class CommentController extends Controller
{
    public function store(Request $request, string $type, int $id): RedirectResponse
    {
        $subject = $type === 'tasks' ? $this->task($id) : $this->issue($id);
        $client = $this->me()->isClient();
        $d = $request->validate(['body' => ['required', 'string', 'max:10000'], 'visibility' => [$client ? 'exclude' : 'required', 'in:internal,client']], ['body.required' => 'Write something first.']) + ['visibility' => 'client'];
        DB::transaction(function () use ($subject, $d, $client) {
            $comment = $subject->comments()->create(['user_id' => $this->me()->id, 'body' => $d['body'], 'is_internal' => $d['visibility'] === 'internal']);
            WorkEvent::record($subject, $this->me(), 'comment', null, $d['visibility'], null, ['comment_id' => $comment->id]);
            if ($client && $subject instanceof Issue && $subject->status === 'needs_info') { // they have answered: back to us
                WorkEvent::record($subject, $this->me(), 'status', 'needs_info', 'triage');
                $subject->status = 'triage';
            }
            $subject->touch();
        });

        return redirect()->to(url()->previous(route("$type.show", $id)).'#comments');
    }
}
