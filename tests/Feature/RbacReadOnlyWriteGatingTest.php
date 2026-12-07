<?php

namespace Tests\Feature;

use App\Config\PermissionCatalog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RbacReadOnlyWriteGatingTest extends TestCase
{
    use RefreshDatabase;

    private function createCustomRoleUser(string $slug, array $modules, array $abilities = []): User
    {
        Role::create([
            'slug' => $slug,
            'name' => ucfirst(str_replace('_', ' ', $slug)),
            'description' => 'Role pengujian RBAC read/write',
            'is_system' => false,
            'permissions' => [
                'modules' => $modules,
                'abilities' => $abilities,
            ],
        ]);

        return User::factory()->create([
            'username' => 'user_'.$slug,
            'role' => $slug,
        ]);
    }

    public function test_pajak_settings_get_allows_read_and_save_requires_write_on_penatausahaan(): void
    {
        $reader = $this->createCustomRoleUser('reader_penatausahaan', [
            'dashboard' => PermissionCatalog::LEVEL_READ,
            'penatausahaan' => PermissionCatalog::LEVEL_READ,
        ]);

        $writer = $this->createCustomRoleUser('writer_penatausahaan', [
            'dashboard' => PermissionCatalog::LEVEL_READ,
            'penatausahaan' => PermissionCatalog::LEVEL_WRITE,
        ]);

        $payload = [
            'nonaktifkan_pajak_bkp_tunai' => false,
            'nonaktifkan_pajak_bkp_bank' => false,
            'sesuaikan_setor_pajak_tanggal_belanja' => false,
        ];

        $this->actingAs($reader)
            ->getJson(route('api.rekapitulasi.pajak-settings.get'))
            ->assertOk();

        $this->actingAs($reader)
            ->postJson(route('api.rekapitulasi.pajak-settings.save'), $payload)
            ->assertForbidden();

        $this->actingAs($writer)
            ->postJson(route('api.rekapitulasi.pajak-settings.save'), $payload)
            ->assertOk();
    }

    public function test_system_update_check_returns_forbidden_for_read_only_user(): void
    {
        $reader = $this->createCustomRoleUser('reader_system_update', [
            'dashboard' => PermissionCatalog::LEVEL_READ,
            'system_update' => PermissionCatalog::LEVEL_READ,
        ]);

        $this->actingAs($reader)
            ->postJson(route('system-update.check'))
            ->assertForbidden();
    }

    public function test_penganggaran_index_shares_read_module_with_rkas_review_and_approve_abilities(): void
    {
        $kepsek = User::factory()->create([
            'username' => 'kepsek_rkas',
            'role' => 'kepala_sekolah',
        ]);

        $this->actingAs($kepsek)
            ->get(route('penganggaran.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('auth.permissions.modules.penganggaran', PermissionCatalog::LEVEL_READ)
                ->where('auth.permissions.abilities.rkas_review', true)
                ->where('auth.permissions.abilities.rkas_approve', true)
            );
    }
}
