<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\LoginLockout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_page_is_rendered_without_role_selection(): void
    {
        $this->get(route('admin.login'))
            ->assertOk()
            ->assertSee('Masuk Administrator')
            ->assertSee(route('admin.login.store'), false)
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('id="back-btn"', false)
            ->assertDontSee('Guru atau Siswa?', false)
            ->assertDontSee('Gunakan halaman login utama', false)
            ->assertDontSee('name="role"', false)
            ->assertDontSee('id="role"', false);
    }

    public function test_admin_login_page_cleans_local_token_after_logout(): void
    {
        $this->withSession([
            'logged_out' => true,
            'logged_out_role' => 'admin',
        ])->get(route('admin.login'))
            ->assertOk()
            ->assertSee('const role = "admin"', false)
            ->assertSee("const roleKey = 'jwt_token_' + role;", false)
            ->assertSee('localStorage.removeItem(roleKey);', false)
            ->assertSee('sessionStorage.removeItem(roleKey);', false);
    }

    public function test_admin_login_page_has_confirmation_popup_with_keyboard_hints(): void
    {
        $this->get(route('admin.login'))
            ->assertOk()
            ->assertSee('Yakin ingin masuk?')
            ->assertSee('Pastikan email dan password yang kamu masukkan sudah benar sebelum melanjutkan.')
            ->assertSee('data-confirm-no', false)
            ->assertSee('data-confirm-yes', false)
            ->assertSee('auth-key-selected', false)
            ->assertSee('ArrowLeft', false)
            ->assertSee('ArrowRight', false)
            ->assertSee('Escape', false)
            ->assertSee('saskansaTungguToast: true', false)
            ->assertSee("lock.active || authInFlight || confirmBusy || confirmModal.dataset.open === 'true'", false);
    }

    public function test_main_login_page_has_no_admin_role_option(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Masuk sebagai Guru dengan NIP atau Siswa dengan NIS.')
            ->assertDontSee('Administrator?', false)
            ->assertDontSee('Masuk sebagai Admin', false)
            ->assertDontSee(route('admin.login'), false)
            ->assertDontSee('ROLES.admin', false);
    }

    public function test_admin_can_login_only_from_admin_endpoint(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin.login@example.com',
            'password' => 'AdminPass123',
        ]);

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'AdminPass123',
        ])->assertRedirect(route('dashboard.admin.index'));

        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertNotNull(session('jwt_token_admin'));
    }

    public function test_admin_role_submitted_to_main_login_is_rejected(): void
    {
        User::factory()->admin()->create([
            'email' => 'admin.portal@example.com',
            'password' => 'AdminPass123',
        ]);

        $this->postJson(route('login.store'), [
            'role' => 'admin',
            'email' => 'admin.portal@example.com',
            'password' => 'AdminPass123',
        ])
            ->assertStatus(422)
            ->assertJsonPath('errors.role.0', 'Pilih role yang valid.');
    }

    public function test_non_admin_accounts_are_rejected_on_admin_endpoint(): void
    {
        $guru = User::factory()->guru()->create([
            'email' => 'guru.admin-endpoint@example.com',
            'nip' => 'GP-9001',
            'password' => 'GuruPass123',
            'must_change_password' => false,
        ]);

        $this->postJson(route('admin.login.store'), [
            'email' => $guru->email,
            'password' => 'GuruPass123',
        ])
            ->assertStatus(422)
            ->assertJsonStructure(['status', 'message', 'errors' => ['email']]);
    }

    public function test_admin_endpoint_forces_admin_role_regardless_of_submitted_role(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin.forced@example.com',
            'password' => 'AdminPass123',
        ]);

        $this->post(route('admin.login.store'), [
            'role' => 'guru',
            'email' => $admin->email,
            'password' => 'AdminPass123',
        ])->assertRedirect(route('dashboard.admin.index'));
    }

    public function test_logged_in_admin_is_redirected_away_from_admin_login_page(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin.redirect@example.com',
            'password' => 'AdminPass123',
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.login'))
            ->assertRedirect(route('dashboard.admin.index'));
    }

    public function test_failed_admin_login_reports_attempt_count(): void
    {
        $this->postJson(route('admin.login.store'), [
            'email' => 'unknown@example.com',
            'password' => 'Salah123',
        ])
            ->assertStatus(422)
            ->assertJsonPath('data.attempts', 1)
            ->assertJsonPath('data.threshold', LoginLockout::THRESHOLD);
    }

    public function test_admin_lockout_is_isolated_from_portal_logins(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin.locked@example.com',
            'password' => 'AdminPass123',
        ]);
        $guru = User::factory()->guru()->create([
            'email' => 'guru.isolated@example.com',
            'nip' => 'GP-9002',
            'password' => 'GuruPass123',
            'must_change_password' => false,
        ]);

        for ($i = 0; $i < LoginLockout::THRESHOLD; $i++) {
            $this->postJson(route('admin.login.store'), [
                'email' => $admin->email,
                'password' => 'Salah123',
            ])->assertStatus(422);
        }

        $this->postJson(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'Salah123',
        ])->assertStatus(429);

        $this->postJson(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'AdminPass123',
        ])
            ->assertStatus(429)
            ->assertJsonStructure(['data' => ['retry_after', 'threshold']]);

        $this->post(route('login.store'), [
            'role' => 'guru',
            'nip' => $guru->nip,
            'password' => 'GuruPass123',
        ])->assertRedirect(route('dashboard.guru.index'));
    }

    public function test_admin_guru_and_siswa_can_login_in_separate_sessions(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin.multi@example.com',
            'password' => 'AdminPass123',
        ]);
        $guru = User::factory()->guru()->create([
            'email' => 'guru.multi@example.com',
            'nip' => 'GP-9003',
            'password' => 'GuruPass123',
            'must_change_password' => false,
        ]);
        $siswa = User::factory()->siswa()->create([
            'nis' => '9900001111',
            'password' => 'SiswaPass123',
            'must_change_password' => false,
        ]);

        $adminCookie = $this->loginCookie(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'AdminPass123',
        ], route('dashboard.admin.index'));

        $guruCookie = $this->loginCookie(route('login.store'), [
            'role' => 'guru',
            'nip' => $guru->nip,
            'password' => 'GuruPass123',
        ], route('dashboard.guru.index'));

        $siswaCookie = $this->loginCookie(route('login.store'), [
            'role' => 'siswa',
            'nis' => $siswa->nis,
            'password' => 'SiswaPass123',
        ], route('dashboard.siswa.index'));

        $this->useSession($adminCookie);
        $this->get(route('dashboard.admin.index'))->assertOk();

        $this->useSession($guruCookie);
        $this->get(route('dashboard.guru.index'))->assertOk();

        $this->useSession($siswaCookie);
        $this->get(route('dashboard.siswa.index'))->assertOk();
    }

    protected function loginCookie(string $route, array $credentials, string $redirect): string
    {
        $this->flushHeaders();
        $this->defaultCookies = [];
        $this->app['session']->flush();
        Auth::forgetGuards();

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
