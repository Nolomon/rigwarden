<?php

use App\Models\User;
use Laravel\Fortify\Features;
use PragmaRX\Google2FA\Google2FA;

// TOTP 2FA is a product requirement, so turning it off must fail these tests, not skip them.
beforeEach(function () {
    expect(Features::enabled(Features::twoFactorAuthentication()))->toBeTrue();
});

/**
 * The TOTP code an authenticator app shows now, or `$windowOffset` 30-second
 * windows from now. Fortify accepts one window of clock drift either way.
 */
function currentTotp(User $user, int $windowOffset = 0): string
{
    $google2fa = app(Google2FA::class);
    $secret = decrypt((string) $user->fresh()?->two_factor_secret);

    return $google2fa->oathTotp($secret, $google2fa->getTimestamp() + $windowOffset);
}

/**
 * A user who has enabled and confirmed TOTP 2FA.
 */
function userWithConfirmedTwoFactor(): User
{
    $user = User::factory()->create();

    test()->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('two-factor.enable'))
        ->assertSessionHasNoErrors();

    // Remembered so a test can try to replay exactly this code.
    test()->spentTotp = currentTotp($user);
    test()->post(route('two-factor.confirm'), ['code' => test()->spentTotp])
        ->assertSessionHasNoErrors();

    test()->post(route('logout'));

    return $user->fresh() ?? $user;
}

test('enabling 2FA requires a recent password confirmation', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('two-factor.enable'))
        ->assertRedirect(route('password.confirm'));

    expect($user->fresh()?->two_factor_secret)->toBeNull();
});

test('2FA stays off until a valid code confirms the authenticator', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('two-factor.enable'));

    $this->post(route('two-factor.confirm'), ['code' => '000000'])
        ->assertSessionHasErrorsIn('confirmTwoFactorAuthentication', 'code');
    expect($user->fresh()?->hasEnabledTwoFactorAuthentication())->toBeFalse();

    $this->post(route('two-factor.confirm'), ['code' => currentTotp($user)])
        ->assertSessionHasNoErrors();
    expect($user->fresh()?->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('the 2FA secret and recovery codes are encrypted at rest', function () {
    $user = userWithConfirmedTwoFactor();
    $row = DB::table('users')->find($user->id);

    expect($row->two_factor_secret)->not->toBe(decrypt($row->two_factor_secret))
        ->and($row->two_factor_recovery_codes)->not->toContain($user->recoveryCodes()[0]);
});

test('a password alone does not sign in a user with 2FA', function () {
    $user = userWithConfirmedTwoFactor();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('a valid TOTP code completes the sign-in', function () {
    $user = userWithConfirmedTwoFactor();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    // The current window's code was spent confirming setup, so use the next one.
    $this->post(route('two-factor.login.store'), ['code' => currentTotp($user, windowOffset: 1)])
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

test('a TOTP code cannot be replayed', function () {
    $user = userWithConfirmedTwoFactor();
    $spentCode = $this->spentTotp;

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->post(route('two-factor.login.store'), ['code' => $spentCode])
        ->assertSessionHasErrors('code');

    $this->assertGuest();
});

test('a wrong TOTP code is rejected', function () {
    $user = userWithConfirmedTwoFactor();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->post(route('two-factor.login.store'), ['code' => '123456'])
        ->assertRedirect(route('two-factor.login'))
        ->assertSessionHasErrors('code');

    $this->assertGuest();
});

test('a recovery code signs in once and is then used up', function () {
    $user = userWithConfirmedTwoFactor();
    $recoveryCode = $user->recoveryCodes()[0];

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->post(route('two-factor.login.store'), ['recovery_code' => $recoveryCode]);
    $this->assertAuthenticatedAs($user);

    // Removed, not swapped for a new code the user has never seen.
    expect($user->fresh()?->recoveryCodes())->not->toContain($recoveryCode)->toHaveCount(7);

    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->post(route('two-factor.login.store'), ['recovery_code' => $recoveryCode])
        ->assertSessionHasErrors('recovery_code');
    $this->assertGuest();
});

test('regenerating recovery codes invalidates the old ones', function () {
    $user = userWithConfirmedTwoFactor();
    $oldCodes = $user->recoveryCodes();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('two-factor.regenerate-recovery-codes'))
        ->assertSessionHasNoErrors();

    expect(array_intersect($oldCodes, $user->fresh()?->recoveryCodes() ?? []))->toBeEmpty();
});
