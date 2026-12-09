<?php

use App\Models\PoolChange;

it('refuses to update an audit row', function () {
    $change = PoolChange::factory()->create();

    expect(fn () => $change->update(['new_pool_url' => 'stratum+tcp://evil.example.com:3333']))
        ->toThrow(LogicException::class, 'Pool change audit rows are append-only.');

    expect($change->fresh()->new_pool_url)->toBe('stratum+ssl://new-pool.example.com:4444');
});

it('refuses to delete an audit row', function () {
    $change = PoolChange::factory()->create();

    expect(fn () => $change->delete())
        ->toThrow(LogicException::class, 'Pool change audit rows are append-only.');

    expect($change->fresh())->not->toBeNull();
});
