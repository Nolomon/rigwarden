<?php

namespace App\Http\Requests\Miners;

use App\Concerns\PoolUrlValidationRules;
use App\Rules\WorkerName;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMinerRequest extends FormRequest
{
    use PoolUrlValidationRules;

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->normalizePoolUrl();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $userId = ($this->user() ?? throw new AuthenticationException)->id;

        return [
            'name' => [
                // Invalid text must stop here: PostgreSQL rejects it in the unique check.
                'bail',
                'required',
                'string',
                'max:100',
                // Valid UTF-8 without control characters (the /u flag fails on invalid bytes).
                'regex:/^\P{Cc}+$/u',
                Rule::unique('miners')->where('user_id', $userId),
            ],
            'ip_address' => ['required', 'string', 'ip'],
            'pool_url' => $this->poolUrlRules(),
            'worker_name' => ['required', 'string', 'max:100', new WorkerName],
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => __('You already have a miner with this name.'),
            'name.regex' => __('The name can only contain letters, numbers, spaces, and symbols.'),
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
            'ip_address' => 'IP address',
            'pool_url' => 'pool URL',
        ];
    }
}
