<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SlipPasswordFilterTest extends TestCase
{
    use RefreshDatabase;

    private function makeAccounts(): User
    {
        $admin = User::factory()->create([
            'email' => 'filter-admin@example.test',
            'role' => 'admin',
            'must_change_password' => false,
        ]);

        foreach ([
            ['Guru Semua', 'filter-guru@example.test', 'guru', null],
            ['Siswa 10', 'filter-10@example.test', 'siswa', '10'],
            ['Siswa 10 Rombel', 'filter-10-2@example.test', 'siswa', '10-2'],
            ['Siswa 11', 'filter-11@example.test', 'siswa', '11-1'],
            ['Siswa 12', 'filter-12@example.test', 'siswa', '12-1'],
        ] as [$name, $email, $role, $kelas]) {
            User::factory()->create([
                'name' => $name,
                'email' => $email,
                'role' => $role,
                'kelas' => $kelas,
                'must_change_password' => false,
            ]);
        }

        return $admin;
    }

    public function test_slip_level_filters_include_rombel_students_and_exclude_guru(): void
    {
        $this->actingAs($this->makeAccounts());

        $this->get(route('dashboard.admin.manajemen-akun.slips'))
            ->assertOk()
            ->assertSee('filter-guru@example.test')
            ->assertSee('filter-10@example.test')
            ->assertSee('filter-11@example.test')
            ->assertSee('filter-12@example.test');

        $this->get(route('dashboard.admin.manajemen-akun.slips', ['role' => 'siswa', 'tingkat' => '10']))
            ->assertOk()
            ->assertSee('filter-10@example.test')
            ->assertSee('filter-10-2@example.test')
            ->assertDontSee('filter-guru@example.test')
            ->assertDontSee('filter-11@example.test')
            ->assertDontSee('filter-12@example.test')
            ->assertSee('data-pagination-filter-total="2"', false)
            ->assertSee('data-print-cards');

        foreach (['11', '12'] as $tingkat) {
            $this->get(route('dashboard.admin.manajemen-akun.slips', ['role' => 'siswa', 'tingkat' => $tingkat]))
                ->assertOk()
                ->assertSee("filter-{$tingkat}@example.test")
                ->assertDontSee('filter-guru@example.test')
                ->assertDontSee($tingkat === '11' ? 'filter-12@example.test' : 'filter-11@example.test');
        }
    }

    public function test_slip_class_filter_active_state_matches_the_applied_level(): void
    {
        $this->actingAs($this->makeAccounts());

        foreach ([null, '10', '11', '12'] as $tingkat) {
            $url = route('dashboard.admin.manajemen-akun.slips', array_filter(['role' => 'siswa', 'tingkat' => $tingkat]));
            $html = $this->get($url)->assertOk()->getContent();

            preg_match('/<nav[^>]*aria-label="Filter tingkat kelas slip password"[^>]*>(.*?)<\/nav>/s', $html, $filter);
            preg_match_all('/<a(?=[^>]*aria-current="page")([^>]*)>(.*?)<\/a>/s', $filter[1] ?? '', $aktif);

            $this->assertCount(1, $aktif[0], 'Exactly one class filter should be active.');
            $this->assertStringContainsString('bg-primary-60', $aktif[1][0]);
            $this->assertStringContainsString('text-white', $aktif[1][0]);
            $this->assertStringContainsString('shadow-primary-60/20', $aktif[1][0]);
            $this->assertSame($tingkat ?? 'Semua', trim(strip_tags($aktif[2][0])));
        }
    }

    public function test_slip_account_type_and_level_filters_work_together(): void
    {
        $this->actingAs($this->makeAccounts());

        $this->get(route('dashboard.admin.manajemen-akun.slips', ['role' => 'guru']))
            ->assertOk()
            ->assertSee('filter-guru@example.test')
            ->assertDontSee('filter-10@example.test')
            ->assertDontSee('aria-label="Filter tingkat kelas slip password"', false)
            ->assertSee('aria-label="Filter jenis akun slip password"', false);

        $this->get(route('dashboard.admin.manajemen-akun.slips', ['role' => 'siswa']))
            ->assertOk()
            ->assertDontSee('filter-guru@example.test')
            ->assertSee('filter-10@example.test')
            ->assertSee('filter-11@example.test')
            ->assertSee('filter-12@example.test')
            ->assertSee('aria-label="Filter tingkat kelas slip password"', false);

        foreach (['10', '11', '12'] as $tingkat) {
            $response = $this->get(route('dashboard.admin.manajemen-akun.slips', ['role' => 'siswa', 'tingkat' => $tingkat]));
            $response->assertOk()
                ->assertDontSee('filter-guru@example.test')
                ->assertSee("filter-{$tingkat}@example.test")
                ->assertSee('aria-label="Filter tingkat kelas slip password"', false);

            foreach (array_diff(['10', '11', '12'], [$tingkat]) as $tingkatLain) {
                $response->assertDontSee("filter-{$tingkatLain}@example.test");
            }
        }
    }

    public function test_slip_export_uses_active_level_filter(): void
    {
        $this->actingAs($this->makeAccounts());

        $this->get(route('dashboard.admin.manajemen-akun.slips.export', ['role' => 'siswa', 'tingkat' => '10']))
            ->assertOk()
            ->assertHeader('X-Total-Slip', '2');

        $this->get(route('dashboard.admin.manajemen-akun.slips.export'))
            ->assertOk()
            ->assertHeader('X-Total-Slip', '5');

        $this->get(route('dashboard.admin.manajemen-akun.slips.export', ['role' => 'guru']))
            ->assertOk()
            ->assertHeader('X-Total-Slip', '1');

        $this->get(route('dashboard.admin.manajemen-akun.slips.export', ['role' => 'siswa']))
            ->assertOk()
            ->assertHeader('X-Total-Slip', '4');

        $this->get(route('dashboard.admin.manajemen-akun.slips.export', ['role' => 'siswa', 'tingkat' => '12']))
            ->assertOk()
            ->assertHeader('X-Total-Slip', '1');
    }
}
