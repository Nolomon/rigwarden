<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Http\Requests\Settings\TwoFactorAuthenticationRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class SecurityController extends Controller
{
    /**
     * Show the user's security settings page. Until the user confirms their
     * password, it shows only the confirmation form, in place, and none of
     * their security details.
     */
    public function edit(TwoFactorAuthenticationRequest $request, #[CurrentUser] User $user): Response
    {
        if (Features::canManageTwoFactorAuthentication()) {
            $request->ensureStateIsValid();
        }

        if ($this->needsPasswordConfirmation($request)) {
            // Both the password and the passkey confirmation return here.
            redirect()->setIntendedUrl(route('security.edit'));

            return Inertia::render('settings/security', ['passwordConfirmed' => false]);
        }

        $props = [
            'passwordConfirmed' => true,
            'canManageTwoFactor' => Features::canManageTwoFactorAuthentication(),
            'canManagePasskeys' => Features::canManagePasskeys(),
            'passkeys' => Features::canManagePasskeys()
                ? $user
                    ->passkeys()
                    ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
                    ->latest()
                    ->get()
                    ->map(fn ($passkey) => [
                        'id' => $passkey->id,
                        'name' => $passkey->name,
                        'authenticator' => $passkey->authenticator,
                        'created_at_diff' => $passkey->created_at?->diffForHumans(),
                        'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
                    ])
                    ->values()
                    ->all()
                : [],
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ];

        if (Features::canManageTwoFactorAuthentication()) {
            $twoFactorEnabled = $user->hasEnabledTwoFactorAuthentication();

            $props['twoFactorEnabled'] = $twoFactorEnabled;
            $props['requiresConfirmation'] = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
            $props['recoveryCodesLeft'] = $twoFactorEnabled ? count($user->recoveryCodes()) : 0;
            $props['newRecoveryCodes'] = $twoFactorEnabled && $this->recoveryCodesWereJustGenerated($request)
                ? $user->recoveryCodes()
                : null;
        }

        return Inertia::render('settings/security', $props);
    }

    /**
     * Update the user's password.
     */
    public function update(PasswordUpdateRequest $request, #[CurrentUser] User $user): RedirectResponse
    {
        $password = $request->string('password')->value();

        $user->update(['password' => $password]);

        // Other devices still hold the old password hash, so AuthenticateSession
        // signs them out. This keeps this device's remember-me cookie valid.
        Auth::logoutOtherDevices($password);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Password updated.')]);

        return back();
    }

    /**
     * Whether the user's last password confirmation is missing or too old,
     * by the same rule as Laravel's RequirePassword middleware.
     */
    private function needsPasswordConfirmation(Request $request): bool
    {
        $confirmedAt = $request->session()->get('auth.password_confirmed_at', 0);
        $elapsed = Date::now()->unix() - (is_int($confirmedAt) ? $confirmedAt : 0);

        return $elapsed > config()->integer('auth.password_timeout', 10800);
    }

    /**
     * Recovery codes are shown once: on the page that follows confirming
     * two-factor authentication or regenerating the codes.
     */
    private function recoveryCodesWereJustGenerated(Request $request): bool
    {
        return in_array($request->session()->get('status'), [
            Fortify::TWO_FACTOR_AUTHENTICATION_CONFIRMED,
            Fortify::RECOVERY_CODES_GENERATED,
        ], true);
    }
}
