<?php

namespace App\Services;

use App\Models\MataPelajaran;
use App\Models\PenugasanMengajar;
use App\Models\User;
use App\Support\Kelas;
use App\Support\NamaJurusan;
use Illuminate\Support\Collection;

class PenugasanMengajarService
{
    public function sudahDiatur(User $guru): bool
    {
        return (bool) ($guru->penugasan_diatur ?? false);
    }

    public function guruDiaturIds(): Collection
    {
        return User::query()
            ->where('role', 'guru')
            ->where('penugasan_diatur', true)
            ->pluck('id')
            ->map(fn ($id) => (int) $id);
    }

    public function guruBelumDiaturIds(): Collection
    {
        return User::query()
            ->where('role', 'guru')
            ->where('penugasan_diatur', false)
            ->pluck('id')
            ->map(fn ($id) => (int) $id);
    }

    public function mapelTersedia(User $guru): Collection
    {
        $nama = collect(explode(',', (string) $guru->mata_pelajaran))
            ->map(fn (string $item) => trim($item))
            ->filter(fn (string $item) => $item !== '')
            ->unique(fn (string $item) => mb_strtolower($item))
            ->values();

        if ($nama->isEmpty()) {
            return collect();
        }

        return MataPelajaran::query()
            ->orderBy('nama')
            ->get()
            ->filter(fn (MataPelajaran $mapel) => $nama->contains(
                fn (string $item) => strcasecmp($item, trim((string) $mapel->nama)) === 0
            ))
            ->values();
    }

    public function mapelDiampu(User $guru): Collection
    {
        if ($this->sudahDiatur($guru)) {
            return $this->assignments($guru)
                ->map(fn (PenugasanMengajar $item) => $item->mataPelajaran)
                ->filter()
                ->unique('id')
                ->sortBy('nama', SORT_NATURAL | SORT_FLAG_CASE)
                ->values();
        }

        return $this->mapelTersedia($guru);
    }

    public function pasangan(User $guru): Collection
    {
        if (! $this->sudahDiatur($guru)) {
            return collect();
        }

        return $this->assignments($guru)
            ->filter(fn (PenugasanMengajar $item) => $item->kelas !== null)
            ->sortBy(fn (PenugasanMengajar $item) => mb_strtolower(trim((string) $item->kelas->jurusan).' '.Kelas::normalize((string) $item->kelas->kelas)))
            ->map(fn (PenugasanMengajar $item) => [
                'mata_pelajaran_id' => (int) $item->mata_pelajaran_id,
                'kelas' => Kelas::normalize((string) $item->kelas->kelas),
                'jurusan' => trim((string) $item->kelas->jurusan),
            ])
            ->values();
    }

    /**
     * Pasangan guru dan mata pelajaran yang benar-benar ditugaskan ke satu
     * rombel. Dipakai supaya data yang tampil di siswa mengikuti penugasan.
     *
     * @return Collection<int, array{guru_id: int, mata_pelajaran_id: int}>
     */
    public function pasanganUntukRombel(string $kelas, ?string $jurusan = null): Collection
    {
        $kelas = Kelas::normalize($kelas);
        $jurusan = trim((string) $jurusan);

        if ($kelas === '') {
            return collect();
        }

        return PenugasanMengajar::query()
            ->join('users', 'users.id', '=', 'penugasan_mengajar.guru_id')
            ->join('kelas', 'kelas.id', '=', 'penugasan_mengajar.kelas_id')
            ->where('users.penugasan_diatur', true)
            ->where('kelas.kelas', $kelas)
            ->when($jurusan !== '', function ($query) use ($jurusan): void {
                $kandidat = NamaJurusan::kandidat($jurusan);

                $query->where(function ($sub) use ($kandidat): void {
                    $sub->whereNull('kelas.jurusan')->orWhere('kelas.jurusan', '');

                    if ($kandidat !== []) {
                        $sub->orWhereIn('kelas.jurusan', $kandidat);
                    }
                });
            })
            ->get([
                'penugasan_mengajar.guru_id',
                'penugasan_mengajar.mata_pelajaran_id',
            ])
            ->map(fn (PenugasanMengajar $item) => [
                'guru_id' => (int) $item->guru_id,
                'mata_pelajaran_id' => (int) $item->mata_pelajaran_id,
            ])
            ->unique(fn (array $item) => $item['guru_id'].'|'.$item['mata_pelajaran_id'])
            ->values();
    }

    public function ringkasan(User $guru): Collection
    {
        if (! $this->sudahDiatur($guru)) {
            return collect();
        }

        return $this->assignments($guru)
            ->filter(fn (PenugasanMengajar $item) => $item->mataPelajaran !== null)
            ->groupBy('mata_pelajaran_id')
            ->map(fn (Collection $items, int $mapelId) => [
                'mata_pelajaran_id' => $mapelId,
                'nama' => (string) $items->first()->mataPelajaran->nama,
                'kode' => $items->first()->mataPelajaran->kode,
                'kelas_ids' => $items->pluck('kelas_id')->map(fn ($id) => (int) $id)->values()->all(),
            ])
            ->sortBy('nama', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    public function detailKelas(User $guru): Collection
    {
        if (! $this->sudahDiatur($guru)) {
            return collect();
        }

        return $this->assignments($guru)
            ->filter(fn (PenugasanMengajar $item) => $item->mataPelajaran !== null && $item->kelas !== null)
            ->sortBy(fn (PenugasanMengajar $item) => mb_strtolower((string) $item->mataPelajaran->nama.' '.(string) $item->kelas->jurusan.' '.Kelas::normalize((string) $item->kelas->kelas)))
            ->groupBy('mata_pelajaran_id')
            ->map(function (Collection $items, int $mapelId): array {
                $mapel = $items->first();

                return [
                    'mata_pelajaran_id' => $mapelId,
                    'nama' => (string) $mapel->mataPelajaran->nama,
                    'kode' => $mapel->mataPelajaran->kode,
                    'kelas' => $items
                        ->map(fn (PenugasanMengajar $item): array => [
                            'id' => (int) $item->kelas_id,
                            'nama' => Kelas::normalize((string) $item->kelas->kelas),
                            'jurusan' => trim((string) $item->kelas->jurusan),
                        ])
                        ->unique(fn (array $item): int => $item['id'])
                        ->values()
                        ->all(),
                ];
            })
            ->values();
    }

    /** Use eager-loaded teacher assignments when available to avoid per-row queries. */
    private function assignments(User $guru): Collection
    {
        if (! $guru->relationLoaded('penugasanMengajar')) {
            $guru->load('penugasanMengajar.mataPelajaran', 'penugasanMengajar.kelas');
        } else {
            $guru->loadMissing('penugasanMengajar.mataPelajaran', 'penugasanMengajar.kelas');
        }

        return $guru->penugasanMengajar;
    }
}
