<?php

namespace Tests\Feature;

use App\Models\JadwalPelajaran;
use App\Models\JamBelajarKonfigurasi;
use App\Models\MataPelajaran;
use App\Models\Ruangan;
use App\Models\SesiJamBelajar;
use App\Models\User;
use App\Services\JadwalGuruService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use App\Support\Periode;
use Tests\TestCase;

class DataRuanganTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create([
            'email' => 'ruangan-admin@example.test',
            'role' => 'admin',
            'must_change_password' => false,
        ]);
    }

    public function test_admin_can_create_edit_view_and_delete_room_using_code_and_status_only(): void
    {
        $this->actingAs($this->admin());

        $this->post(route('dashboard.admin.data-ruangan.store'), [
            'kode' => 'LAB.01',
            'status' => 'Aktif',
        ])->assertRedirect(route('dashboard.admin.data-ruangan.index'));

        $ruangan = Ruangan::query()->where('kode', 'LAB.01')->firstOrFail();
        $this->assertSame('LAB.01', $ruangan->label());
        $this->assertDatabaseHas('ruangan', ['id' => $ruangan->id, 'kode' => 'LAB.01', 'status' => 'Aktif']);
        foreach (['nama', 'lokasi', 'jenis', 'kapasitas', 'keterangan'] as $removedColumn) {
            $this->assertFalse(Schema::hasColumn('ruangan', $removedColumn));
        }

        $this->get(route('dashboard.admin.data-ruangan.index', ['tambah' => 1]))
            ->assertOk()
            ->assertSee('Kode Ruangan')
            ->assertSee('Status')
            ->assertDontSee('Nama Ruangan')
            ->assertDontSee('Jenis Ruangan')
            ->assertDontSee('Kapasitas')
            ->assertDontSee('Keterangan')
            ->assertDontSee('Lokasi');

        $this->get(route('dashboard.admin.data-ruangan.show', $ruangan))
            ->assertOk()
            ->assertSee('LAB.01')
            ->assertSee('Jadwal Terkait')
            ->assertDontSee('Nama Ruangan')
            ->assertDontSee('Jenis Ruangan')
            ->assertDontSee('Kapasitas')
            ->assertDontSee('Keterangan')
            ->assertDontSee('Lokasi');

        $this->get(route('dashboard.admin.pengelolaan-jadwal.index'))
            ->assertOk()
            ->assertSee('<option value="'.$ruangan->id.'"', false)
            ->assertSee('>LAB.01', false);

        $this->put(route('dashboard.admin.data-ruangan.update', $ruangan), [
            'kode' => 'LAB.02',
            'status' => 'Nonaktif',
        ])->assertRedirect(route('dashboard.admin.data-ruangan.index'));

        $this->assertDatabaseHas('ruangan', ['id' => $ruangan->id, 'kode' => 'LAB.02', 'status' => 'Nonaktif']);
        $this->delete(route('dashboard.admin.data-ruangan.destroy', $ruangan))
            ->assertRedirect(route('dashboard.admin.data-ruangan.index'));
        $this->assertDatabaseMissing('ruangan', ['id' => $ruangan->id]);
    }

    public function test_room_code_is_unique(): void
    {
        $this->actingAs($this->admin());
        Ruangan::query()->create(['kode' => 'R.101', 'status' => 'Aktif']);

        $this->post(route('dashboard.admin.data-ruangan.store'), [
            'kode' => 'R.101',
            'status' => 'Aktif',
        ])->assertSessionHasErrors('kode');
    }

    public function test_name_column_migration_restores_original_column_and_index_on_rollback(): void
    {
        $migration = require database_path('migrations/2026_12_03_000004_drop_name_from_ruangan_table.php');

        $migration->down();

        $this->assertTrue(Schema::hasColumn('ruangan', 'nama'));
        $nameColumn = collect(Schema::getColumns('ruangan'))->firstWhere('name', 'nama');
        $this->assertStringStartsWith('varchar', $nameColumn['type']);
        $this->assertFalse($nameColumn['nullable']);
        $this->assertTrue(collect(Schema::getIndexes('ruangan'))->contains(fn (array $index): bool =>
            ($index['name'] ?? null) === 'ruangan_status_nama_index'
            && ($index['columns'] ?? []) === ['status', 'nama']
            && ! ($index['unique'] ?? false)
        ));

        $migration->up();
        $this->assertFalse(Schema::hasColumn('ruangan', 'nama'));
    }

    public function test_used_room_cannot_be_deleted_and_room_relation_remains_available(): void
    {
        $this->actingAs($this->admin());
        $ruangan = Ruangan::query()->create(['kode' => 'R.101', 'status' => 'Aktif']);

        $guru = User::factory()->create(['role' => 'guru', 'must_change_password' => false]);
        $mapel = MataPelajaran::query()->create(['kode' => 'MTK-R', 'nama' => 'Matematika Ruangan']);
        $jadwal = JadwalPelajaran::query()->create([
            'kelas' => '10-1',
            'jurusan' => 'RPL',
            'tahun_ajaran' => '2026/2027',
            'semester' => 'Ganjil',
            'hari' => 'Senin',
            'jam_mulai' => '07:00',
            'jam_selesai' => '08:00',
            'mata_pelajaran_id' => $mapel->id,
            'guru_id' => $guru->id,
            'room_id' => $ruangan->id,
            'ruang' => $ruangan->kode,
        ]);

        $this->assertSame((int) $ruangan->id, (int) $jadwal->ruanganMaster->id);
        $this->delete(route('dashboard.admin.data-ruangan.destroy', $ruangan))
            ->assertRedirect(route('dashboard.admin.data-ruangan.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('ruangan', ['id' => $ruangan->id]);
    }

    public function test_schedule_conflict_detection_still_matches_room_by_id(): void
    {
        $ruangan = Ruangan::query()->create(['kode' => 'R.101', 'status' => 'Aktif']);
        $guruA = User::factory()->create(['role' => 'guru', 'must_change_password' => false]);
        $guruB = User::factory()->create(['role' => 'guru', 'must_change_password' => false]);
        $mapelA = MataPelajaran::query()->create(['kode' => 'MTK-A', 'nama' => 'Matematika A']);
        $mapelB = MataPelajaran::query()->create(['kode' => 'MTK-B', 'nama' => 'Matematika B']);
        $konfigurasi = JamBelajarKonfigurasi::query()->firstOrFail();
        $sesi = SesiJamBelajar::query()->where('jenis', SesiJamBelajar::JENIS_PELAJARAN)->firstOrFail();
        $periode = Periode::periodeSekarang();

        foreach ([[$guruA, $mapelA, '10-1'], [$guruB, $mapelB, '10-2']] as [$guru, $mapel, $kelas]) {
            JadwalPelajaran::query()->create([
                'kelas' => $kelas,
                'jurusan' => 'RPL',
                'tahun_ajaran' => $periode['tahun_ajaran'],
                'semester' => $periode['semester'],
                'hari' => 'Senin',
                'jam_mulai' => $sesi->jam_mulai,
                'jam_selesai' => $sesi->jam_selesai,
                'sesi_id' => $sesi->id,
                'mata_pelajaran_id' => $mapel->id,
                'guru_id' => $guru->id,
                'room_id' => $ruangan->id,
                'ruang' => $ruangan->kode,
            ]);
        }

        $result = app(JadwalGuruService::class)->cekBentrok([
            'periode' => $periode,
            'hari' => 'Senin',
            'jam_mulai' => substr((string) $sesi->jam_mulai, 0, 5),
            'jam_selesai' => substr((string) $sesi->jam_selesai, 0, 5),
            'rombel' => '10-3|RPL',
            'ruang' => $ruangan->kode,
            'room_id' => $ruangan->id,
            'sesi_label' => 'Sesi uji',
        ], null);

        $this->assertFalse($result['aman']);
        $this->assertSame(['ruang'], array_values(array_unique(array_column($result['konflik'], 'jenis'))));
    }

    public function test_room_code_search_status_filter_and_ten_row_pagination_work(): void
    {
        $this->actingAs($this->admin());
        foreach (range(1, 12) as $number) {
            Ruangan::query()->create([
                'kode' => sprintf('R.%03d', $number),
                'status' => $number === 12 ? 'Nonaktif' : 'Aktif',
            ]);
        }

        $this->get(route('dashboard.admin.data-ruangan.index', ['q' => 'R.012', 'status' => 'Nonaktif']))
            ->assertOk()
            ->assertSee('R.012')
            ->assertDontSee('R.001')
            ->assertSee('placeholder="Cari kode ruangan"', false)
            ->assertSee('data-pagination-region="data-ruangan"', false)
            ->assertSee('data-pagination-per-page="10"', false);

        $this->get(route('dashboard.admin.data-ruangan.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('R.011')
            ->assertDontSee('R.010');
    }

    public function test_admin_page_json_endpoints_return_saved_row_and_global_stats(): void
    {
        $this->actingAs($this->admin());

        $created = $this->postJson(route('dashboard.admin.data-ruangan.store'), [
            'kode' => 'LAB.09',
            'status' => 'Aktif',
        ])->assertCreated()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.ruangan.kode', 'LAB.09')
            ->assertJsonPath('data.page', 1)
            ->assertJsonStructure([
                'data' => [
                    'ruangan' => ['id', 'kode', 'status', 'jadwal_count', 'detail_url'],
                    'stats' => ['total', 'aktif', 'nonaktif', 'digunakan'],
                ],
            ]);

        $id = (int) $created->json('data.ruangan.id');

        $this->putJson(route('dashboard.admin.data-ruangan.update', $id), [
            'kode' => 'LAB.10',
            'status' => 'Nonaktif',
        ])->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.ruangan.kode', 'LAB.10')
            ->assertJsonPath('data.stats.nonaktif', 1);

        $this->deleteJson(route('dashboard.admin.data-ruangan.destroy', $id))
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.id', $id);

        $this->assertDatabaseMissing('ruangan', ['id' => $id]);
    }

    public function test_ruangan_tersedia_cek_bentrok_and_nonaktif_validation_work_on_jadwal(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $ruangAktifKosong = Ruangan::query()->create(['kode' => 'E-201', 'status' => 'Aktif']);
        $ruangAktifTerpakai = Ruangan::query()->create(['kode' => 'R.101', 'status' => 'Aktif']);
        $ruangNonaktif = Ruangan::query()->create(['kode' => 'R.999', 'status' => 'Nonaktif']);

        $guru = User::factory()->create(['role' => 'guru', 'status' => 'Aktif', 'penugasan_diatur' => true, 'must_change_password' => false]);
        $guruLain = User::factory()->create(['role' => 'guru', 'status' => 'Aktif', 'penugasan_diatur' => true, 'must_change_password' => false]);
        $mapel = MataPelajaran::query()->create(['kode' => 'MAT-J', 'nama' => 'Matematika Integrasi']);
        \App\Models\Jurusan::query()->create(['nama' => 'RPL', 'status' => 'aktif']);
        $kelasA = \App\Models\KelasRombel::query()->create(['kelas' => '10-1', 'jurusan' => 'RPL']);
        $kelasB = \App\Models\KelasRombel::query()->create(['kelas' => '10-2', 'jurusan' => 'RPL']);
        foreach ([$guru, $guruLain] as $pengajar) {
            \App\Models\PenugasanMengajar::query()->create(['guru_id' => $pengajar->id, 'mata_pelajaran_id' => $mapel->id, 'kelas_id' => $kelasA->id]);
            \App\Models\PenugasanMengajar::query()->create(['guru_id' => $pengajar->id, 'mata_pelajaran_id' => $mapel->id, 'kelas_id' => $kelasB->id]);
        }

        $sesi = SesiJamBelajar::query()->where('jenis', SesiJamBelajar::JENIS_PELAJARAN)->orderBy('id')->firstOrFail();
        $periode = Periode::periodeSekarang();

        $jadwalTerisi = JadwalPelajaran::query()->create([
            'kelas' => '10-1',
            'jurusan' => 'RPL',
            'tahun_ajaran' => $periode['tahun_ajaran'],
            'semester' => $periode['semester'],
            'hari' => 'Senin',
            'jam_mulai' => substr((string) $sesi->jam_mulai, 0, 5),
            'jam_selesai' => substr((string) $sesi->jam_selesai, 0, 5),
            'sesi_id' => $sesi->id,
            'mata_pelajaran_id' => $mapel->id,
            'guru_id' => $guruLain->id,
            'room_id' => $ruangAktifTerpakai->id,
            'ruang' => $ruangAktifTerpakai->kode,
        ]);

        // 1. Endpoint ruangan-tersedia menandai ketersediaan per slot & mengecualikan jadwal sendiri saat edit.
        $slotResponse = $this->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), [
            'intent' => 'ruangan-tersedia',
            'hari' => 'Senin',
            'sesi_id' => $sesi->id,
            'tahun_ajaran' => $periode['tahun_ajaran'],
            'semester' => $periode['semester'],
        ])->assertOk()->assertJsonPath('data.slot_lengkap', true);

        $ruanganMap = collect($slotResponse->json('data.ruangan'))->keyBy('id');
        $this->assertTrue((bool) $ruanganMap->get($ruangAktifKosong->id)['tersedia']);
        $this->assertFalse((bool) $ruanganMap->get($ruangAktifTerpakai->id)['tersedia']);
        $this->assertSame('bentrok', $ruanganMap->get($ruangAktifTerpakai->id)['status_ketersediaan']);
        $this->assertFalse((bool) $ruanganMap->get($ruangNonaktif->id)['tersedia']);
        $this->assertSame('nonaktif', $ruanganMap->get($ruangNonaktif->id)['status_ketersediaan']);

        // 2. Cek bentrok tanpa ruangan mengembalikan status idle ('Belum dipilih') pada card ruangan.
        $cekBelumPilih = $this->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), [
            'intent' => 'cek-bentrok',
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'rombel' => '10-2|RPL',
            'hari' => 'Senin',
            'sesi_id' => $sesi->id,
            'room_id' => '',
            'tahun_ajaran' => $periode['tahun_ajaran'],
            'semester' => $periode['semester'],
        ])->assertOk()
            ->assertJsonPath('data.aman', true)
            ->assertJsonPath('data.ruangan_status', 'idle')
            ->assertJsonPath('data.pemeriksaan.1.status', 'idle')
            ->assertJsonPath('data.pemeriksaan.1.status_label', 'Belum dipilih');
        $this->assertNull($cekBelumPilih->json('data.pemeriksaan.1.aman'));

        // 3. Cek bentrok & simpan menggunakan ruangan Nonaktif ditolak (termasuk saat Edit jadwal lama).
        $jadwalDenganNonaktif = JadwalPelajaran::query()->create([
            'kelas' => '10-2',
            'jurusan' => 'RPL',
            'tahun_ajaran' => $periode['tahun_ajaran'],
            'semester' => $periode['semester'],
            'hari' => 'Selasa',
            'jam_mulai' => substr((string) $sesi->jam_mulai, 0, 5),
            'jam_selesai' => substr((string) $sesi->jam_selesai, 0, 5),
            'sesi_id' => $sesi->id,
            'mata_pelajaran_id' => $mapel->id,
            'guru_id' => $guru->id,
            'room_id' => $ruangNonaktif->id,
            'ruang' => $ruangNonaktif->kode,
        ]);

        $this->postJson(route('dashboard.admin.pengelolaan-jadwal.intent'), [
            'intent' => 'cek-bentrok',
            'jadwal_id' => $jadwalDenganNonaktif->id,
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'rombel' => '10-2|RPL',
            'hari' => 'Selasa',
            'sesi_id' => $sesi->id,
            'room_id' => $ruangNonaktif->id,
            'tahun_ajaran' => $periode['tahun_ajaran'],
            'semester' => $periode['semester'],
        ])->assertOk()
            ->assertJsonPath('data.aman', false)
            ->assertJsonPath('data.ruangan_status', 'invalid')
            ->assertJsonPath('data.pemeriksaan.1.status', 'invalid');

        $this->putJson(route('dashboard.admin.jadwal-mengajar.update', $jadwalDenganNonaktif), [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'rombel' => '10-2|RPL',
            'hari' => 'Selasa',
            'sesi_id' => $sesi->id,
            'room_id' => $ruangNonaktif->id,
            'tahun_ajaran' => $periode['tahun_ajaran'],
            'semester' => $periode['semester'],
        ])->assertStatus(422)->assertJsonValidationErrors(['room_id']);

        // 4. Edit tetap boleh menyimpan jika diganti ke ruangan aktif yang tersedia.
        $this->putJson(route('dashboard.admin.jadwal-mengajar.update', $jadwalDenganNonaktif), [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'rombel' => '10-2|RPL',
            'hari' => 'Selasa',
            'sesi_id' => $sesi->id,
            'room_id' => $ruangAktifKosong->id,
            'tahun_ajaran' => $periode['tahun_ajaran'],
            'semester' => $periode['semester'],
        ])->assertOk()->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('jadwal', [
            'id' => $jadwalDenganNonaktif->id,
            'room_id' => $ruangAktifKosong->id,
            'ruang' => $ruangAktifKosong->kode,
        ]);

        unset($jadwalTerisi);
    }
}
