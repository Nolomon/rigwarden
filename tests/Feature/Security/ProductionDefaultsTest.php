<?php

use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\MissingAttributeException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

test('production requires long, mixed, uncompromised passwords', function () {
    app()->detectEnvironment(fn () => 'production');
    Http::preventStrayRequests();
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);

    $rules = ['password' => Password::defaults()];

    expect(Validator::make(['password' => 'password'], $rules)->fails())->toBeTrue()
        ->and(Validator::make(['password' => 'correct-horse-9'], $rules)->fails())->toBeTrue()
        // Meets every rule except the 12-character minimum.
        ->and(Validator::make(['password' => 'Ab-9xyzwq'], $rules)->fails())->toBeTrue()
        ->and(Validator::make(['password' => 'Correct-Horse-Battery-9'], $rules)->passes())->toBeTrue();
});

test('production rejects passwords found in breaches', function () {
    app()->detectEnvironment(fn () => 'production');
    $password = 'Correct-Horse-Battery-9';
    $suffix = strtoupper(substr(sha1($password), 5));
    Http::preventStrayRequests();
    Http::fake(['api.pwnedpasswords.com/*' => Http::response("{$suffix}:42")]);

    expect(Validator::make(['password' => $password], ['password' => Password::defaults()])->fails())->toBeTrue();
});

test('models are strict outside production', function () {
    $user = User::query()->select('id')->findOrFail(User::factory()->create()->id);

    expect(fn () => $user->email)->toThrow(MissingAttributeException::class);
});

test('production generates HTTPS URLs and redirects', function () {
    app()->detectEnvironment(fn () => 'production');
    (new AppServiceProvider(app()))->boot();

    expect(url('/dashboard'))->toStartWith('https://')
        ->and(redirect()->route('dashboard')->getTargetUrl())->toStartWith('https://');
});

test('production refuses destructive database commands', function () {
    app()->detectEnvironment(fn () => 'production');
    (new AppServiceProvider(app()))->boot();

    expect(Artisan::call('db:wipe', ['--force' => true]))->toBe(Command::FAILURE)
        ->and(Schema::hasTable('users'))->toBeTrue();
});

test('session cookies are secure in production', function () {
    expect(config('session.secure'))->toBeFalsy();

    $original = [$_SERVER['APP_ENV'] ?? null, $_ENV['APP_ENV'] ?? null];
    $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'production';

    try {
        $config = require config_path('session.php');
    } finally {
        [$_SERVER['APP_ENV'], $_ENV['APP_ENV']] = $original;
    }

    expect($config['secure'])->toBeTrue();
});

test('session cookies are secure when APP_ENV is unset, which the app treats as production', function () {
    $original = [$_SERVER['APP_ENV'] ?? null, $_ENV['APP_ENV'] ?? null, getenv('APP_ENV')];
    unset($_SERVER['APP_ENV'], $_ENV['APP_ENV']);
    putenv('APP_ENV');

    try {
        $app = require config_path('app.php');
        $session = require config_path('session.php');
    } finally {
        [$_SERVER['APP_ENV'], $_ENV['APP_ENV']] = $original;
        if ($original[2] !== false) {
            putenv("APP_ENV={$original[2]}");
        }
    }

    expect($app['env'])->toBe('production')
        ->and($session['secure'])->toBeTrue();
});
