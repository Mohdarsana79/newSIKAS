<?php

namespace Tests\Feature;

use App\Http\Controllers\DatabaseController;
use App\Models\User;
use App\Services\ArkasEngineService;
use App\Services\SystemUpdaterService;
use App\Support\InternalDatabaseDefaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Mockery;
use Tests\TestCase;

class CrossPlatformLinuxReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_arkas_engine_resolves_linux_venv_python_and_compiled_pyc_script(): void
    {
        $tempEngineDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sikas_arkas_test_'.uniqid();
        $venvBinDir = $tempEngineDir.DIRECTORY_SEPARATOR.'.venv'.DIRECTORY_SEPARATOR.'bin';
        File::ensureDirectoryExists($venvBinDir);

        $dummyPython = $venvBinDir.DIRECTORY_SEPARATOR.'python3';
        $dummyPyc = $tempEngineDir.DIRECTORY_SEPARATOR.'query.pyc';
        file_put_contents($dummyPython, "#!/usr/bin/env python3\n");
        file_put_contents($dummyPyc, 'PYC_BYTECODE_STUB');

        Config::set('arkas.python_binary', '');

        try {
            $service = app(ArkasEngineService::class);
            $resolvedPython = $service->resolvePythonExecutable($tempEngineDir, 'Linux');
            $resolvedScript = $service->resolveScriptPath('query.py', $tempEngineDir);

            $this->assertSame(
                str_replace('\\', '/', $dummyPython),
                str_replace('\\', '/', (string) $resolvedPython)
            );
            $this->assertSame($dummyPyc, $resolvedScript);
        } finally {
            File::deleteDirectory($tempEngineDir);
        }
    }

    public function test_database_controller_resolves_linux_postgres_binary_path(): void
    {
        $tempPgBinDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sikas_pgbin_test_'.uniqid();
        File::ensureDirectoryExists($tempPgBinDir);

        $dummyPgDump = $tempPgBinDir.DIRECTORY_SEPARATOR.'pg_dump';
        file_put_contents($dummyPgDump, "#!/bin/sh\n");

        Config::set('database.connections.pgsql.dump.dump_binary_path', $tempPgBinDir);

        try {
            $controller = app(DatabaseController::class);
            $resolved = $controller->getPostgresBinaryPath('pg_dump', 'Linux');

            $this->assertSame($dummyPgDump, $resolved);
        } finally {
            File::deleteDirectory($tempPgBinDir);
        }
    }

    public function test_system_updater_selects_linux_tarball_or_windows_exe_by_platform(): void
    {
        $service = app(SystemUpdaterService::class);
        $assets = [
            [
                'name' => 'newSIKAS_Installer_2026_34.exe',
                'size' => 250000000,
                'url' => 'https://api.github.com/assets/1',
                'browser_download_url' => 'https://github.com/assets/newSIKAS_Installer_2026_34.exe',
            ],
            [
                'name' => 'newSIKAS_Linux_2026_34.tar.gz',
                'size' => 110000000,
                'url' => 'https://api.github.com/assets/2',
                'browser_download_url' => 'https://github.com/assets/newSIKAS_Linux_2026_34.tar.gz',
            ],
            [
                'name' => 'newSIKAS_Linux_2026_34.tar.gz.sha256',
                'size' => 100,
                'url' => 'https://api.github.com/assets/3',
                'browser_download_url' => 'https://github.com/assets/newSIKAS_Linux_2026_34.tar.gz.sha256',
            ],
        ];

        $winAsset = $service->matchReleaseAsset($assets, 'Windows');
        $linuxAsset = $service->matchReleaseAsset($assets, 'Linux');

        $this->assertSame('newSIKAS_Installer_2026_34.exe', $winAsset['name'] ?? null);
        $this->assertSame('newSIKAS_Linux_2026_34.tar.gz', $linuxAsset['name'] ?? null);
    }

    public function test_start_online_returns_cli_instructions_when_running_on_linux(): void
    {
        $mock = Mockery::mock(SystemUpdaterService::class)->makePartial();
        $mock->shouldReceive('isWindowsPlatform')->andReturn(false);
        $this->app->instance(SystemUpdaterService::class, $mock);

        $bendahara = User::factory()->create(['role' => 'bendahara']);

        $response = $this->actingAs($bendahara)->postJson(route('system-update.start-online'), [
            'update_id' => 'upd_linux_test',
        ]);

        $response->assertStatus(422)
            ->assertJson([
                'success' => false,
                'update_mode' => 'cli',
                'cli_command' => 'sudo newsikas-update',
            ]);
    }

    public function test_secure_env_command_moves_and_restores_env_in_custom_target_directory(): void
    {
        $rootEnvPath = base_path('.env');
        $hadRootEnv = file_exists($rootEnvPath);
        $originalRootContent = $hadRootEnv ? file_get_contents($rootEnvPath) : null;

        $tempSecureDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sikas_etc_test_'.uniqid();
        File::ensureDirectoryExists($tempSecureDir);
        $secureEnvPath = $tempSecureDir.DIRECTORY_SEPARATOR.'.env';

        try {
            if (! $hadRootEnv) {
                file_put_contents($rootEnvPath, "APP_NAME=SIKAS_TEST\n");
            }

            $this->artisan('sikas:secure-env', ['--target' => $tempSecureDir])
                ->assertExitCode(0);

            $this->assertFileExists($secureEnvPath);
            $this->assertFileDoesNotExist($rootEnvPath);

            $this->artisan('sikas:secure-env', ['--target' => $tempSecureDir, '--restore' => true])
                ->assertExitCode(0);

            $this->assertFileExists($rootEnvPath);
            $this->assertFileDoesNotExist($secureEnvPath);
        } finally {
            if ($hadRootEnv && $originalRootContent !== null) {
                file_put_contents($rootEnvPath, $originalRootContent);
            } elseif (! $hadRootEnv && file_exists($rootEnvPath)) {
                @unlink($rootEnvPath);
            }
            File::deleteDirectory($tempSecureDir);
        }
    }

    public function test_mail_config_does_not_hardcode_smtp_credentials(): void
    {
        $mailConfigRaw = file_get_contents(config_path('mail.php'));

        $this->assertIsString($mailConfigRaw);
        $this->assertStringNotContainsString('tfpx jbfu nsjw bsuq', $mailConfigRaw);
        $this->assertStringNotContainsString('muhammadiyahsonismp@gmail.com', $mailConfigRaw);
        $this->assertStringContainsString("env('MAIL_USERNAME')", $mailConfigRaw);
        $this->assertStringContainsString("env('MAIL_PASSWORD')", $mailConfigRaw);
    }

    public function test_database_config_delegates_default_credentials_to_obfuscated_registry(): void
    {
        $dbConfigRaw = file_get_contents(config_path('database.php'));

        $this->assertIsString($dbConfigRaw);
        $this->assertStringNotContainsString("'sikas'", $dbConfigRaw);
        $this->assertStringContainsString('InternalDatabaseDefaults::password()', $dbConfigRaw);
        $this->assertSame('sikas', InternalDatabaseDefaults::password());

        $keys = ['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'];
        $backup = [];
        foreach ($keys as $key) {
            $backup[$key] = [
                'getenv' => getenv($key),
                'env' => array_key_exists($key, $_ENV) ? $_ENV[$key] : null,
                'server' => array_key_exists($key, $_SERVER) ? $_SERVER[$key] : null,
            ];
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        }

        try {
            $dbConfig = require config_path('database.php');
            $pgsql = $dbConfig['connections']['pgsql'];

            $this->assertSame('127.0.0.1', $pgsql['host']);
            $this->assertSame('5438', $pgsql['port']);
            $this->assertSame('newSIKAS', $pgsql['database']);
            $this->assertSame('postgres', $pgsql['username']);
            $this->assertSame('sikas', $pgsql['password']);
        } finally {
            foreach ($keys as $key) {
                $prev = $backup[$key];
                if ($prev['getenv'] !== false) {
                    putenv($key.'='.$prev['getenv']);
                } else {
                    putenv($key);
                }
                if ($prev['env'] !== null) {
                    $_ENV[$key] = $prev['env'];
                } else {
                    unset($_ENV[$key]);
                }
                if ($prev['server'] !== null) {
                    $_SERVER[$key] = $prev['server'];
                } else {
                    unset($_SERVER[$key]);
                }
            }
        }
    }
}
