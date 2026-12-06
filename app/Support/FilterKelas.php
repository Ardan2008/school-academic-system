<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Bantuan filter kelas untuk halaman Guru.
 *
 * Nilai opsi kelas dibuat unik tanpa mengubah URL lama yang hanya memakai kode
 * kelas. Pasangan kelas dan jurusan hanya digabung saat kode kelas yang sama
 * memang dipakai lebih dari satu jurusan.
 */
final class FilterKelas
{
    public const PEMISAH = '||';

    /**
     * @return array{kelas: string, jurusan: string}
     */
    public static function urai(string $kelas, string $jurusan = ''): array
    {
        $kelas = trim($kelas);
        $jurusan = trim($jurusan);

        if (str_contains($kelas, self::PEMISAH)) {
            [$jurusanDariKelas, $kelas] = explode(self::PEMISAH, $kelas, 2);
            $kelas = trim($kelas);
            $jurusan = trim($jurusanDariKelas);
        }

        if ($kelas === '') {
            $jurusan = '';
        }

        return ['kelas' => $kelas, 'jurusan' => $jurusan];
    }

    /**
     * @param  Collection<int, array{kelas: string, jurusan: string}>  $items
     * @return array<int, array{value: string, label: string, detail: string}>
     */
    public static function opsi(Collection $items): array
    {
        $jumlahKelas = $items->countBy(fn (array $item): string => (string) $item['kelas']);

        return $items->map(function (array $item) use ($jumlahKelas): array {
            $kelas = (string) $item['kelas'];
            $jurusan = trim((string) $item['jurusan']);
            $ganda = ($jumlahKelas[$kelas] ?? 0) > 1;

            return [
                'value' => $ganda && $jurusan !== '' ? $jurusan.self::PEMISAH.$kelas : $kelas,
                'label' => $kelas.($jurusan !== '' ? ' · '.$jurusan : ''),
                'detail' => $jurusan,
            ];
        })->values()->all();
    }

    /**
     * @param  array<int, array{value: string, detail?: string}>  $opsi
     */
    public static function pilihan(array $opsi, string $kelas, string $jurusan = ''): string
    {
        if ($kelas === '') {
            return '';
        }

        foreach ($opsi as $item) {
            $nilai = self::urai((string) $item['value'], (string) ($item['detail'] ?? ''));

            if ($nilai['kelas'] === $kelas && ($jurusan === '' || $nilai['jurusan'] === $jurusan)) {
                return (string) $item['value'];
            }
        }

        return $kelas;
    }
}
