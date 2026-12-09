<?php

namespace App\Http\Requests\Miners;

use App\Concerns\PoolUrlValidationRules;
use App\Models\Miner;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateMinerPoolRequest extends FormRequest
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
        return [
            'pool_url' => $this->poolUrlRules(),
        ];
    }

    /**
     * Refuse a "change" to the pool the miner already uses, so the history
     * only holds real changes.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $miner = $this->route('miner');

                if (! $validator->errors()->has('pool_url')
                    && $miner instanceof Miner
                    && $this->input('pool_url') === $miner->pool_url) {
                    $validator->errors()->add('pool_url', 'The miner already uses this pool.');
                }
            },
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
            'pool_url' => 'pool URL',
        ];
    }
}
