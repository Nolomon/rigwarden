<?php

use App\Rules\PoolUrl;

/**
 * Run the rule and return its message, or null when the value passes.
 */
function poolUrlError(mixed $value): ?string
{
    $error = null;

    (new PoolUrl)->validate('pool_url', $value, function (string $message) use (&$error): void {
        $error = $message;
    });

    return $error;
}

it('accepts a stratum URL with a host and port', function (string $url) {
    expect(poolUrlError($url))->toBeNull();
})->with([
    'tcp with a host name' => 'stratum+tcp://pool.example.com:3333',
    'ssl with a host name' => 'stratum+ssl://btc.pool-1.example.org:443',
    'single-label host' => 'stratum+tcp://localhost:3333',
    'IPv4 host' => 'stratum+tcp://203.0.113.10:3333',
    'bracketed IPv6 host' => 'stratum+ssl://[2001:db8::1]:4444',
    'lowest port' => 'stratum+tcp://pool.example.com:1',
    'highest port' => 'stratum+tcp://pool.example.com:65535',
]);

it('rejects a URL with another scheme', function (string $url) {
    expect(poolUrlError($url))->toBe('The :attribute must start with stratum+tcp:// or stratum+ssl://.');
})->with([
    'http' => 'http://pool.example.com:3333',
    'bare stratum' => 'stratum://pool.example.com:3333',
    'stratum v2' => 'stratum2+tcp://pool.example.com:3333',
    'no scheme' => 'pool.example.com:3333',
    'scheme not at the start' => ' stratum+tcp://pool.example.com:3333',
]);

it('rejects credentials in the URL', function () {
    expect(poolUrlError('stratum+tcp://user:secret@pool.example.com:3333'))
        ->toBe("The :attribute can't contain a user name or password. Put the account in the worker name.");
});

it('rejects a path, query, or fragment', function (string $url) {
    expect(poolUrlError($url))->toBe("The :attribute can't have a path, query, or fragment.");
})->with([
    'path' => 'stratum+tcp://pool.example.com:3333/mine',
    'trailing slash' => 'stratum+tcp://pool.example.com:3333/',
    'query' => 'stratum+tcp://pool.example.com:3333?worker=evil',
    'fragment' => 'stratum+tcp://pool.example.com:3333#x',
]);

it('rejects a URL without a port', function (string $url) {
    expect(poolUrlError($url))->toBe('The :attribute needs a port, such as :3333.');
})->with([
    'host name' => 'stratum+tcp://pool.example.com',
    'IPv6' => 'stratum+tcp://[2001:db8::1]',
    'unclosed IPv6 bracket' => 'stratum+tcp://[2001:db8::1:3333',
]);

it('rejects a port outside 1 to 65535', function (string $url) {
    expect(poolUrlError($url))->toBe('The :attribute port must be a number from 1 to 65535.');
})->with([
    'zero' => 'stratum+tcp://pool.example.com:0',
    'too high' => 'stratum+tcp://pool.example.com:65536',
    'leading zero' => 'stratum+tcp://pool.example.com:03333',
    'empty' => 'stratum+tcp://pool.example.com:',
    'not a number' => 'stratum+tcp://pool.example.com:abc',
    'trailing newline' => "stratum+tcp://pool.example.com:3333\n",
    'second port' => 'stratum+tcp://pool.example.com:3333:4444',
]);

it('rejects an invalid host', function (string $url) {
    expect(poolUrlError($url))->toBe('The :attribute must use a valid host name or IP address.');
})->with([
    'empty' => 'stratum+tcp://:3333',
    'out-of-range IPv4' => 'stratum+tcp://256.1.1.1:3333',
    'short IPv4' => 'stratum+tcp://10.0.1:3333',
    'label starts with a dash' => 'stratum+tcp://-pool.example.com:3333',
    'label ends with a dash' => 'stratum+tcp://pool-.example.com:3333',
    'empty label' => 'stratum+tcp://pool..example.com:3333',
    'trailing dot' => 'stratum+tcp://pool.example.com.:3333',
    'underscore' => 'stratum+tcp://pool_1.example.com:3333',
    'space' => 'stratum+tcp://pool example.com:3333',
    'label over 63 characters' => 'stratum+tcp://'.str_repeat('a', 64).'.example.com:3333',
    'bad bracketed IPv6' => 'stratum+tcp://[2001:db8::zz]:3333',
    'bracketed IPv4' => 'stratum+tcp://[203.0.113.10]:3333',
    'non-ASCII host' => 'stratum+tcp://pööl.example.com:3333',
]);

it('asks for brackets around an IPv6 host', function (string $url) {
    expect(poolUrlError($url))->toBe('The :attribute must put an IPv6 address in brackets, such as [2001:db8::1]:3333.');
})->with([
    'with a port' => 'stratum+tcp://2001:db8::1:3333',
    'without a port' => 'stratum+tcp://2001:db8::1',
]);

it('rejects a value that is not text', function () {
    expect(poolUrlError(['stratum+tcp://pool.example.com:3333']))->toBe('The :attribute must be text.');
});
