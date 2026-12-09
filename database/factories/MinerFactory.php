<?php

namespace Database\Factories;

use App\Models\Miner;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds a miner directly, without the audit row that ChangeMinerPool writes.
 * Tests of the audit trail go through the action or the HTTP endpoints.
 *
 * @extends Factory<Miner>
 */
class MinerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => 'rig-'.fake()->unique()->numerify('###'),
            'ip_address' => fake()->localIpv4(),
            'pool_url' => 'stratum+tcp://pool.example.com:3333',
            'worker_name' => 'account.'.fake()->unique()->lexify('worker????'),
        ];
    }
}
