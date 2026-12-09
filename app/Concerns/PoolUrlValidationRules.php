<?php

namespace App\Concerns;

use App\Rules\PoolUrl;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared by every request that sets a miner's pool URL.
 *
 * @phpstan-require-extends FormRequest
 */
trait PoolUrlValidationRules
{
    /**
     * Get the validation rules used to validate pool URLs.
     *
     * @return array<int, PoolUrl|string>
     */
    protected function poolUrlRules(): array
    {
        return ['required', 'string', 'max:255', new PoolUrl];
    }

    /**
     * Lowercase the pool URL. Every part it may contain (scheme, host, port)
     * is case-insensitive, so this stores one spelling of each pool and lets
     * the audit log compare old and new values exactly.
     */
    protected function normalizePoolUrl(): void
    {
        if (is_string($this->input('pool_url'))) {
            $this->merge(['pool_url' => mb_strtolower($this->input('pool_url'))]);
        }
    }
}
