<?php

namespace App\Rules;

use App\Support\ImageReencoder;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * An upload whose bytes are a JPEG, PNG, or WebP image within the size limit.
 * The client's file name and MIME type are ignored.
 */
class AvatarImage implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail('The :attribute must be an uploaded image.');

            return;
        }

        $problem = (new ImageReencoder)->problemWith($value->getRealPath());

        if ($problem !== null) {
            $fail($problem);
        }
    }
}
