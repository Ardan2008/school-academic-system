<?php

namespace Tests\Unit;

use App\Models\ActivityLog;
use App\Support\AktivitasFormatter;
use PHPUnit\Framework\TestCase;

class AktivitasFormatterTest extends TestCase
{
    protected function log(string $tipe, string $deskripsi, string $pengguna = 'Administrator'): ActivityLog
    {
        return new ActivityLog([
            'activity_type' => $tipe,
            'description' => $deskripsi,
            'user_name' => $pengguna,
        ]);
    }

    protected function riwayat(array $isi, bool $denganPrefix = true): string
    {
        $json = json_encode($isi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $denganPrefix ? 'JADWAL_REVISI_V1|'.$json : 'JADWAL_REVISI_V1'.$json;
    }

    public function test_publikasi_jadwal_diterjemahkan_dari_payload_mentah(): void
    {
        $jadwal = [
            'guru' => 'Budi Santoso, S.Pd.',
            'mapel' => 'Matematika',
            'rombel' => '12 RPL',
            'hari' => 'Senin',
            'jam' => '07.00–08.30',
            'ruang' => '12',
        ];

        $log = $this->log(
            ActivityLog::TIPE_JADWAL_PENYESUAIAN,
            $this->riwayat([
                'batch' => 'batch-1',
                'aksi' => 'publikasi',
                'jumlah' => 1,
                'guru' => 'Budi Santoso, S.Pd.',
                'jadwal_id' => 2,
                'sebelum' => $jadwal,
                'sesudah' => $jadwal,
            ]),
            'Administrator',
        );

        $this->assertSame('Publikasi Jadwal Mengajar', AktivitasFormatter::judul($log));
        $this->assertSame(
            'Budi Santoso, S.Pd. memublikasikan Matematika · kelas 12 RPL · Senin · pukul 07.00–08.30 · ruang 12.',
            AktivitasFormatter::deskripsi($log),
        );
        $this->assertStringNotContainsString('JADWAL_REVISI_V1', AktivitasFormatter::deskripsi($log));
        $this->assertStringNotContainsString('{', AktivitasFormatter::deskripsi($log));
    }

    public function test_hapus_jadwal_memakai_snapshot_sebelum(): void
    {
        $log = $this->log(
            ActivityLog::TIPE_JADWAL_PENYESUAIAN,
            $this->riwayat([
                'batch' => 'batch-2',
                'aksi' => 'hapus',
                'jumlah' => 1,
                'guru' => 'Siti Aminah',
                'jadwal_id' => 5,
                'sebelum' => [
                    'guru' => 'Siti Aminah',
                    'mapel' => 'Bahasa Indonesia',
                    'rombel' => '10 TKJ',
                    'hari' => 'Rabu',
                    'jam' => '10.15–11.45',
                    'ruang' => 'R1',
                ],
                'sesudah' => [],
            ]),
        );

        $this->assertSame('Penghapusan Jadwal Mengajar', AktivitasFormatter::judul($log));
        $this->assertSame(
            'Siti Aminah menghapus Bahasa Indonesia · kelas 10 TKJ · Rabu · pukul 10.15–11.45 · ruang R1.',
            AktivitasFormatter::deskripsi($log),
        );
    }

    public function test_ubah_jadwal_menampilkan_perubahan_sebelum_dan_sesudah(): void
    {
        $log = $this->log(
            ActivityLog::TIPE_JADWAL_PENYESUAIAN,
            $this->riwayat([
                'batch' => 'batch-3',
                'aksi' => 'ubah',
                'jumlah' => 1,
                'guru' => 'Andi Pratama',
                'jadwal_id' => 7,
                'sebelum' => [
                    'guru' => 'Andi Pratama',
                    'mapel' => 'Fisika',
                    'rombel' => '11 RPL',
                    'hari' => 'Senin',
                    'jam' => '07.00–08.30',
                    'ruang' => 'Lab',
                ],
                'sesudah' => [
                    'guru' => 'Andi Pratama',
                    'mapel' => 'Fisika',
                    'rombel' => '11 RPL',
                    'hari' => 'Selasa',
                    'jam' => '08.30–10.00',
                    'ruang' => 'Lab',
                ],
            ]),
        );

        $deskripsi = AktivitasFormatter::deskripsi($log);

        $this->assertSame('Perubahan Jadwal Mengajar', AktivitasFormatter::judul($log));
        $this->assertStringContainsString('hari Senin → Selasa', $deskripsi);
        $this->assertStringContainsString('jam 07.00–08.30 → 08.30–10.00', $deskripsi);
        $this->assertStringNotContainsString('JADWAL_REVISI_V1', $deskripsi);
    }

    public function test_payload_tanpa_pemisah_juga_diterjemahkan(): void
    {
        $log = $this->log(
            ActivityLog::TIPE_JADWAL_PENYESUAIAN,
            $this->riwayat([
                'batch' => 'batch-4',
                'aksi' => 'tambah',
                'jumlah' => 1,
                'guru' => 'Dewi Sartika',
                'jadwal_id' => 9,
                'sebelum' => [],
                'sesudah' => [
                    'guru' => 'Dewi Sartika',
                    'mapel' => 'Kimia',
                    'rombel' => '12 TKJ',
                    'hari' => 'Jumat',
                    'jam' => '11.00–12.30',
                    'ruang' => 'Lab 2',
                ],
            ], false),
        );

        $this->assertSame('Penambahan Jadwal Mengajar', AktivitasFormatter::judul($log));
        $this->assertStringContainsString('Dewi Sartika menambahkan Kimia', AktivitasFormatter::deskripsi($log));
    }

    public function test_penyesuaian_yang_dibatalkan_memiliki_judul_dan_deskripsi_baru(): void
    {
        $log = $this->log(
            ActivityLog::TIPE_JADWAL_PENYESUAIAN,
            $this->riwayat([
                'batch' => 'batch-5',
                'aksi' => 'sesuaikan',
                'jumlah' => 2,
                'guru' => 'Budi Santoso, S.Pd.',
                'snapshots' => [
                    ['id' => 1, 'hari' => 'Senin', 'jam_mulai' => '07.00', 'jam_selesai' => '08.30'],
                    ['id' => 2, 'hari' => 'Selasa', 'jam_mulai' => '08.30', 'jam_selesai' => '10.00'],
                ],
                'dibatalkan' => true,
            ]),
            'Administrator',
        );

        $this->assertSame('Pembatalan Penyesuaian Jadwal', AktivitasFormatter::judul($log));
        $this->assertSame(
            'Administrator membatalkan penyesuaian 2 jadwal mengajar milik Budi Santoso, S.Pd.',
            AktivitasFormatter::deskripsi($log),
        );
    }

    public function test_payload_rusak_tidak_munculkan_json_mentah(): void
    {
        $log = $this->log(
            ActivityLog::TIPE_JADWAL_PENYESUAIAN,
            'JADWAL_REVISI_V1|{"batch":"batch-6","aksi":',
        );

        $this->assertSame('Perubahan Jadwal Mengajar', AktivitasFormatter::judul($log));
        $this->assertSame('Perubahan jadwal mengajar tercatat.', AktivitasFormatter::deskripsi($log));
    }

    public function test_login_logout_dan_deskripsi_biasa_diterjemahkan(): void
    {
        $login = $this->log(ActivityLog::TIPE_AUTH, 'Berhasil login ke sistem.');
        $logout = $this->log(ActivityLog::TIPE_AUTH, 'Keluar dari sistem.');
        $biasa = $this->log(ActivityLog::TIPE_DATA_GURU, 'Menambah guru Fisika.');

        $this->assertSame('Login ke Sistem', AktivitasFormatter::judul($login));
        $this->assertSame('Logout dari Sistem', AktivitasFormatter::judul($logout));
        $this->assertSame('lucide-log-in', AktivitasFormatter::ikon($login));
        $this->assertSame('lucide-log-out', AktivitasFormatter::ikon($logout));
        $this->assertSame('Perubahan Data Guru', AktivitasFormatter::judul($biasa));
        $this->assertSame('Perubahan Data Guru', AktivitasFormatter::label(ActivityLog::TIPE_DATA_GURU));
        $this->assertSame('Menambah guru Fisika.', AktivitasFormatter::deskripsi($biasa));
    }
}
