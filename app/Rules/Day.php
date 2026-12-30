<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A date as Y-m-d in a year that makes sense. Typing "26" in a date box gives the year 0026. */
class Day implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ok = is_string($value) && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
        if (! $ok) {
            $fail('The :attribute is not a date.');
        } elseif ($m[1] < 2000 || $m[1] > 2099) {
            $fail('Check the year of the :attribute.');
        }
    }
}
