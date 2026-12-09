<?php

use App\Actions\Miners\ChangeMinerPool;
use App\Models\Miner;
use App\Models\PoolChange;

it('writes nothing when the miner already uses the pool', function () {
    $miner = Miner::factory()->create(['pool_url' => 'stratum+tcp://pool.example.com:3333']);

    $changed = app(ChangeMinerPool::class)->handle($miner, 'stratum+tcp://pool.example.com:3333', $miner->user, '203.0.113.1', null);

    expect($changed)->toBeFalse()
        ->and(PoolChange::query()->count())->toBe(0);
});

it('compares against the stored pool, not a stale copy of the miner', function () {
    $miner = Miner::factory()->create(['pool_url' => 'stratum+tcp://pool.example.com:3333']);
    $staleCopy = Miner::query()->findOrFail($miner->id);
    Miner::query()->whereKey($miner->id)->update(['pool_url' => 'stratum+tcp://other.example.com:3333']);

    app(ChangeMinerPool::class)->handle($staleCopy, 'stratum+ssl://new.example.com:4444', $miner->user, '203.0.113.1', null);

    expect(PoolChange::query()->sole()->old_pool_url)->toBe('stratum+tcp://other.example.com:3333');
});

it('saves the new pool even when a stale copy of the miner already shows it', function () {
    $miner = Miner::factory()->create(['pool_url' => 'stratum+tcp://pool.example.com:3333']);
    $staleCopy = Miner::query()->findOrFail($miner->id);
    Miner::query()->whereKey($miner->id)->update(['pool_url' => 'stratum+tcp://other.example.com:3333']);

    $changed = app(ChangeMinerPool::class)->handle($staleCopy, 'stratum+tcp://pool.example.com:3333', $miner->user, '203.0.113.1', null);

    expect($changed)->toBeTrue()
        ->and($miner->fresh()->pool_url)->toBe('stratum+tcp://pool.example.com:3333')
        ->and(PoolChange::query()->sole())
        ->old_pool_url->toBe('stratum+tcp://other.example.com:3333')
        ->new_pool_url->toBe('stratum+tcp://pool.example.com:3333');
});

it('truncates a user agent to the column length', function () {
    $miner = Miner::factory()->create();

    app(ChangeMinerPool::class)->handle($miner, 'stratum+ssl://new.example.com:4444', $miner->user, '203.0.113.1', str_repeat('a', 600));

    expect(PoolChange::query()->sole()->user_agent)->toHaveLength(512);
});
