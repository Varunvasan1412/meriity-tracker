<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Task;
use App\Support\Files;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Attached files open only through this check. What a client attaches is always client-visible. */
class FileController extends Controller
{
    /** Shown in the browser; everything else downloads. */
    private const INLINE = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'application/pdf'];

    public function store(Request $request, string $type, int $id): RedirectResponse
    {
        $subject = $type === 'tasks' ? $this->task($id) : $this->issue($id);
        Files::check($request);
        $request->validate(['visibility' => ['nullable', 'in:internal,client']]);
        $count = Files::attach($subject, $request, $this->me(), ! $this->me()->isClient() && $request->input('visibility') !== 'client');

        return back()->with('ok', $count === 1 ? 'File attached.' : 'Files attached.');
    }

    public function show(int $id)
    {
        $file = $this->find($id);
        abort_unless(Storage::disk('local')->exists($file->path), 404);
        $inline = in_array($file->mime, self::INLINE, true) && ! request()->boolean('download');
        $response = Storage::disk('local')->response($file->path, $file->name, ['Content-Type' => $inline ? $file->mime : 'application/octet-stream'], $inline ? 'inline' : 'attachment');
        if ($file->mime !== 'application/pdf') { // the browser's PDF viewer needs its defaults
            $response->headers->set('Content-Security-Policy', "default-src 'none'; sandbox");
        } else {
            $response->headers->set('Content-Security-Policy', "frame-ancestors 'none'");
        }

        return $response;
    }

    /** Whoever attached it, or a lead or manager. */
    public function destroy(int $id): RedirectResponse
    {
        $file = $this->find($id);
        abort_unless($file->user_id === $this->me()->id || $this->me()->allows('assign'), 403, 'Only the person who attached a file, or a lead, can remove it.');
        Files::remove($file, $this->me());

        return back()->with('ok', 'File removed.');
    }

    private function find(int $id): Attachment
    {
        $file = Attachment::with('subject')->findOrFail($id);
        $file->subject instanceof Task ? $this->task($file->subject_id) : $this->issue($file->subject_id); // 404 unless you can open it
        abort_if($file->is_internal && $this->me()->isClient(), 404);

        return $file;
    }
}
