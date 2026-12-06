<?php

namespace Tests\Feature;

use Tests\TestCase;

class KelasSelectorConsistencyTest extends TestCase
{
    private function sumber(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }

    private function sumberDirektori(string $path): array
    {
        $daftar = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path($path)));

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $daftar[] = (string) file_get_contents($file->getPathname());
            }
        }

        return $daftar;
    }

    public function test_komponen_dropdown_kelas_memiliki_fitur_wajib(): void
    {
        $blade = $this->sumber('resources/views/components/ui/kelas-selector.blade.php');
        $js = $this->sumber('resources/js/kelas-selector.js');
        $css = $this->sumber('resources/css/kelas-selector.css');
        $app = $this->sumber('resources/js/app.js');
        $appCss = $this->sumber('resources/css/app.css');

        $this->assertStringContainsString('data-kelas-selector', $blade);
        $this->assertStringContainsString('data-ks-trigger', $blade);
        $this->assertStringContainsString('placeholder="Cari nama kelas..."', $blade);
        $this->assertStringContainsString('data-ks-level="all"', $blade);
        $this->assertStringContainsString('data-ks-level="10"', $blade);
        $this->assertStringContainsString('data-ks-level="11"', $blade);
        $this->assertStringContainsString('data-ks-level="12"', $blade);
        $this->assertStringContainsString('data-ks-count', $blade);
        $this->assertStringContainsString('data-ks-list', $blade);
        $this->assertStringContainsString('role="listbox"', $blade);
        $this->assertStringContainsString('<x-lucide-check', $blade);
        $this->assertStringContainsString('data-ks-empty', $blade);
        $this->assertStringContainsString('data-ks-loading', $blade);
        $this->assertStringContainsString('for="{{ $id }}-trigger"', $blade);

        $this->assertStringContainsString("event.key === 'Escape'", $js);
        $this->assertStringContainsString('data-ks-auto-submit', $js);
        $this->assertStringContainsString('new MutationObserver', $js);
        $this->assertStringContainsString('placeholderSekarang', $js);
        $this->assertStringContainsString('option.dataset.jurusan', $js);
        $this->assertStringContainsString('select.disabled || select.value', $js);

        $this->assertStringContainsString('repeat(2', $css);
        $this->assertStringContainsString("import './kelas-selector.js';", $app);
        $this->assertStringContainsString('@import "./kelas-selector.css";', $appCss);
    }

    public function test_filter_kelas_admin_memakai_komponen_reusable(): void
    {
        $jadwal = $this->sumber('resources/views/dashboard/admin/pengelolaan-jadwal/index.blade.php');

        $this->assertStringContainsString('<x-ui.kelas-selector id="daftar-kelas-admin"', $jadwal);
        $this->assertStringNotContainsString('<select id="daftar-kelas-admin"', $jadwal);
        $this->assertStringContainsString('for="daftar-kelas-admin-trigger"', $jadwal);
        $this->assertStringContainsString("['data-list-kelas' => '1']", $jadwal);
    }

    public function test_tidak_ada_teks_filter_kelas_yang_redundan_di_dashboard(): void
    {
        foreach ($this->sumberDirektori('views/dashboard') as $sumber) {
            $this->assertStringNotContainsString('Filter Kelas', $sumber);
            $this->assertStringNotContainsString('Filter kelas', $sumber);
        }
    }

    public function test_label_dropdown_kelas_mengarah_ke_trigger(): void
    {
        $pasangan = [
            'resources/views/dashboard/admin/pengelolaan-jadwal/partials/form.blade.php' => 'for="jadwal-rombel-trigger"',
            'resources/views/dashboard/admin/jadwal-mengajar/index.blade.php' => 'for="filter-rombel-trigger"',
            'resources/views/dashboard/admin/pengelolaan-jadwal/index.blade.php' => 'for="filter-rombel-trigger"',
            'resources/views/dashboard/admin/data-siswa/index.blade.php' => 'for="siswa-filter-rombel-trigger"',
            'resources/views/dashboard/admin/laporan-akademik/index.blade.php' => 'for="filter-kelas-trigger"',
            'resources/views/dashboard/admin/manajemen-akun/index.blade.php' => 'for="akun-filter-kelas-trigger"',
            'resources/views/dashboard/admin/index.blade.php' => 'for="filter-kelas-trigger"',
            'resources/views/dashboard/guru/data-siswa/index.blade.php' => 'for="siswa-filter-rombel-trigger"',
            'resources/views/dashboard/guru/jadwal-pelajaran/partials/form.blade.php' => 'for="jadwal-rombel-trigger"',
            'resources/views/dashboard/guru/jadwal-pelajaran/partials/daftar.blade.php' => 'for="daftar-kelas-trigger"',
            'resources/views/dashboard/guru/jadwal-pelajaran/partials/grid.blade.php' => 'for="filter-kelas-select-trigger"',
            'resources/views/dashboard/guru/rekap-nilai/index.blade.php' => 'for="rekap-filter-kelas-trigger"',
            'resources/views/dashboard/guru/laporan/index.blade.php' => 'for="laporan-filter-kelas-trigger"',
        ];

        foreach ($pasangan as $path => $label) {
            $this->assertStringContainsString($label, $this->sumber($path), $path);
        }
    }

    public function test_pencarian_dropdown_kelas_mengabaikan_pemisah_visual(): void
    {
        $blade = $this->sumber('resources/views/components/ui/kelas-selector.blade.php');
        $js = $this->sumber('resources/js/kelas-selector.js');

        $this->assertStringContainsString(".replace(/[•·]/g, ' ')", $js);
        $this->assertStringContainsString("'search' => trim(", $blade);
        $this->assertStringContainsString('option.dataset.search', $js);
        $this->assertStringContainsString('item.search ||', $js);
        $this->assertStringContainsString('data-detail=', $blade);
    }

    public function test_semua_dropdown_kelas_admin_dan_guru_memakai_komponen_yang_sama(): void
    {
        $paths = [
            'resources/views/dashboard/admin/index.blade.php',
            'resources/views/dashboard/admin/data-siswa/index.blade.php',
            'resources/views/dashboard/admin/jadwal-mengajar/index.blade.php',
            'resources/views/dashboard/admin/laporan-akademik/index.blade.php',
            'resources/views/dashboard/admin/manajemen-akun/index.blade.php',
            'resources/views/dashboard/admin/pengelolaan-jadwal/index.blade.php',
            'resources/views/dashboard/admin/pengelolaan-jadwal/partials/form.blade.php',
            'resources/views/dashboard/guru/data-siswa/index.blade.php',
            'resources/views/dashboard/guru/input-nilai/index.blade.php',
            'resources/views/dashboard/guru/jadwal-pelajaran/partials/daftar.blade.php',
            'resources/views/dashboard/guru/jadwal-pelajaran/partials/form.blade.php',
            'resources/views/dashboard/guru/jadwal-pelajaran/partials/grid.blade.php',
            'resources/views/dashboard/guru/laporan/index.blade.php',
            'resources/views/dashboard/guru/rekap-nilai/index.blade.php',
            'resources/views/dashboard/guru/tugas-materi/index.blade.php',
        ];

        foreach ($paths as $path) {
            $sumber = $this->sumber($path);
            $this->assertStringContainsString('<x-ui.kelas-selector', $sumber, $path);
            $this->assertStringNotContainsString('data-ks-select', $sumber, $path);
            $this->assertStringNotContainsString('data-kelas-selector', $sumber, $path);
        }
    }

    public function test_kelas_selector_tidak_menampilkan_label_ganda(): void
    {
        $komponen = $this->sumber('resources/views/components/ui/kelas-selector.blade.php');

        $this->assertStringContainsString("'title' => '',", $komponen);
        $this->assertStringNotContainsString("'title' => 'Pilih Kelas'", $komponen);

        foreach ([
            'resources/views/dashboard/admin/data-siswa/index.blade.php',
            'resources/views/dashboard/admin/index.blade.php',
            'resources/views/dashboard/admin/jadwal-mengajar/index.blade.php',
            'resources/views/dashboard/admin/laporan-akademik/index.blade.php',
            'resources/views/dashboard/admin/manajemen-akun/index.blade.php',
            'resources/views/dashboard/admin/pengelolaan-jadwal/index.blade.php',
            'resources/views/dashboard/admin/pengelolaan-jadwal/partials/form.blade.php',
            'resources/views/dashboard/guru/data-siswa/index.blade.php',
            'resources/views/dashboard/guru/input-nilai/index.blade.php',
            'resources/views/dashboard/guru/jadwal-pelajaran/partials/daftar.blade.php',
            'resources/views/dashboard/guru/jadwal-pelajaran/partials/form.blade.php',
            'resources/views/dashboard/guru/jadwal-pelajaran/partials/grid.blade.php',
            'resources/views/dashboard/guru/laporan/index.blade.php',
            'resources/views/dashboard/guru/rekap-nilai/index.blade.php',
            'resources/views/dashboard/guru/tugas-materi/index.blade.php',
        ] as $path) {
            $sumber = $this->sumber($path);
            preg_match_all('/<x-ui\.kelas-selector\b[^>]*>/s', $sumber, $cocok);

            $this->assertNotEmpty($cocok[0], $path);

            foreach ($cocok[0] as $tag) {
                $this->assertStringNotContainsString('title="Pilih Kelas', $tag, $path);
                $this->assertStringNotContainsString('title="Daftar Kelas"', $tag, $path);
            }
        }
    }

    public function test_siswa_tidak_mendapat_dropdown_pemilih_kelas(): void
    {
        foreach ($this->sumberDirektori('views/dashboard/siswa') as $sumber) {
            $this->assertStringNotContainsString('x-ui.kelas-selector', $sumber);
            $this->assertStringNotContainsString('data-kelas-selector', $sumber);
            $this->assertStringNotContainsString('data-ks-select', $sumber);
        }
    }
}
