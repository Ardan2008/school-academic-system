<?php

namespace App\Services;

use App\Models\JadwalPelajaran;
use App\Models\MataPelajaran;
use App\Models\User;
use App\Support\Kelas;
use App\Support\Periode;
use Illuminate\Support\Collection;

class JadwalVisibilitasSiswaService
{
    private ?Collection $guruDiaturIds = null;

    private ?Collection $guruBelumDiaturIds = null;

    /** @var array<string, Collection<int, array{guru_id: int, mata_pelajaran_id: int}>> */
    private array $pasanganCache = [];

    /** @var array<int, string> */
    private array $namaGuruCache = [];

    /** @var array<int, string> */
    private array $namaMapelCache = [];

    public function __construct(
        private readonly PenugasanMengajarService $penugasan,
        private readonly JamBelajar $jamBelajar,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    public function tandaiSemua(array $items): array
    {
        $periode = Periode::periodeSekarang();
        $hariAktif = $this->jamBelajar->hariAktif();

        return array_map(
            fn (array $item): array => $this->tandai($item, $periode, $hariAktif),
            $items,
        );
    }

    public function penugasanSesuai(?int $guruId, int $mapelId, string $kelas, ?string $jurusan = null): bool
    {
        if ($this->guruDiaturIds()->isEmpty()) {
            return true;
        }

        if ($guruId === null || $guruId <= 0) {
            return true;
        }

        if ($this->guruBelumDiaturIds()->contains($guruId)) {
            return true;
        }

        return $this->pasanganUntukRombel($kelas, $jurusan)->contains(
            fn (array $item): bool => (int) $item['guru_id'] === $guruId
                && (int) $item['mata_pelajaran_id'] === $mapelId,
        );
    }

    public function alasanPenugasan(?int $guruId, int $mapelId, string $kelas, ?string $jurusan = null): string
    {
        if ($this->penugasanSesuai($guruId, $mapelId, $kelas, $jurusan)) {
            return '';
        }

        $rombel = Kelas::normalize($kelas).(trim((string) $jurusan) !== '' ? ' '.trim((string) $jurusan) : '');

        return 'Penugasan guru belum sesuai. Guru '.$this->namaGuru($guruId)
            .' belum memiliki penugasan mengajar '.$this->namaMapel($mapelId)
            .' untuk kelas '.$rombel.'. Periksa kembali penugasan mengajar pada menu Data Guru.';
    }

    /**
     * @param  array{tahun_ajaran: string, semester: string}  $periode
     * @param  array<int, string>  $hariAktif
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function tandai(array $item, array $periode, array $hariAktif): array
    {
        $status = (string) ($item['status_publish'] ?? $item['status'] ?? '');
        $kelas = Kelas::normalize((string) ($item['kelas'] ?? ''));
        $jurusan = trim((string) ($item['jurusan'] ?? ''));
        $guruId = (int) ($item['guru_id'] ?? 0);
        $guruId = $guruId > 0 ? $guruId : null;
        $mapelId = (int) ($item['mapel_id'] ?? 0);
        $alasan = null;

        if ($status !== JadwalPelajaran::STATUS_PUBLISHED) {
            $alasan = 'Jadwal belum diterbitkan.';
        } elseif ((string) ($item['tahun_ajaran'] ?? '') !== $periode['tahun_ajaran']
            || (string) ($item['semester'] ?? '') !== $periode['semester']) {
            $alasan = 'Periode bukan periode akademik aktif.';
        } elseif ($kelas === '') {
            $alasan = 'Kelas atau jurusan tidak sesuai.';
        } elseif (! $this->penugasanSesuai($guruId, $mapelId, $kelas, $jurusan)) {
            $alasan = $this->alasanPenugasan($guruId, $mapelId, $kelas, $jurusan);
        } elseif (! in_array((string) ($item['hari'] ?? ''), $hariAktif, true)) {
            $alasan = 'Hari tidak termasuk hari aktif.';
        }

        $item['tampil_siswa'] = $alasan === null;
        $item['label_tampil_siswa'] = $alasan === null ? 'Tampil di Siswa' : 'Belum Tampil';
        $item['alasan_tampil_siswa'] = $alasan ?? '';

        return $item;
    }

    private function guruDiaturIds(): Collection
    {
        return $this->guruDiaturIds ??= $this->penugasan->guruDiaturIds();
    }

    private function guruBelumDiaturIds(): Collection
    {
        return $this->guruBelumDiaturIds ??= $this->penugasan->guruBelumDiaturIds();
    }

    /**
     * @return Collection<int, array{guru_id: int, mata_pelajaran_id: int}>
     */
    private function pasanganUntukRombel(string $kelas, ?string $jurusan = null): Collection
    {
        $kunci = Kelas::normalize($kelas).'|'.trim((string) $jurusan);

        return $this->pasanganCache[$kunci] ??= $this->penugasan->pasanganUntukRombel($kelas, $jurusan);
    }

    private function namaGuru(?int $guruId): string
    {
        if ($guruId === null || $guruId <= 0) {
            return 'yang dipilih';
        }

        return $this->namaGuruCache[$guruId] ??= (string) (User::query()
            ->whereKey($guruId)
            ->value('name') ?? 'yang dipilih');
    }

    private function namaMapel(int $mapelId): string
    {
        if ($mapelId <= 0) {
            return 'mata pelajaran ini';
        }

        return $this->namaMapelCache[$mapelId] ??= (string) (MataPelajaran::query()
            ->whereKey($mapelId)
            ->value('nama') ?? 'mata pelajaran ini');
    }
}
