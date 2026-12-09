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
            // Kilobytes: 2 MB, the same as PHP's default upload limit.
            'avatar' => ['required', 'file', 'max:2048', new AvatarImage],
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
