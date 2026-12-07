<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckNpsnLicense;
use App\Support\LicensedNpsnRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class LicensedNpsnRegistryTest extends TestCase
{
    public function test_registry_contains_all_16_official_npsns(): void
    {
        $expected = [
            '40202255',
            '60726693',
            '40204209',
            '40202161',
            '40202325',
            '40202282',
            '40204366',
            '40204180',
            '40202297',
            '40206716',
            '20218349',
            '40202250',
            '70009721',
            '69960746',
            '20221601',
            '69900809',
        ];

        $all = LicensedNpsnRegistry::all();

        $this->assertCount(16, $all);
        foreach ($expected as $npsn) {
            $this->assertContains($npsn, $all);
            $this->assertTrue(LicensedNpsnRegistry::isValid($npsn));
        }

        $this->assertFalse(LicensedNpsnRegistry::isValid('99999999'));
        $this->assertFalse(LicensedNpsnRegistry::isValid(''));
    }

    public function test_verify_npsn_artisan_command_returns_expected_exit_codes_and_json(): void
    {
        $this->artisan('sikas:verify-npsn', ['npsn' => '40202255'])
            ->assertExitCode(0);

        $this->artisan('sikas:verify-npsn', ['npsn' => '69960746', '--json' => true])
            ->expectsOutput(json_encode(['valid' => true, 'npsn' => '69960746']))
            ->assertExitCode(0);

        $this->artisan('sikas:verify-npsn', ['npsn' => '99999999'])
            ->assertExitCode(1);

        $this->artisan('sikas:verify-npsn', ['npsn' => '99999999', '--json' => true])
            ->expectsOutput(json_encode(['valid' => false, 'npsn' => '99999999']))
            ->assertExitCode(1);
    }

    public function test_middleware_allows_synced_npsn_even_when_config_allowed_npsn_is_empty(): void
    {
        Config::set('license.enabled', true);
        Config::set('license.allowed_npsn', []);
        Config::set('license.npsn_code', '69960746');

        $request = Request::create('/dashboard', 'GET');
        $request->attributes->set('test_license_middleware', true);

        $response = (new CheckNpsnLicense)->handle($request, function () {
            return new Response('OK');
        });

        $this->assertFalse($response->isRedirection());
        $this->assertSame('OK', $response->getContent());
    }
}
