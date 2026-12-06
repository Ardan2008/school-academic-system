<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AuthAccessRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_mengakses_semua_modul_tanpa_403(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin.regresi@example.com',
            'password' => 'AdminPass123',
            'must_change_password' => false,
        ]);

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'AdminPass123',
        ])->assertRedirect(route('dashboard.admin.index'));

        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertNotNull(session('jwt_token_admin'));

        foreach ([
            'dashboard.admin.index',
            'dashboard.admin.data-guru.index',
            'dashboard.admin.data-siswa.index',
            'dashboard.admin.data-kelas.index',
            'dashboard.admin.jam-belajar.index',
            'dashboard.admin.jadwal-mengajar.index',
            'dashboard.admin.pengelolaan-jadwal.index',
            'dashboard.admin.data-jurusan.index',
            'dashboard.admin.data-mata-pelajaran.index',
            'dashboard.admin.manajemen-akun.index',
            'dashboard.admin.pengajuan-reset-password.index',
            'dashboard.admin.kendala-akun.index',
            'dashboard.admin.log-aktivitas.index',
            'dashboard.admin.laporan-akademik.index',
            'dashboard.admin.backup-database.index',
        ] as $route) {
            $this->get(route($route))->assertOk($route);
        }
    }

    public function test_guru_dan_siswa_mengakses_modulnya_setelah_login_dengan_identifier_sendiri(): void
    {
        $guru = User::factory()->guru()->create([
            'nip' => 'REGRESI-GURU-1',
            'password' => 'GuruPass123',
            'must_change_password' => false,
        ]);
        $siswa = User::factory()->siswa('12-1')->create([
            'nis' => 'REGRESI-SISWA-1',
            'password' => 'SiswaPass123',
            'must_change_password' => false,
        ]);

        $this->post(route('login.store'), [
            'role' => 'guru',
            'nip' => $guru->nip,
            'password' => 'GuruPass123',
        ])->assertRedirect(route('dashboard.guru.index'));

        foreach ([
            'dashboard.guru.index',
            'dashboard.guru.data-siswa.index',
            'dashboard.guru.jadwal-pelajaran.index',
            'dashboard.guru.tugas-materi.index',
            'dashboard.guru.input-nilai.index',
            'dashboard.guru.rekap-nilai.index',
            'dashboard.guru.laporan.index',
        ] as $route) {
            $this->get(route($route))->assertOk($route);
        }

        $this->post(route('logout'), ['role' => 'guru'])
            ->assertRedirect(route('login'));

        $this->post(route('login.store'), [
            'role' => 'siswa',
            'nis' => $siswa->nis,
            'password' => 'SiswaPass123',
        ])->assertRedirect(route('dashboard.siswa.index'));

        foreach ([
            'dashboard.siswa.index',
            'dashboard.siswa.jadwal-pelajaran.index',
            'dashboard.siswa.tugas-materi.index',
            'dashboard.siswa.riwayat-akademik.index',
            'dashboard.siswa.riwayat-aktivitas.index',
            'dashboard.siswa.rapor.index',
        ] as $route) {
            $this->get(route($route))->assertOk($route);
        }
    }

    public function test_backend_menolak_role_yang_tidak_cocok_dengan_identifier(): void
    {
        $guru = User::factory()->guru()->create([
            'nip' => 'REGRESI-GURU-2',
            'password' => 'GuruPass123',
        ]);
        $siswa = User::factory()->siswa('12-1')->create([
            'nis' => 'REGRESI-SISWA-2',
            'password' => 'SiswaPass123',
        ]);

        $this->postJson(route('login.store'), [
            'role' => 'siswa',
            'nip' => $guru->nip,
            'password' => 'GuruPass123',
        ])->assertStatus(422);

        $this->postJson(route('login.store'), [
            'role' => 'guru',
            'nis' => $siswa->nis,
            'password' => 'SiswaPass123',
        ])->assertStatus(422);

        $this->assertGuest('guru');
        $this->assertGuest('siswa');
    }

    public function test_login_ulang_role_berbeda_tidak_menimbulkan_konflik_sesi(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin.berganti@example.com',
            'password' => 'AdminPass123',
            'must_change_password' => false,
        ]);
        $guru = User::factory()->guru()->create([
            'nip' => 'REGRESI-GURU-3',
            'password' => 'GuruPass123',
            'must_change_password' => false,
        ]);

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'AdminPass123',
        ])->assertRedirect(route('dashboard.admin.index'));

        $this->get(route('dashboard.admin.data-siswa.index'))->assertOk();

        $this->post(route('logout'), ['role' => 'admin'])
            ->assertRedirect(route('admin.login'));

        $this->get(route('dashboard.admin.data-siswa.index'))
            ->assertRedirect(route('login'));

        $this->post(route('login.store'), [
            'role' => 'guru',
            'nip' => $guru->nip,
            'password' => 'GuruPass123',
        ])->assertRedirect(route('dashboard.guru.index'));

        $this->get(route('dashboard.guru.index'))->assertOk();
        $this->get(route('dashboard.admin.data-siswa.index'))->assertForbidden();
        $this->assertGuest('admin');
        $this->assertSame($guru->id, (int) Auth::guard('guru')->id());
    }

    public function test_intended_dipertahankan_bila_masih_sesuai_role(): void
    {
        $guru = User::factory()->guru()->create([
            'nip' => 'REGRESI-GURU-4',
            'password' => 'GuruPass123',
            'must_change_password' => false,
        ]);

        $target = route('dashboard.guru.jadwal-pelajaran.index');

        $this->get($target)->assertRedirect(route('login'));

        $this->post(route('login.store'), [
            'role' => 'guru',
            'nip' => $guru->nip,
            'password' => 'GuruPass123',
        ])->assertRedirect($target);

        $this->get($target)->assertOk();
    }

    public function test_login_pertama_tetap_mengarah_ke_ubah_password_walaupun_ada_intended(): void
    {
        User::factory()->admin()->create([
            'email' => 'admin.intended@example.com',
            'password' => 'AdminPass123',
        ]);

        $guru = User::factory()->guru()->create([
            'nip' => 'REGRESI-GURU-5',
            'password' => 'GuruPass123',
            'must_change_password' => true,
        ]);

        $this->get(route('dashboard.admin.data-siswa.index'))
            ->assertRedirect(route('login'));

        $this->post(route('login.store'), [
            'role' => 'guru',
            'nip' => $guru->nip,
            'password' => 'GuruPass123',
        ])->assertRedirect(route('password.setup'));
    }
}
