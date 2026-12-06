<?php

namespace App\Support;

use App\Models\ActivityLog;

class AktivitasFormatter
{
    private const RIWAYAT_PREFIX = 'JADWAL_REVISI_V1|';

    private const JUDUL = [
        ActivityLog::TIPE_AUTH => 'Aktivitas Login',
        ActivityLog::TIPE_PASSWORD => 'Perubahan Password',
        ActivityLog::TIPE_PROFIL => 'Pembaruan Profil',
        ActivityLog::TIPE_DATA_GURU => 'Perubahan Data Guru',
        ActivityLog::TIPE_DATA_SISWA => 'Perubahan Data Siswa',
        ActivityLog::TIPE_DATA_KELAS => 'Perubahan Data Kelas',
        ActivityLog::TIPE_DATA_JURUSAN => 'Perubahan Data Jurusan',
        ActivityLog::TIPE_DATA_MAPEL => 'Perubahan Mata Pelajaran',
        ActivityLog::TIPE_MANAJEMEN_AKUN => 'Manajemen Akun',
        ActivityLog::TIPE_PENGAJUAN_RESET_PASSWORD => 'Pengajuan Reset Password',
        ActivityLog::TIPE_KENDALA_AKUN => 'Laporan Kendala Akun',
        ActivityLog::TIPE_BACKUP_DATABASE => 'Backup Database',
        ActivityLog::TIPE_INPUT_NILAI => 'Input Nilai',
        ActivityLog::TIPE_JADWAL_PENYESUAIAN => 'Perubahan Jadwal Mengajar',
    ];

    private const IKON = [
        ActivityLog::TIPE_PASSWORD => 'lucide-key-round',
        ActivityLog::TIPE_PROFIL => 'lucide-user-round',
        ActivityLog::TIPE_DATA_GURU => 'lucide-user',
        ActivityLog::TIPE_DATA_SISWA => 'lucide-graduation-cap',
        ActivityLog::TIPE_DATA_KELAS => 'lucide-users',
        ActivityLog::TIPE_DATA_JURUSAN => 'lucide-layers',
        ActivityLog::TIPE_DATA_MAPEL => 'lucide-book-open',
        ActivityLog::TIPE_MANAJEMEN_AKUN => 'lucide-user-round-cog',
        ActivityLog::TIPE_PENGAJUAN_RESET_PASSWORD => 'lucide-mail',
        ActivityLog::TIPE_KENDALA_AKUN => 'lucide-life-buoy',
        ActivityLog::TIPE_BACKUP_DATABASE => 'lucide-database-backup',
        ActivityLog::TIPE_INPUT_NILAI => 'lucide-clipboard-list',
        ActivityLog::TIPE_JADWAL_PENYESUAIAN => 'lucide-calendar-days',
    ];

    private const AKSI_JADWAL = [
        'tambah' => 'Penambahan Jadwal Mengajar',
        'ubah' => 'Perubahan Jadwal Mengajar',
        'edit' => 'Perubahan Jadwal Mengajar',
        'hapus' => 'Penghapusan Jadwal Mengajar',
        'publikasi' => 'Publikasi Jadwal Mengajar',
        'sesuaikan' => 'Penyesuaian Jadwal Mengajar',
        'pindah' => 'Pemindahan Jadwal Mengajar',
        'pindahkan-bentrok' => 'Pemindahan Jadwal Bentrok',
        'batalkan' => 'Pembatalan Perubahan Jadwal',
    ];

    private const LABEL_FIELD = [
        'guru' => 'guru',
        'mapel' => 'mata pelajaran',
        'rombel' => 'rombel',
        'hari' => 'hari',
        'jam' => 'jam',
        'ruang' => 'ruang',
    ];

    public static function label(string $tipe): string
    {
        return self::JUDUL[$tipe] ?? ActivityLog::labelFor($tipe);
    }

    public static function judul(ActivityLog $log): string
    {
        $data = self::decodeRiwayat($log);

        if ($data !== null) {
            if (($data['aksi'] ?? '') === 'sesuaikan' && ($data['dibatalkan'] ?? false) === true) {
                return 'Pembatalan Penyesuaian Jadwal';
            }

            return self::AKSI_JADWAL[(string) ($data['aksi'] ?? '')] ?? 'Perubahan Jadwal Mengajar';
        }

        $deskripsi = mb_strtolower((string) $log->description);

        if ($log->activity_type === ActivityLog::TIPE_AUTH) {
            if (str_contains($deskripsi, 'keluar')) {
                return 'Logout dari Sistem';
            }

            if (str_contains($deskripsi, 'login') || str_contains($deskripsi, 'masuk')) {
                return 'Login ke Sistem';
            }
        }

        return self::JUDUL[$log->activity_type] ?? $log->label();
    }

    public static function deskripsi(ActivityLog $log): string
    {
        $mentah = trim((string) $log->description);
        $data = self::decodeRiwayat($log);

        if ($data !== null) {
            return self::deskripsiJadwal($log, $data);
        }

        if (str_contains($mentah, 'JADWAL_REVISI_V1')) {
            return 'Perubahan jadwal mengajar tercatat.';
        }

        return $mentah !== '' ? $mentah : 'Aktivitas tercatat.';
    }

    public static function ikon(ActivityLog $log): string
    {
        if ($log->activity_type === ActivityLog::TIPE_AUTH) {
            return str_contains(mb_strtolower((string) $log->description), 'keluar')
                ? 'lucide-log-out'
                : 'lucide-log-in';
        }

        return self::IKON[$log->activity_type] ?? 'lucide-history';
    }

    protected static function decodeRiwayat(ActivityLog $log): ?array
    {
        $deskripsi = trim((string) $log->description);

        if ($deskripsi === '') {
            return null;
        }

        if (str_starts_with($deskripsi, self::RIWAYAT_PREFIX)) {
            $json = substr($deskripsi, strlen(self::RIWAYAT_PREFIX));
        } elseif (preg_match('/^JADWAL_REVISI_V1\|?(.*)$/us', $deskripsi, $cocok) === 1) {
            $json = $cocok[1];
        } else {
            return null;
        }

        $data = json_decode(trim($json), true);

        return is_array($data) ? $data : null;
    }

    protected static function deskripsiJadwal(ActivityLog $log, array $data): string
    {
        $aksi = (string) ($data['aksi'] ?? '');
        $jumlah = max(0, (int) ($data['jumlah'] ?? 0));
        $guru = self::bersih($data['guru'] ?? null);
        $actor = self::bersih($log->user_name ?? null);
        $pelaku = $guru !== '' ? $guru : ($actor !== '' ? $actor : 'Guru');

        $sebelum = self::arrayData($data['sebelum'] ?? null);
        $sesudah = self::arrayData($data['sesudah'] ?? null);
        $snapshots = self::snapshots($data['snapshots'] ?? null);

        if ($aksi === 'sesuaikan' && ($data['dibatalkan'] ?? false) === true) {
            $jumlah = $jumlah > 0 ? $jumlah : count($snapshots);

            return self::kalimat(($actor !== '' ? $actor : 'Admin')
                .' membatalkan penyesuaian '.$jumlah.' jadwal mengajar'
                .($guru !== '' ? ' milik '.$guru : ''));
        }

        switch ($aksi) {
            case 'tambah':
                return self::kalimat($pelaku.' menambahkan '.self::ringkasJadwal($sesudah));

            case 'ubah':
            case 'edit':
                $subjek = $sesudah !== [] ? $sesudah : $sebelum;
                $perubahan = self::perubahan($sebelum, $sesudah);

                return self::kalimat($pelaku.' mengubah '.self::ringkasJadwal($subjek)
                    .($perubahan !== '' ? ' '.$perubahan : ''));

            case 'hapus':
                return self::kalimat($pelaku.' menghapus '.self::ringkasJadwal($sebelum));

            case 'publikasi':
                return self::kalimat($pelaku.' memublikasikan '.self::ringkasJadwal($sesudah !== [] ? $sesudah : $sebelum));

            case 'batalkan':
                $jumlah = $jumlah > 0 ? $jumlah : count($snapshots);

                return self::kalimat(($actor !== '' ? $actor : 'Admin').' membatalkan '.$jumlah.' perubahan jadwal mengajar');

            case 'pindah':
            case 'pindahkan-bentrok':
                $jumlah = $jumlah > 0 ? $jumlah : count($snapshots);
                $contoh = $snapshots[0] ?? [];
                $dari = $contoh !== [] ? ' dari '.self::ringkasJadwal($contoh) : '';

                return self::kalimat($pelaku.' memindahkan '.$jumlah.' jadwal mengajar'
                    .($guru !== '' ? ' milik '.$guru : '').$dari.' agar tidak bentrok');

            case 'sesuaikan':
                $jumlah = $jumlah > 0 ? $jumlah : count($snapshots);
                $contoh = $snapshots[0] ?? [];
                $dari = $contoh !== [] ? ' dari '.self::ringkasJadwal($contoh) : '';

                return self::kalimat(($actor !== '' ? $actor : 'Guru').' menyesuaikan '.$jumlah.' jadwal mengajar'
                    .($guru !== '' ? ' milik '.$guru : '').$dari.' agar mengikuti sesi jam belajar terbaru');

            default:
                return self::kalimat($pelaku.' melakukan perubahan jadwal mengajar');
        }
    }

    protected static function ringkasJadwal(array $data): string
    {
        $bagian = [];

        $mapel = self::bersih($data['mapel'] ?? null);
        if ($mapel !== '') {
            $bagian[] = $mapel;
        }

        $rombel = self::bersih($data['rombel'] ?? null);
        if ($rombel !== '') {
            $bagian[] = 'kelas '.$rombel;
        }

        $hari = self::bersih($data['hari'] ?? null);
        if ($hari !== '') {
            $bagian[] = $hari;
        }

        $jam = self::jam($data);
        if ($jam !== '') {
            $bagian[] = 'pukul '.$jam;
        }

        $ruang = self::bersih($data['ruang'] ?? null);
        if ($ruang !== '') {
            $bagian[] = 'ruang '.$ruang;
        }

        return $bagian !== [] ? implode(' · ', $bagian) : 'jadwal mengajar';
    }

    protected static function perubahan(array $sebelum, array $sesudah): string
    {
        $bagian = [];

        foreach (self::LABEL_FIELD as $kunci => $label) {
            $dari = self::bersih($sebelum[$kunci] ?? null);
            $ke = self::bersih($sesudah[$kunci] ?? null);

            if ($dari === $ke) {
                continue;
            }

            $bagian[] = $label.' '.($dari !== '' ? $dari : 'kosong')
                .' → '.($ke !== '' ? $ke : 'kosong');
        }

        return $bagian !== [] ? '('.implode(', ', $bagian).')' : '';
    }

    protected static function jam(array $data): string
    {
        $jam = self::bersih($data['jam'] ?? null);
        if ($jam !== '') {
            return $jam;
        }

        $mulai = self::bersih($data['jam_mulai'] ?? null);
        $selesai = self::bersih($data['jam_selesai'] ?? null);

        if ($mulai !== '' && $selesai !== '') {
            return $mulai.'–'.$selesai;
        }

        return $mulai !== '' ? $mulai : $selesai;
    }

    protected static function arrayData(mixed $nilai): array
    {
        return is_array($nilai) ? $nilai : [];
    }

    protected static function snapshots(mixed $nilai): array
    {
        if (! is_array($nilai)) {
            return [];
        }

        return array_values(array_filter(
            $nilai,
            static fn (mixed $item): bool => is_array($item),
        ));
    }

    protected static function kalimat(string $teks): string
    {
        $teks = rtrim($teks);

        if ($teks === '' || in_array(substr($teks, -1), ['.', '!', '?'], true)) {
            return $teks;
        }

        return $teks.'.';
    }

    protected static function bersih(mixed $nilai): string
    {
        if (! is_scalar($nilai) && $nilai !== null) {
            return '';
        }

        $teks = trim((string) $nilai);

        return in_array($teks, ['', '-', '—'], true) ? '' : $teks;
    }
}
