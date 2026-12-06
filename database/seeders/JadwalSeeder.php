<?php

namespace Database\Seeders;

use App\Models\JadwalPelajaran;
use App\Models\MataPelajaran;
use App\Models\SesiJamBelajar;
use App\Support\Periode;
use Database\Seeders\Concerns\Mengundi;
use Illuminate\Database\Seeder;

/**
 * Jadwal pelajaran mingguan tiap rombel.
 *
 * Halaman jadwal dibaca apa adanya dari tabel `jadwal`, jadi tanpa baris di
 * tabel itu siswa hanya melihat keterangan "jadwal belum tersedia". Seeder ini
 * mengisi jadwal dari rombel, mata pelajaran, dan guru yang sudah dibuat
 * seeder sebelumnya, jadi harus dijalankan setelah SiswaSeeder dan
 * MataPelajaranSeeder.
 *
 * Jadwalnya dibuat tetap: penempatan mapel bergeser menurut kunci kelas dan
 * jurusan, jadi `db:seed` dua kali menghasilkan jadwal yang sama dan tidak ada
 * dua hari yang berurutan kebetulan identik.
 */
class JadwalSeeder extends Seeder
{
    use Mengundi;

    /** Hari sekolah. Sabtu kosong supaya jadwal tidak terlihat penuh setiap hari. */
    protected const HARI = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'];

    public function run(): void
    {
        $mataPelajaran = MataPelajaran::query()->orderBy('nama')->get();
        $rombel = $this->rombel();
        $sesi = SesiJamBelajar::query()
            ->where('jenis', SesiJamBelajar::JENIS_PELAJARAN)
            ->orderBy('urutan')
            ->limit(3)
            ->get();

        if ($mataPelajaran->isEmpty() || $rombel->isEmpty() || $sesi->isEmpty()) {
            $this->command?->warn('Jadwal dilewati: mata pelajaran, rombel, atau sesi jam belajar belum ada.');

            return;
        }

        $guruPerMapel = $this->guruPerMapel();
        $periode = Periode::periodeSekarang();
        $total = 0;
        $baru = 0;
        $diperbarui = 0;

        foreach ($rombel as [$kelas, $jurusan]) {
            $dasar = $this->undianInt('jadwal|'.$jurusan.'|'.$kelas, 0, max(0, $mataPelajaran->count() - 1));

            foreach (self::HARI as $hariKe => $hari) {
                foreach ($sesi as $jamKe => $sesiPelajaran) {
                    $index = ($dasar + ($hariKe * $sesi->count()) + $jamKe) % $mataPelajaran->count();
                    $mapel = $mataPelajaran[$index];
                    $mulai = substr((string) $sesiPelajaran->jam_mulai, 0, 5);
                    $selesai = substr((string) $sesiPelajaran->jam_selesai, 0, 5);

                    $jadwal = JadwalPelajaran::updateOrCreate(
                        [
                            'kelas' => $kelas,
                            'jurusan' => $jurusan === '' ? null : $jurusan,
                            'hari' => $hari,
                            'sesi_id' => $sesiPelajaran->id,
                        ],
                        [
                            'jam_mulai' => $mulai,
                            'jam_selesai' => $selesai,
                            'mata_pelajaran_id' => $mapel->id,
                            'guru_id' => $guruPerMapel[$mapel->nama] ?? null,
                            'ruang' => 'R.'.$this->ruang($kelas, $jamKe),
                            'tahun_ajaran' => $periode['tahun_ajaran'],
                            'semester' => $periode['semester'],
                            'status' => JadwalPelajaran::STATUS_PUBLISHED,
                            'published_at' => now(),
                        ]
                    );

                    if ($jadwal->wasRecentlyCreated) {
                        $baru++;
                    } else {
                        $diperbarui++;
                    }

                    $total++;
                }
            }
        }

        $this->command?->newLine();
        $this->command?->info('Jadwal pelajaran: '.$total.' baris untuk '.$rombel->count().' rombel.');
        $this->command?->line('  Ditambah '.$baru.' baris, diperbarui '.$diperbarui.' baris.');
    }

    /** Ruang mengikuti tingkat dan slot jam, jadi tiap kelas punya ruang tetap. */
    protected function ruang(string $kelas, int $jamKe): string
    {
        $tingkat = (int) preg_replace('/\D.*/', '', $kelas);

        return sprintf('%03d', ($tingkat > 0 ? $tingkat : 10) * 10 + $jamKe + 1);
    }
}
