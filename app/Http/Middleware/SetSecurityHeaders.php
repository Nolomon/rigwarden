<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response as IlluminateResponse;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Adds browser security headers to every response.
 *
 * The CSP allows scripts only from this origin or with the per-request nonce
 * that Vite and the inline theme script use. A response that already sets
 * its own policy (such as a served upload) keeps it, and Laravel's own debug
 * pages get none, since they rely on inline scripts and CDN assets.
 */
class SetSecurityHeaders
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        Vite::useCspNonce();

        $response = $next($request);
        $headers = $response->headers;

        if (! $headers->has('Content-Security-Policy') && ! $this->isLaravelDebugPage($request, $response)) {
            $headers->set('Content-Security-Policy', $this->contentSecurityPolicy((string) Vite::cspNonce()));
        }

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if ($request->isSecure() && app()->isProduction()) {
            $headers->set('Strict-Transport-Security', 'max-age=63072000; includeSubDomains');
        }

        return $response;
    }

    /**
     * The exception page and the /up health page, which only look like this in
     * debug mode. HTTP errors (404, 503 and so on) use plain error views and
     * keep the policy, as does everything in production.
     */
    private function isLaravelDebugPage(Request $request, Response $response): bool
    {
        if (! config()->boolean('app.debug')) {
            return false;
        }

        return $request->is('up')
            || ($response instanceof IlluminateResponse
                && $response->exception !== null
                && ! $response->exception instanceof HttpExceptionInterface);
    }

    private function contentSecurityPolicy(string $nonce): string
    {
        $devServer = $this->viteDevServer();
        $devWebSocket = $devServer === null ? null : preg_replace('/^http/', 'ws', $devServer);

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{$nonce}'", $devServer],
            // React style props and toast styles are inline; styles can't run code.
            'style-src' => ["'self'", "'unsafe-inline'", $devServer],
            'img-src' => ["'self'", 'data:', 'blob:', $devServer],
            'font-src' => ["'self'", $devServer],
            'connect-src' => ["'self'", $devServer, $devWebSocket],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'none'"],
        ];

        return collect($directives)
            ->map(fn (array $sources, string $directive): string => trim($directive.' '.implode(' ', array_filter($sources))))
            ->implode('; ');
    }

    /**
     * The Vite dev server origin while `npm run dev` is running locally.
     */
    private function viteDevServer(): ?string
    {
        if (app()->isProduction() || ! Vite::isRunningHot()) {
            return null;
        }

        $url = trim((string) file_get_contents(public_path('hot')));

        return $url === '' ? null : $url;
    }
}
