<?php

namespace Tests\Feature;

use App\Models\ItHelpRequest;
use App\Models\User;
use Tests\TestCase;

class HeaderBottomBorderTest extends TestCase
{
    protected function refreshApplication()
    {
        parent::refreshApplication();

        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.database', 'sistem-akademik-sekolah');
    }

    private function admin(): User
    {
        return User::query()->where('role', 'admin')->where('id', 1)->firstOrFail();
    }

    private function guru(): User
    {
        return User::query()->where('role', 'guru')->where('id', 2)->firstOrFail();
    }

    private function siswa(): User
    {
        return User::query()->where('role', 'siswa')->where('status', User::STATUS_AKTIF)->firstOrFail();
    }

    private function sumber(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }

    private function sources(string $directory): array
    {
        $daftar = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path($directory)));

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $daftar[$file->getPathname()] = (string) file_get_contents($file->getPathname());
            }
        }

        return $daftar;
    }

    private function halaman(string $rute, User $user, ?string $guard = null, array $parameter = []): string
    {
        $actingAs = $guard === null
            ? $this->actingAs($user)
            : $this->actingAs($user, $guard);

        return (string) $actingAs->get(route($rute, $parameter))->assertStatus(200, $rute)->getContent();
    }

    private function assertTopbar(string $html, string $rute): void
    {
        $this->assertStringContainsString('class="sas-topbar sticky top-0 z-30 flex h-14', $html, $rute);
    }

    public function test_garis_bawah_topbar_didefinisikan_secara_terpusat(): void
    {
        $layout = $this->sumber('resources/views/layouts/dashboard.blade.php');
        $css = $this->sumber('resources/css/app.css');
        $jadwalCss = $this->sumber('resources/css/jadwal-guru.css');

        $this->assertStringNotContainsString('border-bottom: 1px solid var(--jg-line) !important;', $jadwalCss);
        $this->assertStringContainsString('--sas-header-line: #E3E9F2;', $css);
        $this->assertStringContainsString('.sas-topbar {', $css);
        $this->assertStringContainsString('border-bottom: 1px solid var(--sas-header-line);', $css);
        $this->assertSame(1, substr_count($layout, '<header class="sas-topbar'));
        $this->assertLessThan(
            strpos($layout, '</header>'),
            strpos($layout, 'id="app-main"'),
            'Topbar harus berada di dalam area utama yang mengikuti lebar sidebar.'
        );
        $this->assertStringContainsString('lg:pl-[var(--sidebar-w)]', $layout);
    }

    public function test_semua_halaman_dashboard_mewarisi_layout_topbar_yang_sama(): void
    {
        foreach ($this->sources('views/dashboard') as $path => $sumber) {
            if (strpos($sumber, '@extends(') === false) {
                continue;
            }

            $this->assertStringContainsString("@extends('layouts.dashboard')", $sumber, $path);
            $this->assertStringNotContainsString('sas-topbar', $sumber, $path);
        }
    }

    public function test_topbar_terender_di_seluruh_halaman_admin(): void
    {
        $rute = [
            'dashboard',
            'profile',
            'dashboard.admin.index',
            'dashboard.admin.data-guru.index',
            'dashboard.admin.data-siswa.index',
            'dashboard.admin.data-kelas.index',
            'dashboard.admin.data-jurusan.index',
            'dashboard.admin.data-mata-pelajaran.index',
            'dashboard.admin.jam-belajar.index',
            'dashboard.admin.kendala-akun.index',
            'dashboard.admin.kendala-akun.show',
            'dashboard.admin.kendala-akun.balas.create',
            'dashboard.admin.log-aktivitas.index',
            'dashboard.admin.pengajuan-reset-password.index',
            'dashboard.admin.manajemen-akun.index',
            'dashboard.admin.manajemen-akun.slips',
            'dashboard.admin.laporan-akademik.index',
            'dashboard.admin.jadwal-mengajar.index',
            'dashboard.admin.pengelolaan-jadwal.index',
            'dashboard.admin.backup-database.index',
            'dashboard.admin.profile.index',
            'dashboard.search',
        ];

        $itHelp = ItHelpRequest::query()->value('id');

        foreach ($rute as $nama) {
            $parameter = in_array($nama, [
                'dashboard.admin.kendala-akun.show',
                'dashboard.admin.kendala-akun.balas.create',
            ], true) ? ['itHelpRequest' => $itHelp] : ($nama === 'dashboard.search' ? ['q' => 'guru'] : []);

            $this->assertTopbar($this->halaman($nama, $this->admin(), null, $parameter), $nama);
        }
    }

    public function test_topbar_terender_di_seluruh_halaman_guru(): void
    {
        $rute = [
            'dashboard',
            'profile',
            'dashboard.guru.index',
            'dashboard.guru.data-siswa.index',
            'dashboard.guru.jadwal-pelajaran.index',
            'dashboard.guru.tugas-materi.index',
            'dashboard.guru.input-nilai.index',
            'dashboard.guru.rekap-nilai.index',
            'dashboard.guru.laporan.index',
            'dashboard.guru.profile.index',
        ];

        foreach ($rute as $nama) {
            $this->assertTopbar($this->halaman($nama, $this->guru(), 'guru'), $nama);
        }

        foreach ([
            'resources/views/dashboard/guru/tugas-materi/pengumpulan.blade.php',
            'resources/views/dashboard/guru/mata-pelajaran/index.blade.php',
        ] as $path) {
            $this->assertStringContainsString("@extends('layouts.dashboard')", $this->sumber($path), $path);
        }
    }

    public function test_topbar_terender_di_seluruh_halaman_siswa(): void
    {
        $rute = [
            'dashboard',
            'profile',
            'dashboard.siswa.index',
            'dashboard.siswa.jadwal-pelajaran.index',
            'dashboard.siswa.tugas-materi.index',
            'dashboard.siswa.riwayat-akademik.index',
            'dashboard.siswa.riwayat-aktivitas.index',
            'dashboard.siswa.rapor.index',
            'dashboard.siswa.profile.index',
        ];

        foreach ($rute as $nama) {
            $this->assertTopbar($this->halaman($nama, $this->siswa()), $nama);
        }
    }

    public function test_profil_admin_guru_dan_siswa_mendapat_garis_topbar_bukan_di_konten(): void
    {
        foreach ([
            ['dashboard.admin.profile.index', $this->admin(), 'admin'],
            ['dashboard.guru.profile.index', $this->guru(), 'guru'],
            ['dashboard.siswa.profile.index', $this->siswa(), 'siswa'],
        ] as [$rute, $user, $guard]) {
            $html = $this->halaman($rute, $user, $guard);
            $this->assertTopbar($html, $rute);
            $this->assertStringContainsString('id="profile-page"', $html, $rute);
        }

        $komponen = $this->sumber('resources/views/components/ui/profile.blade.php');
        $this->assertStringNotContainsString('sas-topbar', $komponen);
        $this->assertStringNotContainsString('<header class="sas-topbar', $komponen);
    }
}
