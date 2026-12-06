<?php

namespace Tests\Feature;

use App\Models\JadwalPelajaran;
use App\Models\User;
use Tests\TestCase;

class PageHeaderDividerTest extends TestCase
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

    private function halaman(string $rute, User $user, ?string $guard = null, array $parameter = []): string
    {
        $actingAs = $guard === null
            ? $this->actingAs($user)
            : $this->actingAs($user, $guard);

        return (string) $actingAs->get(route($rute, $parameter))->assertOk()->getContent();
    }

    public function test_garis_divider_konten_tidak_terlihat_dan_garis_header_tetap_standar(): void
    {
        $komponen = $this->sumber('resources/views/components/ui/page-header-divider.blade.php');
        $css = $this->sumber('resources/css/app.css');

        $this->assertStringContainsString("\$attributes->class(['page-header-divider'])", $komponen);
        $this->assertStringContainsString('--sas-header-line: #E3E9F2;', $css);
        $this->assertStringContainsString('border-bottom: 1px solid var(--sas-header-line);', $css);
        $this->assertStringContainsString('.page-header-divider {', $css);
        $this->assertStringContainsString('border-top: 1px solid transparent;', $css);
        $this->assertStringNotContainsString('border-top: 1px solid var(--sas-header-line);', $css);
        $this->assertStringContainsString('padding-top: 0.75rem;', $css);
    }

    public function test_header_admin_menggunakan_divider_standar(): void
    {
        $komponen = [
            'dashboard',
            'profile',
            'dashboard.admin.index',
            'dashboard.admin.data-guru.index',
            'dashboard.admin.data-siswa.index',
            'dashboard.admin.data-kelas.index',
            'dashboard.admin.data-jurusan.index',
            'dashboard.admin.data-mata-pelajaran.index',
            'dashboard.admin.jadwal-mengajar.index',
            'dashboard.admin.pengelolaan-jadwal.index',
            'dashboard.admin.manajemen-akun.slips',
            'dashboard.admin.backup-database.index',
            'dashboard.admin.profile.index',
        ];

        foreach ($komponen as $rute) {
            $html = $this->halaman($rute, $this->admin());
            $this->assertStringContainsString('page-header-divider', $html, $rute);
        }

        $setara = [
            'dashboard.admin.jam-belajar.index',
            'dashboard.admin.kendala-akun.index',
            'dashboard.admin.log-aktivitas.index',
        ];

        foreach ($setara as $rute) {
            $html = $this->halaman($rute, $this->admin());
            $this->assertStringContainsString('border-b border-slate-100', $html, $rute);
            $this->assertStringNotContainsString('page-header-divider', $html, $rute);
        }

        $laporan = $this->halaman('dashboard.admin.laporan-akademik.index', $this->admin());
        $this->assertStringNotContainsString('page-header-divider', $laporan);
        $this->assertStringContainsString('id="laporan-akademik"', $laporan);
        $this->assertStringContainsString('Terapkan Filter', $laporan);
        $this->assertStringContainsString('Cetak', $laporan);

        $pengajuan = $this->halaman('dashboard.admin.pengajuan-reset-password.index', $this->admin());
        $this->assertStringNotContainsString('page-header-divider', $pengajuan);
        $this->assertStringContainsString('Menunggu', $pengajuan);
        $this->assertStringContainsString('Disetujui', $pengajuan);
        $this->assertStringContainsString('Ditolak', $pengajuan);
        $this->assertStringContainsString('Total Pengajuan', $pengajuan);

        $akun = $this->halaman('dashboard.admin.manajemen-akun.index', $this->admin());
        $this->assertStringNotContainsString('page-header-divider', $akun);
        $this->assertStringContainsString('id="akun-page"', $akun);
        $this->assertStringContainsString('Import', $akun);
        $this->assertStringContainsString('Export Excel', $akun);
        $this->assertStringContainsString('Template Format Data', $akun);
        $this->assertStringContainsString('Slip Password', $akun);

        $slips = $this->halaman('dashboard.admin.manajemen-akun.slips', $this->admin());
        $backup = $this->halaman('dashboard.admin.backup-database.index', $this->admin());

        $this->assertStringContainsString('Slip Password Akun', $slips);
        $this->assertStringContainsString('Cetak Slip', $slips);
        $this->assertStringContainsString('Buat Backup Baru', $backup);
        $this->assertStringContainsString('Buat Backup Sekarang', $backup);
        $this->assertStringNotContainsString('border-t border-[var(--jg-line)] pt-3', $this->sumber('resources/views/dashboard/admin/pengelolaan-jadwal/index.blade.php'));
    }

    public function test_header_guru_menggunakan_divider_standar(): void
    {
        $komponen = [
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

        foreach ($komponen as $rute) {
            $html = $this->halaman($rute, $this->guru(), 'guru');
            $this->assertStringContainsString('page-header-divider', $html, $rute);
        }

        foreach ([
            'resources/views/dashboard/guru/tugas-materi/pengumpulan.blade.php',
            'resources/views/dashboard/guru/mata-pelajaran/index.blade.php',
        ] as $path) {
            $this->assertStringContainsString('page-header-divider', $this->sumber($path), $path);
        }

        $jadwal = $this->halaman('dashboard.guru.jadwal-pelajaran.index', $this->guru(), 'guru');
        $nilai = $this->halaman('dashboard.guru.input-nilai.index', $this->guru(), 'guru');

        $this->assertStringContainsString('Periode Pembelajaran', $jadwal);
        $this->assertStringContainsString('Export Excel', $jadwal);

        $this->assertStringContainsString('Pilih kelas untuk mulai mengisi nilai', $nilai);
        $this->assertStringContainsString('Simpan Nilai', $nilai);
    }

    public function test_header_siswa_menggunakan_divider_standar(): void
    {
        $komponen = [
            'dashboard',
            'profile',
            'dashboard.siswa.index',
            'dashboard.siswa.jadwal-pelajaran.index',
            'dashboard.siswa.tugas-materi.index',
            'dashboard.siswa.riwayat-akademik.index',
            'dashboard.siswa.rapor.index',
            'dashboard.siswa.profile.index',
        ];

        foreach ($komponen as $rute) {
            $html = $this->halaman($rute, $this->siswa());
            $this->assertStringContainsString('page-header-divider', $html, $rute);
        }

        $aktivitas = $this->halaman('dashboard.siswa.riwayat-aktivitas.index', $this->siswa());
        $this->assertStringContainsString('border-b border-slate-100', $aktivitas);
        $this->assertStringNotContainsString('page-header-divider', $aktivitas);

        $rapor = $this->halaman('dashboard.siswa.rapor.index', $this->siswa());

        $this->assertStringContainsString('Hasil belajar Anda pada periode yang dipilih.', $rapor);
        $this->assertStringContainsString('Export PDF', $rapor);
        $this->assertStringContainsString('print:hidden', $rapor);
    }

    public function test_header_pencarian_global_menggunakan_divider_setara(): void
    {
        $html = $this->halaman('dashboard.search', $this->admin(), null, ['q' => 'guru']);

        $this->assertStringContainsString('border-b border-slate-100', $html);
        $this->assertStringNotContainsString('page-header-divider', $html);
    }

    public function test_tidak_ada_duplikasi_divider_pada_file_header(): void
    {
        $path = [
            'resources/views/components/ui/profile.blade.php',
            'resources/views/dashboard/admin/index.blade.php',
            'resources/views/dashboard/admin/backup-database/index.blade.php',
            'resources/views/dashboard/admin/data-guru/index.blade.php',
            'resources/views/dashboard/admin/data-jurusan/index.blade.php',
            'resources/views/dashboard/admin/data-kelas/index.blade.php',
            'resources/views/dashboard/admin/data-mata-pelajaran/index.blade.php',
            'resources/views/dashboard/admin/data-siswa/index.blade.php',
            'resources/views/dashboard/admin/jadwal-mengajar/index.blade.php',
            'resources/views/dashboard/admin/manajemen-akun/slips.blade.php',
            'resources/views/dashboard/admin/pengelolaan-jadwal/index.blade.php',
            'resources/views/dashboard/guru/data-siswa/index.blade.php',
            'resources/views/dashboard/guru/index.blade.php',
            'resources/views/dashboard/guru/input-nilai/index.blade.php',
            'resources/views/dashboard/guru/jadwal-pelajaran/index.blade.php',
            'resources/views/dashboard/guru/laporan/index.blade.php',
            'resources/views/dashboard/guru/mata-pelajaran/index.blade.php',
            'resources/views/dashboard/guru/rekap-nilai/index.blade.php',
            'resources/views/dashboard/guru/tugas-materi/index.blade.php',
            'resources/views/dashboard/guru/tugas-materi/pengumpulan.blade.php',
            'resources/views/dashboard/siswa/index.blade.php',
            'resources/views/dashboard/siswa/jadwal-pelajaran/index.blade.php',
            'resources/views/dashboard/siswa/rapor/index.blade.php',
            'resources/views/dashboard/siswa/riwayat-akademik/index.blade.php',
            'resources/views/dashboard/siswa/tugas-materi/index.blade.php',
        ];

        foreach ($path as $file) {
            $jumlah = $file === 'resources/views/dashboard/admin/pengelolaan-jadwal/index.blade.php' ? 2 : 1;

            $this->assertSame($jumlah, substr_count($this->sumber($file), '<x-ui.page-header-divider '), $file);
        }
    }

    public function test_perubahan_header_tidak_menambah_atau_mengubah_jadwal(): void
    {
        $sebelum = JadwalPelajaran::query()->count();

        $this->halaman('dashboard.admin.jadwal-mengajar.index', $this->admin());

        $this->assertSame($sebelum, JadwalPelajaran::query()->count());
    }
}
