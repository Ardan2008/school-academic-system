<?php

namespace Tests\Feature;

use App\Models\JadwalPelajaran;
use App\Models\User;
use Tests\TestCase;

class AdminJadwalMengajarUiTest extends TestCase
{
    protected function refreshApplication()
    {
        parent::refreshApplication();

        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.database', 'sistem-akademik-sekolah');
    }

    private function adminReadonly(): User
    {
        return User::query()
            ->where('role', 'admin')
            ->where('email', 'admin@saskansa.sch.id')
            ->firstOrFail();
    }

    private function halamanAdmin(): string
    {
        return (string) file_get_contents(base_path('resources/views/dashboard/admin/jadwal-mengajar/index.blade.php'));
    }

    public function test_dropdown_rombel_hanya_memiliki_satu_label_dan_placeholder_semua_rombel(): void
    {
        $sumber = $this->halamanAdmin();
        $html = $this->actingAs($this->adminReadonly())
            ->get(route('dashboard.admin.jadwal-mengajar.index'))
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($html, 'for="filter-rombel-trigger"'));
        $this->assertStringNotContainsString('Filter Rombel', $html);
        $this->assertStringContainsString('>Rombel<', $html);
        $this->assertStringContainsString('data-ks-label>Semua rombel<', $html);
        $this->assertStringContainsString('>Semua rombel<', $html);

        $this->assertStringContainsString('title=""', $sumber);
        $this->assertStringContainsString('placeholder="Semua rombel"', $sumber);
        $this->assertStringNotContainsString('title="Filter Rombel"', $sumber);
    }

    public function test_area_filter_header_dan_statistik_rapi_tanpa_mengubah_logika(): void
    {
        $sumber = $this->halamanAdmin();
        $css = (string) file_get_contents(base_path('resources/css/jadwal-guru.css'));

        $this->assertStringContainsString('class="jg-toolbar-filter grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4"', $sumber);
        $this->assertSame(8, substr_count($sumber, 'jg-select w-full'));
        $this->assertStringContainsString('class="jg-select w-full" onchange="if (this.value)', $sumber);
        $this->assertStringContainsString('flex flex-col gap-2 sm:flex-row', $sumber);
        $this->assertStringContainsString('id="jadwal-ekspor"', $sumber);
        $this->assertStringContainsString('data-ekspor', $sumber);
        $this->assertStringContainsString('data-state="idle"', $sumber);
        $this->assertSame(3, substr_count($sumber, 'data-ekspor-ikon='));
        $this->assertStringContainsString('class="jg-controls"', $sumber);
        $this->assertStringContainsString('class="jg-btn jg-btn-outline mt-2"', $sumber);
        $this->assertStringContainsString('<x-ui.page-header-divider class="flex flex-wrap items-center justify-end gap-2.5">', $sumber);
        $this->assertStringContainsString('grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4', $sumber);
        $this->assertSame(9, substr_count($sumber, 'class="mb-2 block text-xs font-bold jg-title"'));
        $this->assertStringContainsString('flex flex-col gap-2 sm:flex-row sm:items-end', $sumber);
        $this->assertStringContainsString('class="jg-input w-full min-w-0"', $sumber);
        $this->assertStringContainsString('min-h-[104px]', $sumber);
        $this->assertStringNotContainsString('jg-eyebrow truncate', $sumber);

        $this->assertStringContainsString('.jg-toolbar-filter .ks-trigger {', $css);
        $this->assertStringContainsString('padding: 0 12px;', $css);
        $this->assertStringContainsString('min-height: 44px;', $css);
        $this->assertStringContainsString(".jadwal-guru-page[data-role='admin'] .jg-controls {", $css);
        $this->assertStringContainsString(".jadwal-guru-page[data-role='admin'] .jg-controls .jg-seg {", $css);
        $this->assertStringContainsString(".jadwal-guru-page[data-role='admin'] .jg-toolbar-filter.grid {", $css);
        $this->assertStringContainsString('column-gap: 16px;', $css);
        $this->assertStringContainsString('row-gap: 16px;', $css);
        $this->assertStringContainsString('@container (min-width: 1080px) {', $css);
    }

    public function test_tombol_export_jadwal_mengikuti_gaya_dan_loading_data_guru(): void
    {
        $jadwal = $this->halamanAdmin();
        $dataGuru = (string) file_get_contents(resource_path('views/dashboard/admin/data-guru/index.blade.php'));
        $css = (string) file_get_contents(base_path('resources/css/jadwal-guru.css'));
        $js = (string) file_get_contents(base_path('resources/js/jadwal-guru.js'));

        preg_match('/<button[^>]*id="guru-export"[^>]*class="([^"]+)"/s', $dataGuru, $guru);
        preg_match('/<button[^>]*id="jadwal-ekspor"[^>]*class="([^"]+)"/s', $jadwal, $jadwalButton);

        $this->assertNotEmpty($guru[1] ?? null);
        $this->assertSame($guru[1], $jadwalButton[1] ?? null);
        $this->assertSame(3, substr_count($jadwal, 'class="ekspor-ikon h-4 w-4'));
        $this->assertStringContainsString('class="ekspor-kilau"', $jadwal);

        $this->assertStringContainsString(".jadwal-guru-page[data-role='admin'] #jadwal-ekspor:hover:not(:disabled) {", $css);
        $this->assertStringContainsString('box-shadow: 0 4px 14px -4px rgba(30, 134, 255, .35);', $css);
        $this->assertStringContainsString(".jadwal-guru-page[data-role='admin'] .ekspor[data-state='muat'] {", $css);
        $this->assertStringContainsString(".jadwal-guru-page[data-role='admin'] .ekspor[data-state='sukses'] {", $css);
        $this->assertStringContainsString('@keyframes jg-ekspor-kilau {', $css);

        $this->assertStringContainsString("if (stateEkspor === 'muat') return;", $js);
        $this->assertStringContainsString("aturEkspor('muat', 'Menyiapkan…');", $js);
        $this->assertStringContainsString("window.Swal.fire({ icon: 'error', title: 'Gagal Mengunduh', text: pesan });", $js);
        $this->assertStringContainsString("'Tidak ada jadwal'", $js);
        $this->assertStringContainsString('2400', $js);
    }

    public function test_ringkasan_admin_tanpa_distribusi_sesi_per_jam(): void
    {
        $indeks = $this->halamanAdmin();
        $ringkasan = (string) file_get_contents(resource_path('views/dashboard/admin/jadwal-mengajar/partials/ringkasan-hari-ini.blade.php'));
        $panel = (string) file_get_contents(resource_path('views/dashboard/guru/jadwal-pelajaran/partials/panel-kanan.blade.php'));
        $mobile = (string) file_get_contents(resource_path('views/dashboard/guru/jadwal-pelajaran/partials/mobile.blade.php'));
        $css = (string) file_get_contents(base_path('resources/css/jadwal-guru.css'));
        $js = (string) file_get_contents(base_path('resources/js/jadwal-guru.js'));
        $html = $this->actingAs($this->adminReadonly())
            ->get(route('dashboard.admin.jadwal-mengajar.index'))
            ->assertOk()
            ->getContent();

        $this->assertSame(2, substr_count($indeks, '\'tampilkanDistribusi\' => false'));
        $this->assertStringContainsString('$tampilkanDistribusi = $tampilkanDistribusi ?? true;', $ringkasan);
        $this->assertStringContainsString('@if ($tampilkanDistribusi)', $ringkasan);
        $this->assertStringContainsString('\'tampilkanDistribusi\' => $tampilkanDistribusi ?? true,', $panel);
        $this->assertStringContainsString('\'tampilkanDistribusi\' => $tampilkanDistribusi ?? true,', $mobile);

        $this->assertStringNotContainsString('Distribusi Sesi per Jam', $html);
        $this->assertStringNotContainsString('data-ringkasan-chart', $html);
        $this->assertStringNotContainsString('data-ringkasan-maks', $html);

        $this->assertStringContainsString('Total Sesi', $ringkasan);
        $this->assertStringContainsString('Kelas Terjadwal', $ringkasan);
        $this->assertStringContainsString('Ruang Digunakan', $ringkasan);
        $this->assertStringContainsString('data-ringkasan-status', $ringkasan);
        $this->assertStringContainsString('jg-side-grid-admin', $panel);
        $this->assertStringContainsString('jg-agenda-padat', $panel);
        $this->assertStringContainsString('jg-agenda-padat', $mobile);

        $this->assertStringContainsString(".jadwal-guru-page[data-role='admin'] .jg-side-grid-admin {", $css);
        $this->assertStringContainsString('max-height: 320px;', $css);
        $this->assertStringContainsString('if (chart)', $js);
    }

    public function test_distribusi_pengelolaan_menampilkan_jam_mulai_progress_dan_jam_selesai(): void
    {
        $pengelolaan = (string) file_get_contents(resource_path('views/dashboard/admin/pengelolaan-jadwal/index.blade.php'));
        $ringkasan = (string) file_get_contents(resource_path('views/dashboard/admin/jadwal-mengajar/partials/ringkasan-hari-ini.blade.php'));
        $css = (string) file_get_contents(base_path('resources/css/jadwal-guru.css'));
        $js = (string) file_get_contents(base_path('resources/js/jadwal-guru.js'));

        $this->assertStringNotContainsString('\'tampilkanDistribusi\' => false', $pengelolaan);
        $this->assertStringContainsString('Distribusi Sesi per Jam', $ringkasan);
        $this->assertStringContainsString('data-ringkasan-maks', $ringkasan);
        $this->assertStringContainsString('$jamSelesai = collect($sesiGrid ?? [])', $ringkasan);
        $this->assertStringContainsString('$sesi->jam_selesai', $ringkasan);
        $this->assertStringContainsString('$itemWaktu[\'selesai\']', $ringkasan);
        $this->assertStringContainsString('data-ringkasan-selesai', $ringkasan);
        $this->assertStringNotContainsString('data-ringkasan-jumlah', $ringkasan);
        $this->assertStringNotContainsString('jg-ringkasan-jumlah', $ringkasan);

        $this->assertStringContainsString('grid-template-columns: 48px minmax(0, 1fr) 48px;', $css);
        $this->assertStringContainsString('margin-top: 6px;', $css);
        $this->assertStringContainsString('height: 7px;', $css);
        $this->assertStringContainsString('.jg-ringkasan-selesai {', $css);

        $this->assertStringContainsString('sesi.selesai', $js);
        $this->assertStringContainsString('jamSelesai.set(waktu, selesaiItem)', $js);
        $this->assertStringContainsString('[data-ringkasan-selesai]', $js);
        $this->assertStringNotContainsString('[data-ringkasan-jumlah]', $js);
    }

    public function test_daftar_jadwal_tanpa_garis_pemisah_dan_info_halaman(): void
    {
        $sumber = $this->halamanAdmin();

        $this->assertSame(2, substr_count($sumber, 'page-header-divider'));
        $this->assertStringNotContainsString('<x-ui.page-header-divider class="flex flex-wrap items-center justify-between gap-2">', $sumber);
        $this->assertStringNotContainsString('Halaman {{ $daftarJadwal->currentPage() }} dari {{ $daftarJadwal->lastPage() }}', $sumber);
        $this->assertStringContainsString('<div class="flex flex-wrap items-center justify-between gap-2 pb-3">', $sumber);
        $this->assertStringContainsString('<div class="overflow-x-auto" data-pagination-region="jadwal-mengajar-daftar">', $sumber);
        $this->assertStringContainsString('<x-ui.server-pagination :paginator="$daftarJadwal" label="jadwal" />', $sumber);
    }

    public function test_pemeriksaan_ui_tidak_menambah_atau_mengubah_data_jadwal(): void
    {
        $sebelum = JadwalPelajaran::query()->count();

        $this->actingAs($this->adminReadonly())
            ->get(route('dashboard.admin.jadwal-mengajar.index'))
            ->assertOk();

        $this->assertSame($sebelum, JadwalPelajaran::query()->count());
    }
}
