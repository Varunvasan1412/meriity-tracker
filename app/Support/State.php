<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Small facts the app remembers between runs. */
class State
{
    public static function get(string $key): ?string
    {
        return DB::table('app_state')->where('key', $key)->value('value');
    }

    public static function set(string $key, ?string $value): void
    {
        DB::table('app_state')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now()]);
    }

    public static function at(string $key): ?Carbon
    {
        $at = DB::table('app_state')->where('key', $key)->value('updated_at');

        return $at ? Carbon::parse($at, 'UTC') : null;
    }
}
