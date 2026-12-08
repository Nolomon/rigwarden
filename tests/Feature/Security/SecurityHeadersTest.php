<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;

test('pages send security headers with a nonce-based content security policy', function () {
    $response = $this->get(route('home'))->assertOk();

    $nonce = Vite::cspNonce();
    expect($nonce)->toBeString()->not->toBeEmpty();

    $csp = (string) $response->headers->get('Content-Security-Policy');
    expect($csp)
        ->toContain("default-src 'self'")
        ->toContain("script-src 'self' 'nonce-{$nonce}'")
        ->toContain("object-src 'none'")
        ->toContain("frame-ancestors 'none'")
        ->not->toContain('unsafe-eval');

    $response
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
        ->assertHeaderMissing('Strict-Transport-Security');
});

test('the inline theme script carries the policy nonce', function () {
    // withoutVite() stubs asset tags, but the layout's own inline script is real.
    $html = $this->get(route('home'))->getContent();

    expect($html)->toContain('<script nonce="'.Vite::cspNonce().'">');
});

test('HSTS is sent only over HTTPS in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->get('http://localhost/up')->assertHeaderMissing('Strict-Transport-Security');

    $this->get('https://localhost/up')
        ->assertHeader('Strict-Transport-Security', 'max-age=63072000; includeSubDomains');
});

test('the debug error page is sent without a content security policy so its scripts run', function () {
    config(['app.debug' => true]);
    Route::get('/broken', fn () => throw new RuntimeException('Broken on purpose.'));

    $response = $this->get('/broken');

    $response->assertInternalServerError()
        ->assertHeaderMissing('Content-Security-Policy')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

test('error pages keep the content security policy when debug mode is off', function () {
    config(['app.debug' => false]);
    Route::get('/broken', fn () => throw new RuntimeException('Broken on purpose.'));

    $response = $this->get('/broken');

    $response->assertInternalServerError()->assertHeader('Content-Security-Policy');
});

test('the health page drops the content security policy only in debug mode', function () {
    config(['app.debug' => true]);
    $this->get('/up')->assertOk()->assertHeaderMissing('Content-Security-Policy');

    config(['app.debug' => false]);
    $this->get('/up')->assertOk()->assertHeader('Content-Security-Policy');
});

test('responses from global middleware, such as maintenance mode, carry the security headers', function () {
    config(['app.debug' => true]);
    $this->app->maintenanceMode()->activate([]);

    try {
        $response = $this->get(route('home'));
    } finally {
        $this->app->maintenanceMode()->deactivate();
    }

    $response->assertServiceUnavailable()
        ->assertHeader('Content-Security-Policy')
        ->assertHeader('X-Frame-Options', 'DENY');
});
