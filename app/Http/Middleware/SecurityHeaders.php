<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menambahkan HTTP Security Headers standar (anti-clickjacking, CSP, X-Robots-Tag, dan HSTS khusus HTTPS).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! config('security.headers.enabled', true)) {
            return $response;
        }

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), geolocation=(), payment=(), usb=(), microphone=(self)');
        $response->headers->set('X-Robots-Tag', (string) config('security.headers.robots_tag', 'noindex, nofollow, noai, noimageai'));
        $response->headers->remove('X-Powered-By');

        if (config('security.headers.csp_enabled', true) && ! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', $this->buildCspHeader($response));
        }

        if ($request->isSecure() && config('security.headers.hsts_enabled', true)) {
            $maxAge = max(0, (int) config('security.headers.hsts_max_age', 31536000));
            $response->headers->set('Strict-Transport-Security', "max-age={$maxAge}; includeSubDomains");
        }

        return $response;
    }

    protected function buildCspHeader(Response $response): string
    {
        $isDevHot = app()->environment('local') && Vite::isRunningHot();
        $hot = $isDevHot ? $this->resolveViteHotOrigins() : ['http' => [], 'ws' => []];
        $joinTokens = static fn (array $tokens): string => implode(' ', array_values(array_unique($tokens)));
        $contentTypeHeader = (string) $response->headers->get('Content-Type', '');
        $mimeType = strtolower(trim(explode(';', $contentTypeHeader, 2)[0]));
        $isPdfResponse = $mimeType === 'application/pdf';

        $styleSrc = $joinTokens(array_merge(["'self'", "'unsafe-inline'"], $hot['http']));
        $scriptSrc = $joinTokens($isDevHot
            ? array_merge(["'self'", "'unsafe-inline'", "'unsafe-eval'"], $hot['http'])
            : ["'self'", "'unsafe-inline'"]);
        $connectSrc = $joinTokens(array_merge(["'self'", 'blob:', 'data:'], $hot['http'], $hot['ws']));
        $fontSrc = $joinTokens(array_merge(["'self'", 'data:'], $hot['http']));
        $imgSrc = $joinTokens(array_merge(["'self'", 'data:', 'blob:', 'https:'], $hot['http']));
        $mediaSrc = $joinTokens(array_merge(["'self'", 'blob:', 'data:'], $hot['http']));
        $workerSrc = $joinTokens(array_merge(["'self'", 'blob:'], $hot['http']));
        $objectSrc = $isPdfResponse ? "'self' blob:" : "'none'";

        $directives = [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            "object-src {$objectSrc}",
            "img-src {$imgSrc}",
            "media-src {$mediaSrc}",
            "font-src {$fontSrc}",
            "frame-src 'self' blob:",
            "worker-src {$workerSrc}",
            "style-src {$styleSrc}",
            "script-src {$scriptSrc}",
            "connect-src {$connectSrc}",
        ];

        return implode('; ', $directives);
    }

    /**
     * Resolve origin Vite HMR dev server sesuai tata bahasa CSP3 (tanpa IPv6 bracket literal yang ditolak Chromium).
     *
     * @return array{http: array<int, string>, ws: array<int, string>}
     */
    protected function resolveViteHotOrigins(): array
    {
        $httpOrigins = ['http://localhost:*', 'http://127.0.0.1:*'];
        $wsOrigins = ['ws://localhost:*', 'ws://127.0.0.1:*'];

        $hotFile = Vite::hotFile();
        if (is_string($hotFile) && is_file($hotFile)) {
            $raw = trim((string) @file_get_contents($hotFile));
            $parsed = parse_url($raw);
            $scheme = isset($parsed['scheme']) ? strtolower((string) $parsed['scheme']) : '';
            $host = isset($parsed['host']) ? (string) $parsed['host'] : '';
            $port = isset($parsed['port']) ? (int) $parsed['port'] : null;

            if (in_array($scheme, ['http', 'https'], true) && $host !== '') {
                $wsScheme = $scheme === 'https' ? 'wss' : 'ws';
                $unbracketedHost = trim($host, '[]');

                if (filter_var($unbracketedHost, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
                    // Chromium menolak host-source IPv6 literal ([::1]:5173); pakai scheme-source standar CSP3 di mode dev lokal.
                    $httpOrigins[] = "{$scheme}:";
                    $wsOrigins[] = "{$wsScheme}:";
                } else {
                    $authority = $port !== null ? "{$host}:{$port}" : $host;
                    $httpOrigins[] = "{$scheme}://{$authority}";
                    $wsOrigins[] = "{$wsScheme}://{$authority}";
                }
            }
        }

        return [
            'http' => array_values(array_unique($httpOrigins)),
            'ws' => array_values(array_unique($wsOrigins)),
        ];
    }
}
