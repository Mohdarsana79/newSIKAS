<?php

namespace Tests\Feature\Auth;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'username' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'username' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_three_failed_password_attempts_lock_login_for_one_minute_with_indonesian_message(): void
    {
        $this->withoutVite();
        $user = User::factory()->create();

        // Attempt 1 & 2 return password error
        for ($i = 1; $i <= 2; $i++) {
            $res = $this->from('/login')->post('/login', [
                'username' => $user->username,
                'password' => 'wrong-password',
            ]);
            $res->assertRedirect('/login');
            $res->assertSessionHasErrors(['password' => 'Password salah.']);
            $this->assertGuest();
        }

        // Attempt 3 triggers immediate lockout with exact Indonesian message & ~60s countdown
        $lockedRes = $this->from('/login')->post('/login', [
            'username' => $user->username,
            'password' => 'wrong-password',
        ]);
        $lockedRes->assertRedirect('/login');
        $lockedRes->assertSessionHasErrors([
            'username' => LoginRequest::LOCKOUT_MESSAGE,
        ]);
        $lockoutSeconds = (int) session(LoginRequest::LOCKOUT_SESSION_KEY);
        $this->assertGreaterThan(0, $lockoutSeconds);
        $this->assertLessThanOrEqual(60, $lockoutSeconds);
        $this->assertGuest();

        $log = ActivityLog::query()->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('login_failed', $log->action);
        $this->assertSame(ActivityLog::SEVERITY_CRITICAL, $log->severity);
        $this->assertSame('rate_limited', $log->metadata['reason'] ?? null);

        // GET /login exposes lockout props so countdown survives refresh
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('lockoutMessage', LoginRequest::LOCKOUT_MESSAGE)
                ->where('lockoutSeconds', fn ($val) => is_int($val) && $val > 0 && $val <= 60)
            );
    }

    public function test_mixed_wrong_username_and_password_three_times_locks_ip_and_recovers_after_one_minute(): void
    {
        $user = User::factory()->create();

        // 1: wrong username
        $this->from('/login')->post('/login', [
            'username' => 'tidak_ada_1',
            'password' => 'salah',
        ])->assertSessionHasErrors(['username' => 'Username tidak terdaftar.']);

        // 2: wrong password
        $this->from('/login')->post('/login', [
            'username' => $user->username,
            'password' => 'salah',
        ])->assertSessionHasErrors(['password' => 'Password salah.']);

        // 3: wrong username -> locks IP immediately
        $this->from('/login')->post('/login', [
            'username' => 'tidak_ada_2',
            'password' => 'salah',
        ])->assertSessionHasErrors([
            'username' => LoginRequest::LOCKOUT_MESSAGE,
        ]);

        // 4: even valid credentials remain blocked during the 1-minute window
        $this->from('/login')->post('/login', [
            'username' => $user->username,
            'password' => 'password',
        ])->assertSessionHasErrors([
            'username' => LoginRequest::LOCKOUT_MESSAGE,
        ]);
        $this->assertGuest();

        // After 61 seconds, login succeeds cleanly
        $this->travel(61)->seconds();

        $okRes = $this->post('/login', [
            'username' => $user->username,
            'password' => 'password',
        ]);
        $okRes->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
    }

    public function test_route_level_login_throttle_returns_friendly_lockout_instead_of_raw_429(): void
    {
        config(['security.login.route_max_attempts' => 2]);
        $user = User::factory()->create();

        // 2 valid login+logout requests fill the route limiter
        for ($i = 0; $i < 2; $i++) {
            $this->post('/login', [
                'username' => $user->username,
                'password' => 'password',
            ])->assertRedirect(route('dashboard', absolute: false));

            $this->post('/logout')->assertRedirect('/');
        }

        // 3rd web/Inertia request redirects cleanly with friendly Indonesian error (NOT raw HTTP 429)
        $webRes = $this->from('/login')->post('/login', [
            'username' => $user->username,
            'password' => 'password',
        ]);
        $webRes->assertStatus(302);
        $webRes->assertRedirect('/login');
        $webRes->assertSessionHasErrors([
            'username' => LoginRequest::LOCKOUT_MESSAGE,
        ]);
        $this->assertGreaterThan(0, (int) session(LoginRequest::LOCKOUT_SESSION_KEY));

        // Pure JSON request still gets 429 JSON with the same Indonesian message & retry_after
        $jsonRes = $this->postJson('/login', [
            'username' => $user->username,
            'password' => 'password',
        ]);
        $jsonRes->assertStatus(429);
        $jsonRes->assertJson([
            'message' => LoginRequest::LOCKOUT_MESSAGE,
        ]);
        $this->assertArrayHasKey('retry_after', $jsonRes->json());
    }

    public function test_frequent_successful_logins_do_not_trigger_429(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 12; $i++) {
            $this->post('/login', [
                'username' => $user->username,
                'password' => 'password',
            ])->assertRedirect(route('dashboard', absolute: false));

            $this->assertAuthenticatedAs($user);
            $this->post('/logout')->assertRedirect('/');
            $this->assertGuest();
        }
    }
}
