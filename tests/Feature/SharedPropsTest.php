<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('pages share only an allow-listed view of the signed-in user', function () {
    $user = User::factory()->create(['name' => 'Ada Miner']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('auth.user', [
                'id' => $user->id,
                'name' => 'Ada Miner',
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'two_factor_enabled' => false,
                'avatar' => null,
            ]));
});

test('guests get no user and see the landing page', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('<meta name="application-name" content="'.config('app.name').'">', escape: false)
        ->assertInertia(fn (Assert $page) => $page
            ->component('welcome')
            ->where('auth.user', null));
});
