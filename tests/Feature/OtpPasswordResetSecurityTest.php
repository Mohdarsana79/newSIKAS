<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OtpPasswordResetSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_send_otp_hashes_token_and_prevents_email_enumeration(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'bendahara@sekolah.sch.id',
            'role' => 'bendahara',
        ]);

        // Email tidak terdaftar -> tetap 200 netral dan tidak mengirim email
        $unknownRes = $this->postJson(route('password.otp.send'), [
            'email' => 'tidakada@sekolah.sch.id',
        ]);
        $unknownRes->assertOk()
            ->assertJson(['message' => 'Jika email terdaftar pada sistem, kode OTP telah dikirim ke email Anda.']);
        Mail::assertNothingSent();

        // Email terdaftar -> kirim OTP dan simpan ter-hash di DB
        $validRes = $this->postJson(route('password.otp.send'), [
            'email' => 'bendahara@sekolah.sch.id',
        ]);
        $validRes->assertOk()
            ->assertJson(['message' => 'Jika email terdaftar pada sistem, kode OTP telah dikirim ke email Anda.']);

        $sentOtp = null;
        Mail::assertSent(OtpMail::class, function (OtpMail $mail) use (&$sentOtp) {
            $sentOtp = (string) $mail->otp;

            return strlen($sentOtp) === 6;
        });

        $this->assertNotNull($sentOtp);
        $row = DB::table('password_reset_tokens')->where('email', $user->email)->first();
        $this->assertNotNull($row);
        $this->assertNotSame($sentOtp, $row->token);
        $this->assertTrue(Hash::check($sentOtp, $row->token));
    }

    public function test_expired_otp_is_rejected_on_verify_and_reset(): void
    {
        $user = User::factory()->create([
            'email' => 'kepsek@sekolah.sch.id',
            'role' => 'kepala_sekolah',
        ]);

        DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => Hash::make('654321'),
            'created_at' => now()->subMinutes(16),
        ]);

        $this->postJson(route('password.otp.verify'), [
            'email' => $user->email,
            'otp' => '654321',
        ])->assertStatus(422);

        $this->assertNull(DB::table('password_reset_tokens')->where('email', $user->email)->first());

        // Masukkan lagi token kedaluwarsa untuk menguji resetPassword
        DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => Hash::make('654321'),
            'created_at' => now()->subMinutes(20),
        ]);

        $this->postJson(route('password.otp.reset'), [
            'email' => $user->email,
            'otp' => '654321',
            'password' => 'PasswordBaru123!',
            'password_confirmation' => 'PasswordBaru123!',
        ])->assertStatus(422);
    }

    public function test_five_failed_otp_attempts_invalidate_token_and_return_429(): void
    {
        $user = User::factory()->create([
            'email' => 'admin@sekolah.sch.id',
            'role' => 'bendahara',
        ]);

        DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => Hash::make('112233'),
            'created_at' => now(),
        ]);

        for ($i = 1; $i <= 4; $i++) {
            $this->postJson(route('password.otp.verify'), [
                'email' => $user->email,
                'otp' => '00000'.$i,
            ])->assertStatus(422);
        }

        // Percobaan gagal ke-5 langsung membatalkan token dan mengembalikan 429
        $this->postJson(route('password.otp.verify'), [
            'email' => $user->email,
            'otp' => '999999',
        ])->assertStatus(429);

        $this->assertNull(DB::table('password_reset_tokens')->where('email', $user->email)->first());

        // OTP asli pun tidak lagi berlaku setelah lockout
        $this->postJson(route('password.otp.reset'), [
            'email' => $user->email,
            'otp' => '112233',
            'password' => 'PasswordBaru123!',
            'password_confirmation' => 'PasswordBaru123!',
        ])->assertStatus(429);
    }

    public function test_reset_password_enforces_strong_password_and_deletes_token(): void
    {
        $user = User::factory()->create([
            'email' => 'kuat@sekolah.sch.id',
            'role' => 'bendahara',
        ]);

        DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => Hash::make('778899'),
            'created_at' => now(),
        ]);

        // Password lemah (tanpa huruf kapital dan simbol) ditolak 422
        $this->postJson(route('password.otp.reset'), [
            'email' => $user->email,
            'otp' => '778899',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('password');

        // Password kuat berhasil
        $this->postJson(route('password.otp.reset'), [
            'email' => $user->email,
            'otp' => '778899',
            'password' => 'PasswordKuat123!',
            'password_confirmation' => 'PasswordKuat123!',
        ])->assertOk();

        $this->assertTrue(Hash::check('PasswordKuat123!', $user->fresh()->password));
        $this->assertNull(DB::table('password_reset_tokens')->where('email', $user->email)->first());
    }
}
