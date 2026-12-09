<?php

namespace Database\Factories;

use App\Models\Miner;
use App\Models\PoolChange;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PoolChange>
 */
class PoolChangeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'miner_id' => Miner::factory(),
            'user_id' => fn (array $attributes): int => Miner::query()->whereKey($attributes['miner_id'])->firstOrFail()->user_id,
            'old_pool_url' => 'stratum+tcp://old-pool.example.com:3333',
            'new_pool_url' => 'stratum+ssl://new-pool.example.com:4444',
            'ip_address' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
        ];
    }
}
