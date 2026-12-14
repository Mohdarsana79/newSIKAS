<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_are_applied_with_hsts_only_on_https(): void
    {
        $this->withoutVite();

        $httpResponse = $this->get('/login');
        $httpResponse->assertOk();
        $httpResponse->assertHeader('X-Frame-Options', 'DENY');
        $httpResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $httpResponse->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $httpResponse->assertHeader('Permissions-Policy', 'camera=(), geolocation=(), payment=(), usb=(), microphone=(self)');
        $httpResponse->assertHeader('X-Robots-Tag', 'noindex, nofollow, noai, noimageai');
        $this->assertStringContainsString("frame-ancestors 'none'", (string) $httpResponse->headers->get('Content-Security-Policy'));
        $httpResponse->assertHeaderMissing('Strict-Transport-Security');

        $httpsResponse = $this->get('https://sikas.example.com/login');
        $httpsResponse->assertOk();
        $httpsResponse->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_blocks_scraper_and_ai_crawler_user_agents_while_allowing_browsers_and_healthcheck(): void
    {
        $this->withoutVite();

        foreach (['HTTrack/3.0', 'Mozilla/5.0 (compatible; GPTBot/1.0)', 'ClaudeBot/1.0', 'Scrapy/2.11.0'] as $botUa) {
            $res = $this->withHeaders(['User-Agent' => $botUa])->get('/login');
            $res->assertStatus(403);
            $res->assertHeader('X-Robots-Tag', 'noindex, nofollow, noai, noimageai');
        }

        $browserRes = $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/126.0.0.0 Safari/537.36',
        ])->get('/login');
        $browserRes->assertOk();

        $healthRes = $this->withHeaders(['User-Agent' => 'GPTBot/1.0'])->get('/up');
        $healthRes->assertOk();

        // Route arkas-agent/* dikecualikan dari BlockScraperBots (ditolak oleh VerifyArkasAgentCredentials 401/503, bukan 403 bot blocker)
        $agentRes = $this->withHeaders(['User-Agent' => 'HTTrack/3.0'])->postJson('/arkas-agent/ping');
        $this->assertNotSame(403, $agentRes->status());
    }

    public function test_guest_pages_hide_internal_ziggy_routes_and_server_metadata(): void
    {
        $this->withoutVite();

        $loginHtml = $this->get('/login');
        $loginHtml->assertOk();
        $loginHtml->assertSee('"login"', false);
        $loginHtml->assertSee('"password.otp.send"', false);
        $loginHtml->assertDontSee('"backup.index"', false);
        $loginHtml->assertDontSee('"management-role.index"', false);
        $loginHtml->assertDontSee('"profile.ai-settings"', false);

        $loginHtml->assertInertia(fn (Assert $page) => $page
            ->where('externalStorage', null)
            ->where('systemUpdate', null)
            ->where('arkasStatus', null)
        );

        $welcomeRes = $this->get('/');
        $welcomeRes->assertOk();
        $welcomeRes->assertInertia(fn (Assert $page) => $page
            ->component('Welcome')
            ->missing('laravelVersion')
            ->missing('phpVersion')
            ->where('externalStorage', null)
            ->where('systemUpdate', null)
            ->where('arkasStatus', null)
        );
    }

    public function test_authenticated_user_receives_full_ziggy_routes_and_shared_status(): void
    {
        $this->withoutVite();
        $user = User::factory()->create(['role' => 'bendahara']);

        $res = $this->actingAs($user)->get(route('profile.edit'));
        $res->assertOk();
        $res->assertSee('"profile.ai-settings"', false);
        $res->assertInertia(fn (Assert $page) => $page
            ->has('externalStorage.configured')
            ->has('systemUpdate.currentVersion')
            ->has('arkasStatus.active_mode')
        );
    }

    public function test_robots_txt_blocks_crawlers_and_ai_bots(): void
    {
        $content = file_get_contents(public_path('robots.txt'));
        $this->assertIsString($content);
        $this->assertStringContainsString('User-agent: *', $content);
        $this->assertStringContainsString('Disallow: /', $content);
        $this->assertStringContainsString('GPTBot', $content);
        $this->assertStringContainsString('ClaudeBot', $content);
        $this->assertStringContainsString('PerplexityBot', $content);
    }

    public function test_csp_handles_ipv6_and_ipv4_vite_hot_origins_in_local_dev_without_weakening_production(): void
    {
        $this->withoutVite();

        $tempHotFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sikas_vite_hot_'.str_replace('.', '', uniqid('', true));
        $originalHotFile = Vite::hotFile();
        $originalEnv = $this->app['env'];

        try {
            // 1. Hot file IPv6 ([::1]:5173): harus bebas literal [::1] dan fallback ke scheme-source http: / ws:
            file_put_contents($tempHotFile, "http://[::1]:5173\n");
            $this->app['env'] = 'local';
            Vite::useHotFile($tempHotFile);

            $ipv6Res = $this->get('/login');
            $ipv6Res->assertOk();
            $ipv6Csp = (string) $ipv6Res->headers->get('Content-Security-Policy');

            $this->assertStringNotContainsString('[::1]', $ipv6Csp);
            $this->assertMatchesRegularExpression('/script-src[^;]*\bhttp:/', $ipv6Csp);
            $this->assertMatchesRegularExpression('/style-src[^;]*\bhttp:/', $ipv6Csp);
            $this->assertMatchesRegularExpression('/font-src[^;]*\bhttp:/', $ipv6Csp);
            $this->assertMatchesRegularExpression('/img-src[^;]*\bhttp:/', $ipv6Csp);
            $this->assertMatchesRegularExpression('/connect-src[^;]*\bhttp:/', $ipv6Csp);
            $this->assertMatchesRegularExpression('/connect-src[^;]*\bws:/', $ipv6Csp);

            // 2. Hot file IPv4 (127.0.0.1:5173): gunakan exact origin tanpa melebarkan script-src ke skema http: umum
            file_put_contents($tempHotFile, "http://127.0.0.1:5173\n");
            $ipv4Res = $this->get('/login');
            $ipv4Res->assertOk();
            $ipv4Csp = (string) $ipv4Res->headers->get('Content-Security-Policy');

            $this->assertStringNotContainsString('[::1]', $ipv4Csp);
            $this->assertMatchesRegularExpression('/script-src[^;]*http:\/\/127\.0\.0\.1:5173/', $ipv4Csp);
            $this->assertMatchesRegularExpression('/connect-src[^;]*ws:\/\/127\.0\.0\.1:5173/', $ipv4Csp);
            $this->assertDoesNotMatchRegularExpression('/script-src[^;]*\shttp:(?=\s|;|$)/', $ipv4Csp);

            // 3. Mode produksi (bukan local): CSP ketat tetap berlaku meski file hot ada
            $this->app['env'] = 'production';
            $prodRes = $this->get('/login');
            $prodRes->assertOk();
            $prodCsp = (string) $prodRes->headers->get('Content-Security-Policy');

            $this->assertStringNotContainsString('127.0.0.1', $prodCsp);
            $this->assertStringNotContainsString("'unsafe-eval'", $prodCsp);
            $this->assertDoesNotMatchRegularExpression('/script-src[^;]*\bhttp:/', $prodCsp);
            $this->assertDoesNotMatchRegularExpression('/connect-src[^;]*\bws:/', $prodCsp);
        } finally {
            $this->app['env'] = $originalEnv;
            Vite::useHotFile($originalHotFile);
            @unlink($tempHotFile);
        }
    }
}
