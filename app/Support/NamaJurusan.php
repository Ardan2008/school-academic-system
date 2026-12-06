<?php

namespace App\Support;

use App\Models\Jurusan;

class NamaJurusan
{
    private static ?string $kunciSumber = null;

    private static array $daftar = [];

    public static function kanonik(?string $nama): string
    {
        $nilai = self::rapikan($nama);

        if ($nilai === '') {
            return '';
        }

        $kunci = self::kunci($nilai);
        $terbaik = '';
        $skorTerbaik = -1.0;

        foreach (self::daftar() as $item) {
            $skor = match (true) {
                $kunci === $item['kunci'] => 3,
                $kunci === $item['singkatan'] => 2,
                self::miripSingkatan($kunci, $item['kunci']) => 1,
                default => 0,
            };

            if ($skor === 0) {
                continue;
            }

            $skorCocok = strlen($item['nama']).($skor / 10);

            if ($skorCocok > $skorTerbaik) {
                $terbaik = $item['nama'];
                $skorTerbaik = $skorCocok;
            }
        }

        return $terbaik !== '' ? $terbaik : $nilai;
    }

    public static function kandidat(?string $nama): array
    {
        $nilai = self::rapikan($nama);

        if ($nilai === '') {
            return [];
        }

        $kanonik = self::kanonik($nilai);
        $kandidat = [$nilai, $kanonik];

        foreach (self::daftar() as $item) {
            if (self::kanonik($item['nama']) === $kanonik) {
                $kandidat[] = $item['nama'];
            }
        }

        return array_values(array_unique(array_filter($kandidat)));
    }

    public static function rapikan(?string $nama): string
    {
        return trim((string) preg_replace('/\s+/', ' ', (string) $nama));
    }

    private static function kunci(string $nama): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', strtoupper(self::rapikan($nama)));
    }

    private static function singkatan(string $nama): string
    {
        $hasil = '';

        foreach (explode(' ', self::rapikan($nama)) as $kata) {
            $hasil .= substr($kata, 0, 1);
        }

        return strtoupper($hasil);
    }

    private static function miripSingkatan(string $input, string $target): bool
    {
        $panjang = strlen($input);

        if ($panjang < 2 || $panjang > 5 || str_contains($input, ' ')) {
            return false;
        }

        $posisi = 0;

        for ($i = 0; $i < strlen($target); $i++) {
            if ($target[$i] !== $input[$posisi]) {
                continue;
            }

            $posisi++;

            if ($posisi === $panjang) {
                return true;
            }
        }

        return false;
    }

    private static function daftar(): array
    {
        $kunciSumber = self::kunciSumber();

        if (self::$kunciSumber !== $kunciSumber) {
            self::$kunciSumber = $kunciSumber;
            self::$daftar = Jurusan::query()
                ->orderBy('nama')
                ->pluck('nama')
                ->map(fn ($nama): array => [
                    'nama' => self::rapikan((string) $nama),
                    'kunci' => self::kunci((string) $nama),
                    'singkatan' => self::singkatan((string) $nama),
                ])
                ->filter(fn (array $item): bool => $item['nama'] !== '')
                ->values()
                ->all();
        }

        return self::$daftar;
    }

    private static function kunciSumber(): string
    {
        $koneksi = (string) config('database.default');

        return spl_object_id(app()).'|'.$koneksi.'|'.(string) config('database.connections.'.$koneksi.'.database');
    }
}
