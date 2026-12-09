<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_page_is_displayed()
    {
        $this->requireFortifyFeature(Features::twoFactorAuthentication());

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);
        Features::passkeys([
            'confirmPassword' => true,
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/security')
                ->where('canManagePasskeys', true)
                ->where('passkeys', [])
                ->where('canManageTwoFactor', true)
                ->where('twoFactorEnabled', false),
            );
    }

    public function test_security_page_asks_for_the_password_in_place_and_shows_nothing_else_until_then()
    {
        $user = User::factory()->create();
        $user->passkeys()->create([
            'name' => 'Laptop',
            'credential_id' => 'credential-id',
            'credential' => [],
        ]);

        $this->actingAs($user)
            ->get(route('security.edit'))
            ->assertOk()
            ->assertSessionHas('url.intended', route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/security')
                ->where('passwordConfirmed', false)
                ->missing('passkeys')
                ->missing('twoFactorEnabled')
                ->missing('newRecoveryCodes'),
            );
    }

    public function test_security_page_asks_again_once_the_confirmation_expires()
    {
        $user = User::factory()->create();
        $expiredAt = time() - config()->integer('auth.password_timeout') - 1;

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => $expiredAt])
            ->get(route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('passwordConfirmed', false));
    }

    public function test_confirming_the_password_returns_to_the_security_page()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('security.edit'));

        $this->post(route('password.confirm.store'), ['password' => 'password'])
            ->assertRedirect(route('security.edit'));

        $this->get(route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('passwordConfirmed', true));
    }

    public function test_security_page_renders_without_two_factor_when_feature_is_disabled()
    {
        $this->requireFortifyFeature(Features::twoFactorAuthentication());

        config(['fortify.features' => []]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/security')
                ->where('canManagePasskeys', false)
                ->where('passkeys', [])
                ->where('canManageTwoFactor', false)
                ->missing('twoFactorEnabled')
                ->missing('requiresConfirmation'),
            );
    }

    public function test_password_can_be_updated()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('security.edit'))
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'Correct-Horse-Battery-9',
                'password_confirmation' => 'Correct-Horse-Battery-9',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.edit'));

        $this->assertTrue(Hash::check('Correct-Horse-Battery-9', $user->refresh()->password));
    }

    public function test_changing_the_password_signs_out_other_sessions()
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $hashBeforeChange = session('password_hash_web');

        $this->from(route('security.edit'))->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'Correct-Horse-Battery-9',
            'password_confirmation' => 'Correct-Horse-Battery-9',
        ]);

        $this->get(route('dashboard'))->assertOk();
        $this->withSession(['password_hash_web' => $hashBeforeChange])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_correct_password_must_be_provided_to_update_password()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('security.edit'))
            ->put(route('user-password.update'), [
                'current_password' => 'wrong-password',
                'password' => 'Correct-Horse-Battery-9',
                'password_confirmation' => 'Correct-Horse-Battery-9',
            ]);

        $response
            ->assertSessionHasErrors('current_password')
            ->assertRedirect(route('security.edit'));
    }
}
