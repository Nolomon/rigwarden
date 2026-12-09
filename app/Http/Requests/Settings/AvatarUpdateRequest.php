<?php

namespace App\Http\Requests\Settings;

use App\Rules\AvatarImage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class AvatarUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * The size limit is in kilobytes: 2 MB. The browser checks the same limit
     * before uploading, and the server's limits sit above it (deploy/).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'avatar' => ['required', 'file', 'max:2048', new AvatarImage],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * PHP refuses a file over its own upload limit before validation runs,
     * which Laravel reports as "uploaded", the same as any other failed
     * upload. The message names the limit only when size was the cause.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $upload = $this->file('avatar');
        $tooLarge = $upload instanceof UploadedFile
            && in_array($upload->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);

        return [
            'avatar.max' => 'The :attribute must be at most 2 MB.',
            'avatar.uploaded' => $tooLarge
                ? 'The :attribute must be at most 2 MB.'
                : 'The :attribute could not be uploaded. Try again.',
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
