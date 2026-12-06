<?php

namespace App\Services;

use App\Models\JadwalPelajaran;
use App\Models\JamBelajarKonfigurasi;
use App\Models\SesiJamBelajar;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class JamBelajar
{
    private ?Collection $semuaSesi = null;

    public function konfigurasi(): JamBelajarKonfigurasi
    {
        return JamBelajarKonfigurasi::query()->orderBy('id')->firstOrFail();
    }

    public function sesi(): Collection
    {
        if ($this->semuaSesi === null) {
            $this->semuaSesi = $this->konfigurasi()->sesi()->diurutkan()->get()->values();
            $nomorPelajaran = 0;

            $this->semuaSesi->each(function (SesiJamBelajar $sesi) use (&$nomorPelajaran): void {
                $sesi->nomor_pelajaran = $sesi->jenis === SesiJamBelajar::JENIS_PELAJARAN
                    ? ++$nomorPelajaran
                    : null;
            });
        }

        return $this->semuaSesi;
    }

    public function kosongkanCache(): void
    {
        $this->semuaSesi = null;
    }

    public function nomorPelajaran(?SesiJamBelajar $sesi): int
    {
        if ($sesi === null) {
            return 0;
        }

        $tersimpan = $this->sesi()->first(
            fn (SesiJamBelajar $item) => (int) $item->id === (int) $sesi->id
        );

        if ($tersimpan === null) {
            return (int) $sesi->urutan;
        }

        return (int) ($tersimpan->nomor_pelajaran ?? 0);
    }

    public function jumlahJadwalSesi(SesiJamBelajar $sesi): int
    {
        return JadwalPelajaran::query()->where('sesi_id', $sesi->id)->count();
    }

    /** @return Collection<string, int> */
    public function jumlahJadwalPerHari(): Collection
    {
        return JadwalPelajaran::query()
            ->selectRaw('hari, COUNT(*) AS jumlah')
            ->groupBy('hari')
            ->pluck('jumlah', 'hari')
            ->map(fn ($jumlah) => (int) $jumlah);
    }

    public function normalisasiHari(mixed $hari): array
    {
        if (! is_array($hari)) {
            return JamBelajarKonfigurasi::HARI_OPERASIONAL;
        }

        $dipilih = array_values(array_unique(array_map('strval', $hari)));
        $hasil = array_values(array_filter(
            JamBelajarKonfigurasi::HARI_OPERASIONAL,
            fn (string $nama) => in_array($nama, $dipilih, true)
        ));

        return $hasil === [] ? JamBelajarKonfigurasi::HARI_OPERASIONAL : $hasil;
    }

    public function hariAktif(?JamBelajarKonfigurasi $konfigurasi = null): array
    {
        return $this->normalisasiHari(($konfigurasi ?? $this->konfigurasi())->hari_aktif);
    }

    /** @return array{mulai: string, selesai: string}|null */
    public function rentang(string $hari, ?JamBelajarKonfigurasi $konfigurasi = null): ?array
    {
        return ($konfigurasi ?? $this->konfigurasi())->rentang($hari);
    }

    public function labelRentang(?string $hari, ?JamBelajarKonfigurasi $konfigurasi = null): ?string
    {
        $konfigurasi ??= $this->konfigurasi();

        if ($hari === null) {
            $rentang = $konfigurasi->rentangGrup(JamBelajarKonfigurasi::GRUP_SENIN_KAMIS);

            return $rentang['mulai'].'–'.$rentang['selesai'];
        }

        $rentang = $konfigurasi->rentang($hari);

        return $rentang === null ? null : $rentang['mulai'].'–'.$rentang['selesai'];
    }

    public function keteranganRentang(?string $hari, ?JamBelajarKonfigurasi $konfigurasi = null): string
    {
        $konfigurasi ??= $this->konfigurasi();

        if ($hari === null) {
            $jumat = $konfigurasi->rentangGrup(JamBelajarKonfigurasi::GRUP_JUMAT);

            return 'Senin–Kamis | Jumat hingga '.$jumat['selesai'];
        }

        return $konfigurasi->grupUntuk($hari) === null
            ? 'Hari tidak operasional'
            : 'Jam operasional '.$hari;
    }

    public function pesanKesalahanWaktu(
        string $hari,
        string $mulai,
        string $selesai,
        ?JamBelajarKonfigurasi $konfigurasi = null,
    ): ?string {
        $konfigurasi ??= $this->konfigurasi();
        $rentang = $konfigurasi->rentang($hari);

        if ($rentang === null) {
            return 'Jadwal hanya dapat dibuat pada hari Senin sampai Jumat.';
        }

        $mulai = substr($mulai, 0, 5);
        $selesai = substr($selesai, 0, 5);

        if ($mulai >= $selesai) {
            return 'Jam selesai jadwal harus lebih lambat dari jam mulai jadwal.';
        }

        if (! $this->dalamRentang($mulai, $selesai, $rentang['mulai'], $rentang['selesai'])) {
            return 'Jadwal '.$hari.' harus berada di dalam jam operasional '
                .$rentang['mulai'].'–'.$rentang['selesai'].'.';
        }

        return null;
    }

    public function opsiPelajaran(): Collection
    {
        return $this->konfigurasi()
            ->sesi()
            ->pelajaran()
            ->diurutkan()
            ->get()
            ->map(fn (SesiJamBelajar $sesi) => [
                'id' => $sesi->id,
                'nama' => $sesi->nama,
                'nomor' => $this->nomorPelajaran($sesi),
                'label' => $sesi->nama.' ('.$sesi->waktuLabel().')',
                'mulai' => substr((string) $sesi->jam_mulai, 0, 5),
                'selesai' => substr((string) $sesi->jam_selesai, 0, 5),
            ])
            ->values();
    }

    public function dataAdmin(): array
    {
        $konfigurasi = $this->konfigurasi();

        return [
            'konfigurasi' => [
                'id' => $konfigurasi->id,
                'jam_masuk' => $konfigurasi->jamMasukLabel(),
                'jam_selesai' => $konfigurasi->jamSelesaiLabel(),
                'jam_masuk_senin_kamis' => substr((string) $konfigurasi->jam_masuk_senin_kamis, 0, 5),
                'jam_selesai_senin_kamis' => substr((string) $konfigurasi->jam_selesai_senin_kamis, 0, 5),
                'jam_masuk_jumat' => substr((string) $konfigurasi->jam_masuk_jumat, 0, 5),
                'jam_selesai_jumat' => substr((string) $konfigurasi->jam_selesai_jumat, 0, 5),
                'rentang' => $konfigurasi->rentangSemua(),
                'keterangan' => $konfigurasi->keterangan,
                'hari_aktif' => $this->hariAktif($konfigurasi),
                'jadwal_per_hari' => $this->jumlahJadwalPerHari(),
            ],
            'sesi' => $this->sesi()->map(fn (SesiJamBelajar $sesi) => [
                'id' => $sesi->id,
                'nama' => $sesi->nama,
                'jenis' => $sesi->jenis,
                'jenis_label' => $sesi->jenisLabel(),
                'urutan' => $sesi->urutan,
                'nomor_pelajaran' => (int) ($sesi->nomor_pelajaran ?? 0),
                'jumlah_jadwal' => $this->jumlahJadwalSesi($sesi),
                'jam_mulai' => substr((string) $sesi->jam_mulai, 0, 5),
                'jam_selesai' => substr((string) $sesi->jam_selesai, 0, 5),
                'waktu' => $sesi->waktuLabel(),
            ])->values()->all(),
        ];
    }

    public function dalamRentang(
        string $mulai,
        string $selesai,
        ?string $batasMulai = null,
        ?string $batasSelesai = null,
        ?string $hari = null,
    ): bool {
        $konfigurasi = null;

        if ($batasMulai === null || $batasSelesai === null) {
            $konfigurasi = $this->konfigurasi();

            if ($hari !== null) {
                $rentang = $konfigurasi->rentang($hari);

                if ($rentang === null) {
                    return false;
                }

                $batasMulai = $rentang['mulai'];
                $batasSelesai = $rentang['selesai'];
            } else {
                $batasMulai ??= $konfigurasi->jamMasukLabel();
                $batasSelesai ??= $konfigurasi->jamSelesaiLabel();
            }
        }

        $mulai = substr($mulai, 0, 5);
        $selesai = substr($selesai, 0, 5);
        $batasMulai = substr((string) $batasMulai, 0, 5);
        $batasSelesai = substr((string) $batasSelesai, 0, 5);

        return $mulai < $selesai
            && $mulai >= $batasMulai
            && $selesai <= $batasSelesai;
    }

    public function sesiDiLuarRentang(
        ?string $batasMulai = null,
        ?string $batasSelesai = null,
        ?JamBelajarKonfigurasi $konfigurasi = null,
    ): Collection {
        $konfigurasi ??= $this->konfigurasi();
        $rentang = $batasMulai !== null && $batasSelesai !== null
            ? [[
                'grup' => null,
                'hari' => [],
                'mulai' => $batasMulai,
                'selesai' => $batasSelesai,
            ]]
            : $konfigurasi->rentangSemua();

        return $this->sesi()
            ->filter(function (SesiJamBelajar $sesi) use ($rentang): bool {
                $mulai = (string) $sesi->jam_mulai;
                $selesai = (string) $sesi->jam_selesai;

                return ! collect($rentang)->contains(
                    fn (array $item) => $this->dalamRentang(
                        $mulai,
                        $selesai,
                        $item['mulai'],
                        $item['selesai']
                    )
                );
            })
            ->values();
    }

    public function jadwalDiLuarRentang(
        ?string $batasMulai = null,
        ?string $batasSelesai = null,
        ?JamBelajarKonfigurasi $konfigurasi = null,
    ): Collection {
        $konfigurasi ??= $this->konfigurasi();
        $eksplisit = $batasMulai !== null && $batasSelesai !== null;

        return JadwalPelajaran::query()
            ->with('sesi')
            ->get()
            ->filter(function (JadwalPelajaran $jadwal) use (
                $konfigurasi,
                $eksplisit,
                $batasMulai,
                $batasSelesai
            ): bool {
                $waktu = $jadwal->infoWaktu($konfigurasi);

                if ($eksplisit) {
                    return ! $this->dalamRentang(
                        $waktu['mulai'],
                        $waktu['selesai'],
                        (string) $batasMulai,
                        (string) $batasSelesai
                    );
                }

                $rentang = $konfigurasi->rentang((string) $jadwal->hari);

                return $rentang === null
                    || ! $this->dalamRentang(
                        $waktu['mulai'],
                        $waktu['selesai'],
                        $rentang['mulai'],
                        $rentang['selesai']
                    );
            })
            ->values();
    }

    /** @param array<string, array{mulai: string, selesai: string}> $rentangBaru */
    public function sesiDiLuarRentangBaru(array $rentangBaru): Collection
    {
        return $this->sesi()
            ->filter(function (SesiJamBelajar $sesi) use ($rentangBaru): bool {
                $mulai = (string) $sesi->jam_mulai;
                $selesai = (string) $sesi->jam_selesai;

                return ! collect($rentangBaru)->contains(
                    fn (array $rentang) => $this->dalamRentang(
                        $mulai,
                        $selesai,
                        $rentang['mulai'],
                        $rentang['selesai']
                    )
                );
            })
            ->values();
    }

    /** @param array<string, array{mulai: string, selesai: string}> $rentangBaru */
    public function jadwalDiLuarRentangBaru(array $rentangBaru): Collection
    {
        $konfigurasi = $this->konfigurasi();

        return JadwalPelajaran::query()
            ->with('sesi')
            ->get()
            ->filter(function (JadwalPelajaran $jadwal) use ($konfigurasi, $rentangBaru): bool {
                $grup = $konfigurasi->grupUntuk((string) $jadwal->hari);

                if ($grup === null || ! isset($rentangBaru[$grup])) {
                    return true;
                }

                $waktu = $jadwal->infoWaktu($konfigurasi);
                $rentang = $rentangBaru[$grup];

                return ! $this->dalamRentang(
                    $waktu['mulai'],
                    $waktu['selesai'],
                    $rentang['mulai'],
                    $rentang['selesai']
                );
            })
            ->values();
    }

    public function susunUlangUrutan(
        JamBelajarKonfigurasi $konfigurasi,
        ?int $sesiId = null,
        ?int $urutanDiinginkan = null,
    ): void {
        $this->kosongkanCache();

        $daftar = $this->sesi()
            ->map(function (SesiJamBelajar $sesi) use ($sesiId, $urutanDiinginkan): SesiJamBelajar {
                if ($sesiId !== null && (int) $sesi->id === $sesiId && $urutanDiinginkan !== null) {
                    $sesi->urutan = $urutanDiinginkan;
                }

                return $sesi;
            })
            ->sortBy('jam_mulai')
            ->sortBy('urutan')
            ->values();

        if ($daftar->count() > 55) {
            throw new \RuntimeException('Jumlah sesi terlalu banyak untuk disusun ulang otomatis.');
        }

        DB::transaction(function () use ($daftar, $konfigurasi): void {
            DB::table('sesi_jam_belajar')
                ->where('jam_belajar_konfigurasi_id', $konfigurasi->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            DB::table('sesi_jam_belajar')
                ->where('jam_belajar_konfigurasi_id', $konfigurasi->id)
                ->update(['urutan' => DB::raw('urutan + 100')]);

            foreach ($daftar as $indeks => $sesi) {
                DB::table('sesi_jam_belajar')
                    ->where('id', $sesi->id)
                    ->update(['urutan' => $indeks + 1]);
            }
        });

        $this->kosongkanCache();
    }

    public function bentrok(
        JamBelajarKonfigurasi $konfigurasi,
        string $mulai,
        string $selesai,
        ?int $kecualiId = null,
    ): ?SesiJamBelajar {
        return SesiJamBelajar::query()
            ->where('jam_belajar_konfigurasi_id', $konfigurasi->id)
            ->when($kecualiId !== null, fn ($query) => $query->whereKeyNot($kecualiId))
            ->where('jam_mulai', '<', substr($selesai, 0, 5))
            ->where('jam_selesai', '>', substr($mulai, 0, 5))
            ->orderBy('jam_mulai')
            ->first();
    }
}
