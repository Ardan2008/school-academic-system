<?php

namespace Tests\Feature;

use App\Models\JadwalPelajaran;
use App\Models\User;
use App\Support\Kelas;
use App\Support\NamaJurusan;
use Tests\TestCase;

class GuruJadwalKelasFilterTest extends TestCase
{
    protected function refreshApplication()
    {
        parent::refreshApplication();

        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.database', 'sistem-akademik-sekolah');
    }

    private function guruDenganJadwal(): User
    {
        $id = JadwalPelajaran::query()
            ->where('status', JadwalPelajaran::STATUS_PUBLISHED)
            ->value('guru_id');

        $this->assertNotNull($id, 'Butuh satu jadwal published untuk pengujian read-only.');

        return User::query()->where('id', $id)->firstOrFail();
    }

    private function kunciRombelGuru(User $guru): array
    {
        return JadwalPelajaran::query()
            ->where('guru_id', $guru->id)
            ->where('status', JadwalPelajaran::STATUS_PUBLISHED)
            ->get()
            ->map(fn (JadwalPelajaran $item): string => Kelas::normalize((string) $item->kelas)
                .'|'.NamaJurusan::kanonik((string) $item->jurusan))
            ->unique()
            ->values()
            ->all();
    }

    private function opsiSelect(string $html, string $id): array
    {
        $mulai = strpos($html, '<select id="'.$id.'"');
        $this->assertNotFalse($mulai);

        $akhir = strpos($html, '</select>', $mulai);
        $this->assertNotFalse($akhir);

        $potongan = substr($html, $mulai, $akhir - $mulai);
        preg_match_all('/<option value="([^"]+)"\s+data-tingkat="([^"]*)"\s+data-detail="([^"]*)"/', $potongan, $cocok);

        $opsi = [];
        foreach ($cocok[1] as $indeks => $nilai) {
            $opsi[] = [
                'value' => $nilai,
                'tingkat' => $cocok[2][$indeks],
                'detail' => $cocok[3][$indeks],
            ];
        }

        return $opsi;
    }

    private function kunciData(string $html): array
    {
        preg_match_all('/data-kelas-key="([^"]+)"/', $html, $cocok);

        return array_values(array_unique($cocok[1]));
    }

    public function test_dropdown_filter_kelas_memakai_kunci_rombel_yang_sama_dengan_jadwal_guru(): void
    {
        $guru = $this->guruDenganJadwal();
        $html = (string) $this->actingAs($guru, 'guru')
            ->get(route('dashboard.guru.jadwal-pelajaran.index'))
            ->assertOk()
            ->getContent();

        $diharapkan = $this->kunciRombelGuru($guru);
        $this->assertNotEmpty($diharapkan);

        foreach (['filter-kelas-select', 'daftar-kelas'] as $id) {
            $opsi = array_column($this->opsiSelect($html, $id), 'value');
            sort($opsi);
            $diharapkanDiurutkan = $diharapkan;
            sort($diharapkanDiurutkan);

            $this->assertSame($diharapkanDiurutkan, $opsi, "Opsi {$id} tidak cocok dengan rombel guru.");
        }

        foreach ($this->kunciData($html) as $kunci) {
            if ($kunci === '*') {
                continue;
            }

            $this->assertContains($kunci, $diharapkan);
        }
    }

    public function test_pilihan_kelas_tidak_menyusut_saat_filter_hari_dipakai(): void
    {
        $guru = $this->guruDenganJadwal();
        $url = route('dashboard.guru.jadwal-pelajaran.index');

        $tanpaHari = (string) $this->actingAs($guru, 'guru')->get($url)->assertOk()->getContent();
        $denganHari = (string) $this->actingAs($guru, 'guru')->get($url.'?hari=Selasa')->assertOk()->getContent();

        $this->assertSame(
            array_column($this->opsiSelect($tanpaHari, 'filter-kelas-select'), 'value'),
            array_column($this->opsiSelect($denganHari, 'filter-kelas-select'), 'value'),
        );
        $this->assertSame(
            array_column($this->opsiSelect($tanpaHari, 'daftar-kelas'), 'value'),
            array_column($this->opsiSelect($denganHari, 'daftar-kelas'), 'value'),
        );
    }

    public function test_komponen_custom_dropdown_dan_filter_terpasang_lengkap(): void
    {
        $guru = $this->guruDenganJadwal();
        $html = (string) $this->actingAs($guru, 'guru')
            ->get(route('dashboard.guru.jadwal-pelajaran.index'))
            ->assertOk()
            ->getContent();
        $controller = (string) file_get_contents(base_path('app/Http/Controllers/Guru/JadwalController.php'));
        $js = (string) file_get_contents(base_path('resources/js/jadwal-guru.js'));
        $kelasJs = (string) file_get_contents(base_path('resources/js/kelas-selector.js'));
        $css = (string) file_get_contents(base_path('resources/css/kelas-selector.css'));

        $this->assertSame(2, substr_count($html, 'data-kelas-selector'));
        $this->assertSame(2, substr_count($html, 'placeholder="Cari nama kelas..."'));
        $this->assertStringContainsString('data-ks-level="all"', $html);
        $this->assertStringContainsString('data-ks-level="10"', $html);
        $this->assertStringContainsString('data-ks-level="11"', $html);
        $this->assertStringContainsString('data-ks-level="12"', $html);
        $this->assertStringContainsString('data-ks-count', $html);
        $this->assertStringContainsString('data-ks-empty', $html);

        $komponen = (string) file_get_contents(base_path('resources/views/components/ui/kelas-selector.blade.php'));
        $this->assertStringContainsString('placeholder="Cari nama kelas..."', $komponen);
        $this->assertStringContainsString('ks-panel--floating', $kelasJs.' '.$css);
        $this->assertStringContainsString('posisikanPanel', $kelasJs);
        $this->assertStringContainsString('max-height: 16.5rem', $css);
        $this->assertStringContainsString('overflow-y: auto', $css);
        $this->assertStringContainsString("select.dispatchEvent(new Event('change', { bubbles: true }))", $kelasJs);

        $this->assertStringContainsString('data-filter-kelas', $js);
        $this->assertStringContainsString('data-list-kelas', $js);
        $this->assertStringContainsString('terapkanFilterGrid', $js);
        $this->assertStringContainsString('terapkanFilterDaftar', $js);
        $this->assertStringContainsString("import './kelas-selector.js';", (string) file_get_contents(base_path('resources/js/app.js')));

        $this->assertStringContainsString('NamaJurusan::kanonik((string) $item->jurusan)', $controller);
        $this->assertStringContainsString('$jadwalSemua', $controller);
        $this->assertStringContainsString('$jadwal = $hari === null', $controller);
        $this->assertStringNotContainsString("->when(\$hari !== null, fn (\$query) => \$query->where('hari', \$hari))", $controller);
    }

    public function test_inisialisasi_guru_tidak_mengakses_form_yang_tidak_dirender(): void
    {
        $guru = $this->guruDenganJadwal();
        $html = (string) $this->actingAs($guru, 'guru')
            ->get(route('dashboard.guru.jadwal-pelajaran.index'))
            ->assertOk()
            ->getContent();
        $js = (string) file_get_contents(base_path('resources/js/jadwal-guru.js'));

        $this->assertStringContainsString('data-jadwal-page', $html);
        $this->assertStringNotContainsString('id="jadwal-form"', $html);
        $this->assertStringContainsString("if (form) elemen('[data-kelas-loading]', form)?.remove();", $js);
    }

    public function test_pemeriksaan_filter_tidak_menambah_atau_mengubah_data(): void
    {
        $sebelum = JadwalPelajaran::query()->count();

        $guru = $this->guruDenganJadwal();
        $this->actingAs($guru, 'guru')
            ->get(route('dashboard.guru.jadwal-pelajaran.index'))
            ->assertOk();

        $this->assertSame($sebelum, JadwalPelajaran::query()->count());
    }
}
