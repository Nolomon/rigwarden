<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;

/**
 * Turn on 2FA for the signed-in user from the security page, as the setup
 * dialog does.
 */
function confirmTwoFactorFromSecurityPage(User $user): void
{
    test()->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->from(route('security.edit'))
        ->post(route('two-factor.enable'));

    $google2fa = app(Google2FA::class);
    $code = $google2fa->getCurrentOtp(decrypt((string) $user->fresh()?->two_factor_secret));

    test()->from(route('security.edit'))
        ->post(route('two-factor.confirm'), ['code' => $code])
        ->assertRedirect(route('security.edit'));
}

test('shows the recovery codes once, right after 2FA is confirmed', function () {
    $user = User::factory()->create();

    confirmTwoFactorFromSecurityPage($user);
    $codes = $user->fresh()?->recoveryCodes();

    $this->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('newRecoveryCodes', $codes)
            ->where('recoveryCodesLeft', 8),
        );

    $this->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('newRecoveryCodes', null)
            ->where('recoveryCodesLeft', 8),
        );
});

test('shows new recovery codes once after regenerating them', function () {
    $user = User::factory()->create();
    confirmTwoFactorFromSecurityPage($user);
    $this->get(route('security.edit'));

    $this->from(route('security.edit'))
        ->post(route('two-factor.regenerate-recovery-codes'))
        ->assertRedirect(route('security.edit'));
    $newCodes = $user->fresh()?->recoveryCodes();

    $this->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('newRecoveryCodes', $newCodes));
    $this->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('newRecoveryCodes', null));
});

test('never shows recovery codes again after that', function () {
    $user = User::factory()->create();
    confirmTwoFactorFromSecurityPage($user);
    $this->get(route('security.edit'));

    $this->getJson('/user/two-factor-recovery-codes')
        ->assertNotFound()
        ->assertDontSee($user->fresh()?->recoveryCodes()[0] ?? '');
});

test('counts the recovery codes left after one is used', function () {
    $user = User::factory()->create();
    confirmTwoFactorFromSecurityPage($user);
    $user->replaceRecoveryCode($user->recoveryCodes()[0]);

    $this->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('recoveryCodesLeft', 7));
});
