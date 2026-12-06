<?php

namespace Tests\Feature;

use App\Models\LoginAttempt;
use App\Models\User;
use App\Support\LoginLockout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LoginAttemptAuditTest extends TestCase
{
    use RefreshDatabase;

    protected int $ipSequence = 0;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function roles(): array
    {
        return [
            'admin' => [
                'route' => 'admin.login.store',
                'form' => 'admin.login',
                'identifier' => ['email' => 'audit.admin@example.com'],
                'key' => 'admin:audit.admin@example.com',
            ],
            'guru' => [
                'route' => 'login.store',
                'form' => 'login',
                'identifier' => ['role' => 'guru', 'nip' => 'AUD-G-100'],
                'key' => 'guru:aud-g-100',
            ],
            'siswa' => [
                'route' => 'login.store',
                'form' => 'login',
                'identifier' => ['role' => 'siswa', 'nis' => 'AUD-S-100'],
                'key' => 'siswa:aud-s-100',
            ],
        ];
    }

    protected function makeUser(string $role, array $identifier): void
    {
        $attributes = [
            'password' => 'Benar12345',
            'must_change_password' => false,
        ];

        if ($role === 'admin') {
            $attributes['email'] = $identifier['email'];
        } elseif ($role === 'guru') {
            $attributes['nip'] = $identifier['nip'];
        } else {
            $attributes['nis'] = $identifier['nis'];
        }

        User::factory()->{$role}()->create($attributes);
    }

    protected function postLogin(string $route, array $identifier, string $password): TestResponse
    {
        cache()->flush();
        $this->ipSequence++;

        return $this->withServerVariables([
            'REMOTE_ADDR' => '10.2.'.$this->ipSequence.'.1',
        ])->postJson(route($route), $identifier + ['password' => $password]);
    }

    protected function wrong(string $route, array $identifier): TestResponse
    {
        return $this->postLogin($route, $identifier, 'Salah12345');
    }

    protected function correct(string $route, array $identifier): TestResponse
    {
        return $this->postLogin($route, $identifier, 'Benar12345');
    }

    public function test_full_three_cycles_for_admin_guru_and_siswa(): void
    {
        foreach ($this->roles() as $role => $config) {
            Carbon::setTestNow(Carbon::create(2026, 3, 1, 7, 0, 0));
            $this->makeUser($role, $config['identifier']);

            foreach ([30, 60, 120] as $level => $duration) {
                $base = $level * LoginLockout::CYCLE_SIZE;

                for ($i = 1; $i <= LoginLockout::THRESHOLD; $i++) {
                    $this->wrong($config['route'], $config['identifier'])
                        ->assertStatus(422)
                        ->assertJsonPath('data.attempts', $base + $i)
                        ->assertJsonPath('data.threshold', LoginLockout::THRESHOLD);
                }

                $this->wrong($config['route'], $config['identifier'])
                    ->assertStatus(429)
                    ->assertJsonPath('data.attempts', $base + LoginLockout::CYCLE_SIZE)
                    ->assertJsonPath('data.retry_after', $duration);

                $this->correct($config['route'], $config['identifier'])
                    ->assertStatus(429)
                    ->assertJsonPath('data.retry_after', $duration);

                Carbon::setTestNow(now()->addSeconds($duration + 1));
            }

            $this->correct($config['route'], $config['identifier'])
                ->assertStatus(200)
                ->assertJsonPath('status', 'success');

            $this->assertSame(0, LoginLockout::attempts($config['key']));
        }
    }

    public function test_countdown_survives_refresh_on_every_form(): void
    {
        foreach ($this->roles() as $role => $config) {
            Carbon::setTestNow(Carbon::create(2026, 3, 2, 7, 0, 0));
            $this->makeUser($role, $config['identifier']);

            for ($i = 1; $i <= LoginLockout::CYCLE_SIZE; $i++) {
                $this->wrong($config['route'], $config['identifier']);
            }

            cache()->flush();

            $this->get(route($config['form']))
                ->assertOk()
                ->assertSee('Terlalu banyak percobaan login')
                ->assertSee('&quot;retry_after&quot;:30', false);
        }
    }

    public function test_fifth_failure_shows_warning_before_lockout_on_both_forms(): void
    {
        $portal = ['role' => 'guru', 'nip' => 'AUD-G-300'];
        $admin = ['email' => 'audit.warn@example.com'];

        $this->makeUser('guru', $portal);
        $this->makeUser('admin', $admin);

        foreach ([
            ['guru:aud-g-300', 'login', 'renderAttemptWarning(5)'],
            ['admin:audit.warn@example.com', 'admin.login', 'const initialAttempts = 5;'],
        ] as [$key, $form, $expected]) {
            LoginAttempt::create([
                'email' => $key,
                'attempts' => LoginLockout::THRESHOLD,
                'locked_until' => null,
            ]);

            $this->withSession(['login.attempt_key' => $key])
                ->get(route($form))
                ->assertOk()
                ->assertSee($expected, false)
                ->assertSee('Percobaan login ke-${inCycle} dari', false);
        }
    }

    public function test_lockout_applies_in_a_fresh_session(): void
    {
        $identifier = ['role' => 'guru', 'nip' => 'AUD-G-200'];
        $this->makeUser('guru', $identifier);

        for ($i = 1; $i <= LoginLockout::CYCLE_SIZE; $i++) {
            $this->wrong('login.store', $identifier);
        }

        $this->app['session']->flush();

        $this->correct('login.store', $identifier)
            ->assertStatus(429)
            ->assertJsonPath('data.retry_after', 30);
    }

    public function test_same_identifier_value_does_not_lock_another_role(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 3, 3, 7, 0, 0));

        $guru = ['role' => 'guru', 'nip' => 'SAME-1'];
        $siswa = ['role' => 'siswa', 'nis' => 'SAME-1'];

        $this->makeUser('guru', $guru);
        $this->makeUser('siswa', $siswa);

        for ($i = 1; $i <= LoginLockout::CYCLE_SIZE; $i++) {
            $this->wrong('login.store', $guru);
        }

        $this->assertSame(LoginLockout::CYCLE_SIZE, LoginLockout::attempts('guru:same-1'));
        $this->assertSame(0, LoginLockout::attempts('siswa:same-1'));

        $this->correct('login.store', $siswa)
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->assertSame(LoginLockout::CYCLE_SIZE, LoginLockout::attempts('guru:same-1'));
    }

    public function test_route_throttle_returns_429_without_login_lockout_retry_payload(): void
    {
        $identifier = ['role' => 'guru', 'nip' => 'AUD-G-100'];
        $this->makeUser('guru', $identifier);

        for ($request = 1; $request <= 10; $request++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])
                ->postJson(route('login.store'), $identifier + ['password' => 'Salah12345']);
        }

        $response = $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])
            ->postJson(route('login.store'), $identifier + ['password' => 'Salah12345']);

        $response->assertStatus(429)
            ->assertJsonMissingPath('data.retry_after');

        $this->assertTrue(ctype_digit((string) $response->headers->get('Retry-After')));

        foreach (['login', 'admin.login'] as $form) {
            $this->get(route($form))
                ->assertSee('Number(res.headers.get(\'Retry-After\'))', false);
        }
    }
}
