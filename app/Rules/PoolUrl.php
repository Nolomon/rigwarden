<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * A Stratum pool address: stratum+tcp:// or stratum+ssl://, a host name or IP
 * address, an explicit port, and nothing else. Credentials, paths, queries and
 * fragments are refused, so the value can't smuggle anything past the miner.
 *
 * IPv6 hosts go in brackets, as in stratum+tcp://[2001:db8::1]:3333.
 */
class PoolUrl implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $error = is_string($value) ? $this->problemWith($value) : 'The :attribute must be text.';

        if ($error !== null) {
            $fail($error);
        }
    }

    /**
     * The first thing wrong with the URL, or null when it is valid.
     */
    private function problemWith(string $url): ?string
    {
        if (preg_match('~^stratum\+(?:tcp|ssl)://~', $url) !== 1) {
            return 'The :attribute must start with stratum+tcp:// or stratum+ssl://.';
        }

        $authority = substr($url, (int) strpos($url, '://') + 3);

        if (str_contains($authority, '@')) {
            return 'The :attribute can\'t contain a user name or password. Put the account in the worker name.';
        }

        if (strpbrk($authority, '/?#') !== false) {
            return 'The :attribute can\'t have a path, query, or fragment.';
        }

        if ($this->isUnbracketedIpv6($authority)) {
            return 'The :attribute must put an IPv6 address in brackets, such as [2001:db8::1]:3333.';
        }

        [$host, $port] = $this->splitHostAndPort($authority);

        if ($port === null) {
            return 'The :attribute needs a port, such as :3333.';
        }

        if (! $this->isValidPort($port)) {
            return 'The :attribute port must be a number from 1 to 65535.';
        }

        if (! $this->isValidHost($host)) {
            return 'The :attribute must use a valid host name or IP address.';
        }

        return null;
    }

    /**
     * Split "host:port" or "[ipv6]:port". The port is null when there is none.
     *
     * @return array{0: string, 1: string|null}
     */
    private function splitHostAndPort(string $authority): array
    {
        if (str_starts_with($authority, '[')) {
            $close = strpos($authority, ']');

            if ($close === false) {
                return [$authority, null];
            }

            $rest = substr($authority, $close + 1);

            return [
                substr($authority, 0, $close + 1),
                str_starts_with($rest, ':') ? substr($rest, 1) : null,
            ];
        }

        $colon = strpos($authority, ':');

        if ($colon === false) {
            return [$authority, null];
        }

        return [substr($authority, 0, $colon), substr($authority, $colon + 1)];
    }

    /**
     * "2001:db8::1:3333" or "2001:db8::1", which can't be split into a host
     * and a port without brackets.
     */
    private function isUnbracketedIpv6(string $authority): bool
    {
        if (str_starts_with($authority, '[') || substr_count($authority, ':') < 2) {
            return false;
        }

        $withoutPort = substr($authority, 0, (int) strrpos($authority, ':'));

        return filter_var($authority, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
            || filter_var($withoutPort, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
    }

    private function isValidPort(string $port): bool
    {
        return preg_match('/^[1-9][0-9]{0,4}$/D', $port) === 1 && (int) $port <= 65535;
    }

    private function isValidHost(string $host): bool
    {
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            return filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        }

        // All digits and dots can only be an IPv4 address, never a host name.
        if (preg_match('/^[0-9.]+$/D', $host) === 1) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
        }

        if (strlen($host) > 253) {
            return false;
        }

        $label = '(?!-)[a-z0-9-]{1,63}(?<!-)';

        return preg_match("/^{$label}(?:\\.{$label})*$/Di", $host) === 1;
    }
}
