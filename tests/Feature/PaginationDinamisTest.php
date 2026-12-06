<?php

namespace Tests\Feature;

use App\Models\MataPelajaran;
use App\Models\PasswordResetRequest;
use App\Models\Tugas;
use App\Models\User;
use App\Services\StatistikNilai;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaginationDinamisTest extends TestCase
{
    use RefreshDatabase;

    public function test_paginasi_siswa_memiliki_wilayah_dan_sambungan_dinamis(): void
    {
        $mapel = MataPelajaran::factory()->create(['kode' => 'MTK', 'nama' => 'Matematika']);
        $guru = User::factory()->guru()->create(['mata_pelajaran' => 'Matematika']);
        $siswa = User::factory()->siswa('12-1')->create([
            'jurusan' => 'Rekayasa Perangkat Lunak',
        ]);

        foreach (range(1, 7) as $i) {
            Tugas::create([
                'kelas' => '12-1',
                'jurusan' => 'Rekayasa Perangkat Lunak',
                'mata_pelajaran_id' => $mapel->id,
                'guru_id' => $guru->id,
                'judul' => 'Tugas Dinamis '.$i,
                'deskripsi' => 'Kerjakan dengan rapi.',
                'deadline' => now()->addDays($i + 2),
            ]);
        }

        $awal = $this->actingAs($siswa)->get(route('dashboard.siswa.index'));
        $awal->assertOk()
            ->assertSee('data-pagination-region="siswa-tugas"', false)
            ->assertSee('data-pagination-link', false)
            ->assertSee('Tugas Dinamis 1');

        $halamanDua = $this->actingAs($siswa)->get(route('dashboard.siswa.index', ['tugas_page' => 2]));
        $halamanDua->assertOk()
            ->assertSee('data-pagination-region="siswa-tugas"', false);

        $wilayah = Str::of($halamanDua->getContent())
            ->after('data-pagination-region="siswa-tugas"')
            ->toString();

        $this->assertStringContainsString('aria-current="page"', $wilayah);
        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>\s*2\s*</', $wilayah);
    }

    public function test_filter_riwayat_aktivitas_memiliki_penanda_pagination_dinamis(): void
    {
        $siswa = User::factory()->siswa('12-1')->create([
            'jurusan' => 'Rekayasa Perangkat Lunak',
        ]);

        $res = $this->actingAs($siswa)->get(route('dashboard.siswa.riwayat-aktivitas.index'));

        $res->assertOk()
            ->assertSee('data-pagination-region="riwayat-aktivitas"', false)
            ->assertSee('data-pagination-filter', false);
    }

    public function test_loading_pagination_memakai_skeleton_bukan_spinner(): void
    {
        $js = file_get_contents(resource_path('js/pagination.js'));
        $app = file_get_contents(resource_path('js/app.js'));
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('saskansa-skeleton-text', $js);
        $this->assertStringContainsString('closest(\'script, style, thead', $js);
        $this->assertStringContainsString('buatSkeleton', $app);
        $this->assertStringContainsString('WAKTU_SKELETON_MIN', $js);
        $this->assertStringContainsString("insertAdjacentElement('beforebegin', skeleton)", $app);
        $this->assertStringContainsString('saskansa-skeleton-shimmer', $css);
        $this->assertStringContainsString('[aria-busy="true"] .animate-spin', $css);
        $this->assertStringContainsString('[data-hbody][aria-busy="true"] .animate-pulse', $css);
        $this->assertStringNotContainsString('saskansa-pagination-spin', $css);
        $this->assertStringNotContainsString('saskansa-pagination-spin', $app);
        $this->assertStringNotContainsString('rgba(255,255,255,.55)', $css);
    }

    public function test_paginasi_mini_tidak_memakai_fade_lama(): void
    {
        $admin = file_get_contents(resource_path('views/dashboard/admin/index.blade.php'));

        $this->assertStringNotContainsString("body.classList.add('opacity-0')", $admin);
        $this->assertStringNotContainsString('fade out -> ganti isi -> fade in', $admin);
        $this->assertStringNotContainsString('Paginator body: fade + geser saat ganti halaman', $admin);
    }

    public function test_filter_di_luar_wilayah_memakai_target_pagination(): void
    {
        $js = file_get_contents(resource_path('js/pagination.js'));
        $laporan = file_get_contents(resource_path('views/dashboard/guru/laporan/index.blade.php'));
        $tugasMateri = file_get_contents(resource_path('views/dashboard/guru/tugas-materi/index.blade.php'));

        $this->assertStringContainsString('data-pagination-target', $js);
        $this->assertStringContainsString('data-pagination-target="laporan-guru"', $laporan);
        $this->assertStringContainsString('data-pagination-target="tugas-materi-guru"', $tugasMateri);
        $this->assertSame(1, substr_count($tugasMateri, 'data-pagination-region="tugas-materi-guru"'));
    }

    public function test_rekap_nilai_guru_memakai_grid_dan_spacing_konsisten(): void
    {
        $rekap = file_get_contents(resource_path('views/dashboard/guru/rekap-nilai/index.blade.php'));

        $this->assertStringContainsString('id="rekap-nilai-page" data-dashboard class="space-y-6 sm:space-y-7"', $rekap);
        $this->assertStringContainsString('data-pagination-region="rekap-nilai" class="space-y-6 sm:space-y-7"', $rekap);
        $this->assertStringContainsString('gap-4 sm:grid-cols-2 sm:gap-5 xl:grid-cols-4', $rekap);
        $this->assertStringContainsString('gap-6 lg:grid-cols-3', $rekap);
        $this->assertStringContainsString('class="grid grid-cols-1 gap-6"', $rekap);
        $this->assertStringNotContainsString('lg:grid-cols-2', $rekap);
        $this->assertStringContainsString('min-w-[780px]', $rekap);
        $this->assertStringContainsString('min-w-[1040px]', $rekap);
        $this->assertStringContainsString('#rekap-nilai-page .ui-stat-card', $rekap);
        $this->assertStringContainsString('#rekap-nilai-page [data-table-footer] > div', $rekap);
    }

    public function test_paginasi_guru_mempertahankan_reveal_dan_struktur_skeleton(): void
    {
        $js = file_get_contents(resource_path('js/pagination.js'));
        $chart = file_get_contents(resource_path('views/components/dashboard/bar-chart.blade.php'));
        $dataSiswa = file_get_contents(resource_path('views/dashboard/guru/data-siswa/index.blade.php'));
        $laporan = file_get_contents(resource_path('views/dashboard/guru/laporan/index.blade.php'));

        $this->assertStringContainsString("isi.removeAttribute('data-reveal')", $js);
        $this->assertStringContainsString("classList.add('is-visible')", $js);
        $this->assertStringContainsString("region.tagName === 'TBODY'", $js);
        $this->assertStringContainsString('saskansa:pagination:updated', $chart);
        $this->assertStringContainsString('data-table-body', $dataSiswa);
        $this->assertStringContainsString('data-card-body', $dataSiswa);
        $this->assertStringContainsString('filterAktif()', $laporan);
    }

    public function test_halaman_di_luar_jangkauan_dibatasi_ke_halaman_terakhir(): void
    {
        $this->get('/?page=99');

        $paginator = app(StatistikNilai::class)->bagiHalaman(collect([1, 2, 3]), 2);

        $this->assertSame(2, $paginator->currentPage());
        $this->assertCount(1, $paginator->items());
    }

    public function test_dashboard_admin_memakai_lima_data_per_widget_dan_info_tetap_terlihat(): void
    {
        $admin = file_get_contents(resource_path('views/dashboard/admin/index.blade.php'));

        $this->assertSame(3, substr_count($admin, 'data-per-page="5"'));
        $this->assertStringContainsString('[data-paginator] [data-table-footer] { display: block !important; }', $admin);
        $this->assertSame(2, substr_count($admin, 'setNavHidden(lastPage <= 1)'));
        $this->assertStringContainsString('setNavHidden(true)', $admin);
        $this->assertStringContainsString("listUrl + '&page=' + page", $admin);
    }

    public function test_halaman_non_dashboard_yang_semula_15_kini_maksimal_sepuluh(): void
    {
        $jadwal = file_get_contents(app_path('Http/Controllers/Admin/PengelolaanJadwalController.php'));

        $this->assertStringContainsString('$perHalaman = 10;', $jadwal);
        $this->assertStringContainsString("fullUrlWithQuery(['page' => \$halamanAkhir])", $jadwal);

        foreach (['PengajuanResetPasswordController', 'KendalaAkunController'] as $nama) {
            $controller = file_get_contents(app_path('Http/Controllers/Admin/'.$nama.'.php'));

            $this->assertStringContainsString('use ServerPagination;', $controller);
            $this->assertStringNotContainsString('paginate(15)', $controller);
        }
    }

    public function test_pengajuan_reset_password_terbagi_maksimal_sepuluh(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (range(1, 11) as $i) {
            PasswordResetRequest::create([
                'user_id' => $admin->id,
                'role' => 'siswa',
                'identifier' => '24005500'.$i,
                'status' => PasswordResetRequest::STATUS_PENDING,
                'ip_address' => '127.0.0.1',
            ]);
        }

        $url = route('dashboard.admin.pengajuan-reset-password.index');

        $pertama = $this->actingAs($admin)->get($url);
        $pertama->assertOk();

        $paginator = $pertama->viewData('requests');
        $this->assertSame(10, $paginator->perPage());
        $this->assertCount(10, $paginator->items());
        $this->assertSame(2, $paginator->lastPage());
        $this->assertMatchesRegularExpression('/Menampilkan 1–10\s+dari 11 pengajuan/', $pertama->getContent());

        $kedua = $this->actingAs($admin)->get($url.'?page=2');
        $kedua->assertOk();
        $this->assertCount(1, $kedua->viewData('requests')->items());

        $this->actingAs($admin)
            ->get($url.'?page=99')
            ->assertRedirect($url.'?page=2');
    }

    public function test_paginasi_master_data_memakai_navigasi_async_bukan_reload_halaman(): void
    {
        $js = file_get_contents(resource_path('js/pagination.js'));

        $this->assertStringContainsString('export const navigasiHalamanAsync', $js);
        $this->assertStringContainsString('export const daftarkanHalamanAsync', $js);
        $this->assertStringContainsString('const bacaVariabelJson', $js);
        $this->assertStringContainsString('window.saskansaPagination', $js);
        $this->assertStringContainsString('[data-pagination-async]', $js);
        $this->assertStringContainsString("insertAdjacentElement('beforebegin', bayangan)", $js);
        $this->assertStringContainsString('window.history.pushState', $js);
        $this->assertStringContainsString('saskansa:pagination:updated', $js);

        $halaman = [
            'dashboard/admin/data-siswa/index.blade.php',
            'dashboard/admin/data-guru/index.blade.php',
            'dashboard/admin/data-kelas/index.blade.php',
            'dashboard/admin/data-jurusan/index.blade.php',
            'dashboard/admin/data-mata-pelajaran/index.blade.php',
            'dashboard/guru/data-siswa/index.blade.php',
        ];

        foreach ($halaman as $path) {
            $isi = file_get_contents(resource_path('views/'.$path));

            $this->assertStringContainsString('data-pagination-async', $isi, $path);
            $this->assertStringContainsString('window.saskansaPagination?.daftarkanHalamanAsync(', $isi, $path);
            $this->assertStringContainsString('window.saskansaPagination.navigasiHalamanAsync({ url, root })', $isi, $path);
            $this->assertStringNotContainsString('window.location.assign(query ?', $isi, $path);
        }

        $app = file_get_contents(resource_path('js/app.js'));
        $this->assertStringContainsString('[data-pagination-region], [data-pagination-async]', $app);

        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('[data-pagination-async][aria-busy="true"] [data-page]', $css);
    }

    public function test_wilayah_paginasi_skeleton_tersedia_di_seluruh_role(): void
    {
        $wilayah = [
            'dashboard/admin/jadwal-mengajar/index.blade.php' => 'jadwal-mengajar-daftar',
            'dashboard/admin/pengelolaan-jadwal/index.blade.php' => 'pengelolaan-jadwal-daftar',
            'dashboard/admin/log-aktivitas/index.blade.php' => 'log-aktivitas',
            'dashboard/admin/kendala-akun/index.blade.php' => 'kendala-akun',
            'dashboard/admin/pengajuan-reset-password/index.blade.php' => 'pengajuan-reset',
            'dashboard/guru/index.blade.php' => 'guru-kelas',
            'dashboard/guru/laporan/index.blade.php' => 'laporan-guru',
            'dashboard/guru/rekap-nilai/index.blade.php' => 'rekap-nilai',
            'dashboard/guru/tugas-materi/index.blade.php' => 'tugas-materi-guru',
            'dashboard/siswa/index.blade.php' => 'siswa-tugas',
            'dashboard/siswa/riwayat-aktivitas/index.blade.php' => 'riwayat-aktivitas',
        ];

        foreach ($wilayah as $path => $nama) {
            $isi = file_get_contents(resource_path('views/'.$path));

            $this->assertStringContainsString('data-pagination-region="'.$nama.'"', $isi, $path);
        }
    }
}
