<?php

return [
    'block_scrapers' => (bool) env('SECURITY_BLOCK_SCRAPERS', true),

    'blocked_user_agents' => [
        'httrack',
        'webcopier',
        'sitesucker',
        'offline explorer',
        'webstripper',
        'webzip',
        'teleport pro',
        'scrapy',
        'gptbot',
        'chatgpt-user',
        'oai-searchbot',
        'claudebot',
        'claude-web',
        'anthropic-ai',
        'ccbot',
        'perplexitybot',
        'google-extended',
        'bytespider',
        'amazonbot',
        'applebot-extended',
        'meta-externalagent',
        'diffbot',
        'cohere-ai',
        'omgili',
        'facebookbot',
    ],

    'scraper_exempt_paths' => [
        'up',
        'arkas-agent/*',
    ],

    'headers' => [
        'enabled' => (bool) env('SECURITY_HEADERS_ENABLED', true),
        'hsts_enabled' => (bool) env('SECURITY_HSTS_ENABLED', true),
        'hsts_max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),
        'robots_tag' => (string) env('SECURITY_ROBOTS_TAG', 'noindex, nofollow, noai, noimageai'),
        'csp_enabled' => (bool) env('SECURITY_CSP_ENABLED', true),
    ],

    'login' => [
        'max_attempts' => (int) env('SECURITY_LOGIN_MAX_ATTEMPTS', 3),
        'decay_seconds' => (int) env('SECURITY_LOGIN_DECAY_SECONDS', 60),
        'route_max_attempts' => (int) env('SECURITY_LOGIN_ROUTE_MAX_ATTEMPTS', 30),
    ],

    'otp' => [
        'ttl_minutes' => 15,
        'max_attempts' => 5,
    ],

    'two_factor' => [
        'max_attempts' => (int) env('SECURITY_2FA_MAX_ATTEMPTS', 5),
        'decay_seconds' => (int) env('SECURITY_2FA_DECAY_SECONDS', 900),
    ],
];
