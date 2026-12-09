<?php

use App\Models\Miner;
use App\Models\PoolChange;
use App\Models\User;

const OLD_POOL = 'stratum+tcp://pool.example.com:3333';
const NEW_POOL = 'stratum+ssl://backup.example.net:4444';

/**
 * Assert that the miner still uses the old pool and no audit row exists.
 */
function expectNothingWritten(Miner $miner): void
{
    expect($miner->fresh()->pool_url)->toBe(OLD_POOL)
        ->and(PoolChange::query()->count())->toBe(0);
}

it('changes the pool and records who changed it, when, and from where', function () {
    $this->freezeSecond();
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create(['pool_url' => OLD_POOL]);

    $this->actingAs($user)
        ->withServerVariables(['REMOTE_ADDR' => '198.51.100.23'])
        ->withHeader('User-Agent', 'RigTest/2.0')
        ->patch(route('miners.pool.update', $miner), ['pool_url' => NEW_POOL])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('miners.show', $miner))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Pool changed.']);

    expect($miner->fresh()->pool_url)->toBe(NEW_POOL);
    expect(PoolChange::query()->sole())
        ->miner_id->toBe($miner->id)
        ->user_id->toBe($user->id)
        ->old_pool_url->toBe(OLD_POOL)
        ->new_pool_url->toBe(NEW_POOL)
        ->ip_address->toBe('198.51.100.23')
        ->user_agent->toBe('RigTest/2.0')
        ->created_at->toEqual(now());
});

it('changes only the pool URL', function () {
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create(['pool_url' => OLD_POOL]);

    $this->actingAs($user)
        ->patch(route('miners.pool.update', $miner), [
            'pool_url' => NEW_POOL,
            'name' => 'renamed',
            'ip_address' => '10.9.9.9',
            'worker_name' => 'attacker.worker',
            'user_id' => User::factory()->create()->id,
        ])
        ->assertSessionHasNoErrors();

    expect($miner->fresh())
        ->pool_url->toBe(NEW_POOL)
        ->name->toBe($miner->name)
        ->ip_address->toBe($miner->ip_address)
        ->worker_name->toBe($miner->worker_name)
        ->user_id->toBe($user->id);
});

it('keeps the full history across several changes', function () {
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create(['pool_url' => OLD_POOL]);

    $this->actingAs($user)->patch(route('miners.pool.update', $miner), ['pool_url' => NEW_POOL]);
    $this->actingAs($user)->patch(route('miners.pool.update', $miner), ['pool_url' => OLD_POOL]);

    expect(PoolChange::query()->orderBy('id')->get(['old_pool_url', 'new_pool_url'])->toArray())->toBe([
        ['old_pool_url' => OLD_POOL, 'new_pool_url' => NEW_POOL],
        ['old_pool_url' => NEW_POOL, 'new_pool_url' => OLD_POOL],
    ]);
});

it('answers 404 and writes nothing for another user\'s miner', function () {
    $miner = Miner::factory()->create(['pool_url' => OLD_POOL]);

    $this->actingAs(User::factory()->create())
        ->patch(route('miners.pool.update', $miner), ['pool_url' => NEW_POOL])
        ->assertNotFound();

    expectNothingWritten($miner);
});

it('sends guests to the login page and writes nothing', function () {
    $miner = Miner::factory()->create(['pool_url' => OLD_POOL]);

    $this->patch(route('miners.pool.update', $miner), ['pool_url' => NEW_POOL])
        ->assertRedirect(route('login'));

    expectNothingWritten($miner);
});

it('rejects an invalid pool URL and writes nothing', function (mixed $poolUrl, string $message) {
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create(['pool_url' => OLD_POOL]);

    $this->actingAs($user)
        ->patch(route('miners.pool.update', $miner), ['pool_url' => $poolUrl])
        ->assertSessionHasErrors(['pool_url' => $message]);

    expectNothingWritten($miner);
})->with([
    'missing' => ['', 'The pool URL field is required.'],
    'not a stratum URL' => ['https://pool.example.com:3333', 'The pool URL must start with stratum+tcp:// or stratum+ssl://.'],
    'with a path' => ['stratum+tcp://pool.example.com:3333/x', "The pool URL can't have a path, query, or fragment."],
    'not text' => [['stratum+tcp://pool.example.com:3333'], 'The pool URL field must be a string.'],
]);

it('rejects the pool the miner already uses, in any letter case, and writes nothing', function () {
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create(['pool_url' => OLD_POOL]);

    $this->actingAs($user)
        ->patch(route('miners.pool.update', $miner), ['pool_url' => strtoupper(OLD_POOL)])
        ->assertSessionHasErrors(['pool_url' => 'The miner already uses this pool.']);

    expectNothingWritten($miner);
});

it('limits each user to 10 pool changes a minute and writes nothing past the limit', function () {
    $this->freezeSecond();
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create(['pool_url' => OLD_POOL]);

    foreach (range(1, 10) as $port) {
        $this->actingAs($user)
            ->patch(route('miners.pool.update', $miner), ['pool_url' => "stratum+tcp://pool.example.com:{$port}"])
            ->assertSessionHasNoErrors();
    }

    $this->actingAs($user)
        ->patch(route('miners.pool.update', $miner), ['pool_url' => NEW_POOL])
        ->assertHeader('Retry-After')
        ->assertSessionHasErrors(['pool_url' => 'Too many pool changes. Try again in 60 seconds.']);

    expect(PoolChange::query()->count())->toBe(10)
        ->and($miner->fresh()->pool_url)->toBe('stratum+tcp://pool.example.com:10');
});

it('limits each IP address to 30 pool changes a minute across accounts', function () {
    $this->freezeSecond();
    $users = User::factory()->count(4)->create();
    $miners = $users->map(fn (User $user) => Miner::factory()->for($user)->create(['pool_url' => OLD_POOL]));

    foreach (range(0, 29) as $attempt) {
        $index = intdiv($attempt, 10);
        $this->actingAs($users[$index])
            ->patch(route('miners.pool.update', $miners[$index]), ['pool_url' => 'stratum+tcp://pool.example.com:'.($attempt + 1)])
            ->assertSessionHasNoErrors();
    }

    $this->actingAs($users[3])
        ->patch(route('miners.pool.update', $miners[3]), ['pool_url' => NEW_POOL])
        ->assertSessionHasErrors(['pool_url' => 'Too many pool changes. Try again in 60 seconds.']);

    expect(PoolChange::query()->count())->toBe(30)
        ->and($miners[3]->fresh()->pool_url)->toBe(OLD_POOL);
});
