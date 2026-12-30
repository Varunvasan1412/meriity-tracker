<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

/** Writes one line to the security log. Never breaks the request it records. */
class Audit
{
    public static function log(string $action, ?string $subject = null, array $details = [], ?User $by = null): void
    {
        try {
            AuditLog::create([
                'user_id' => $by?->id ?? Auth::id(),
                'action' => $action,
                'subject' => $subject ? Str::limit($subject, 190) : null,
                'details' => $details ?: null,
                'ip' => request()->ip(),
                'user_agent' => Str::limit((string) request()->userAgent(), 190, ''),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
