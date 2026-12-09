<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * A pool worker name such as "account.rig01": letters, numbers, dots, dashes
 * and underscores, starting with a letter or number.
 */
class WorkerName implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $value) !== 1) {
            $fail('The :attribute may only contain letters, numbers, dots, dashes, and underscores, and must start with a letter or number.');
        }
    }
}
