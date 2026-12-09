<?php

use App\Actions\Miners\CreateMiner;
use App\Models\Miner;
use App\Models\PoolChange;
use Illuminate\Validation\ValidationException;

it('turns a name taken by a concurrent request into a form error and writes nothing', function () {
    $existing = Miner::factory()->create(['name' => 'rig-01']);

    try {
        app(CreateMiner::class)->handle(
            $existing->user,
            ['name' => 'rig-01', 'ip_address' => '192.168.1.21', 'worker_name' => 'account.rig02'],
            'stratum+tcp://pool.example.com:3333',
            '203.0.113.1',
            null,
        );
        $this->fail('Expected a validation error.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['name' => ['You already have a miner with this name.']]);
    }

    expect(Miner::query()->count())->toBe(1)
        ->and(PoolChange::query()->count())->toBe(0);
});
