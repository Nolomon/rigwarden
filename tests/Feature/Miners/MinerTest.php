<?php

use App\Models\Miner;
use App\Models\PoolChange;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A valid add-miner form.
 *
 * @return array<string, string>
 */
function minerForm(array $overrides = []): array
{
    return [
        'name' => 'rig-01',
        'ip_address' => '192.168.1.20',
        'pool_url' => 'stratum+tcp://pool.example.com:3333',
        'worker_name' => 'account.rig01',
        ...$overrides,
    ];
}

it('sends guests to the login page', function (string $method, string $uri) {
    $this->call($method, $uri)->assertRedirect(route('login'));
})->with([
    'list' => ['GET', '/miners'],
    'add form' => ['GET', '/miners/create'],
    'add' => ['POST', '/miners'],
    'show' => ['GET', '/miners/1'],
]);

describe('index', function () {
    it('lists only the signed-in user\'s miners, by name', function () {
        $user = User::factory()->create();
        Miner::factory()->for($user)->create(['name' => 'rig-b']);
        Miner::factory()->for($user)->create(['name' => 'rig-a']);
        Miner::factory()->create(['name' => 'someone-elses-rig']);

        $this->actingAs($user)
            ->get(route('miners.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('miners/index')
                ->where('miners.total', 2)
                ->where('miners.data.0.name', 'rig-a')
                ->where('miners.data.1.name', 'rig-b'));
    });

    it('shares only the listed miner fields', function () {
        $user = User::factory()->create();
        $miner = Miner::factory()->for($user)->create();

        $this->actingAs($user)
            ->get(route('miners.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('miners.data.0', [
                    'id' => $miner->id,
                    'name' => $miner->name,
                    'ip_address' => $miner->ip_address,
                    'pool_url' => $miner->pool_url,
                    'worker_name' => $miner->worker_name,
                ]));
    });
});

describe('store', function () {
    it('adds a miner for the user and records its initial pool', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->withHeader('User-Agent', 'RigTest/1.0')
            ->post(route('miners.store'), minerForm());

        $miner = Miner::query()->sole();
        $response->assertSessionHasNoErrors()->assertRedirect(route('miners.show', $miner));

        expect($miner)
            ->user_id->toBe($user->id)
            ->name->toBe('rig-01')
            ->ip_address->toBe('192.168.1.20')
            ->pool_url->toBe('stratum+tcp://pool.example.com:3333')
            ->worker_name->toBe('account.rig01');

        expect(PoolChange::query()->sole())
            ->miner_id->toBe($miner->id)
            ->user_id->toBe($user->id)
            ->old_pool_url->toBeNull()
            ->new_pool_url->toBe('stratum+tcp://pool.example.com:3333')
            ->ip_address->toBe('203.0.113.7')
            ->user_agent->toBe('RigTest/1.0');
    });

    it('ignores a user_id in the form', function () {
        $user = User::factory()->create();
        $victim = User::factory()->create();

        $this->actingAs($user)
            ->post(route('miners.store'), minerForm(['user_id' => $victim->id]))
            ->assertSessionHasNoErrors();

        expect(Miner::query()->sole()->user_id)->toBe($user->id);
    });

    it('stores the pool URL in lowercase', function () {
        $this->actingAs(User::factory()->create())
            ->post(route('miners.store'), minerForm(['pool_url' => 'STRATUM+SSL://Pool.Example.COM:4444']))
            ->assertSessionHasNoErrors();

        expect(Miner::query()->sole()->pool_url)->toBe('stratum+ssl://pool.example.com:4444');
    });

    it('requires every field', function () {
        $this->actingAs(User::factory()->create())
            ->post(route('miners.store'), [])
            ->assertSessionHasErrors([
                'name' => 'The name field is required.',
                'ip_address' => 'The IP address field is required.',
                'pool_url' => 'The pool URL field is required.',
                'worker_name' => 'The worker name field is required.',
            ]);

        expect(Miner::query()->count())->toBe(0);
    });

    it('rejects an invalid field and writes nothing', function (string $field, string $value, string $message) {
        $this->actingAs(User::factory()->create())
            ->post(route('miners.store'), minerForm([$field => $value]))
            ->assertSessionHasErrors([$field => $message]);

        expect(Miner::query()->count())->toBe(0)
            ->and(PoolChange::query()->count())->toBe(0);
    })->with([
        'pool URL with credentials' => ['pool_url', 'stratum+tcp://user:pass@pool.example.com:3333', "The pool URL can't contain a user name or password. Put the account in the worker name."],
        'pool URL over 255 characters' => ['pool_url', 'stratum+tcp://'.str_repeat('a', 63).'.'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 50).'.com:3333', 'The pool URL field must not be greater than 255 characters.'],
        'IP address' => ['ip_address', '192.168.1.300', 'The IP address field must be a valid IP address.'],
        'worker name' => ['worker_name', 'account rig01', 'The worker name may only contain letters, numbers, dots, dashes, and underscores, and must start with a letter or number.'],
        'name over 100 characters' => ['name', str_repeat('r', 101), 'The name field must not be greater than 100 characters.'],
        'name that is not valid UTF-8' => ['name', "rig-\xFF\xFE", 'The name can only contain letters, numbers, spaces, and symbols.'],
        'name with a control character' => ['name', "rig\x07-01", 'The name can only contain letters, numbers, spaces, and symbols.'],
    ]);

    it('stores the user agent as valid text without NUL bytes', function () {
        $this->actingAs(User::factory()->create())
            ->withHeader('User-Agent', "Rig\xFFTest\x00/1.0")
            ->post(route('miners.store'), minerForm())
            ->assertSessionHasNoErrors();

        expect(PoolChange::query()->sole()->user_agent)->toBe('Rig?Test/1.0');
    });

    it('rejects a name the user already gave another miner', function () {
        $user = User::factory()->create();
        Miner::factory()->for($user)->create(['name' => 'rig-01']);

        $this->actingAs($user)
            ->post(route('miners.store'), minerForm(['name' => 'rig-01']))
            ->assertSessionHasErrors(['name' => 'You already have a miner with this name.']);
    });

    it('allows a name another user already uses', function () {
        Miner::factory()->create(['name' => 'rig-01']);

        $this->actingAs(User::factory()->create())
            ->post(route('miners.store'), minerForm(['name' => 'rig-01']))
            ->assertSessionHasNoErrors();
    });
});

describe('show', function () {
    it('shows the miner with its pool history, newest first', function () {
        $user = User::factory()->create();
        $miner = Miner::factory()->for($user)->create();
        $older = PoolChange::factory()->for($miner)->create(['created_at' => now()->subDay()]);
        $newer = PoolChange::factory()->for($miner)->create(['created_at' => now()]);

        $this->actingAs($user)
            ->get(route('miners.show', $miner))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('miners/show')
                ->where('miner.id', $miner->id)
                ->where('history.total', 2)
                ->where('history.data.0', [
                    'id' => $newer->id,
                    'old_pool_url' => $newer->old_pool_url,
                    'new_pool_url' => $newer->new_pool_url,
                    'changed_by' => $user->name,
                    'ip_address' => $newer->ip_address,
                    'user_agent' => $newer->user_agent,
                    'created_at' => $newer->created_at->toIso8601String(),
                ])
                ->where('history.data.1.id', $older->id));
    });

    it('answers 404 for another user\'s miner', function () {
        $miner = Miner::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('miners.show', $miner))
            ->assertNotFound();
    });

    it('answers 404 for an ID that isn\'t a number', function () {
        $this->actingAs(User::factory()->create())
            ->get('/miners/abc')
            ->assertNotFound();
    });
});
