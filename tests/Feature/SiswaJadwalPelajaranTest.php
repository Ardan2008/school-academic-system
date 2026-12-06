<?php

namespace Tests\Feature;

use App\Models\JadwalPelajaran;
use App\Models\JamBelajarKonfigurasi;
use App\Models\Jurusan;
use App\Models\KelasRombel;
use App\Models\MataPelajaran;
use App\Models\PenugasanMengajar;
use App\Models\SesiJamBelajar;
use App\Models\User;
use App\Support\NamaJurusan;
use App\Support\Periode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Halaman Jadwal Pelajaran siswa harus membaca tabel `jadwal` apa adanya:
 * hanya jadwal rombel siswa yang login, terkelompok per hari, dan tetap
 * memberi keterangan yang jelas saat jadwal belum diatur.
 */
class SiswaJadwalPelajaranTest extends TestCase
{
    use RefreshDatabase;

    private function buatJadwal(
        User $guru,
        MataPelajaran $mapel,
        string $kelas,
        ?string $jurusan,
        string $hari,
        string $mulai = '07:00',
        string $selesai = '08:30',
        ?string $ruang = 'R.101',
        ?SesiJamBelajar $sesi = null,
    ): JadwalPelajaran {
        return JadwalPelajaran::create([
            'kelas' => $kelas,
            'jurusan' => $jurusan,
            'hari' => $hari,
            'sesi_id' => $sesi?->id,
            'jam_mulai' => $mulai,
            'jam_selesai' => $selesai,
            'mata_pelajaran_id' => $mapel->id,
            'guru_id' => $guru->id,
            'ruang' => $ruang,
            'status' => JadwalPelajaran::STATUS_PUBLISHED,
        ]);
    }

    private function konfigurasikanPenugasan(User $guru, MataPelajaran $mapel): void
    {
        $rombel = KelasRombel::query()->firstOrCreate([
            'kelas' => '12-1',
            'jurusan' => 'Rekayasa Perangkat Lunak',
        ]);

        $guru->forceFill(['penugasan_diatur' => true])->save();

        PenugasanMengajar::query()->create([
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'kelas_id' => $rombel->id,
        ]);
    }

    private function ubahKonfigurasiJamUji(): array
    {
        $konfigurasi = JamBelajarKonfigurasi::query()->firstOrFail();
        $konfigurasi->update([
            'jam_masuk_senin_kamis' => Carbon::parse($konfigurasi->jam_masuk_senin_kamis)->subMinutes(5)->format('H:i'),
            'jam_selesai_senin_kamis' => Carbon::parse($konfigurasi->jam_selesai_senin_kamis)->addMinutes(20)->format('H:i'),
            'jam_masuk_jumat' => Carbon::parse($konfigurasi->jam_masuk_jumat)->subMinutes(5)->format('H:i'),
            'jam_selesai_jumat' => Carbon::parse($konfigurasi->jam_selesai_jumat)->addMinutes(20)->format('H:i'),
        ]);

        $konfigurasi->refresh();
        $seninKamis = $konfigurasi->rentangGrup(JamBelajarKonfigurasi::GRUP_SENIN_KAMIS);
        $jumat = $konfigurasi->rentangGrup(JamBelajarKonfigurasi::GRUP_JUMAT);

        return [
            'senin_kamis' => $seninKamis['mulai'].'–'.$seninKamis['selesai'],
            'jumat' => $jumat['mulai'].'–'.$jumat['selesai'],
            'keterangan' => 'Senin–Kamis | Jumat hingga '.$jumat['selesai'],
        ];
    }

    public function test_siswa_hanya_melihat_jadwal_kelasnya_sendiri(): void
    {
        $mapel = MataPelajaran::factory()->create(['kode' => 'MTK', 'nama' => 'Matematika']);
        $mapelLain = MataPelajaran::factory()->create(['kode' => 'FIS', 'nama' => 'Fisika']);
        $guru = User::factory()->guru()->create(['name' => 'Budi Guru']);

        $siswa = User::factory()->siswa('12-1')->create(['jurusan' => 'Rekayasa Perangkat Lunak']);

        $this->buatJadwal($guru, $mapel, '12-1', 'Rekayasa Perangkat Lunak', 'Senin', '07:00', '08:30', 'R.101');
        // Rombel lain tidak boleh ikut tampil.
        $this->buatJadwal($guru, $mapelLain, '11-2', 'Multimedia', 'Senin', '07:00', '08:30', 'R.202');

        $res = $this->actingAs($siswa)->get(route('dashboard.siswa.jadwal-pelajaran.index'));

        $res->assertOk();
        $res->assertSee('Matematika');
        $res->assertSee('Budi Guru');
        $res->assertSee('R.101');
        $res->assertSee('Senin');
        $res->assertDontSee('Fisika');
        $res->assertDontSee('R.202');
    }

    public function test_filter_hari_hanya_menampilkan_hari_yang_dipilih(): void
    {
        $senin = MataPelajaran::factory()->create(['kode' => 'MTK', 'nama' => 'Matematika']);
        $selasa = MataPelajaran::factory()->create(['kode' => 'FIS', 'nama' => 'Fisika']);
        $guru = User::factory()->guru()->create();

        $siswa = User::factory()->siswa('12-1')->create(['jurusan' => 'Rekayasa Perangkat Lunak']);

        $this->buatJadwal($guru, $senin, '12-1', 'Rekayasa Perangkat Lunak', 'Senin');
        $this->buatJadwal($guru, $selasa, '12-1', 'Rekayasa Perangkat Lunak', 'Selasa');

        $res = $this->actingAs($siswa)->get(route('dashboard.siswa.jadwal-pelajaran.index', ['hari' => 'Senin']));

        $res->assertOk();
        $res->assertSee('Matematika');
        $res->assertDontSee('Fisika');
    }

    public function test_hari_di_luar_daftar_diabaikan(): void
    {
        $mapel = MataPelajaran::factory()->create(['kode' => 'MTK', 'nama' => 'Matematika']);
        $guru = User::factory()->guru()->create();

        $siswa = User::factory()->siswa('12-1')->create(['jurusan' => 'Rekayasa Perangkat Lunak']);
        $this->buatJadwal($guru, $mapel, '12-1', 'Rekayasa Perangkat Lunak', 'Senin');

        $res = $this->actingAs($siswa)->get(route('dashboard.siswa.jadwal-pelajaran.index', ['hari' => 'Minggu']));

        $res->assertOk();
        $res->assertSee('Matematika');
    }

    public function test_card_jam_belajar_tanpa_filter_mengikuti_konfigurasi(): void
    {
        $ekspektasi = $this->ubahKonfigurasiJamUji();
        $jurusan = 'Rekayasa Perangkat Lunak';
        $mapel = MataPelajaran::factory()->create(['kode' => 'MTK', 'nama' => 'Matematika']);
        $guru = User::factory()->guru()->create();
        $siswa = User::factory()->siswa('12-1')->create(['jurusan' => $jurusan]);

        foreach (JamBelajarKonfigurasi::HARI_OPERASIONAL as $hari) {
            $this->buatJadwal($guru, $mapel, '12-1', $jurusan, $hari);
        }

        $res = $this->actingAs($siswa)->get(route('dashboard.siswa.jadwal-pelajaran.index'));

        $res->assertOk()
            ->assertViewHas('ringkasan.jam_belajar', $ekspektasi['senin_kamis'])
            ->assertViewHas('ringkasan.keterangan_jam_belajar', $ekspektasi['keterangan'])
            ->assertViewHas('ringkasan.total_jam', 5)
            ->assertViewHas('ringkasan.total_mapel', 1)
            ->assertViewHas('ringkasan.hari_aktif', 5)
            ->assertViewHas('hariAktif', JamBelajarKonfigurasi::HARI_OPERASIONAL)
            ->assertSee('Jam Belajar')
            ->assertSee($ekspektasi['senin_kamis'])
            ->assertSee($ekspektasi['keterangan'])
            ->assertSee('Total Jam Pelajaran')
            ->assertSee('Mata Pelajaran')
            ->assertSee('Hari Belajar')
            ->assertDontSee('hari=Sabtu')
            ->assertDontSee('hari=Minggu');
    }

    public function test_card_jam_belajar_filter_senin_mengikuti_konfigurasi(): void
    {
        $ekspektasi = $this->ubahKonfigurasiJamUji();
        $jurusan = 'Rekayasa Perangkat Lunak';
        $mapel = MataPelajaran::factory()->create(['kode' => 'MTK', 'nama' => 'Matematika']);
        $guru = User::factory()->guru()->create();
        $siswa = User::factory()->siswa('12-1')->create(['jurusan' => $jurusan]);

        $this->buatJadwal($guru, $mapel, '12-1', $jurusan, 'Senin');
        $this->buatJadwal($guru, $mapel, '12-1', $jurusan, 'Selasa');

        $res = $this->actingAs($siswa)->get(route('dashboard.siswa.jadwal-pelajaran.index', ['hari' => 'Senin']));

        $res->assertOk()
            ->assertViewHas('hariDipilih', 'Senin')
            ->assertViewHas('ringkasan.jam_belajar', $ekspektasi['senin_kamis'])
            ->assertViewHas('ringkasan.keterangan_jam_belajar', 'Jam operasional Senin')
            ->assertViewHas('ringkasan.total_jam', 2)
            ->assertViewHas('ringkasan.total_mapel', 1)
            ->assertViewHas('ringkasan.hari_aktif', 2)
            ->assertSee('Jam Belajar')
            ->assertSee($ekspektasi['senin_kamis'])
            ->assertSee('Total Jam Pelajaran')
            ->assertSee('Mata Pelajaran')
            ->assertSee('Hari Belajar');
    }

    public function test_card_jam_belajar_filter_jumat_mengikuti_konfigurasi(): void
    {
        $ekspektasi = $this->ubahKonfigurasiJamUji();
        $jurusan = 'Rekayasa Perangkat Lunak';
        $mapel = MataPelajaran::factory()->create(['kode' => 'MTK', 'nama' => 'Matematika']);
        $guru = User::factory()->guru()->create();
        $siswa = User::factory()->siswa('12-1')->create(['jurusan' => $jurusan]);

        $this->buatJadwal($guru, $mapel, '12-1', $jurusan, 'Jumat');

        $res = $this->actingAs($siswa)->get(route('dashboard.siswa.jadwal-pelajaran.index', ['hari' => 'Jumat']));

        $res->assertOk()
            ->assertViewHas('hariDipilih', 'Jumat')
            ->assertViewHas('ringkasan.jam_belajar', $ekspektasi['jumat'])
            ->assertViewHas('ringkasan.keterangan_jam_belajar', 'Jam operasional Jumat')
            ->assertViewHas('ringkasan.total_jam', 1)
            ->assertViewHas('ringkasan.total_mapel', 1)
            ->assertViewHas('ringkasan.hari_aktif', 1)
            ->assertSee('Jam Belajar')
            ->assertSee($ekspektasi['jumat'])
            ->assertSee('Total Jam Pelajaran')
            ->assertSee('Mata Pelajaran')
            ->assertSee('Hari Belajar');
    }

    public function test_jadwal_tanpa_jurusan_berlaku_untuk_semua_jurusan(): void
    {
        $mapel = MataPelajaran::factory()->create(['kode' => 'MTK', 'nama' => 'Matematika']);
        $guru = User::factory()->guru()->create(['name' => 'Budi Guru']);

        $siswa = User::factory()->siswa('12-1')->create(['jurusan' => 'Rekayasa Perangkat Lunak']);

        // Baris tanpa jurusan berlaku untuk seluruh jurusan di kelas tersebut.
        $this->buatJadwal($guru, $mapel, '12-1', null, 'Senin');

        $res = $this->actingAs($siswa)->get(route('dashboard.siswa.jadwal-pelajaran.index'));

        $res->assertOk();
        $res->assertSee('Matematika');
    }

    public function test_siswa_tanpa_jadwal_melihat_keterangan_belum_tersedia(): void
    {
        $siswa = User::factory()->siswa('12-1')->create(['jurusan' => 'Rekayasa Perangkat Lunak']);

        $res = $this->actingAs($siswa)->get(route('dashboard.siswa.jadwal-pelajaran.index'));

        $res->assertOk();
        $res->assertSee('Jadwal Pelajaran Belum Tersedia');
    }

    public function test_siswa_tanpa_kelas_melihat_peringatan_data_kelas(): void
    {
        $siswa = User::factory()->siswa()->create(['kelas' => null, 'jurusan' => null]);

        $res = $this->actingAs($siswa)->get(route('dashboard.siswa.jadwal-pelajaran.index'));

        $res->assertOk();
        $res->assertSee('Data Kelas Belum Diatur');
    }

    public function test_siswa_melihat_periode_berjalan_pada_halaman_jadwal(): void
    {
        $mapel = MataPelajaran::factory()->create(['kode' => 'MTK', 'nama' => 'Matematika']);
        $guru = User::factory()->guru()->create(['name' => 'Budi Guru']);
        $siswa = User::factory()->siswa('12-1')->create(['jurusan' => 'Rekayasa Perangkat Lunak']);

        $this->buatJadwal($guru, $mapel, '12-1', 'Rekayasa Perangkat Lunak', 'Senin');
        $periode = Periode::periodeSekarang();

        $this->actingAs($siswa)
            ->get(route('dashboard.siswa.jadwal-pelajaran.index'))
            ->assertOk()
            ->assertSee(Periode::label($periode['tahun_ajaran'], $periode['semester']));
    }

    public function test_siswa_melihat_waktu_sesi_terbaru_tanpa_mengubah_jadwal(): void
    {
        $mapel = MataPelajaran::factory()->create(['kode' => 'MTK', 'nama' => 'Matematika']);
        $guru = User::factory()->guru()->create(['name' => 'Budi Guru']);
        $siswa = User::factory()->siswa('12-1')->create(['jurusan' => 'Rekayasa Perangkat Lunak']);
        $konfigurasi = JamBelajarKonfigurasi::query()->firstOrFail();
        $sesi = SesiJamBelajar::create([
            'jam_belajar_konfigurasi_id' => $konfigurasi->id,
            'nama' => 'Sesi Uji',
            'jenis' => SesiJamBelajar::JENIS_PELAJARAN,
            'urutan' => (int) SesiJamBelajar::query()->max('urutan') + 1,
            'jam_mulai' => '11:45',
            'jam_selesai' => '12:30',
        ]);
        $jadwal = $this->buatJadwal(
            $guru,
            $mapel,
            '12-1',
            'Rekayasa Perangkat Lunak',
            'Senin',
            '11:45',
            '12:30',
            'R.101',
            $sesi
        );

        $sesi->update(['jam_selesai' => '13:00']);

        $this->actingAs($siswa)
            ->get(route('dashboard.siswa.jadwal-pelajaran.index'))
            ->assertOk()
            ->assertSee('11:45–13:00')
            ->assertSee('Jadwal perlu disesuaikan.');

        $this->assertDatabaseHas('jadwal', [
            'id' => $jadwal->id,
            'jam_mulai' => '11:45',
            'jam_selesai' => '12:30',
        ]);
    }

    public function test_urutan_jadwal_siswa_mengikuti_urutan_sesi_bukan_jam_tersimpan(): void
    {
        $matematika = MataPelajaran::factory()->create(['kode' => 'MTK', 'nama' => 'Matematika']);
        $fisika = MataPelajaran::factory()->create(['kode' => 'FIS', 'nama' => 'Fisika']);
        $guru = User::factory()->guru()->create();
        $siswa = User::factory()->siswa('12-1')->create(['jurusan' => 'Rekayasa Perangkat Lunak']);
        [$sesiAwal, $sesiBerikut] = SesiJamBelajar::query()
            ->where('jenis', SesiJamBelajar::JENIS_PELAJARAN)
            ->orderBy('urutan')
            ->limit(2)
            ->get()
            ->all();

        $this->buatJadwal(
            $guru,
            $fisika,
            '12-1',
            'Rekayasa Perangkat Lunak',
            'Senin',
            '07:00',
            '08:00',
            'R.102',
            $sesiBerikut,
        );
        $this->buatJadwal(
            $guru,
            $matematika,
            '12-1',
            'Rekayasa Perangkat Lunak',
            'Senin',
            '08:00',
            '09:00',
            'R.101',
            $sesiAwal,
        );

        $html = (string) $this->actingAs($siswa)
            ->get(route('dashboard.siswa.jadwal-pelajaran.index'))
            ->assertOk()
            ->getContent();

        $this->assertNotFalse(strpos($html, 'Matematika'));
        $this->assertNotFalse(strpos($html, 'Fisika'));
        $this->assertLessThan(strpos($html, 'Fisika'), strpos($html, 'Matematika'));
    }

    public function test_hari_nonaktif_tidak_tersedia_pada_halaman_siswa(): void
    {
        JamBelajarKonfigurasi::query()->firstOrFail()->update([
            'hari_aktif' => ['Senin', 'Selasa', 'Rabu', 'Kamis'],
        ]);
        $mapel = MataPelajaran::factory()->create(['kode' => 'MTK', 'nama' => 'Matematika']);
        $guru = User::factory()->guru()->create();
        $siswa = User::factory()->siswa('12-1')->create(['jurusan' => 'Rekayasa Perangkat Lunak']);
        $this->buatJadwal($guru, $mapel, '12-1', 'Rekayasa Perangkat Lunak', 'Jumat');

        $this->actingAs($siswa)
            ->get(route('dashboard.siswa.jadwal-pelajaran.index'))
            ->assertOk()
            ->assertViewHas('hariAktif', ['Senin', 'Selasa', 'Rabu', 'Kamis'])
            ->assertDontSee('hari=Jumat')
            ->assertDontSee('hari=Sabtu')
            ->assertDontSee('hari=Minggu')
            ->assertSee('Hari Jumat sedang dinonaktifkan.');
    }

    public function test_jadwal_periode_lama_tidak_tampil_untuk_siswa(): void
    {
        $mapel = MataPelajaran::factory()->create(['kode' => 'MTK', 'nama' => 'Matematika']);
        $guru = User::factory()->guru()->create(['name' => 'Budi Guru']);
        $siswa = User::factory()->siswa('12-1')->create(['jurusan' => 'Rekayasa Perangkat Lunak']);

        $jadwal = $this->buatJadwal($guru, $mapel, '12-1', 'Rekayasa Perangkat Lunak', 'Senin');
        JadwalPelajaran::whereKey($jadwal->id)->update([
            'tahun_ajaran' => '2020/2021',
            'semester' => Periode::SEMESTER_GANJIL,
        ]);

        $this->actingAs($siswa)
            ->get(route('dashboard.siswa.jadwal-pelajaran.index'))
            ->assertOk()
            ->assertDontSee('Matematika')
            ->assertSee('Jadwal Pelajaran Belum Tersedia');
    }

    public function test_siswa_dengan_singkatan_jurusan_tetap_melihat_jadwal(): void
    {
        $namaJurusan = 'Rekayasa Perangkat Lunak';
        Jurusan::query()->firstOrCreate(['nama' => $namaJurusan], ['status' => 'aktif']);

        $this->assertContains($namaJurusan, NamaJurusan::kandidat('RKPL'));

        $mapel = MataPelajaran::factory()->create(['kode' => 'MTK', 'nama' => 'Matematika']);
        $guru = User::factory()->guru()->create(['name' => 'Budi Guru']);
        $siswa = User::factory()->siswa('12-1')->create(['jurusan' => 'RKPL']);

        $this->buatJadwal($guru, $mapel, '12-1', $namaJurusan, 'Senin');

        $this->actingAs($siswa)
            ->get(route('dashboard.siswa.jadwal-pelajaran.index'))
            ->assertOk()
            ->assertSee('Matematika')
            ->assertSee('Budi Guru');
    }

    public function test_jadwal_dengan_penugasan_sesuai_tetap_tampil(): void
    {
        $mapel = MataPelajaran::factory()->create(['kode' => 'MTK', 'nama' => 'Matematika']);
        $guru = User::factory()->guru()->create(['name' => 'Budi Guru']);
        $siswa = User::factory()->siswa('12-1')->create(['jurusan' => 'Rekayasa Perangkat Lunak']);

        $this->konfigurasikanPenugasan($guru, $mapel);
        $this->buatJadwal($guru, $mapel, '12-1', 'Rekayasa Perangkat Lunak', 'Senin');

        $this->actingAs($siswa)
            ->get(route('dashboard.siswa.jadwal-pelajaran.index'))
            ->assertOk()
            ->assertSee('Matematika')
            ->assertSee('Budi Guru');
    }

    public function test_jadwal_dengan_penugasan_tidak_sesuai_tidak_tampil(): void
    {
        $mapelJadwal = MataPelajaran::factory()->create(['kode' => 'MTK', 'nama' => 'Matematika']);
        $mapelPenugasan = MataPelajaran::factory()->create(['kode' => 'FIS', 'nama' => 'Fisika']);
        $guru = User::factory()->guru()->create(['name' => 'Budi Guru']);
        $siswa = User::factory()->siswa('12-1')->create(['jurusan' => 'Rekayasa Perangkat Lunak']);

        $this->konfigurasikanPenugasan($guru, $mapelPenugasan);
        $this->buatJadwal($guru, $mapelJadwal, '12-1', 'Rekayasa Perangkat Lunak', 'Senin');

        $this->actingAs($siswa)
            ->get(route('dashboard.siswa.jadwal-pelajaran.index'))
            ->assertOk()
            ->assertDontSee('Matematika')
            ->assertSee('Jadwal Pelajaran Belum Tersedia');
    }
}
