<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
    }

    /**
     * Pool changes are limited per user, so a stolen session can't repoint a
     * whole fleet at once, and per IP address, so one client can't do it
     * across many accounts. Avatar uploads are limited per user, since each
     * one is decoded and re-encoded. A limited request answers with a form
     * error that says how long to wait.
     */
    protected function configureRateLimiting(): void
    {
        $tooManyPoolChanges = $this->formErrorWhenLimited('pool_url', 'Too many pool changes. Try again in :seconds seconds.');

        RateLimiter::for('pool-changes', fn (Request $request): array => [
            Limit::perMinute(10)->by('user:'.$request->user()?->id)->response($tooManyPoolChanges),
            Limit::perMinute(30)->by('ip:'.$request->ip())->response($tooManyPoolChanges),
        ]);

        RateLimiter::for('avatar-uploads', fn (Request $request): Limit => Limit::perMinute(10)
            ->by('user:'.$request->user()?->id)
            ->response($this->formErrorWhenLimited('avatar', 'Too many uploads. Try again in :seconds seconds.')));
    }

    /**
     * A rate-limit response that sends the user back to the form with the
     * wait time as the field's error, keeping the Retry-After headers.
     *
     * @return Closure(Request, array<string, int>): RedirectResponse
     */
    protected function formErrorWhenLimited(string $field, string $message): Closure
    {
        return function (Request $request, array $headers) use ($field, $message): RedirectResponse {
            $seconds = $headers['Retry-After'] ?? null;

            return back()
                ->withErrors([$field => __($message, ['seconds' => is_int($seconds) ? $seconds : 60])])
                ->withHeaders($headers);
        };
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Fail loudly in development and tests on lazy loading, unknown
        // attributes, and silently dropped mass assignment.
        Model::shouldBeStrict(! app()->isProduction());

        URL::forceHttps(app()->isProduction());

        Password::defaults(function (): Password {
            $password = Password::min(12)->mixedCase()->letters()->numbers()->symbols();

            // The breach check calls an outside service, so only production runs it.
            return app()->isProduction() ? $password->uncompromised() : $password;
        });
    }
}
