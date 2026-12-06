<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\JadwalPelajaran;
use App\Models\JamBelajarKonfigurasi;
use App\Models\KelasRombel;
use App\Models\MataPelajaran;
use App\Models\Notification;
use App\Models\PenugasanMengajar;
use App\Models\SesiJamBelajar;
use App\Models\User;
use App\Support\Kelas;
use App\Support\Periode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithSpreadsheet;
use Tests\TestCase;

class JadwalPublikasiTest extends TestCase
{
    use InteractsWithSpreadsheet;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    private const JURUSAN = 'Rekayasa Perangkat Lunak';

    private function admin(): User
    {
        return User::factory()->admin()->create([
            'name' => 'Admin Publikasi',
            'must_change_password' => false,
        ]);
    }

    private function guru(string $mapel = 'Matematika', string $nama = 'Guru Publikasi'): User
    {
        return User::factory()->guru()->create([
            'name' => $nama,
            'mata_pelajaran' => $mapel,
            'must_change_password' => false,
        ]);
    }

    private function siswa(string $kelas = '12-1'): User
    {
        KelasRombel::query()->firstOrCreate([
            'kelas' => Kelas::normalize($kelas),
            'jurusan' => self::JURUSAN,
        ]);

        return User::factory()->siswa($kelas)->create([
            'name' => 'Siswa Publikasi',
            'jurusan' => self::JURUSAN,
        ]);
    }

    private function tugaskan(User $guru, MataPelajaran $mapel, string $kelas = '12-1'): void
    {
        $rombel = KelasRombel::query()->firstOrCreate([
            'kelas' => Kelas::normalize($kelas),
            'jurusan' => self::JURUSAN,
        ]);

        $guru->forceFill(['penugasan_diatur' => true])->save();

        PenugasanMengajar::query()->create([
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'kelas_id' => $rombel->id,
        ]);
    }

    private function sesi(): SesiJamBelajar
    {
        $konfigurasi = JamBelajarKonfigurasi::query()->firstOrFail();
        $ada = SesiJamBelajar::query()
            ->where('jam_mulai', '07:00')
            ->where('jam_selesai', '08:30')
            ->first();

        if ($ada !== null) {
            return $ada;
        }

        return SesiJamBelajar::create([
            'jam_belajar_konfigurasi_id' => $konfigurasi->id,
            'nama' => 'Jam Publikasi',
            'jenis' => SesiJamBelajar::JENIS_PELAJARAN,
            'urutan' => (int) SesiJamBelajar::query()->max('urutan') + 1,
            'jam_mulai' => '07:00',
            'jam_selesai' => '08:30',
        ]);
    }

    private function jadwal(
        User $guru,
        string $namaMapel,
        string $hari = 'Senin',
        string $ruang = 'R.101',
        string $kelas = '12-1',
        string $status = JadwalPelajaran::STATUS_PUBLISHED,
        ?array $periode = null,
        ?SesiJamBelajar $sesi = null,
    ): JadwalPelajaran {
        $mapel = MataPelajaran::factory()->nama($namaMapel)->create();
        $sesi ??= $this->sesi();
        $periode ??= Periode::periodeSekarang();

        return JadwalPelajaran::create([
            'kelas' => $kelas,
            'jurusan' => self::JURUSAN,
            'hari' => $hari,
            'sesi_id' => $sesi->id,
            'jam_mulai' => substr((string) $sesi->jam_mulai, 0, 5),
            'jam_selesai' => substr((string) $sesi->jam_selesai, 0, 5),
            'mata_pelajaran_id' => $mapel->id,
            'guru_id' => $guru->id,
            'ruang' => $ruang,
            'tahun_ajaran' => $periode['tahun_ajaran'],
            'semester' => $periode['semester'],
            'status' => $status,
            'published_at' => $status === JadwalPelajaran::STATUS_PUBLISHED ? now() : null,
            'published_by' => $status === JadwalPelajaran::STATUS_PUBLISHED ? $guru->id : null,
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
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function intent(string $nama, array $overrides = []): array
    {
        $periode = Periode::periodeSekarang();

        return array_merge([
            'intent' => $nama,
            'tahun_ajaran' => $periode['tahun_ajaran'],
            'semester' => $periode['semester'],
        ], $overrides);
    }

    public function test_admin_store_membuat_status_draft_dan_publikasi_mencatat_riwayat_serta_notifikasi(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika', 'Guru Matematika');
        $siswa = $this->siswa();
        $mapel = MataPelajaran::factory()->nama('Matematika')->create();
        $this->tugaskan($guru, $mapel);

        $this->actingAs($admin)
            ->post(route('dashboard.admin.pengelolaan-jadwal.store'), $this->payload($mapel, $guru))
            ->assertRedirect(route('dashboard.admin.pengelolaan-jadwal.index'));

        $jadwal = JadwalPelajaran::query()->firstOrFail();
        $this->assertSame(JadwalPelajaran::STATUS_DRAFT, $jadwal->status);
        $this->assertSame(0, Notification::query()->where('user_id', $siswa->id)->count());

        Notification::query()->delete();

        $respons = $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), $this->intent('publikasikan', [
                'jadwal_id' => $jadwal->id,
            ]))
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $jadwal->refresh();
        $this->assertSame(JadwalPelajaran::STATUS_PUBLISHED, $jadwal->status);
        $this->assertNotNull($jadwal->published_at);
        $this->assertSame($admin->id, (int) $jadwal->published_by);
        $this->assertSame((int) $jadwal->id, (int) $respons->json('data.id'));
        $this->assertSame(1, Notification::query()
            ->where('user_id', $siswa->id)
            ->where('type', Notification::TIPE_JADWAL)
            ->where('message', 'like', 'Jadwal baru%')
            ->count());
        $this->assertSame(1, Notification::query()
            ->where('user_id', $guru->id)
            ->where('type', Notification::TIPE_JADWAL)
            ->where('url', route('dashboard.guru.jadwal-pelajaran.index'))
            ->count());

        $riwayat = (string) ActivityLog::query()
            ->where('activity_type', 'jadwal_penyesuaian')
            ->where('user_id', $admin->id)
            ->orderByDesc('id')
            ->value('description');
        $this->assertStringContainsString('"aksi":"publikasi"', $riwayat);

        $publishedAt = $jadwal->published_at?->getTimestamp();
        $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), $this->intent('publikasikan', [
                'jadwal_id' => $jadwal->id,
            ]))
            ->assertOk();

        $this->assertSame($publishedAt, $jadwal->fresh()->published_at?->getTimestamp());
        $this->assertSame(1, Notification::query()
            ->where('user_id', $siswa->id)
            ->where('type', Notification::TIPE_JADWAL)
            ->count());
    }

    public function test_publikasi_ditolak_jika_jadwal_draft_masih_bentrok(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika', 'Guru Bentrok');
        $this->siswa('12-1');
        $this->siswa('12-2');
        $this->jadwal($guru, 'Matematika', 'Senin', 'R.101', '12-1');
        $draft = $this->jadwal(
            $guru,
            'Fisika',
            'Senin',
            'R.102',
            '12-2',
            JadwalPelajaran::STATUS_DRAFT,
        );

        $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), $this->intent('publikasikan', [
                'jadwal_id' => $draft->id,
            ]))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('errors.jadwal_id.0', 'Guru yang dipilih sudah memiliki jadwal mengajar pada hari dan waktu tersebut.');

        $this->assertSame(JadwalPelajaran::STATUS_DRAFT, $draft->fresh()->status);
    }

    public function test_draft_hanya_terlihat_admin_dan_tidak_terekspor_guru(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika', 'Guru Draft');
        $this->siswa();
        $this->jadwal($guru, 'Mapel Dipublikasikan', 'Senin', 'R.101');
        $this->jadwal($guru, 'Mapel Draft', 'Selasa', 'R.102', '12-1', JadwalPelajaran::STATUS_DRAFT);

        $htmlAdmin = (string) $this->actingAs($admin)
            ->get(route('dashboard.admin.pengelolaan-jadwal.index'))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Mapel Dipublikasikan', $htmlAdmin);
        $this->assertStringContainsString('Mapel Draft', $htmlAdmin);

        $htmlGuru = (string) $this->actingAs($guru)
            ->get(route('dashboard.guru.jadwal-pelajaran.index'))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Mapel Dipublikasikan', $htmlGuru);
        $this->assertStringNotContainsString('Mapel Draft', $htmlGuru);

        $htmlSiswa = (string) $this->actingAs($this->siswa())
            ->get(route('dashboard.siswa.jadwal-pelajaran.index'))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('Mapel Dipublikasikan', $htmlSiswa);
        $this->assertStringNotContainsString('Mapel Draft', $htmlSiswa);

        $ekspor = $this->actingAs($guru)
            ->get(route('dashboard.guru.jadwal-pelajaran.export'))
            ->assertOk()
            ->assertHeader('X-Total-Jadwal', '1');
        $isi = $this->gabungBukuKerja($this->bacaBukuKerja($ekspor));
        $this->assertStringContainsString('Mapel Dipublikasikan', $isi);
        $this->assertStringNotContainsString('Mapel Draft', $isi);
    }

    public function test_publikasi_massal_hanya_menyentuh_draft_pada_periode_berjalan(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika', 'Guru Massal');
        $this->siswa();
        $periodeLalu = ['tahun_ajaran' => '2025/2026', 'semester' => Periode::SEMESTER_GENAP];
        $draft = $this->jadwal($guru, 'Draft Berjalan', 'Senin', 'R.101', '12-1', JadwalPelajaran::STATUS_DRAFT);
        $published = $this->jadwal($guru, 'Sudah Tayang', 'Selasa', 'R.102');
        $draftLalu = $this->jadwal($guru, 'Draft Lalu', 'Rabu', 'R.103', '12-1', JadwalPelajaran::STATUS_DRAFT, $periodeLalu);

        $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), $this->intent('publikasikan-semua'))
            ->assertOk()
            ->assertJsonPath('data.jumlah', 1);

        $this->assertSame(JadwalPelajaran::STATUS_PUBLISHED, $draft->fresh()->status);
        $this->assertSame(JadwalPelajaran::STATUS_PUBLISHED, $published->fresh()->status);
        $this->assertSame(JadwalPelajaran::STATUS_DRAFT, $draftLalu->fresh()->status);
        $this->assertSame($periodeLalu['tahun_ajaran'], $draftLalu->fresh()->tahun_ajaran);
    }

    public function test_publikasi_massal_dapat_dibatasi_pada_rombel_terpilih(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika', 'Guru Massal Rombel');
        $this->siswa();
        $draftRombel = $this->jadwal($guru, 'Draft 12-1', 'Senin', 'R.101', '12-1', JadwalPelajaran::STATUS_DRAFT);
        $draftRombelLain = $this->jadwal($guru, 'Draft 12-2', 'Selasa', 'R.102', '12-2', JadwalPelajaran::STATUS_DRAFT);

        $this->actingAs($admin)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), $this->intent('publikasikan-semua', [
                'rombel' => '12-1|'.self::JURUSAN,
            ]))
            ->assertOk()
            ->assertJsonPath('data.jumlah', 1);

        $this->assertSame(JadwalPelajaran::STATUS_PUBLISHED, $draftRombel->fresh()->status);
        $this->assertSame(JadwalPelajaran::STATUS_DRAFT, $draftRombelLain->fresh()->status);
    }

    public function test_perubahan_jadwal_published_mengirim_notifikasi_perubahan(): void
    {
        $admin = $this->admin();
        $guru = $this->guru('Matematika', 'Guru Ubah');
        $siswa = $this->siswa();
        $mapel = MataPelajaran::factory()->nama('Matematika')->create();
        $jadwal = $this->jadwal($guru, 'Matematika', 'Senin', 'R.101');
        $this->tugaskan($guru, $mapel);
        Notification::query()->delete();

        $this->actingAs($admin)
            ->put(
                route('dashboard.admin.pengelolaan-jadwal.update', $jadwal),
                $this->payload($mapel, $guru, ['ruang' => 'R.999'])
            )
            ->assertRedirect(route('dashboard.admin.pengelolaan-jadwal.index'));

        $this->assertSame('R.999', $jadwal->fresh()->ruang);
        $this->assertSame(1, Notification::query()
            ->where('user_id', $siswa->id)
            ->where('type', Notification::TIPE_JADWAL)
            ->where('message', 'like', 'Jadwal diubah%')
            ->count());
        $this->assertSame(1, Notification::query()
            ->where('user_id', $guru->id)
            ->where('type', Notification::TIPE_JADWAL)
            ->where('message', 'like', 'Jadwal diubah%')
            ->count());
    }

    public function test_ekspor_admin_dapat_difilter_berdasarkan_status_publikasi(): void
    {
        $this->admin();
        $guru = $this->guru('Matematika', 'Guru Ekspor');
        $this->siswa();
        $this->jadwal($guru, 'Mapel Tayang', 'Senin', 'R.101');
        $this->jadwal($guru, 'Mapel Draft', 'Selasa', 'R.102', '12-1', JadwalPelajaran::STATUS_DRAFT);

        $draft = $this->actingAs($this->admin())
            ->get(route('dashboard.admin.pengelolaan-jadwal.export', ['status_publish' => 'draft']))
            ->assertOk()
            ->assertHeader('X-Total-Jadwal', '1');
        $isiDraft = $this->gabungBukuKerja($this->bacaBukuKerja($draft));
        $this->assertStringContainsString('Mapel Draft', $isiDraft);
        $this->assertStringNotContainsString('Mapel Tayang', $isiDraft);

        $tayang = $this->actingAs($this->admin())
            ->get(route('dashboard.admin.pengelolaan-jadwal.export', ['status_publish' => 'published']))
            ->assertOk()
            ->assertHeader('X-Total-Jadwal', '1');
        $isiTayang = $this->gabungBukuKerja($this->bacaBukuKerja($tayang));
        $this->assertStringContainsString('Mapel Tayang', $isiTayang);
        $this->assertStringNotContainsString('Mapel Draft', $isiTayang);
    }

    public function test_guru_dan_siswa_tidak_dapat_memanggil_intent_publikasi(): void
    {
        $guru = $this->guru();
        $this->siswa();
        $jadwal = $this->jadwal($guru, 'Matematika');

        $this->actingAs($guru)
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), $this->intent('publikasikan', [
                'jadwal_id' => $jadwal->id,
            ]))
            ->assertForbidden();

        $this->actingAs($this->siswa())
            ->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), $this->intent('publikasikan-semua'))
            ->assertForbidden();
    }
}
