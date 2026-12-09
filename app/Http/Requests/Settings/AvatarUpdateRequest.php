<?php

namespace App\Http\Requests\Settings;

use App\Rules\AvatarImage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AvatarUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Kilobytes: 2 MB. The browser checks the same limit before
            // uploading, and the server's limits sit above it (deploy/).
            'avatar' => ['required', 'file', 'max:2048', new AvatarImage],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * PHP refuses a file over its own upload limit before validation runs,
     * which Laravel reports as "uploaded". Size is by far the likeliest
     * cause, so both messages name the limit.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'avatar.max' => 'The :attribute must be at most 2 MB.',
            'avatar.uploaded' => 'The :attribute could not be uploaded. It must be at most 2 MB.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'avatar' => 'profile picture',
        ];
    }
}
