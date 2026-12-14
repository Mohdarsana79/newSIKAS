<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Memblokir tool site-cloner dan crawler AI otomatis berdasarkan User-Agent tanpa mengganggu browser normal.
 */
class BlockScraperBots
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('security.block_scrapers', true)) {
            return $next($request);
        }

        foreach (config('security.scraper_exempt_paths', []) as $pattern) {
            if ($request->is($pattern)) {
                return $next($request);
            }
        }

        $userAgent = strtolower(trim((string) $request->userAgent()));
        if ($userAgent === '') {
            return $next($request);
        }

        foreach (config('security.blocked_user_agents', []) as $signature) {
            if ($signature !== '' && str_contains($userAgent, $signature)) {
                $robotsTag = (string) config('security.headers.robots_tag', 'noindex, nofollow, noai, noimageai');

                if ($request->expectsJson()) {
                    return response()->json(['message' => 'Access denied.'], 403)
                        ->header('X-Robots-Tag', $robotsTag);
                }

                return response('Access denied.', 403)
                    ->header('X-Robots-Tag', $robotsTag);
            }
        }

        return $next($request);
    }
}
