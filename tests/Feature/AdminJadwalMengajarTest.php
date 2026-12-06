<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\JadwalPelajaran;
use App\Models\JamBelajarKonfigurasi;
use App\Models\KelasRombel;
use App\Models\MataPelajaran;
use App\Models\PenugasanMengajar;
use App\Models\SesiJamBelajar;
use App\Models\User;
use App\Services\InfoSiswa;
use App\Services\JadwalGuruService;
use App\Services\JadwalManajemenService;
use App\Services\JadwalVisibilitasSiswaService;
use App\Services\JamBelajar;
use App\Support\Kelas;
use App\Support\Periode;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\InteractsWithSpreadsheet;
use Tests\TestCase;

class AdminJadwalMengajarTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithSpreadsheet;

    protected array $connectionsToTransact = ['mysql'];

    private const JURUSAN = 'Rekayasa Perangkat Lunak';

    /** @var array{0: string, 1: string} */
    private const PERIODE_ISOLASI = ['2024/2025', 'Ganjil'];

    private ?User $adminAccount = null;

    /** @var array<int, int> */
    private array $guruIdsDigunakan = [];

    /** @var array<int, int> */
    private array $jadwalIdsDigunakan = [];

    /** @var array<int, int> */
    private array $sesiIdsDigunakan = [];

    protected function refreshApplication()
    {
        parent::refreshApplication();

        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.database', 'sistem-akademik-sekolah');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminAccount = null;
        $this->guruIdsDigunakan = [];
        $this->jadwalIdsDigunakan = [];
        $this->sesiIdsDigunakan = [];
        $this->isolasiJadwal();
    }

    private function isolasiJadwal(): void
    {
        $periode = Periode::periodeSekarang();

        JadwalPelajaran::query()
            ->where('tahun_ajaran', $periode['tahun_ajaran'])
            ->where('semester', $periode['semester'])
            ->update([
                'tahun_ajaran' => self::PERIODE_ISOLASI[0],
                'semester' => self::PERIODE_ISOLASI[1],
            ]);
    }

    private function normalisasiJurusan(string $jurusan): string
    {
        return match (strtoupper(trim($jurusan))) {
            'RPL', 'RKPL' => self::JURUSAN,
            'TKJ' => 'Teknik Komputer Jaringan',
            default => trim($jurusan),
        };
    }

    private function assertJadwalPeriodeKosong(): void
    {
        $periode = Periode::periodeSekarang();

        $this->assertSame(0, JadwalPelajaran::query()
            ->where('tahun_ajaran', $periode['tahun_ajaran'])
            ->where('semester', $periode['semester'])
            ->count());
    }

    private function assertEmptyStateTunggal(string $html, string $konteks): void
    {
        $this->assertSame(1, substr_count($html, 'Tidak ada jadwal pada halaman ini.'), $konteks);
        $this->assertDoesNotMatchRegularExpression('/>\s*Tidak ada jadwal\s*</', $html, $konteks);
        $this->assertStringContainsString('<thead data-pagination-header>', $html, $konteks);
        $this->assertStringContainsString('overflow-x-auto" data-pagination-region="pengelolaan-jadwal-daftar"', $html, $konteks);
    }

    /**
     * @return array{ids: array<int, int>, nama: array<int, string>}
     */
    private function opsiGuruDariHtml(string $html): array
    {
        $awal = (int) strpos($html, '<select id="jadwal-guru"');
        $akhir = (int) strpos($html, '</select>', $awal);
        $bagian = substr($html, $awal, $akhir - $awal);

        preg_match_all('/<option value="(\d+)"[^>]*>(.*?)<\/option>/s', $bagian, $cocok, PREG_SET_ORDER);

        $ids = [];
        $nama = [];
        foreach ($cocok as $item) {
            $id = (int) $item[1];
            $ids[] = $id;
            $nama[$id] = trim(html_entity_decode($item[2], ENT_QUOTES, 'UTF-8'));
        }

        return ['ids' => $ids, 'nama' => $nama];
    }

    private function admin(): User
    {
        if ($this->adminAccount === null) {
            $this->adminAccount = User::query()
                ->where('role', 'admin')
                ->where('email', 'admin@saskansa.sch.id')
                ->firstOrFail();

            $this->adminAccount->forceFill([
                'name' => 'Admin Jadwal',
                'must_change_password' => false,
            ])->save();
        }

        return $this->adminAccount;
    }

    private function guru(string $mapel = 'Matematika', string $nama = 'Guru Pengampu'): User
    {
        $guru = User::query()
            ->where('role', 'guru')
            ->whereIn('id', [2, 3, 4, 25])
            ->whereNotIn('id', $this->guruIdsDigunakan)
            ->orderBy('id')
            ->firstOrFail();

        $this->guruIdsDigunakan[] = $guru->id;

        $guru->forceFill([
            'name' => $nama,
            'mata_pelajaran' => $mapel,
            'status' => User::STATUS_AKTIF,
            'penugasan_diatur' => false,
            'must_change_password' => false,
        ])->save();

        return $guru;
    }

    private function siswa(string $kelas = '12-1', ?string $jurusan = self::JURUSAN): User
    {
        $siswa = User::query()
            ->where('role', 'siswa')
            ->where('kelas', Kelas::normalize($kelas))
            ->where('jurusan', $this->normalisasiJurusan((string) $jurusan))
            ->orderBy('id')
            ->firstOrFail();

        $siswa->forceFill([
            'status' => User::STATUS_AKTIF,
            'must_change_password' => false,
        ])->save();

        return $siswa;
    }

    private function mapel(string $nama): MataPelajaran
    {
        return MataPelajaran::query()->where('nama', $nama)->firstOrFail();
    }

    private function kelas(string $kelas, string $jurusan): KelasRombel
    {
        return KelasRombel::query()
            ->where('kelas', Kelas::normalize($kelas))
            ->where('jurusan', $this->normalisasiJurusan($jurusan))
            ->firstOrFail();
    }

    private function kosongkanMasterKelas(): void
    {
        PenugasanMengajar::query()->delete();
        KelasRombel::query()->delete();
    }

    private function sesi(
        ?string $mulai = null,
        ?string $selesai = null,
        string $nama = 'Jam Uji',
    ): SesiJamBelajar {
        $konfigurasi = JamBelajarKonfigurasi::query()->firstOrFail();

        $sesi = SesiJamBelajar::query()
            ->where('jam_belajar_konfigurasi_id', $konfigurasi->id)
            ->where('jenis', SesiJamBelajar::JENIS_PELAJARAN)
            ->whereNotIn('id', $this->sesiIdsDigunakan)
            ->orderBy('id')
            ->firstOrFail();

        $offset = count($this->sesiIdsDigunakan) * 10;
        $mulai ??= date('H:i', strtotime('07:00 +'.$offset.' minutes'));
        $selesai ??= date('H:i', strtotime($mulai.' +90 minutes'));

        $this->sesiIdsDigunakan[] = $sesi->id;

        $sesi->forceFill([
            'nama' => $nama,
            'jenis' => SesiJamBelajar::JENIS_PELAJARAN,
            'jam_mulai' => $mulai,
            'jam_selesai' => $selesai,
        ])->save();

        app(JamBelajar::class)->kosongkanCache();

        return $sesi;
    }

    private function jadwal(
        User $guru,
        string $namaMapel,
        string $hari = 'Senin',
        string $ruang = 'R.101',
        string $kelas = '12-1',
        ?string $jurusan = self::JURUSAN,
        ?SesiJamBelajar $sesi = null,
    ): JadwalPelajaran {
        $mapel = $this->mapel($namaMapel);
        $sesi ??= $this->sesi();
        $periode = Periode::periodeSekarang();

        $jadwal = JadwalPelajaran::query()
            ->whereNotIn('id', $this->jadwalIdsDigunakan)
            ->orderBy('id')
            ->firstOrFail();

        $this->jadwalIdsDigunakan[] = $jadwal->id;

        $jadwal->forceFill([
            'kelas' => Kelas::normalize($kelas),
            'jurusan' => $jurusan === null ? null : $this->normalisasiJurusan($jurusan),
            'tahun_ajaran' => $periode['tahun_ajaran'],
            'semester' => $periode['semester'],
            'hari' => $hari,
            'sesi_id' => $sesi->id,
            'jam_mulai' => substr((string) $sesi->jam_mulai, 0, 5),
            'jam_selesai' => substr((string) $sesi->jam_selesai, 0, 5),
            'mata_pelajaran_id' => $mapel->id,
            'guru_id' => $guru->id,
            'ruang' => $ruang,
            'status' => JadwalPelajaran::STATUS_PUBLISHED,
        ])->save();

        return $jadwal;
    }

    private function konfigurasikanPenugasan(
        User $guru,
        MataPelajaran $mapel,
        string $kelas = '12-2',
        string $jurusan = self::JURUSAN,
    ): void {
        PenugasanMengajar::query()->where('guru_id', $guru->id)->delete();

        $guru->forceFill(['penugasan_diatur' => true])->save();

        PenugasanMengajar::query()->create([
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'kelas_id' => $this->kelas($kelas, $jurusan)->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(MataPelajaran $mapel, User $guru, array $overrides = []): array
    {
        $periode = Periode::periodeSekarang();

        return array_merge([
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'rombel' => '12-1|'.self::JURUSAN,
            'hari' => 'Senin',
            'sesi_id' => $this->sesi()->id,
            'ruang' => 'R.101',
            'tahun_ajaran' => $periode['tahun_ajaran'],
            'semester' => $periode['semester'],
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function analisisAdmin(): array
    {
        return app(JadwalGuruService::class)->analisisSemua(Periode::periodeSekarang());
    }

    /**
     * @param  array<string, mixed>  $analisis
     * @return array<int, string>
     */
    private function jenisKonflik(array $analisis, int $jadwalId): array
    {
        return collect($analisis['bentrok'])
            ->filter(fn (array $grup): bool => collect($grup['items'])
                ->contains(fn (array $item): bool => (int) $item['id'] === $jadwalId))
            ->flatMap(fn (array $grup): array => $grup['jenis'])
            ->unique()
            ->values()
            ->all();
    }

    public function test_halaman_admin_menampilkan_seluruh_jadwal_dan_kontrol_kelola(): void
    {
        $admin = $this->admin();
        $guruA = $this->guru('Matematika', 'Guru Matematika');
        $guruB = $this->guru('Fisika', 'Guru Fisika');
        $this->siswa();
        $this->jadwal($guruA, 'Matematika', 'Senin', 'R.101');
        $this->jadwal($guruB, 'Fisika', 'Selasa', 'R.102');

        $html = (string) $this->actingAs($admin)
            ->get(route('dashboard.admin.pengelolaan-jadwal.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-jadwal-page', $html);
        $this->assertStringContainsString('data-role="admin"', $html);
        $this->assertStringContainsString('data-store-url=', $html);
        $this->assertStringContainsString('Guru Matematika', $html);
        $this->assertStringContainsString('Guru Fisika', $html);
        $this->assertStringContainsString('R.101', $html);
        $this->assertStringContainsString('R.102', $html);
    }

    public function test_halaman_admin_memiliki_kontrol_pencarian_live(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika', 'Guru Matematika');
        $this->siswa();
        $this->jadwal($guru, 'Matematika', 'Senin', 'R.101');

        $html = (string) $this->actingAs($admin)
            ->get(route('dashboard.admin.pengelolaan-jadwal.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Cari mata pelajaran, guru, kelas, atau ruang...', $html);
        $this->assertStringContainsString('data-cari="utama"', $html);
        $this->assertStringContainsString('data-cari="daftar"', $html);
        $this->assertStringContainsString('data-cari-terapkan', $html);
        $this->assertStringContainsString('data-cari-konten', $html);
        $this->assertStringContainsString('data-cari-kosong-global', $html);
        $this->assertStringContainsString('data-list-row', $html);
        $this->assertMatchesRegularExpression('/data-id="\d+"/', $html);
    }

    public function test_tombol_timeline_hari_admin_menetap_aktif_sesuai_hari_terpilih(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika', 'Guru Matematika');
        $this->siswa();
        $this->jadwal($guru, 'Matematika', 'Selasa', 'R.101');

        $html = (string) $this->actingAs($admin)
            ->get(route('dashboard.admin.pengelolaan-jadwal.index', ['hari' => 'Selasa']))
            ->assertOk()
            ->getContent();

        preg_match_all('/data-day-tab="([^"]+)"[^>]*aria-pressed="(true|false)"/', $html, $kecocokan, PREG_SET_ORDER);

        $aktif = [];
        foreach ($kecocokan as $tombol) {
            if ($tombol[2] === 'true') {
                $aktif[] = $tombol[1];
            }
        }

        $this->assertNotEmpty($kecocokan);
        $this->assertSame(['Selasa'], $aktif);
        $this->assertStringContainsString('jg-hari-tab-admin', $html);

        $css = (string) file_get_contents(resource_path('css/jadwal-guru.css'));
        $js = (string) file_get_contents(resource_path('js/jadwal-guru.js'));

        $this->assertStringContainsString(".jg-btn.jg-hari-tab-admin[aria-pressed='true'],", $css);
        $this->assertStringContainsString('.jg-btn.jg-hari-tab-admin[aria-pressed=\'true\']:hover', $css);
        $this->assertStringContainsString('#EFF6FF', $css);
        $this->assertStringContainsString("tombol.setAttribute('aria-pressed', tombol.dataset.dayTab === state.hariFokus ? 'true' : 'false');", $js);
    }

    public function test_filter_hari_tidak_mengosongkan_timeline_hari_lain(): void
    {
        $admin = $this->admin();
        $guruA = $this->guru('Matematika', 'Guru Matematika');
        $guruB = $this->guru('Fisika', 'Guru Fisika');
        $this->siswa();
        $this->jadwal($guruA, 'Matematika', 'Senin', 'R.101');
        $this->jadwal($guruB, 'Fisika', 'Selasa', 'R.102');

        $html = (string) $this->actingAs($admin)
            ->get(route('dashboard.admin.pengelolaan-jadwal.index', ['hari' => 'Senin']))
            ->assertOk()
            ->getContent();

        $bacaJson = static function (string $konten, string $atribut): array {
            preg_match('/'.preg_quote($atribut, '/').'="([^"]*)"/', $konten, $kecocokan);

            return json_decode(html_entity_decode($kecocokan[1] ?? '[]', ENT_QUOTES, 'UTF-8'), true) ?: [];
        };
        $panel = static function (string $konten, string $hari, string $hariBerikutnya): string {
            preg_match(
                '/data-timeline="'.preg_quote($hari, '/').'"[^>]*>([\s\S]*?)(?=<div data-timeline="'.preg_quote($hariBerikutnya, '/').'"|$)/',
                $konten,
                $kecocokan,
            );

            return $kecocokan[1] ?? '';
        };

        $items = $bacaJson($html, 'data-items');
        $itemsTimeline = $bacaJson($html, 'data-timeline-items');
        $panelSelasa = $panel($html, 'Selasa', 'Rabu');
        $panelRabu = $panel($html, 'Rabu', 'Kamis');

        $this->assertStringContainsString('data-hari-awal="Senin"', $html);
        $this->assertSame(['Senin'], collect($items)->pluck('hari')->unique()->values()->all());
        $this->assertEqualsCanonicalizing(
            ['Senin', 'Selasa'],
            collect($itemsTimeline)->pluck('hari')->unique()->values()->all(),
        );
        $this->assertStringContainsString('1 jadwal', $panelSelasa);
        $this->assertStringContainsString('Fisika', $panelSelasa);
        $this->assertStringNotContainsString('Tidak ada jadwal pada Selasa.', $panelSelasa);
        $this->assertStringContainsString('Tidak ada jadwal pada Rabu.', $panelRabu);

        $js = (string) file_get_contents(resource_path('js/jadwal-guru.js'));
        $this->assertStringContainsString("const timelineItems = bacaJson(root, 'timelineItems', items);", $js);
        $this->assertStringContainsString('const itemFokus = timelineCari()', $js);
    }

    public function test_filter_rombel_kelas_membatasi_jadwal_ringkasan_dan_publikasi(): void
    {
        $admin = $this->admin();
        $guruA = $this->guru('Matematika', 'Guru Matematika');
        $guruB = $this->guru('Fisika', 'Guru Fisika');
        $this->siswa();
        $this->jadwal($guruA, 'Matematika', 'Senin', 'R.101');
        $this->jadwal($guruB, 'Fisika', 'Selasa', 'R.102', '12-2');

        $html = (string) $this->actingAs($admin)
            ->get(route('dashboard.admin.pengelolaan-jadwal.index', ['rombel' => '12-1|'.self::JURUSAN]))
            ->assertOk()
            ->getContent();

        preg_match('/data-items="([^"]*)"/', $html, $pencocokan);
        $items = json_decode(html_entity_decode($pencocokan[1] ?? '', ENT_QUOTES, 'UTF-8'), true);

        $this->assertIsArray($items);
        $this->assertCount(1, $items);
        $this->assertSame('12-1', $items[0]['kelas']);
        $this->assertSame('Matematika', $items[0]['mapel']);
        $this->assertStringContainsString('data-rombel="12-1|'.self::JURUSAN.'"', $html);
        $this->assertStringContainsString('Dipublikasikan · 1', $html);
        $this->assertStringContainsString('Draft · 0', $html);
    }

    public function test_filter_rombel_format_lama_tetap_diterima(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika', 'Guru Matematika');
        $this->siswa();
        $this->jadwal($guru, 'Matematika', 'Senin', 'R.101');

        $html = (string) $this->actingAs($admin)
            ->get(route('dashboard.admin.pengelolaan-jadwal.index', ['rombel' => self::JURUSAN.'|12-1']))
            ->assertOk()
            ->getContent();

        preg_match('/data-items="([^"]*)"/', $html, $pencocokan);
        $items = json_decode(html_entity_decode($pencocokan[1] ?? '', ENT_QUOTES, 'UTF-8'), true);

        $this->assertIsArray($items);
        $this->assertCount(1, $items);
        $this->assertStringContainsString('data-rombel="12-1|'.self::JURUSAN.'"', $html);
    }

    public function test_admin_dapat_menambah_jadwal_guru_lain(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $this->siswa();
        $mapel = $this->mapel('Matematika');

        $this->actingAs($admin)
            ->post(route('dashboard.admin.pengelolaan-jadwal.store'), $this->payload($mapel, $guru))
            ->assertRedirect(route('dashboard.admin.pengelolaan-jadwal.index'));

        $this->assertDatabaseHas('jadwal', [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'kelas' => '12-1',
            'jurusan' => self::JURUSAN,
            'hari' => 'Senin',
            'ruang' => 'R.101',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'activity_type' => 'jadwal_penyesuaian',
            'user_id' => $admin->id,
        ]);
    }

    public function test_admin_dapat_menambah_jadwal_untuk_periode_lama(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $this->siswa();
        $mapel = $this->mapel('Matematika');

        $this->actingAs($admin)
            ->post(route('dashboard.admin.pengelolaan-jadwal.store'), $this->payload($mapel, $guru, [
                'tahun_ajaran' => '2025/2026',
                'semester' => Periode::SEMESTER_GENAP,
            ]))
            ->assertRedirect(route('dashboard.admin.pengelolaan-jadwal.index'));

        $this->assertDatabaseHas('jadwal', [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'kelas' => '12-1',
            'jurusan' => self::JURUSAN,
            'hari' => 'Senin',
            'tahun_ajaran' => '2025/2026',
            'semester' => Periode::SEMESTER_GENAP,
        ]);
    }

    public function test_admin_menolak_periode_mutasi_yang_tidak_valid(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $this->siswa();
        $mapel = $this->mapel('Matematika');

        $this->actingAs($admin)
            ->post(route('dashboard.admin.pengelolaan-jadwal.store'), $this->payload($mapel, $guru, [
                'tahun_ajaran' => '2025/2027',
                'semester' => 'Musiman',
            ]))
            ->assertSessionHasErrors('tahun_ajaran');

        $this->assertJadwalPeriodeKosong();
    }

    public function test_admin_menolak_guru_nonaktif(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $guru->update(['status' => User::STATUS_NONAKTIF]);
        $this->siswa();
        $mapel = $this->mapel('Matematika');

        $this->actingAs($admin)
            ->post(route('dashboard.admin.pengelolaan-jadwal.store'), $this->payload($mapel, $guru))
            ->assertSessionHasErrors(['guru_id' => 'Guru tidak aktif. Aktifkan akun guru sebelum membuat atau mengubah jadwal.']);

        $this->assertJadwalPeriodeKosong();
    }

    public function test_admin_dapat_mengubah_jadwal_guru_lain(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $this->siswa();
        $jadwal = $this->jadwal($guru, 'Matematika');
        $mapel = $this->mapel('Matematika');
        $sesiBaru = $this->sesi('08:30', '10:00', 'Jam Uji 2');

        $this->actingAs($admin)
            ->put(
                route('dashboard.admin.pengelolaan-jadwal.update', $jadwal),
                $this->payload($mapel, $guru, [
                    'hari' => 'Selasa',
                    'sesi_id' => $sesiBaru->id,
                    'ruang' => 'R.202',
                ])
            )
            ->assertRedirect(route('dashboard.admin.pengelolaan-jadwal.index'));

        $this->assertDatabaseHas('jadwal', [
            'id' => $jadwal->id,
            'guru_id' => $guru->id,
            'hari' => 'Selasa',
            'jam_mulai' => '08:30',
            'jam_selesai' => '10:00',
            'ruang' => 'R.202',
        ]);
    }

    public function test_admin_mengubah_jadwal_dengan_penugasan_tidak_sesuai_mendapat_peringatan(): void
    {
        $guru = $this->guru('Matematika');
        $this->siswa();
        $this->konfigurasikanPenugasan($guru, $this->mapel('Matematika'));
        $jadwal = $this->jadwal($guru, 'Matematika');
        $mapelLain = $this->mapel('Fisika');

        $response = $this->actingAs($admin)
            ->put(route('dashboard.admin.pengelolaan-jadwal.update', $jadwal), $this->payload($mapelLain, $guru))
            ->assertRedirect(route('dashboard.admin.pengelolaan-jadwal.index'));

        $errors = session('errors');
        $this->assertTrue(is_array($errors)
            ? array_key_exists('mata_pelajaran_id', $errors)
            : ($errors?->has('mata_pelajaran_id') ?? false));

        $this->assertDatabaseHas('jadwal', [
            'id' => $jadwal->id,
            'mata_pelajaran_id' => $this->mapel('Matematika')->id,
        ]);
    }

    public function test_dropdown_kelas_tambah_dan_edit_mengambil_data_dari_master_kelas(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $this->siswa('12-1');
        $this->siswa('12-2');
        $this->kelas('10-1', self::JURUSAN);
        $mapel = $this->mapel('Matematika');
        $jadwal = $this->jadwal($guru, 'Matematika');

        $tambahHtml = $this->actingAs($admin)
            ->get(route('dashboard.admin.pengelolaan-jadwal.index', ['tambah' => 1]))
            ->assertOk()
            ->getContent();
        $editHtml = $this->get(route('dashboard.admin.pengelolaan-jadwal.index', ['edit' => $jadwal->id]))
            ->assertOk()
            ->getContent();

        foreach (['12-1', '12-2', '10-1'] as $kelas) {
            $nilai = $kelas.'|'.self::JURUSAN;

            $this->assertStringContainsString('value="'.$nilai.'"', $tambahHtml);
            $this->assertStringContainsString('value="'.$nilai.'"', $editHtml);
        }

        $this->assertStringContainsString('data-penugasan=', $editHtml);
        $this->assertMatchesRegularExpression(
            '/<option value="12-1\|'.preg_quote(self::JURUSAN, '/').'"[^>]*\bselected\b/',
            $editHtml,
        );
        $this->assertDoesNotMatchRegularExpression(
            '/<option value="12-2\|'.preg_quote(self::JURUSAN, '/').'"[^>]*\bselected\b/',
            $editHtml,
        );
        $this->assertStringContainsString((string) $mapel->id, $editHtml);
    }

    public function test_admin_dapat_mengganti_kelas_pada_edit_dan_memuat_kelas_terbaru_saat_dibuka_kembali(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $this->siswa('12-1');
        $this->siswa('12-2');
        $mapel = $this->mapel('Matematika');
        $jadwal = $this->jadwal($guru, 'Matematika');

        $this->actingAs($admin)
            ->put(
                route('dashboard.admin.pengelolaan-jadwal.update', $jadwal),
                $this->payload($mapel, $guru, [
                    'rombel' => '12-2|'.self::JURUSAN,
                    'hari' => 'Selasa',
                ])
            )
            ->assertRedirect(route('dashboard.admin.pengelolaan-jadwal.index'));

        $this->assertDatabaseHas('jadwal', [
            'id' => $jadwal->id,
            'kelas' => '12-2',
            'jurusan' => self::JURUSAN,
            'hari' => 'Selasa',
        ]);

        $html = $this->get(route('dashboard.admin.pengelolaan-jadwal.index', ['edit' => $jadwal->id]))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/<option value="12-2\|'.preg_quote(self::JURUSAN, '/').'"[^>]*\bselected\b/',
            $html,
        );
        $this->assertDoesNotMatchRegularExpression(
            '/<option value="12-1\|'.preg_quote(self::JURUSAN, '/').'"[^>]*\bselected\b/',
            $html,
        );
    }

    public function test_form_edit_menampilkan_guru_dan_mapel_tersimpan_secara_prefilled(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika', 'Pak Budi');
        $mapel = $this->mapel('Matematika');
        $this->siswa('12-1');
        $this->konfigurasikanPenugasan($guru, $mapel, '12-1', self::JURUSAN);
        $jadwal = $this->jadwal($guru, 'Matematika');

        $html = (string) $this->actingAs($admin)
            ->get(route('dashboard.admin.pengelolaan-jadwal.index', ['edit' => $jadwal->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-jadwal-id="'.$jadwal->id.'"', $html);
        $this->assertStringContainsString('data-guru-awal-id="'.$guru->id.'"', $html);
        $this->assertMatchesRegularExpression('/<option value="'.$guru->id.'"[^>]*\bselected\b/', $html);
        $this->assertDoesNotMatchRegularExpression('/<option value=""[^>]*\bselected\b[^>]*>Pilih guru<\/option>/', $html);
        $this->assertStringContainsString('mapel_id&quot;:'.$mapel->id, $html);
        $this->assertStringContainsString('rombel&quot;:&quot;12-1|'.self::JURUSAN, $html);
        $this->assertStringContainsString('id="jadwal-mapel" name="mata_pelajaran_id" value="'.$mapel->id.'"', $html);
        $this->assertStringContainsString('value="Matematika"', $html);
        $this->assertStringContainsString('readonly aria-readonly="true" disabled', $html);
        $this->assertStringContainsString('<rect width="18" height="11" x="3" y="11" rx="2" ry="2"/>', $html);
    }

    public function test_form_edit_menyertakan_guru_tersimpan_yang_tidak_aktif(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika', 'Guru Nonaktif');
        $this->siswa('12-1');
        $jadwal = $this->jadwal($guru, 'Matematika');
        $guru->forceFill(['status' => User::STATUS_NONAKTIF])->save();

        $html = (string) $this->actingAs($admin)
            ->get(route('dashboard.admin.pengelolaan-jadwal.index', ['edit' => $jadwal->id]))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/<option value="'.$guru->id.'"[^>]*\bselected\b/', $html);
    }

    public function test_edit_ruang_tidak_mengosongkan_guru_dan_mata_pelajaran(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika', 'Pak Budi');
        $mapel = $this->mapel('Matematika');
        $this->siswa('12-1');
        $this->konfigurasikanPenugasan($guru, $mapel, '12-1', self::JURUSAN);
        $jadwal = $this->jadwal($guru, 'Matematika');

        $this->actingAs($admin)
            ->put(
                route('dashboard.admin.pengelolaan-jadwal.update', $jadwal),
                $this->payload($mapel, $guru, ['ruang' => 'R.909'])
            )
            ->assertRedirect(route('dashboard.admin.pengelolaan-jadwal.index'));

        $this->assertDatabaseHas('jadwal', [
            'id' => $jadwal->id,
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'ruang' => 'R.909',
        ]);

        $html = (string) $this->get(route('dashboard.admin.pengelolaan-jadwal.index', ['edit' => $jadwal->id]))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/<option value="'.$guru->id.'"[^>]*\bselected\b/', $html);
        $this->assertStringContainsString('id="jadwal-mapel" name="mata_pelajaran_id" value="'.$mapel->id.'"', $html);
    }

    public function test_edit_hari_dan_sesi_tidak_mengosongkan_guru_dan_mata_pelajaran(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika', 'Pak Budi');
        $mapel = $this->mapel('Matematika');
        $this->siswa('12-1');
        $this->konfigurasikanPenugasan($guru, $mapel, '12-1', self::JURUSAN);
        $jadwal = $this->jadwal($guru, 'Matematika');
        $sesiBaru = $this->sesi();

        $this->actingAs($admin)
            ->put(
                route('dashboard.admin.pengelolaan-jadwal.update', $jadwal),
                $this->payload($mapel, $guru, ['hari' => 'Selasa', 'sesi_id' => $sesiBaru->id])
            )
            ->assertRedirect(route('dashboard.admin.pengelolaan-jadwal.index'));

        $this->assertDatabaseHas('jadwal', [
            'id' => $jadwal->id,
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'hari' => 'Selasa',
            'sesi_id' => $sesiBaru->id,
        ]);

        $html = (string) $this->get(route('dashboard.admin.pengelolaan-jadwal.index', ['edit' => $jadwal->id]))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/<option value="'.$guru->id.'"[^>]*\bselected\b/', $html);
        $this->assertStringContainsString('id="jadwal-mapel" name="mata_pelajaran_id" value="'.$mapel->id.'"', $html);
    }

    public function test_edit_dapat_mengganti_guru_dan_mapel_mengikuti_penugasan_baru(): void
    {
        $admin = $this->admin();
        $guruAwal = $this->guru('Matematika', 'Guru Awal');
        $guruBaru = $this->guru('Fisika', 'Guru Baru');
        $mapelAwal = $this->mapel('Matematika');
        $mapelBaru = $this->mapel('Fisika');
        $this->siswa('12-1');
        $this->konfigurasikanPenugasan($guruAwal, $mapelAwal, '12-1', self::JURUSAN);
        $this->konfigurasikanPenugasan($guruBaru, $mapelBaru, '12-1', self::JURUSAN);
        $jadwal = $this->jadwal($guruAwal, 'Matematika');

        $this->actingAs($admin)
            ->put(
                route('dashboard.admin.pengelolaan-jadwal.update', $jadwal),
                $this->payload($mapelBaru, $guruBaru)
            )
            ->assertRedirect(route('dashboard.admin.pengelolaan-jadwal.index'));

        $this->assertDatabaseHas('jadwal', [
            'id' => $jadwal->id,
            'guru_id' => $guruBaru->id,
            'mata_pelajaran_id' => $mapelBaru->id,
        ]);

        $html = (string) $this->get(route('dashboard.admin.pengelolaan-jadwal.index', ['edit' => $jadwal->id]))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/<option value="'.$guruBaru->id.'"[^>]*\bselected\b/', $html);
        $this->assertDoesNotMatchRegularExpression('/<option value="'.$guruAwal->id.'"[^>]*\bselected\b/', $html);
        $this->assertStringContainsString('id="jadwal-mapel" name="mata_pelajaran_id" value="'.$mapelBaru->id.'"', $html);
    }

    public function test_form_edit_tidak_menukar_data_dengan_jadwal_lain(): void
    {
        $admin = $this->admin();
        $guruA = $this->guru('Matematika', 'Guru Satu');
        $guruB = $this->guru('Fisika', 'Guru Dua');
        $this->siswa('12-1');
        $jadwalA = $this->jadwal($guruA, 'Matematika', 'Senin', 'R.101');
        $jadwalB = $this->jadwal($guruB, 'Fisika', 'Selasa', 'R.102');

        $html = (string) $this->actingAs($admin)
            ->get(route('dashboard.admin.pengelolaan-jadwal.index', ['edit' => $jadwalB->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-jadwal-id="'.$jadwalB->id.'"', $html);
        $this->assertMatchesRegularExpression('/<option value="'.$guruB->id.'"[^>]*\bselected\b/', $html);
        $this->assertDoesNotMatchRegularExpression('/<option value="'.$guruA->id.'"[^>]*\bselected\b/', $html);
        $this->assertStringContainsString('id="jadwal-mapel" name="mata_pelajaran_id" value="'.$this->mapel('Fisika')->id.'"', $html);
    }

    public function test_js_prefill_edit_mempertahankan_kelas_dan_menyaring_penugasan(): void
    {
        $js = (string) file_get_contents(resource_path('js/jadwal-guru.js'));

        $this->assertStringContainsString('guruId: edit.dataset.guruId || item.guru_id', $js);
        $this->assertStringContainsString('sinkronGuru({ prefill: edit })', $js);
        $this->assertStringContainsString("data.delete('_method')", $js);
        $this->assertStringContainsString('const muatPenugasanGuru = async ({ prefill = false } = {}) =>', $js);
        $this->assertStringContainsString("cache: 'no-store'", $js);
        $this->assertStringContainsString('data.penugasan', $js);
        $this->assertStringContainsString("root.dataset.penugasanUrlTemplate", $js);
        $this->assertStringContainsString("data-penugasan-url-template=\"{{ route('dashboard.admin.data-guru.penugasan', ['user' => '__ID__']) }}\"", (string) file_get_contents(base_path('resources/views/dashboard/admin/jadwal-mengajar/index.blade.php')));
        $this->assertStringContainsString("item.rombel === rombel && String(item.mapel_id) === mapelId", $js);
        $this->assertStringContainsString("elemen('#jadwal-mapel-pilih', form)", $js);
        $this->assertStringContainsString('const sinkronPilihanGuru = () =>', $js);
        $this->assertStringContainsString("else data.delete('jadwal_id')", $js);
        $this->assertStringContainsString("if (Number.isInteger(jadwalId) && jadwalId > 0) data.set('jadwal_id', String(jadwalId));", $js);
        $this->assertStringContainsString('data-kelas-id', (string) file_get_contents(base_path('resources/views/dashboard/admin/pengelolaan-jadwal/partials/form.blade.php')));
        $this->assertStringContainsString('data-sudut-pandang="guru"', (string) file_get_contents(base_path('resources/views/dashboard/admin/jadwal-mengajar/index.blade.php')));
        $this->assertStringNotContainsString('sesuaikanGuru', $js);
        $this->assertStringNotContainsString('rombel?.selectedOptions[0]?.dataset.penugasan', $js);
        $this->assertStringNotContainsString('const penanda = ++state.mapelToken;', $js);
        $this->assertStringNotContainsString('await new Promise((resolve) => window.setTimeout(resolve, 120));', $js);
    }

    public function test_dropdown_kelas_menampilkan_empty_state_tanpa_pilihan_dummy(): void
    {
        $admin = $this->admin();
        $this->kosongkanMasterKelas();

        $html = $this->actingAs($admin)
            ->get(route('dashboard.admin.pengelolaan-jadwal.index', ['tambah' => 1]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Belum ada data kelas. Tambahkan data kelas terlebih dahulu.', $html);
        $this->assertStringNotContainsString('value="12-1|'.self::JURUSAN.'"', $html);
    }

    public function test_admin_dapat_menghapus_jadwal_dan_mengembalikan_json(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $this->siswa();
        $jadwal = $this->jadwal($guru, 'Matematika');

        $this->actingAs($admin)
            ->deleteJson(route('dashboard.admin.pengelolaan-jadwal.destroy', $jadwal))
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.id', $jadwal->id);

        $this->assertDatabaseMissing('jadwal', ['id' => $jadwal->id]);
        $this->assertDatabaseHas('activity_logs', [
            'activity_type' => 'jadwal_penyesuaian',
            'user_id' => $admin->id,
        ]);
    }

    public function test_admin_menolak_jadwal_guru_yang_belum_memiliki_penugasan(): void
    {
        $guru = $this->guru('Matematika');
        $this->siswa();
        $mapelLain = $this->mapel('Fisika');

        $validator = app(JadwalManajemenService::class)->validator(
            new Request($this->payload($mapelLain, $guru)),
            $guru,
            null,
            Periode::periodeSekarang(),
        );

        $this->assertTrue($validator->fails());
        $this->assertTrue($validator->errors()->has('guru_id'));
    }

    public function test_admin_menolak_mata_pelajaran_yang_tidak_ditugaskan_ke_rombel(): void
    {
        $guru = $this->guru('Matematika');
        $this->siswa();
        $this->konfigurasikanPenugasan($guru, $this->mapel('Matematika'));
        $mapelLain = $this->mapel('Fisika');

        $validator = app(JadwalManajemenService::class)->validator(
            new Request($this->payload($mapelLain, $guru)),
            $guru,
            null,
            Periode::periodeSekarang(),
        );

        $this->assertTrue($validator->fails());
        $this->assertTrue($validator->errors()->has('mata_pelajaran_id'));
    }

    public function test_admin_menolak_publikasi_jadwal_dengan_penugasan_tidak_sesuai(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika');
        $this->siswa();
        $this->konfigurasikanPenugasan($guru, $this->mapel('Matematika'));
        $jadwal = $this->jadwal($guru, 'Fisika', 'Senin', 'R.101', '12-1', self::JURUSAN);
        $jadwal->forceFill(['status' => JadwalPelajaran::STATUS_DRAFT])->save();

        $respons = $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), [
                'intent' => 'publikasikan',
                'jadwal_id' => $jadwal->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertStringContainsString(
            'Penugasan guru belum sesuai',
            (string) $respons->json('errors.jadwal_id.0'),
        );
        $this->assertSame(JadwalPelajaran::STATUS_DRAFT, $jadwal->fresh()->status);
    }

    public function test_indikator_visibilitas_admin_mengikuti_aturan_siswa(): void
    {
        $admin = $this->admin();
        $guruA = $this->guru('Matematika', 'Guru Terikat');
        $guruB = $this->guru('Fisika', 'Guru Belum Diatur');
        $siswa = $this->siswa('12-1');
        $this->konfigurasikanPenugasan($guruA, $this->mapel('Matematika'));

        $tersembunyi = $this->jadwal($guruA, 'Matematika', 'Senin', 'R.101', '12-1', self::JURUSAN);
        $tampil = $this->jadwal($guruB, 'Fisika', 'Selasa', 'R.102', '12-1', self::JURUSAN);

        $html = (string) $this->actingAs($admin)
            ->get(route('dashboard.admin.pengelolaan-jadwal.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Tampil di Siswa', $html);
        $this->assertStringContainsString('Belum Tampil', $html);

        $items = collect(app(JadwalVisibilitasSiswaService::class)
            ->tandaiSemua($this->analisisAdmin()['items']))
            ->keyBy('id');

        $this->assertFalse($items[$tersembunyi->id]['tampil_siswa']);
        $this->assertTrue($items[$tampil->id]['tampil_siswa']);

        $terlihatSiswa = app(InfoSiswa::class)->jadwalMingguan($siswa)->flatten(1)->pluck('id')->all();

        $this->assertNotContains($tersembunyi->id, $terlihatSiswa);
        $this->assertContains($tampil->id, $terlihatSiswa);
    }

    public function test_admin_menolak_jadwal_yang_bentrok(): void
    {
        $admin = $this->admin();
        $guruA = $this->guru('Matematika', 'Guru Matematika');
        $guruB = $this->guru('Fisika', 'Guru Fisika');
        $this->siswa();
        $this->jadwal($guruA, 'Matematika', 'Senin', 'R.101');
        $mapelB = $this->mapel('Fisika');

        $this->actingAs($admin)
            ->post(route('dashboard.admin.pengelolaan-jadwal.store'), $this->payload($mapelB, $guruB))
            ->assertSessionHasErrors('hari');

        $this->assertSame(1, JadwalPelajaran::query()
            ->where('tahun_ajaran', Periode::periodeSekarang()['tahun_ajaran'])
            ->where('semester', Periode::periodeSekarang()['semester'])
            ->count());
    }

    public function test_intent_cek_bentrok_tidak_menulis_database(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $this->siswa();
        $mapel = $this->mapel('Matematika');
        $this->konfigurasikanPenugasan($guru, $mapel, '12-1', self::JURUSAN);
        $payload = $this->payload($mapel, $guru);

        $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), $payload + [
                'intent' => 'cek-bentrok',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.aman', true)
            ->assertJsonPath('data.konflik', []);

        $this->assertJadwalPeriodeKosong();
    }

    public function test_penyesuaian_massal_admin_dapat_dibatalkan(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $this->siswa();
        $jadwal = $this->jadwal($guru, 'Matematika');
        $sesiBaru = $this->sesi('08:30', '10:00', 'Jam Uji 2');

        $respons = $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), [
                'intent' => 'sesuaikan-massal',
                'perubahan' => [
                    ['id' => $jadwal->id, 'sesi_id' => $sesiBaru->id],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.jumlah', 1);

        $batch = $respons->json('data.batch');

        $this->assertDatabaseHas('jadwal', [
            'id' => $jadwal->id,
            'jam_mulai' => '08:30',
            'jam_selesai' => '10:00',
        ]);

        $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), [
                'intent' => 'batalkan-penyesuaian',
                'batch' => $batch,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.jumlah', 1);

        $this->assertDatabaseHas('jadwal', [
            'id' => $jadwal->id,
            'jam_mulai' => '07:00',
            'jam_selesai' => '08:30',
        ]);
    }

    public function test_cek_bentrok_mengembalikan_detail_konflik_dan_rekomendasi(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika', 'Guru Matematika');
        $guruLain = $this->guru('Fisika', 'Guru Fisika');
        $siswa = $this->siswa();
        $this->jadwal($guruLain, 'Fisika', 'Senin', 'R.101');
        $sesi = $this->sesi();
        $sesiAlternatif = $this->sesi('10:30', '11:15', 'Sesi Alternatif');

        $respons = $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), [
                'intent' => 'cek-bentrok',
                'guru_id' => $guru->id,
                'mata_pelajaran_id' => MataPelajaran::where('nama', 'Matematika')->value('id'),
                'rombel' => $siswa->kelas.'|'.$siswa->jurusan,
                'hari' => 'Senin',
                'sesi_id' => $sesi->id,
                'ruang' => 'R.101',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.aman', false);

        $this->assertNotEmpty($respons->json('data.konflik'));
        $this->assertTrue(collect($respons->json('data.rekomendasi'))->contains(
            fn (array $item) => ($item['nilai']['sesi_id'] ?? null) === $sesiAlternatif->id
        ));
    }

    public function test_form_jadwal_menyediakan_indikator_dan_pesan_mapel_otomatis(): void
    {
        $admin = $this->admin();
        $this->guru('Matematika');
        $this->siswa();

        $html = (string) $this->actingAs($admin)
            ->get(route('dashboard.admin.pengelolaan-jadwal.index', ['tambah' => 1]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('id="jadwal-mapel-tampil"', $html);
        $this->assertStringContainsString('id="jadwal-mapel-pilih"', $html);
        $this->assertStringContainsString('name="mata_pelajaran_id"', $html);
        $this->assertStringContainsString('data-mapel-loading', $html);
        $this->assertStringContainsString('data-mapel-kosong', $html);
        $this->assertStringContainsString('Penugasan guru belum sesuai', $html);
    }

    public function test_dropdown_guru_jadwal_tidak_menganggap_profil_lama_sebagai_penugasan(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika');
        $this->siswa();

        $html = (string) $this->actingAs($admin)
            ->get(route('dashboard.admin.pengelolaan-jadwal.index', ['tambah' => 1]))
            ->assertOk()
            ->getContent();

        preg_match('/<option value="'.preg_quote((string) $guru->id, '/').'"[^>]*data-penugasan="([^"]*)"/s', $html, $matches);
        $pasangan = json_decode(html_entity_decode($matches[1] ?? 'null', ENT_QUOTES, 'UTF-8'), true);
        $this->assertSame([], $pasangan, 'Mapel profil lama harus menjadi saran penugasan, bukan izin membuat jadwal.');
    }

    public function test_store_tanpa_memilih_mapel_mengambil_dari_penugasan_guru(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika');
        $this->siswa();
        $mapel = $this->mapel('Matematika');

        $this->actingAs($admin)
            ->post(route('dashboard.admin.pengelolaan-jadwal.store'), $this->payload($mapel, $guru, [
                'mata_pelajaran_id' => null,
                'ruang' => 'R.204',
            ]))
            ->assertRedirect(route('dashboard.admin.pengelolaan-jadwal.index'));

        $this->assertDatabaseHas('jadwal', [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'kelas' => '12-1',
            'jurusan' => self::JURUSAN,
            'ruang' => 'R.204',
        ]);
    }

    public function test_update_tanpa_memilih_mapel_mempertahankan_penugasan_yang_sama(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika');
        $this->siswa();
        $mapel = $this->mapel('Matematika');
        $this->konfigurasikanPenugasan($guru, $mapel, '12-1', self::JURUSAN);
        $jadwal = $this->jadwal($guru, 'Matematika');

        $this->actingAs($admin)
            ->put(route('dashboard.admin.pengelolaan-jadwal.update', $jadwal), $this->payload($mapel, $guru, [
                'mata_pelajaran_id' => null,
                'ruang' => 'R.205',
            ]))
            ->assertRedirect(route('dashboard.admin.pengelolaan-jadwal.index'));

        $this->assertDatabaseHas('jadwal', [
            'id' => $jadwal->id,
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'ruang' => 'R.205',
        ]);
    }

    public function test_cek_bentrok_menolak_jadwal_id_edit_yang_tidak_ditemukan(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika');
        $this->siswa();
        $mapel = $this->mapel('Matematika');

        $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), $this->payload($mapel, $guru, [
                'intent' => 'cek-bentrok',
                'jadwal_id' => 999999,
                'mata_pelajaran_id' => null,
            ]))
            ->assertUnprocessable()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('errors.jadwal_id.0', 'Jadwal tidak ditemukan atau sudah dihapus.');
    }

    public function test_cek_bentrok_mode_edit_tidak_mendeteksi_jadwalnya_sendiri(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika');
        $this->siswa();
        $mapel = $this->mapel('Matematika');
        $this->konfigurasikanPenugasan($guru, $mapel, '12-1', self::JURUSAN);
        $jadwal = $this->jadwal($guru, 'Matematika');

        $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), $this->payload($mapel, $guru, [
                'intent' => 'cek-bentrok',
                'jadwal_id' => $jadwal->id,
                'sesi_id' => $jadwal->sesi_id,
                'hari' => $jadwal->hari,
                'ruang' => $jadwal->ruang,
            ]))
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.aman', true);
    }

    public function test_cek_bentrok_menolak_penugasan_mapel_ambigu_pada_kelas_yang_sama(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika, Fisika');
        $this->siswa();
        $matematika = $this->mapel('Matematika');
        $fisika = $this->mapel('Fisika');
        $this->konfigurasikanPenugasan($guru, $matematika, '12-1', self::JURUSAN);
        PenugasanMengajar::query()->create([
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $fisika->id,
            'kelas_id' => $this->kelas('12-1', self::JURUSAN)->id,
        ]);

        $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), $this->payload($matematika, $guru, [
                'intent' => 'cek-bentrok',
                'mata_pelajaran_id' => null,
            ]))
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.aman', false)
            ->assertJsonPath('data.pesan', 'Ada beberapa mata pelajaran yang ditugaskan pada kelas ini. Periksa penugasan guru sebelum membuat jadwal.');
    }

    public function test_jadwal_dapat_memilih_satu_dari_beberapa_mapel_yang_ditugaskan_pada_rombel(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika, Fisika');
        $this->siswa();
        $matematika = $this->mapel('Matematika');
        $fisika = $this->mapel('Fisika');
        $this->konfigurasikanPenugasan($guru, $matematika, '12-1', self::JURUSAN);
        PenugasanMengajar::query()->create([
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $fisika->id,
            'kelas_id' => $this->kelas('12-1', self::JURUSAN)->id,
        ]);

        $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), $this->payload($matematika, $guru, [
                'intent' => 'cek-bentrok',
                'mata_pelajaran_id' => $matematika->id,
            ]))
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.aman', true);
    }

    public function test_store_menyimpan_mapel_yang_dipilih_dari_beberapa_penugasan_valid(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika, Fisika');
        $this->siswa();
        $matematika = $this->mapel('Matematika');
        $fisika = $this->mapel('Fisika');
        $this->konfigurasikanPenugasan($guru, $matematika, '12-1', self::JURUSAN);
        PenugasanMengajar::query()->create([
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $fisika->id,
            'kelas_id' => $this->kelas('12-1', self::JURUSAN)->id,
        ]);

        $this->actingAs($admin)
            ->post(route('dashboard.admin.pengelolaan-jadwal.store'), $this->payload($matematika, $guru, [
                'mata_pelajaran_id' => $matematika->id,
                'hari' => 'Kamis',
            ]))
            ->assertRedirect(route('dashboard.admin.pengelolaan-jadwal.index'));

        $this->assertDatabaseHas('jadwal', [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $matematika->id,
            'kelas' => '12-1',
            'jurusan' => self::JURUSAN,
        ]);
    }

    public function test_publikasikan_dengan_jadwal_id_tidak_ditemukan_mengembalikan_validasi(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), [
                'intent' => 'publikasikan',
                'jadwal_id' => 999999,
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('errors.jadwal_id.0', 'Jadwal tidak ditemukan atau sudah dihapus.');
    }

    public function test_store_gagal_menyimpan_periode_dipertahankan_pada_redirect(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $this->siswa();
        $mapel = $this->mapel('Matematika');
        $periode = ['tahun_ajaran' => '2024/2025', 'semester' => 'Ganjil'];

        $this->actingAs($admin)
            ->from(route('dashboard.admin.pengelolaan-jadwal.index', $periode))
            ->post(route('dashboard.admin.pengelolaan-jadwal.store'), array_merge(
                $this->payload($mapel, $guru),
                $periode,
                ['rombel' => '99-9|Tidak Ada'],
            ))
            ->assertRedirect(route('dashboard.admin.pengelolaan-jadwal.index', array_merge(['tambah' => 1], $periode)));
    }

    public function test_penyesuaian_massal_menolak_perubahan_yang_mempertahankan_bentrok_lama(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika', 'Guru Sama');
        $siswaA = $this->siswa('12-1');
        $siswaB = $this->siswa('12-2');
        $sesi = $this->sesi();
        $sesiBentrok = $this->sesi('07:15', '08:00', 'Sesi Bentrok');

        $a = $this->jadwal($guru, 'Matematika', 'Senin', 'R.101', $siswaA->kelas, $siswaA->jurusan, $sesi);
        $b = $this->jadwal($guru, 'Fisika', 'Senin', 'R.102', $siswaB->kelas, $siswaB->jurusan, $sesi);

        $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), [
                'intent' => 'sesuaikan-massal',
                'tahun_ajaran' => $a->tahun_ajaran,
                'semester' => $a->semester,
                'perubahan' => [
                    ['id' => $a->id, 'sesi_id' => $sesiBentrok->id],
                ],
            ])
            ->assertStatus(422);

        $this->assertDatabaseHas('jadwal', ['id' => $a->id, 'sesi_id' => $sesi->id]);
        $this->assertDatabaseHas('jadwal', ['id' => $b->id, 'sesi_id' => $sesi->id]);
    }

    public function test_audit_perubahan_jadwal_admin_tetap_tersimpan(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika', 'Guru Matematika');
        $this->siswa();
        $mapel = $this->mapel('Matematika');

        $this->actingAs($admin)
            ->post(route('dashboard.admin.pengelolaan-jadwal.store'), $this->payload($mapel, $guru));

        $this->actingAs($admin)
            ->get(route('dashboard.admin.pengelolaan-jadwal.index'))
            ->assertOk()
            ->assertDontSee('Riwayat Perubahan')
            ->assertDontSee('Aktivitas Jadwal Terbaru')
            ->assertDontSee('Belum ada perubahan jadwal yang tercatat.');

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'user_name' => 'Admin Jadwal',
            'activity_type' => ActivityLog::TIPE_JADWAL_PENYESUAIAN,
        ]);
    }

    public function test_export_xlsx_admin_memuat_semua_guru_dan_mengikuti_filter(): void
    {
        $this->admin();
        $guruA = $this->guru('Matematika', 'Guru Matematika');
        $guruB = $this->guru('Fisika', 'Guru Fisika');
        $this->siswa();
        $this->jadwal($guruA, 'Matematika', 'Senin', 'R.101');
        $this->jadwal($guruB, 'Fisika', 'Selasa', 'R.102', '12-2');

        $semua = $this->actingAs($this->admin())
            ->get(route('dashboard.admin.pengelolaan-jadwal.export'))
            ->assertOk()
            ->assertHeader('X-Total-Jadwal', '2');
        $isiSemua = $this->gabungBukuKerja($this->bacaBukuKerja($semua));

        $this->assertStringContainsString('Guru Matematika', $isiSemua);
        $this->assertStringContainsString('Guru Fisika', $isiSemua);

        $terfilter = $this->actingAs($this->admin())
            ->get(route('dashboard.admin.pengelolaan-jadwal.export', [
                'guru_id' => $guruB->id,
                'hari' => 'Selasa',
            ]))
            ->assertOk()
            ->assertHeader('X-Total-Jadwal', '1');
        $isiTerfilter = $this->gabungBukuKerja($this->bacaBukuKerja($terfilter));

        $this->assertStringContainsString('Guru Fisika', $isiTerfilter);
        $this->assertStringNotContainsString('Guru Matematika', $isiTerfilter);

        $rombelTerfilter = $this->actingAs($this->admin())
            ->get(route('dashboard.admin.pengelolaan-jadwal.export', [
                'rombel' => '12-1|'.self::JURUSAN,
            ]))
            ->assertOk()
            ->assertHeader('X-Total-Jadwal', '1');
        $isiRombelTerfilter = $this->gabungBukuKerja($this->bacaBukuKerja($rombelTerfilter));

        $this->assertStringContainsString('Guru Matematika', $isiRombelTerfilter);
        $this->assertStringNotContainsString('Guru Fisika', $isiRombelTerfilter);
    }

    public function test_satu_guru_mengajar_dua_kelas_pada_sesi_sama_dideteksi_bentrok(): void
    {
        $guru = $this->guru('Matematika', 'Guru Sama');
        $this->siswa('12-1');
        $this->siswa('12-2');
        $a = $this->jadwal($guru, 'Matematika', 'Senin', 'R.101', '12-1');
        $b = $this->jadwal($guru, 'Fisika', 'Senin', 'R.102', '12-2');

        $analisis = $this->analisisAdmin();

        $this->assertTrue(collect($analisis['items'])->firstWhere('id', $a->id)['bentrok']);
        $this->assertTrue(collect($analisis['items'])->firstWhere('id', $b->id)['bentrok']);
        $this->assertSame(['guru'], $this->jenisKonflik($analisis, $a->id));
        $this->assertSame(['guru'], $this->jenisKonflik($analisis, $b->id));
    }

    public function test_satu_kelas_menerima_dua_mapel_pada_sesi_sama_dideteksi_bentrok(): void
    {
        $guruA = $this->guru('Matematika', 'Guru Matematika');
        $guruB = $this->guru('Fisika', 'Guru Fisika');
        $this->siswa('12-1');
        $a = $this->jadwal($guruA, 'Matematika', 'Senin', 'R.101', '12-1');
        $b = $this->jadwal($guruB, 'Fisika', 'Senin', 'R.102', '12-1');

        $analisis = $this->analisisAdmin();

        $this->assertTrue(collect($analisis['items'])->firstWhere('id', $a->id)['bentrok']);
        $this->assertTrue(collect($analisis['items'])->firstWhere('id', $b->id)['bentrok']);
        $this->assertSame(['kelas'], $this->jenisKonflik($analisis, $a->id));
        $this->assertSame(['kelas'], $this->jenisKonflik($analisis, $b->id));
    }

    public function test_satu_ruang_dipakai_dua_kelas_pada_sesi_sama_dideteksi_bentrok(): void
    {
        $guruA = $this->guru('Matematika', 'Guru Matematika');
        $guruB = $this->guru('Fisika', 'Guru Fisika');
        $this->siswa('12-1');
        $this->siswa('12-2');
        $a = $this->jadwal($guruA, 'Matematika', 'Senin', 'R.101', '12-1');
        $b = $this->jadwal($guruB, 'Fisika', 'Senin', 'R.101', '12-2');

        $analisis = $this->analisisAdmin();

        $this->assertTrue(collect($analisis['items'])->firstWhere('id', $a->id)['bentrok']);
        $this->assertTrue(collect($analisis['items'])->firstWhere('id', $b->id)['bentrok']);
        $this->assertSame(['ruang'], $this->jenisKonflik($analisis, $a->id));
        $this->assertSame(['ruang'], $this->jenisKonflik($analisis, $b->id));
    }

    public function test_kelas_guru_dan_ruang_berbeda_pada_sesi_sama_tidak_bentrok(): void
    {
        $guruA = $this->guru('Matematika', 'Guru Matematika');
        $guruB = $this->guru('Fisika', 'Guru Fisika');
        $this->siswa('12-1');
        $this->siswa('12-2');
        $a = $this->jadwal($guruA, 'Matematika', 'Senin', 'R.101', '12-1');
        $b = $this->jadwal($guruB, 'Fisika', 'Senin', 'R.102', '12-2');

        $analisis = $this->analisisAdmin();

        $this->assertSame(0, $analisis['bentrokJumlah']);
        $this->assertSame([], $analisis['bentrok']);
        $this->assertFalse(collect($analisis['items'])->firstWhere('id', $a->id)['bentrok']);
        $this->assertFalse(collect($analisis['items'])->firstWhere('id', $b->id)['bentrok']);
    }

    public function test_detail_pratinjau_dan_pemindahan_bentrok_berhasil_divalidasi_ulang(): void
    {
        $admin = $this->admin();
        $guruA = $this->guru('Matematika', 'Guru Matematika');
        $guruB = $this->guru('Fisika', 'Guru Fisika');
        $this->siswa('12-1');
        $this->siswa('12-2');
        $sesiBentrok = $this->sesi('07:00', '08:30', 'Sesi Bentrok');
        $sesiAman = $this->sesi('06:45', '07:30', 'Jam Pelajaran 1');
        $a = $this->jadwal($guruA, 'Matematika', 'Senin', 'R.101', '12-1', self::JURUSAN, $sesiBentrok);
        $b = $this->jadwal($guruB, 'Fisika', 'Senin', 'R.101', '12-2', self::JURUSAN, $sesiBentrok);

        $detail = $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), [
                'intent' => 'detail-bentrok',
                'jadwal_id' => $a->id,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.grup.jumlah', 2);

        $this->assertTrue(collect($detail->json('data.alternatif'))->contains(
            fn (array $item): bool => (int) $item['id'] === $a->id
                && collect($item['opsi'])->contains(
                    fn (array $opsi): bool => $opsi['hari'] === 'Selasa'
                        && (int) $opsi['sesi_id'] === (int) $sesiAman->id
                )
        ));

        $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), [
                'intent' => 'pratinjau-bentrok',
                'jadwal_id' => $a->id,
                'hari' => 'Selasa',
                'sesi_id' => $sesiAman->id,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.aman', true)
            ->assertJsonPath('data.konflik', []);

        $pindah = $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), [
                'intent' => 'pindahkan-bentrok',
                'jadwal_id' => $a->id,
                'hari' => 'Selasa',
                'sesi_id' => $sesiAman->id,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.validasi_ulang.aman', true);

        $this->assertSame($a->id, $pindah->json('data.id'));
        $this->assertDatabaseHas('jadwal', [
            'id' => $a->id,
            'hari' => 'Selasa',
            'sesi_id' => $sesiAman->id,
            'jam_mulai' => '06:45',
            'jam_selesai' => '07:30',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'activity_type' => ActivityLog::TIPE_JADWAL_PENYESUAIAN,
        ]);
        $this->assertDatabaseHas('jadwal', ['id' => $b->id, 'hari' => 'Senin']);
    }

    public function test_pratinjau_dan_pemindahan_ke_sesi_terpakai_ditolak_tanpa_mengubah_jadwal(): void
    {
        $admin = $this->admin();
        $guruA = $this->guru('Matematika', 'Guru Matematika');
        $guruB = $this->guru('Fisika', 'Guru Fisika');
        $guruC = $this->guru('Bahasa Inggris', 'Guru Sejarah');
        $this->siswa('12-1');
        $this->siswa('12-2');
        $sesiBentrok = $this->sesi('07:00', '08:30', 'Sesi Bentrok');
        $sesiTerpakai = $this->sesi('06:45', '07:30', 'Jam Pelajaran 1');
        $a = $this->jadwal($guruA, 'Matematika', 'Senin', 'R.101', '12-1', self::JURUSAN, $sesiBentrok);
        $this->jadwal($guruB, 'Fisika', 'Senin', 'R.101', '12-2', self::JURUSAN, $sesiBentrok);
        $this->jadwal($guruC, 'Bahasa Inggris', 'Selasa', 'R.101', '13-1', self::JURUSAN, $sesiTerpakai);

        $pratinjau = $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), [
                'intent' => 'pratinjau-bentrok',
                'jadwal_id' => $a->id,
                'hari' => 'Selasa',
                'sesi_id' => $sesiTerpakai->id,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.aman', false);

        $this->assertNotEmpty($pratinjau->json('data.konflik'));

        $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), [
                'intent' => 'pindahkan-bentrok',
                'jadwal_id' => $a->id,
                'hari' => 'Selasa',
                'sesi_id' => $sesiTerpakai->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseHas('jadwal', [
            'id' => $a->id,
            'hari' => 'Senin',
            'sesi_id' => $sesiBentrok->id,
        ]);
    }

    public function test_memindahkan_satu_jadwal_menyisakan_konflik_lainnya(): void
    {
        $admin = $this->admin();
        $guruA = $this->guru('Matematika', 'Guru Matematika');
        $guruB = $this->guru('Fisika', 'Guru Fisika');
        $this->siswa('12-1');
        $this->siswa('12-2');
        $this->kelas('12-3', self::JURUSAN);
        $sesiBentrok = $this->sesi('07:00', '08:30', 'Sesi Bentrok');
        $sesiAman = $this->sesi('06:45', '07:30', 'Jam Pelajaran 1');
        $a = $this->jadwal($guruA, 'Matematika', 'Senin', 'R.101', '12-1', self::JURUSAN, $sesiBentrok);
        $b = $this->jadwal($guruB, 'Fisika', 'Senin', 'R.101', '12-2', self::JURUSAN, $sesiBentrok);
        $c = $this->jadwal($guruB, 'Bahasa Inggris', 'Senin', 'R.103', '12-3', self::JURUSAN, $sesiBentrok);

        $analisisAwal = $this->analisisAdmin();
        $this->assertSame(['ruang'], $this->jenisKonflik($analisisAwal, $a->id));
        $this->assertContains('guru', $this->jenisKonflik($analisisAwal, $b->id));

        $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), [
                'intent' => 'pindahkan-bentrok',
                'jadwal_id' => $a->id,
                'hari' => 'Selasa',
                'sesi_id' => $sesiAman->id,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $analisisAkhir = $this->analisisAdmin();
        $itemA = collect($analisisAkhir['items'])->firstWhere('id', $a->id);
        $itemB = collect($analisisAkhir['items'])->firstWhere('id', $b->id);
        $itemC = collect($analisisAkhir['items'])->firstWhere('id', $c->id);

        $this->assertFalse($itemA['bentrok']);
        $this->assertTrue($itemB['bentrok']);
        $this->assertTrue($itemC['bentrok']);
        $this->assertContains('guru', $this->jenisKonflik($analisisAkhir, $b->id));
        $this->assertContains('guru', $this->jenisKonflik($analisisAkhir, $c->id));
    }

    public function test_perubahan_bentrok_bertahan_setelah_halaman_dimuat_ulang(): void
    {
        $admin = $this->admin();
        $guruA = $this->guru('Matematika', 'Guru Matematika');
        $guruB = $this->guru('Fisika', 'Guru Fisika');
        $this->siswa('12-1');
        $this->siswa('12-2');
        $sesiBentrok = $this->sesi('07:00', '08:30', 'Sesi Bentrok');
        $sesiAman = $this->sesi('06:45', '07:30', 'Jam Pelajaran 1');
        $a = $this->jadwal($guruA, 'Matematika', 'Senin', 'R.101', '12-1', self::JURUSAN, $sesiBentrok);
        $this->jadwal($guruB, 'Fisika', 'Senin', 'R.101', '12-2', self::JURUSAN, $sesiBentrok);

        $this->actingAs($admin)
            ->get(route('dashboard.admin.pengelolaan-jadwal.index'))
            ->assertOk()
            ->assertSee('data-conflict-box')
            ->assertSee('data-banner-bentrok');

        $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), [
                'intent' => 'pindahkan-bentrok',
                'jadwal_id' => $a->id,
                'hari' => 'Selasa',
                'sesi_id' => $sesiAman->id,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $html = (string) $this->actingAs($admin)
            ->get(route('dashboard.admin.pengelolaan-jadwal.index'))
            ->assertOk()
            ->assertSee('Selasa')
            ->getContent();

        $this->assertStringNotContainsString('data-conflict-box', $html);
        $this->assertStringNotContainsString('data-banner-bentrok', $html);
        $this->assertStringContainsString('R.101', $html);
    }

    public function test_non_admin_tidak_dapat_mengakses_halaman_atau_export(): void
    {
        $guru = $this->guru();

        $this->actingAs($guru, 'guru')
            ->get(route('dashboard.admin.pengelolaan-jadwal.index'))
            ->assertForbidden();
        $this->actingAs($guru, 'guru')
            ->get(route('dashboard.admin.pengelolaan-jadwal.export'))
            ->assertForbidden();
        $this->actingAs($guru, 'guru')
            ->get(route('dashboard.admin.jadwal-mengajar.index'))
            ->assertForbidden();
        $this->actingAs($guru, 'guru')
            ->get(route('dashboard.admin.jadwal-mengajar.export'))
            ->assertForbidden();
    }

    public function test_halaman_jadwal_mengajar_menyediakan_kontrol_kelola(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika', 'Guru Matematika');
        $this->siswa();
        $this->jadwal($guru, 'Matematika', 'Senin', 'R.101');
        $this->jadwal(
            $guru,
            'Matematika',
            'Senin',
            'R.102',
            '12-2',
            self::JURUSAN,
            $this->sesi('08:30', '10:00', 'Jam Uji 2'),
        );

        $html = (string) $this->actingAs($admin)
            ->get(route('dashboard.admin.jadwal-mengajar.index', ['view' => 'daftar', 'hari' => 'Senin']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-jadwal-page', $html);
        $this->assertStringContainsString('data-role="admin"', $html);
        $this->assertStringContainsString('Guru Matematika', $html);
        $this->assertStringContainsString('Pengelolaan Jadwal Pelajaran', $html);
        $this->assertStringContainsString('data-store-url=', $html);
        $this->assertStringContainsString('data-intent-url=', $html);
        $this->assertStringContainsString('data-tambah-jadwal-trigger', $html);
        $this->assertStringContainsString('Simpan jadwal', $html);
        $this->assertStringContainsString('Hapus jadwal', $html);
        $this->assertStringContainsString('Atur Ulang Bentrok', $html);

        preg_match('/<tbody data-table-body>(.*?)<\/tbody>/s', $html, $isiTabel);
        $this->assertNotEmpty($isiTabel[1] ?? '');
        $this->assertSame(2, substr_count($isiTabel[1], '<tr data-list-row data-id='));
        $this->assertStringContainsString('Menampilkan 1–2 dari 2 jadwal', $html);

        $javascript = (string) file_get_contents(resource_path('js/jadwal-guru.js'));
        $this->assertStringContainsString(
            'const panelDaftar = elemen(\'[data-view-panel="daftar"]\', root) ?? root;',
            $javascript,
        );
    }

    public function test_endpoint_crud_jadwal_mengajar_menggunakan_sumber_data_yang_sama(): void
    {
        foreach (['export', 'store', 'intent', 'update', 'destroy'] as $aksi) {
            $this->assertTrue(Route::has('dashboard.admin.jadwal-mengajar.'.$aksi));
        }

        $admin = $this->admin();
        $guru = $this->guru();
        $this->siswa();
        $mapel = $this->mapel('Matematika');

        $this->actingAs($admin)
            ->post(route('dashboard.admin.jadwal-mengajar.store'), $this->payload($mapel, $guru))
            ->assertRedirect(route('dashboard.admin.jadwal-mengajar.index'));

        $periode = Periode::periodeSekarang();
        $jadwal = JadwalPelajaran::query()
            ->where('tahun_ajaran', $periode['tahun_ajaran'])
            ->where('semester', $periode['semester'])
            ->where('guru_id', $guru->id)
            ->where('mata_pelajaran_id', $mapel->id)
            ->firstOrFail();
        $this->assertDatabaseHas('jadwal', [
            'id' => $jadwal->id,
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'kelas' => '12-1',
            'jurusan' => self::JURUSAN,
            'hari' => 'Senin',
            'ruang' => 'R.101',
        ]);

        $sesiBaru = $this->sesi('08:30', '10:00', 'Jam Uji 2');
        $this->actingAs($admin)
            ->put(
                route('dashboard.admin.jadwal-mengajar.update', $jadwal),
                $this->payload($mapel, $guru, ['hari' => 'Selasa', 'sesi_id' => $sesiBaru->id, 'ruang' => 'R.202'])
            )
            ->assertRedirect(route('dashboard.admin.jadwal-mengajar.index'));

        $this->assertDatabaseHas('jadwal', [
            'id' => $jadwal->id,
            'hari' => 'Selasa',
            'jam_mulai' => '08:30',
            'jam_selesai' => '10:00',
            'ruang' => 'R.202',
        ]);

        $this->actingAs($admin)
            ->deleteJson(route('dashboard.admin.jadwal-mengajar.destroy', $jadwal))
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('jadwal', ['id' => $jadwal->id]);
    }

    public function test_halaman_pengelolaan_jadwal_memakai_pilihan_ruang_dan_paginasi_dari_database(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika', 'Guru Matematika');
        $this->siswa();
        $this->jadwal($guru, 'Matematika', 'Senin', 'R.777');

        $html = (string) $this->actingAs($admin)
            ->get(route('dashboard.admin.pengelolaan-jadwal.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(' Pengelolaan Jadwal Pelajaran', $html);
        $this->assertStringContainsString('data-store-url=', $html);
        $this->assertStringContainsString('data-pagination-region="pengelolaan-jadwal-daftar"', $html);
        $this->assertStringContainsString('value="R.777"', $html);
        $this->assertStringContainsString('data-list-row', $html);
    }

    public function test_menu_pengelolaan_jadwal_pelajaran_tersedia_di_sidebar_admin(): void
    {
        $html = (string) $this->actingAs($this->admin())
            ->get(route('dashboard.admin.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Pengelolaan Jadwal Pelajaran', $html);
        $this->assertStringContainsString(route('dashboard.admin.pengelolaan-jadwal.index'), $html);
    }

    public function test_penugasan_tercatat_membuat_data_master_jadwal_lengkap(): void
    {
        $guru = $this->guru('Matematika');
        $this->siswa();
        $this->sesi();
        $mapel = $this->mapel('Matematika');
        $guru->forceFill(['penugasan_diatur' => true])->save();

        $penugasan = PenugasanMengajar::query()->orderBy('id')->firstOrFail();
        $penugasan->forceFill([
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'kelas_id' => $this->kelas('12-1', self::JURUSAN)->id,
        ])->save();

        $this->actingAs($this->admin())
            ->get(route('dashboard.admin.pengelolaan-jadwal.index'))
            ->assertOk()
            ->assertViewHas('masterTidakLengkap', []);
    }

    public function test_jadwal_senin_kamis_yang_berakhir_1400_diterima(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $this->siswa();
        $mapel = $this->mapel('Matematika');
        $sesi = $this->sesi('12:30', '14:00', 'Sesi Siang');

        $this->actingAs($admin)
            ->post(route('dashboard.admin.pengelolaan-jadwal.store'), $this->payload($mapel, $guru, [
                'hari' => 'Kamis',
                'sesi_id' => $sesi->id,
            ]))
            ->assertRedirect(route('dashboard.admin.pengelolaan-jadwal.index'));

        $this->assertDatabaseHas('jadwal', [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'hari' => 'Kamis',
            'jam_mulai' => '12:30',
            'jam_selesai' => '14:00',
        ]);
    }

    public function test_jadwal_jumat_yang_berakhir_1100_diterima(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $this->siswa();
        $mapel = $this->mapel('Matematika');
        $sesi = SesiJamBelajar::query()
            ->where('jenis', SesiJamBelajar::JENIS_PELAJARAN)
            ->whereTime('jam_mulai', '10:15')
            ->whereTime('jam_selesai', '11:00')
            ->firstOrFail();
        $this->sesiIdsDigunakan[] = $sesi->id;

        $this->actingAs($admin)
            ->post(route('dashboard.admin.pengelolaan-jadwal.store'), $this->payload($mapel, $guru, [
                'hari' => 'Jumat',
                'sesi_id' => $sesi->id,
            ]))
            ->assertRedirect(route('dashboard.admin.pengelolaan-jadwal.index'));

        $this->assertDatabaseHas('jadwal', [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'hari' => 'Jumat',
            'jam_mulai' => '10:15',
            'jam_selesai' => '11:00',
        ]);
    }

    public function test_jadwal_jumat_yang_berakhir_1115_ditolak(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $this->siswa();
        $mapel = $this->mapel('Matematika');
        $sesi = $this->sesi('10:30', '11:15', 'Sesi Jumat Lewat Batas');

        $response = $this->actingAs($admin)
            ->from(route('dashboard.admin.pengelolaan-jadwal.index', ['tambah' => 1]))
            ->post(route('dashboard.admin.pengelolaan-jadwal.store'), $this->payload($mapel, $guru, [
                'hari' => 'Jumat',
                'sesi_id' => $sesi->id,
            ]));

        $response->assertStatus(302);
        $this->assertJadwalPeriodeKosong();
    }

    public function test_jadwal_sabtu_dan_minggu_ditolak(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $this->siswa();
        $mapel = $this->mapel('Matematika');

        foreach (['Sabtu', 'Minggu'] as $hari) {
            $response = $this->actingAs($admin)
                ->from(route('dashboard.admin.pengelolaan-jadwal.index', ['tambah' => 1]))
                ->post(route('dashboard.admin.pengelolaan-jadwal.store'), $this->payload($mapel, $guru, [
                    'hari' => $hari,
                ]));

            $response->assertStatus(302);
        }

        $this->assertJadwalPeriodeKosong();
    }

    public function test_halaman_admin_menggunakan_flash_toast_standar(): void
    {
        $admin = $this->admin();

        $html = $this->actingAs($admin)
            ->withSession([
                'success' => 'Jadwal pelajaran berhasil ditambahkan.',
                'error' => 'Gagal menambahkan jadwal. Guru wajib dipilih.',
            ])
            ->get(route('dashboard.admin.pengelolaan-jadwal.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-flash-success="Jadwal pelajaran berhasil ditambahkan."', $html);
        $this->assertStringContainsString('data-flash-error="Gagal menambahkan jadwal. Guru wajib dipilih."', $html);
        $this->assertStringNotContainsString('data-flash-toast', $html);
    }

    public function test_store_gagal_validasi_menyiapkan_toast_error(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $this->siswa();
        $mapel = $this->mapel('Matematika');

        $this->actingAs($admin)
            ->post(route('dashboard.admin.pengelolaan-jadwal.store'), $this->payload($mapel, $guru, [
                'guru_id' => 0,
            ]))
            ->assertRedirect()
            ->assertSessionHasErrors('guru_id')
            ->assertSessionHas('error', fn (string $pesan): bool => str_starts_with($pesan, 'Gagal menambahkan jadwal.'));
    }

    public function test_update_gagal_validasi_menyiapkan_toast_error(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $this->siswa();
        $jadwal = $this->jadwal($guru, 'Matematika');
        $mapel = $this->mapel('Matematika');

        $this->actingAs($admin)
            ->put(route('dashboard.admin.pengelolaan-jadwal.update', $jadwal), $this->payload($mapel, $guru, [
                'hari' => 'Minggu',
            ]))
            ->assertRedirect()
            ->assertSessionHasErrors('hari')
            ->assertSessionHas('error', fn (string $pesan): bool => str_starts_with($pesan, 'Gagal memperbarui jadwal.'));
    }

    public function test_publikasikan_berhasil_menyiapkan_toast_setelah_reload(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $this->siswa();
        $jadwal = $this->jadwal($guru, 'Matematika');
        $jadwal->forceFill(['status' => JadwalPelajaran::STATUS_DRAFT])->save();

        $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), [
                'intent' => 'publikasikan',
                'jadwal_id' => $jadwal->id,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('message', 'Jadwal berhasil dipublikasikan.');

        $this->assertSame('Jadwal berhasil dipublikasikan.', session('success'));
    }

    public function test_publikasikan_gagal_memiliki_pesan_toast_error(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), [
                'intent' => 'publikasikan',
                'jadwal_id' => 999999,
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath(
                'message',
                'Gagal memublikasikan jadwal. Jadwal tidak ditemukan atau sudah dihapus.',
            );
    }

    public function test_dropdown_guru_tambah_memuat_semua_guru_aktif_berpenugasan(): void
    {
        $wahyu = User::query()
            ->where('role', 'guru')
            ->where('name', 'Wahyu Yudono')
            ->firstOrFail();
        $mapel = $this->mapel('Bahasa Indonesia');

        $berpenugasan = User::query()
            ->where('role', 'guru')
            ->where('status', User::STATUS_AKTIF)
            ->whereIn('id', PenugasanMengajar::query()->select('guru_id'))
            ->orderBy('name')
            ->get();

        $html = (string) $this->actingAs($this->admin())
            ->get(route('dashboard.admin.pengelolaan-jadwal.index', ['tambah' => 1]))
            ->assertOk()
            ->getContent();

        $opsi = $this->opsiGuruDariHtml($html);
        $idsDb = $berpenugasan->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $idsDropdown = collect($opsi['ids'])->sort()->values()->all();

        $this->assertSame($idsDb, $idsDropdown);
        $this->assertCount(count($idsDropdown), array_unique($idsDropdown));
        $this->assertSame('Wahyu Yudono', $opsi['nama'][(int) $wahyu->id]);

        preg_match('/<option value="'.$wahyu->id.'"[^>]*data-penugasan="([^"]*)"/', $html, $cocok);
        $penugasan = json_decode(html_entity_decode($cocok[1] ?? '', ENT_QUOTES, 'UTF-8'), true);

        $this->assertIsArray($penugasan);
        $this->assertContains($mapel->id, array_column($penugasan, 'mapel_id'));
        $this->assertContains('12-1|'.self::JURUSAN, array_column($penugasan, 'rombel'));

        $htmlHalamanGuru = (string) $this->get(route('dashboard.admin.jadwal-mengajar.index', ['tambah' => 1]))
            ->assertOk()
            ->getContent();
        $templateEndpoint = route('dashboard.admin.data-guru.penugasan', ['user' => '__ID__']);
        $this->assertStringContainsString('data-penugasan-url-template="'.$templateEndpoint.'"', $htmlHalamanGuru);
    }

    public function test_dropdown_guru_edit_menggunakan_sumber_yang_sama_dan_guru_tersimpan_tetap_aktif(): void
    {
        $wahyu = User::query()
            ->where('role', 'guru')
            ->where('name', 'Wahyu Yudono')
            ->firstOrFail();
        $mapel = $this->mapel('Bahasa Indonesia');
        $jadwal = $this->jadwal($wahyu, 'Bahasa Indonesia');

        $htmlTambah = (string) $this->actingAs($this->admin())
            ->get(route('dashboard.admin.pengelolaan-jadwal.index', ['tambah' => 1]))
            ->assertOk()
            ->getContent();
        $htmlEdit = (string) $this->get(route('dashboard.admin.pengelolaan-jadwal.index', ['edit' => $jadwal->id]))
            ->assertOk()
            ->getContent();

        $this->assertSame($this->opsiGuruDariHtml($htmlTambah), $this->opsiGuruDariHtml($htmlEdit));
        $this->assertMatchesRegularExpression('/<option value="'.$wahyu->id.'"[^>]*\bselected\b/', $htmlEdit);
        $this->assertStringContainsString('id="jadwal-mapel" name="mata_pelajaran_id" value="'.$mapel->id.'"', $htmlEdit);
        $this->assertStringContainsString('readonly aria-readonly="true" disabled', $htmlEdit);
    }

    public function test_dropdown_guru_tetap_lengkap_setelah_pencarian_dan_dimuat_ulang(): void
    {
        $wahyu = User::query()
            ->where('role', 'guru')
            ->where('name', 'Wahyu Yudono')
            ->firstOrFail();

        $htmlAwal = (string) $this->actingAs($this->admin())
            ->get(route('dashboard.admin.pengelolaan-jadwal.index', ['tambah' => 1]))
            ->assertOk()
            ->getContent();
        $htmlCari = (string) $this->get(route('dashboard.admin.pengelolaan-jadwal.index', [
            'tambah' => 1,
            'cari' => 'Wahyu',
        ]))
            ->assertOk()
            ->getContent();
        $htmlUlang = (string) $this->get(route('dashboard.admin.pengelolaan-jadwal.index', ['tambah' => 1]))
            ->assertOk()
            ->getContent();

        $opsi = $this->opsiGuruDariHtml($htmlAwal);

        $this->assertSame($opsi, $this->opsiGuruDariHtml($htmlCari));
        $this->assertSame($opsi, $this->opsiGuruDariHtml($htmlUlang));
        $this->assertArrayHasKey((int) $wahyu->id, $opsi['nama']);
    }

    public function test_empty_state_belum_ada_jadwal_hanya_satu_pesan(): void
    {
        $html = (string) $this->actingAs($this->admin())
            ->get(route('dashboard.admin.pengelolaan-jadwal.index'))
            ->assertOk()
            ->getContent();

        $this->assertEmptyStateTunggal($html, 'belum ada jadwal');
    }

    public function test_empty_state_pencarian_tidak_cocok_hanya_satu_pesan(): void
    {
        $html = (string) $this->actingAs($this->admin())
            ->get(route('dashboard.admin.pengelolaan-jadwal.index', ['cari' => 'tidak-ada']))
            ->assertOk()
            ->getContent();

        $this->assertEmptyStateTunggal($html, 'pencarian tidak cocok');
    }

    public function test_empty_state_filter_hari_tidak_cocok_hanya_satu_pesan(): void
    {
        $guru = $this->guru('Matematika', 'Guru Empty Hari');
        $this->jadwal($guru, 'Matematika', 'Senin');

        $html = (string) $this->actingAs($this->admin())
            ->get(route('dashboard.admin.pengelolaan-jadwal.index', ['hari' => 'Selasa']))
            ->assertOk()
            ->getContent();

        $this->assertEmptyStateTunggal($html, 'filter hari tidak cocok');
    }

    public function test_empty_state_filter_kelas_tidak_cocok_hanya_satu_pesan(): void
    {
        $guru = $this->guru('Matematika', 'Guru Empty Kelas');
        $this->jadwal($guru, 'Matematika', 'Senin', 'R.101', '12-1');

        $html = (string) $this->actingAs($this->admin())
            ->get(route('dashboard.admin.pengelolaan-jadwal.index', ['rombel' => '12-2|'.self::JURUSAN]))
            ->assertOk()
            ->getContent();

        $this->assertEmptyStateTunggal($html, 'filter kelas tidak cocok');
    }

    public function test_empty_state_hilang_saat_data_kembali_tersedia(): void
    {
        $guru = $this->guru('Matematika', 'Guru Empty Selesai');
        $this->jadwal($guru, 'Matematika', 'Senin');

        $html = (string) $this->actingAs($this->admin())
            ->get(route('dashboard.admin.pengelolaan-jadwal.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('Tidak ada jadwal pada halaman ini.', $html);
        $this->assertDoesNotMatchRegularExpression('/>\s*Tidak ada jadwal\s*</', $html);
        $this->assertStringContainsString('Menampilkan 1–1 dari 1 jadwal', $html);
        $this->assertStringContainsString('overflow-x-auto" data-pagination-region="pengelolaan-jadwal-daftar"', $html);
    }

    public function test_paginasi_halaman_lain_tetap_memakai_label_kosong(): void
    {
        $html = (string) $this->actingAs($this->admin())
            ->get(route('dashboard.admin.jadwal-mengajar.index'))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/>\s*Tidak ada jadwal\s*</', $html);
    }
}
