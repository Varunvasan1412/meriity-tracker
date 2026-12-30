<?php

namespace App\Support;

use App\Models\Issue;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Files live on the private disk under random names, outside the website. FileController is the only way to open one. */
class Files
{
    /** Checks what was sent without keeping it, so a form can be refused before anything is saved. */
    public static function check(Request $request, bool $required = true): void
    {
        $max = config('teams.upload_max_mb');
        $types = config('teams.upload_types');
        $request->validate(
            ['files' => [$required ? 'required' : 'nullable', 'array', 'max:10'], 'files.*' => ['file', 'max:'.($max * 1024), 'extensions:'.implode(',', $types)]],
            ['files.required' => 'Choose a file first.', 'files.max' => 'You can attach up to 10 files at a time.', 'files.*.max' => "Each file can be up to $max MB.", 'files.*.uploaded' => "That file didn't upload. The limit is $max MB.", 'files.*.extensions' => 'That type of file can\'t be attached. Allowed: '.implode(', ', $types).'.']
        );
    }

    /** @return int how many were attached */
    public static function attach(Task|Issue $subject, Request $request, User $by, bool $internal): int
    {
        $files = $request->file('files') ?? [];
        foreach (array_values($files) as $i => $file) {
            $name = Str::limit(preg_replace('/[\x00-\x1F\x7F"\\\\\/]/u', '_', $file->getClientOriginalName()) ?: 'file', 180, '');
            $path = $file->storeAs('attachments/'.now()->format('Y-m'), Str::random(40).'.'.strtolower($file->getClientOriginalExtension()), 'local');
            abort_if($path === false, 500, 'The file could not be saved.');
            $subject->attachments()->create(['user_id' => $by->id, 'path' => $path, 'name' => $name, 'mime' => $file->getMimeType(), 'size' => $file->getSize(), 'is_internal' => $internal]);
            WorkEvent::record($subject, $by, 'attachment', null, $name, null, $i === 0 ? ['count' => count($files)] : []);
        }

        return count($files);
    }

    public static function remove(\App\Models\Attachment $file, User $by): void
    {
        Storage::disk('local')->delete($file->path);
        WorkEvent::record($file->subject, $by, 'attachment_removed', $file->name);
        $file->delete();
    }
}
