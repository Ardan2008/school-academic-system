<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\LoginIdentifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ConcurrentAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_tiga_role_login_bersamaan_mendapat_session_dan_dashboard_independen(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin@sekolah.sch.id',
            'password' => 'AdminPass123',
            'must_change_password' => false,
        ]);
        $guru = User::factory()->guru()->create([
            'nip' => 'NIP-GURU-1',
            'password' => 'GuruPass123',
            'must_change_password' => false,
        ]);
        $siswa = User::factory()->siswa()->create([
            'nis' => 'NIS-SISWA-1',
            'password' => 'SiswaPass123',
            'must_change_password' => false,
        ]);

        $adminCookie = $this->loginAndCaptureCookie([
            'role' => 'admin',
            'email' => $admin->email,
            'password' => 'AdminPass123',
        ], route('dashboard.admin.index'));
        $guruCookie = $this->loginAndCaptureCookie([
            'role' => 'guru',
            'nip' => $guru->nip,
            'password' => 'GuruPass123',
        ], route('dashboard.guru.index'));
        $siswaCookie = $this->loginAndCaptureCookie([
            'role' => 'siswa',
            'nis' => $siswa->nis,
            'password' => 'SiswaPass123',
        ], route('dashboard.siswa.index'));

        $this->useSession($adminCookie);
        $this->get(route('dashboard.admin.index'))->assertOk()->assertViewIs('dashboard.admin.index');
        $this->assertSame($admin->id, (int) $this->app['session']->get(Auth::guard('admin')->getName()));

        $this->useSession($guruCookie);
        $this->get(route('dashboard.guru.index'))->assertOk()->assertViewIs('dashboard.guru.index');
        $this->assertSame($guru->id, (int) $this->app['session']->get(Auth::guard('guru')->getName()));

        $this->useSession($siswaCookie);
        $this->get(route('dashboard.siswa.index'))->assertOk()->assertViewIs('dashboard.siswa.index');
        $this->assertSame($siswa->id, (int) $this->app['session']->get(Auth::guard('siswa')->getName()));

        $this->useSession($guruCookie);
        $this->post(route('logout'), ['role' => 'guru'])->assertRedirect(route('login'));

        $this->useSession($adminCookie);
        $this->get(route('dashboard.admin.index'))->assertOk();

        $this->useSession($siswaCookie);
        $this->get(route('dashboard.siswa.index'))->assertOk();
    }

    public function test_beberapa_guru_dan_siswa_login_bersamaan_tetap_terisolasi(): void
    {
        $akun = [];

        foreach (range(1, 4) as $i) {
            $akun["guru-{$i}"] = User::factory()->guru()->create([
                'nip' => "NIP-G{$i}",
                'password' => 'AwalGuru123',
                'must_change_password' => true,
            ]);
            $akun["siswa-{$i}"] = User::factory()->siswa()->create([
                'nis' => "NIS-S{$i}",
                'password' => 'AwalSiswa123',
                'must_change_password' => true,
            ]);
        }

        $cookie = [];
        foreach ($akun as $key => $user) {
            $role = $user->role;
            $cookie[$key] = $this->loginAndCaptureCookie([
                'role' => $role,
                LoginIdentifier::field($role) => $role === 'guru' ? $user->nip : $user->nis,
                'password' => $role === 'guru' ? 'AwalGuru123' : 'AwalSiswa123',
            ], route('password.setup'));
        }

        foreach ($akun as $key => $user) {
            $this->useSession($cookie[$key]);

            $this->get(route('password.setup'))->assertOk();
            $this->assertSame(
                $user->id,
                (int) $this->app['session']->get(Auth::guard($user->role)->getName())
            );
        }
    }

    public function test_banyak_guru_dan_siswa_ubah_password_bersamaan_tanpa_tertukar(): void
    {
        $akun = [];
        foreach (range(1, 4) as $i) {
            $akun["guru-{$i}"] = User::factory()->guru()->create([
                'nip' => "NIP-G{$i}",
                'password' => 'AwalGuru123',
                'must_change_password' => true,
            ]);
            $akun["siswa-{$i}"] = User::factory()->siswa()->create([
                'nis' => "NIS-S{$i}",
                'password' => 'AwalSiswa123',
                'must_change_password' => true,
            ]);
        }

        $cookie = [];
        foreach ($akun as $key => $user) {
            $cookie[$key] = $this->loginAndCaptureCookie([
                'role' => $user->role,
                LoginIdentifier::field($user->role) => $user->role === 'guru' ? $user->nip : $user->nis,
                'password' => $user->role === 'guru' ? 'AwalGuru123' : 'AwalSiswa123',
            ], route('password.setup'));
        }

        foreach ($akun as $key => $user) {
            $passwordBaru = 'Baru'.strtoupper($key).'123';

            $this->useSession($cookie[$key]);
            $this->post(route('password.setup.store'), [
                'password' => $passwordBaru,
                'password_confirmation' => $passwordBaru,
            ])->assertRedirect($user->role === 'guru'
                ? route('dashboard.guru.index')
                : route('dashboard.siswa.index'));
        }

        foreach ($akun as $key => $user) {
            $passwordBaru = 'Baru'.strtoupper($key).'123';
            $user->refresh();

            $this->assertFalse($user->must_change_password, $key);
            $this->assertTrue(Hash::check($passwordBaru, $user->password), $key);

            $this->useSession($cookie[$key]);
            $this->get($user->role === 'guru'
                ? route('dashboard.guru.index')
                : route('dashboard.siswa.index'))->assertOk();
        }
    }

    public function test_satu_password_gagal_disimpan_tidak_mengganggu_akun_lain(): void
    {
        $guru = User::factory()->guru()->create([
            'nip' => 'NIP-GAGAL',
            'password' => 'AwalGuru123',
            'must_change_password' => true,
        ]);
        $siswa = User::factory()->siswa()->create([
            'nis' => 'NIS-BERHASIL',
            'password' => 'AwalSiswa123',
            'must_change_password' => true,
        ]);

        $guruCookie = $this->loginAndCaptureCookie([
            'role' => 'guru', 'nip' => $guru->nip, 'password' => 'AwalGuru123',
        ], route('password.setup'));
        $siswaCookie = $this->loginAndCaptureCookie([
            'role' => 'siswa', 'nis' => $siswa->nis, 'password' => 'AwalSiswa123',
        ], route('password.setup'));

        $this->useSession($guruCookie);
        $this->post(route('password.setup.store'), [
            'password' => 'lemah',
            'password_confirmation' => 'lemah',
        ])->assertSessionHasErrors('password');

        $this->useSession($siswaCookie);
        $this->post(route('password.setup.store'), [
            'password' => 'SiswaBaru123',
            'password_confirmation' => 'SiswaBaru123',
        ])->assertRedirect(route('dashboard.siswa.index'));

        $guru->refresh();
        $siswa->refresh();

        $this->assertTrue($guru->must_change_password);
        $this->assertTrue(Hash::check('AwalGuru123', $guru->password));
        $this->assertFalse($siswa->must_change_password);
        $this->assertTrue(Hash::check('SiswaBaru123', $siswa->password));
    }

    public function test_submit_ganda_hanya_satu_yang_berhasil_dan_session_tetap_aktif(): void
    {
        $siswa = User::factory()->siswa()->create([
            'nis' => 'NIS-DOUBLE',
            'password' => 'AwalSiswa123',
            'must_change_password' => true,
        ]);

        $cookie = $this->loginAndCaptureCookie([
            'role' => 'siswa', 'nis' => $siswa->nis, 'password' => 'AwalSiswa123',
        ], route('password.setup'));

        $this->useSession($cookie);
        $this->post(route('password.setup.store'), [
            'password' => 'Pertama123',
            'password_confirmation' => 'Pertama123',
        ])->assertRedirect(route('dashboard.siswa.index'));

        $this->useSession($cookie);
        $this->post(route('password.setup.store'), [
            'password' => 'Kedua123',
            'password_confirmation' => 'Kedua123',
        ])->assertRedirect(route('dashboard.siswa.index'));

        $siswa->refresh();

        $this->assertFalse($siswa->must_change_password);
        $this->assertTrue(Hash::check('Pertama123', $siswa->password));
        $this->assertFalse(Hash::check('Kedua123', $siswa->password));

        $this->useSession($cookie);
        $this->get(route('dashboard.siswa.index'))->assertOk();
    }

    public function test_login_kembali_setelah_ubah_password_langsung_ke_dashboard(): void
    {
        $guru = User::factory()->guru()->create([
            'nip' => 'NIP-ULANG',
            'password' => 'AwalGuru123',
            'must_change_password' => true,
        ]);

        $cookie = $this->loginAndCaptureCookie([
            'role' => 'guru', 'nip' => $guru->nip, 'password' => 'AwalGuru123',
        ], route('password.setup'));

        $this->useSession($cookie);
        $this->post(route('password.setup.store'), [
            'password' => 'GuruBaru123',
            'password_confirmation' => 'GuruBaru123',
        ])->assertRedirect(route('dashboard.guru.index'));

        $this->flushHeaders();
        $this->defaultCookies = [];
        $this->app['session']->flush();
        Auth::forgetGuards();

        $this->post(route('login.store'), [
            'role' => 'guru', 'nip' => $guru->nip, 'password' => 'GuruBaru123',
        ])->assertRedirect(route('dashboard.guru.index'));
    }

    public function test_login_role_kedua_tidak_memutar_id_sesi_browser_yang_sudah_login(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin.kedua@example.com',
            'password' => 'AdminPass123',
            'must_change_password' => false,
        ]);
        $guru = User::factory()->guru()->create([
            'nip' => 'NIP-KEDUA',
            'password' => 'GuruPass123',
            'must_change_password' => false,
        ]);

        $adminResponse = $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'AdminPass123',
        ]);
        $adminResponse->assertRedirect(route('dashboard.admin.index'));
        $cookie = (string) $adminResponse->getCookie(config('session.cookie'))->getValue();

        $this->flushHeaders();
        $this->defaultCookies = [config('session.cookie') => $cookie];
        $this->app['session']->flush();
        Auth::forgetGuards();

        $guruResponse = $this->post(route('login.store'), [
            'role' => 'guru',
            'nip' => $guru->nip,
            'password' => 'GuruPass123',
        ]);
        $guruResponse->assertRedirect(route('dashboard.guru.index'));

        $this->assertSame($cookie, (string) $guruResponse->getCookie(config('session.cookie'))->getValue());

        $this->useSession($cookie);
        $this->get(route('dashboard.admin.index'))->assertOk();
        $this->useSession($cookie);
        $this->get(route('dashboard.guru.index'))->assertOk();
    }

    protected function loginAndCaptureCookie(array $credentials, string $redirect): string
    {
        $this->flushHeaders();
        $this->defaultCookies = [];
        $this->app['session']->flush();
        Auth::forgetGuards();

        $route = ($credentials['role'] ?? '') === 'admin'
            ? route('admin.login.store')
            : route('login.store');

        $response = $this->post($route, $credentials);
        $response->assertRedirect($redirect);

        return (string) $response->getCookie(config('session.cookie'))->getValue();
    }

    protected function useSession(string $cookie): void
    {
        $this->flushHeaders();
        $this->defaultCookies = [];
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->defaultCookies = [config('session.cookie') => $cookie];
    }
}
