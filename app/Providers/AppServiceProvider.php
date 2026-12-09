<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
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
     * across many accounts. A limited change answers with a form error.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('pool-changes', fn (Request $request): array => [
            Limit::perMinute(10)->by('user:'.$request->user()?->id)->response($this->tooManyPoolChanges(...)),
            Limit::perMinute(30)->by('ip:'.$request->ip())->response($this->tooManyPoolChanges(...)),
        ]);
    }

    /**
     * Send the user back to the form with the wait time as the error.
     *
     * @param  array<string, int>  $headers
     */
    protected function tooManyPoolChanges(Request $request, array $headers): RedirectResponse
    {
        return back()
            ->withErrors(['pool_url' => __('Too many pool changes. Try again in :seconds seconds.', [
                'seconds' => $headers['Retry-After'] ?? 60,
            ])])
            ->withHeaders($headers);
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

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
