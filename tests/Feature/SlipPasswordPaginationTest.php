<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SlipPasswordPaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_slip_password_uses_real_server_pages_of_ten_accounts(): void
    {
        $admin = User::factory()->create([
            'email' => 'slip-admin@example.test',
            'role' => 'admin',
            'must_change_password' => false,
        ]);

        foreach (range(1, 12) as $number) {
            User::factory()->create([
                'name' => sprintf('Slip Akun %02d', $number),
                'email' => sprintf('slip-%02d@example.test', $number),
                'role' => $number % 2 === 0 ? 'siswa' : 'guru',
                'kelas' => '12-1',
                'must_change_password' => false,
            ]);
        }

        $response = $this->actingAs($admin)
            ->get(route('dashboard.admin.manajemen-akun.slips'));
        $kontenHalaman = explode('data-print-cards', $response->getContent(), 2)[0];
        preg_match_all('/slip-\d{2}@example\.test/', $kontenHalaman, $emailsPageSatu);
        $this->assertCount(10, $emailsPageSatu[0]);

        $response->assertOk()
            ->assertSee('slip-01@example.test')
            ->assertSee('slip-10@example.test')
            ->assertSee('Menampilkan 1', false)
            ->assertSee('dari 12 akun')
            ->assertSee('aria-current="page"', false)
            ->assertSee('page=2', false);
        $this->assertStringNotContainsString('slip-11@example.test', $kontenHalaman);

        $responseHalamanDua = $this->actingAs($admin)->get(route('dashboard.admin.manajemen-akun.slips', ['page' => 2]));
        $kontenHalamanDua = explode('data-print-cards', $responseHalamanDua->getContent(), 2)[0];
        $responseHalamanDua->assertOk()->assertSee('Menampilkan 11', false);
        $this->assertStringContainsString('slip-11@example.test', $kontenHalamanDua);
        $this->assertStringContainsString('slip-12@example.test', $kontenHalamanDua);
        $this->assertStringNotContainsString('slip-10@example.test', $kontenHalamanDua);
    }
}
