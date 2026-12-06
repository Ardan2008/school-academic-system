<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\JadwalPelajaran;
use App\Models\JamBelajarKonfigurasi;
use App\Models\SesiJamBelajar;
use App\Models\Ruangan;
use App\Models\User;
use App\Support\Kelas;
use App\Support\NamaJurusan;
use App\Support\PerbandinganData;
use App\Support\StrukturKelas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Analisis jadwal khusus Guru.
 *
 * Seluruh perhitungan (statistik, status, bentrok, saran sesi kosong, dan
 * riwayat penyesuaian) berasal dari database. Service ini sengaja tidak
 * mengubah skema tabel: riwayat disimpan di activity_logs yang sudah ada.
 */
class JadwalGuruService
{
    private const RIWAYAT_PREFIX = 'JADWAL_REVISI_V1|';

    private const WARNA_JURUSAN = [
        'RPL' => ['bg' => '#E8F1FF', 'text' => '#1B4F9E'],
        'TKJ' => ['bg' => '#DCF4EE', 'text' => '#0B6554'],
    ];

    public function __construct(
        private readonly JamBelajar $jamBelajar,
        private readonly ActivityLogger $logger,
    ) {}

    /**
     * @param  array{tahun_ajaran: string, semester: string}  $periode
     * @return array<string, mixed>
     */
    public function analisis(
        User $guru,
        array $periode,
        ?JamBelajarKonfigurasi $konfigurasi = null,
        bool $hanyaPublished = true,
    ): array {
        $konfigurasi ??= $this->jamBelajar->konfigurasi();
        $semua = $this->queryJadwal($periode, $hanyaPublished)->get();
        $milik = $this->urutanJadwal($semua->where('guru_id', $guru->id), $konfigurasi);

        return $this->bangunAnalisis($milik, $semua, $konfigurasi, $guru);
    }

    /**
     * Analisis seluruh jadwal sekolah untuk halaman Admin. Pakai source data
     * dan perhitungan yang sama persis dengan analisis Guru.
     *
     * @param  array{tahun_ajaran: string, semester: string}  $periode
     * @return array<string, mixed>
     */
    public function analisisSemua(
        array $periode,
        ?JamBelajarKonfigurasi $konfigurasi = null,
        string $rombel = '',
    ): array {
        $konfigurasi ??= $this->jamBelajar->konfigurasi();
        $semua = $this->queryJadwal($periode)->get();
        $milik = $rombel === ''
            ? $semua
            : $semua->filter(fn (JadwalPelajaran $item): bool => $this->kunciRombel($item) === $rombel)->values();
        $milikUrut = $this->urutanJadwal($milik, $konfigurasi);

        return $this->bangunAnalisis($milikUrut, $semua, $konfigurasi);
    }

    private function kunciRombel(JadwalPelajaran $jadwal): string
    {
        return Kelas::normalize((string) $jadwal->kelas).'|'.trim((string) $jadwal->jurusan);
    }

    /**
     * @param  array{tahun_ajaran: string, semester: string}  $periode
     */
    private function queryJadwal(array $periode, bool $hanyaPublished = false): Builder
    {
        return JadwalPelajaran::query()
            ->with(['mataPelajaran', 'sesi', 'guru'])
            ->where('tahun_ajaran', $periode['tahun_ajaran'])
            ->where('semester', $periode['semester'])
            ->when($hanyaPublished, fn (Builder $query) => $query->published());
    }

    private function urutanJadwal(Collection $jadwal, JamBelajarKonfigurasi $konfigurasi): Collection
    {
        return $jadwal
            ->sort(function (JadwalPelajaran $a, JadwalPelajaran $b) use ($konfigurasi): int {
                $urutanHari = array_search($a->hari, JadwalPelajaran::HARI, true) <=> array_search($b->hari, JadwalPelajaran::HARI, true);

                if ($urutanHari !== 0) {
                    return $urutanHari;
                }

                $awal = $this->waktu($a, $konfigurasi)['mulai'] <=> $this->waktu($b, $konfigurasi)['mulai'];

                return $awal !== 0 ? $awal : StrukturKelas::bandingkanKelas((string) $a->kelas, (string) $b->kelas);
            })
            ->values();
    }

    /**
     * @param  Collection<int, JadwalPelajaran>  $milik
     * @param  Collection<int, JadwalPelajaran>  $semua
     * @return array<string, mixed>
     */
    private function bangunAnalisis(
        Collection $milik,
        Collection $semua,
        JamBelajarKonfigurasi $konfigurasi,
        ?User $guru = null,
    ): array {
        $hariAktif = $this->jamBelajar->hariAktif($konfigurasi);

        $sesiPelajaran = $this->jamBelajar->opsiPelajaran()
            ->map(fn (array $sesi) => [
                'mulai' => $sesi['mulai'],
                'selesai' => $sesi['selesai'],
            ])
            ->values();

        $items = $milik
            ->map(fn (JadwalPelajaran $item) => $this->itemData($item, $semua, $konfigurasi, $guru))
            ->map(function (array $item) use ($sesiPelajaran): array {
                $item['di_luar_sesi'] = ! $sesiPelajaran->contains(
                    fn (array $sesi) => $item['mulai'] >= $sesi['mulai']
                        && $item['selesai'] <= $sesi['selesai']
                );

                return $item;
            })
            ->values();
        $bentrok = $this->grupBentrok($milik, $items, $semua, $konfigurasi);
        $bentrokIds = $items->where('bentrok', true)->pluck('id')->unique();

        $items = $items->map(function (array $item) use ($bentrokIds): array {
            if ($bentrokIds->contains($item['id'])) {
                $item['status'] = 'bentrok';
                $item['status_label'] = 'Bentrok';
            } elseif ($item['di_luar_sesi'] ?? false) {
                $item['status'] = 'luar';
                $item['status_label'] = 'Di luar sesi';
            }

            return $item;
        })->values();

        $perHari = collect($hariAktif)
            ->mapWithKeys(fn (string $hari) => [
                $hari => $items->where('hari', $hari)->values()->all(),
            ]);

        $saran = $items
            ->where('perlu_disesuaikan', true)
            ->map(fn (array $item) => [
                'id' => $item['id'],
                'guru_id' => $item['guru_id'],
                'guru' => $item['guru'],
                'hari' => $item['hari'],
                'kelas' => $item['kelas'].($item['jurusan'] !== '' ? ' '.$item['jurusan'] : ''),
                'mapel' => $item['mapel'],
                'sesi_nomor' => $item['sesi_nomor'],
                'sesi_label' => $item['sesi_label'],
                'lama' => $item['tersimpan'],
                'baru' => $item['label'],
                'sesi_id' => $item['sesi_id'],
            ])
            ->values()
            ->all();

        return [
            'items' => $items->all(),
            'perHari' => $perHari->all(),
            'saran' => $saran,
            'bentrok' => $bentrok->all(),
            'perlu' => $items->where('perlu_disesuaikan', true)->values()->all(),
            'bentrokJumlah' => $bentrokIds->count(),
            'catatan' => $items
                ->flatMap(fn (array $item) => array_merge($item['catatan'], $item['konflik']))
                ->filter()
                ->unique()
                ->values()
                ->all(),
            'statistik' => [
                'total' => $items->count(),
                'kelas' => $items->pluck('rombel_key')->unique()->count(),
                'mapel' => $items->pluck('mapel_id')->filter()->unique()->count(),
            ],
            'riwayat' => $guru === null ? $this->riwayatSemua() : $this->riwayat($guru),
        ];
    }

    /**
     * Cek bentrok langsung untuk form tambah/ubah. Tidak menulis database.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    /**
     * Evaluasi bentrok guru, ruangan, dan kelas untuk satu usulan slot jadwal.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function cekBentrok(array $data, ?User $guru, int|array|null $kecualiId = null): array
    {
        $periode = data_get($data, 'periode', []);
        $hari = (string) ($data['hari'] ?? '');
        $mulai = substr((string) ($data['jam_mulai'] ?? ''), 0, 5);
        $selesai = substr((string) ($data['jam_selesai'] ?? ''), 0, 5);
        [$kelas, $jurusan] = $this->rombel((string) ($data['rombel'] ?? ''));
        $ruang = trim((string) ($data['ruang'] ?? ''));
        $roomId = (int) ($data['room_id'] ?? 0);
        $ruanganAktif = null;
        $ruanganStatus = 'idle'; // 'idle' | 'success' | 'conflict' | 'invalid'
        $ruanganPesanError = null;
        $ruanganKodeEfektif = $ruang;

        if ($roomId > 0) {
            $ruanganAktif = Ruangan::query()->find($roomId);
            if ($ruanganAktif === null) {
                $ruanganStatus = 'invalid';
                $ruanganPesanError = 'Ruangan yang dipilih tidak ditemukan di Data Ruangan.';
            } elseif ($ruanganAktif->status !== 'Aktif') {
                $ruanganStatus = 'invalid';
                $ruanganKodeEfektif = $ruanganAktif->kode;
                $ruanganPesanError = "Ruangan {$ruanganAktif->kode} berstatus Nonaktif dan tidak dapat digunakan. Pilih ruangan aktif yang tersedia.";
            } else {
                $ruanganKodeEfektif = $ruanganAktif->kode;
            }
        } elseif ($ruang !== '') {
            $ruanganAktif = Ruangan::query()
                ->whereRaw('LOWER(kode) = ?', [mb_strtolower($ruang)])
                ->first();
            if ($ruanganAktif !== null && $ruanganAktif->status !== 'Aktif') {
                $ruanganStatus = 'invalid';
                $ruanganKodeEfektif = $ruanganAktif->kode;
                $ruanganPesanError = "Ruangan {$ruanganAktif->kode} berstatus Nonaktif dan tidak dapat digunakan. Pilih ruangan aktif yang tersedia.";
            }
        }

        $query = JadwalPelajaran::query()
            ->with(['mataPelajaran', 'sesi', 'guru'])
            ->where('tahun_ajaran', $periode['tahun_ajaran'] ?? '')
            ->where('semester', $periode['semester'] ?? '')
            ->where('hari', $hari)
            ->when($kecualiId !== null, function ($query) use ($kecualiId): void {
                $query->whereNotIn('id', is_array($kecualiId) ? $kecualiId : [$kecualiId]);
            });

        $calon = $query->get();
        $konfigurasi = $this->jamBelajar->konfigurasi();

        $guruBentrok = $guru === null
            ? collect()
            : $calon->filter(function (JadwalPelajaran $item) use ($guru, $konfigurasi, $mulai, $selesai): bool {
                return (int) $item->guru_id === (int) $guru->id
                    && $this->beririsan($this->waktu($item, $konfigurasi), $mulai, $selesai);
            })->values();

        $ruanganDipilih = $roomId > 0 || $ruang !== '';
        $ruangBentrok = (! $ruanganDipilih || $ruanganStatus === 'invalid')
            ? collect()
            : $calon->filter(function (JadwalPelajaran $item) use ($konfigurasi, $roomId, $ruanganKodeEfektif, $ruanganAktif, $mulai, $selesai): bool {
                $targetRoomId = $roomId > 0 ? $roomId : (int) ($ruanganAktif?->id ?? 0);
                $ruangSama = $targetRoomId > 0
                    ? ((int) $item->room_id === $targetRoomId || ($item->room_id === null && strcasecmp(trim((string) $item->ruang), $ruanganKodeEfektif) === 0))
                    : ($item->room_id === null && strcasecmp(trim((string) $item->ruang), $ruanganKodeEfektif) === 0);

                return $ruangSama
                    && $this->beririsan($this->waktu($item, $konfigurasi), $mulai, $selesai);
            })->values();

        $kelasBentrok = $calon->filter(function (JadwalPelajaran $item) use ($konfigurasi, $kelas, $jurusan, $mulai, $selesai): bool {
            if (Str::upper(Kelas::normalize((string) $item->kelas)) !== Str::upper($kelas)) {
                return false;
            }

            $jurusanItem = trim((string) $item->jurusan);

            return ($jurusan === '' || $jurusanItem === '' || $jurusanItem === $jurusan)
                && $this->beririsan($this->waktu($item, $konfigurasi), $mulai, $selesai);
        })->values();

        if ($ruanganStatus !== 'invalid') {
            if (! $ruanganDipilih) {
                $ruanganStatus = 'idle';
            } elseif ($ruangBentrok->isNotEmpty()) {
                $ruanganStatus = 'conflict';
            } else {
                $ruanganStatus = 'success';
            }
        }

        $pemeriksaan = [
            [
                'key' => 'guru',
                'label' => 'Guru bebas',
                'aman' => $guruBentrok->isEmpty(),
                'status' => $guruBentrok->isEmpty() ? 'success' : 'conflict',
                'status_label' => $guruBentrok->isEmpty() ? 'Bebas' : 'Bentrok',
            ],
            [
                'key' => 'ruang',
                'label' => match ($ruanganStatus) {
                    'idle' => 'Ruangan belum dipilih',
                    'invalid' => 'Ruangan nonaktif / tidak valid',
                    'conflict' => 'Ruangan bentrok',
                    default => 'Ruang kosong',
                },
                'aman' => match ($ruanganStatus) {
                    'idle' => null,
                    'success' => true,
                    default => false,
                },
                'status' => $ruanganStatus,
                'status_label' => match ($ruanganStatus) {
                    'idle' => 'Belum dipilih',
                    'invalid' => 'Tidak valid',
                    'conflict' => 'Bentrok',
                    default => 'Tersedia',
                },
            ],
            [
                'key' => 'kelas',
                'label' => 'Kelas tidak punya pelajaran lain',
                'aman' => $kelasBentrok->isEmpty(),
                'status' => $kelasBentrok->isEmpty() ? 'success' : 'conflict',
                'status_label' => $kelasBentrok->isEmpty() ? 'Aman' : 'Bentrok',
            ],
        ];

        $aman = collect($pemeriksaan)->every(fn (array $item) => $item['aman'] !== false);
        $sesiLabel = (string) ($data['sesi_label'] ?? '');
        $durasi = $this->durasi($mulai, $selesai);
        $detailKonflik = $this->detailKonflikCek($guruBentrok, $ruangBentrok, $kelasBentrok, $konfigurasi);

        if ($ruanganPesanError !== null) {
            $detailKonflik[] = [
                'jenis' => 'ruang',
                'judul' => $ruanganAktif === null ? 'Ruangan Tidak Ditemukan' : 'Ruangan Nonaktif',
                'pesan' => $ruanganPesanError,
                'jadwal' => null,
            ];
        }

        $rekomendasi = $aman ? [] : $this->rekomendasiCekBentrok(
            $periode,
            $hari,
            $mulai,
            $selesai,
            $guru,
            $kelas,
            $jurusan,
            $ruanganKodeEfektif,
            $kecualiId,
            $konfigurasi,
            $guruBentrok->isNotEmpty(),
            $kelasBentrok->isNotEmpty(),
            $ruangBentrok->isNotEmpty() || $ruanganStatus === 'invalid',
            $ruanganStatus === 'invalid',
        );

        $pesan = match (true) {
            ! $aman && $ruanganPesanError !== null && count($detailKonflik) === 1 => $ruanganPesanError,
            ! $aman => $this->ringkasanPesanKonflik($detailKonflik),
            ! $ruanganDipilih => 'Guru dan kelas aman. Pilih ruangan aktif jika jadwal menggunakan ruangan.',
            default => 'Tidak ada bentrok. Jadwal siap disimpan.',
        };

        return [
            'aman' => $aman,
            'ruangan_belum_dipilih' => ! $ruanganDipilih,
            'ruangan_status' => $ruanganStatus,
            'ringkasan' => trim($hari.' · '.$sesiLabel.' · '.$mulai.'–'.$selesai.' · '.$durasi, ' ·'),
            'pemeriksaan' => $pemeriksaan,
            'konflik' => $detailKonflik,
            'rekomendasi' => $rekomendasi,
            'pesan' => $pesan,
        ];
    }

    /**
     * Ambil daftar seluruh master ruangan beserta ketersediaannya pada slot hari & waktu tertentu.
     *
     * @param  array{tahun_ajaran?: string, semester?: string}  $periode
     * @return array<int, array<string, mixed>>
     */
    public function ruanganUntukSlot(
        array $periode,
        string $hari,
        string $mulai,
        string $selesai,
        int|array|null $kecualiId = null,
        ?int $roomIdTerpilih = null,
    ): array {
        $master = Ruangan::query()
            ->orderBy('kode')
            ->get(['id', 'kode', 'status']);

        $slotLengkap = $hari !== '' && $mulai !== '' && $selesai !== '';
        $jadwalBentrok = collect();

        if ($slotLengkap) {
            $konfigurasi = $this->jamBelajar->konfigurasi();
            $jadwalBentrok = JadwalPelajaran::query()
                ->with(['mataPelajaran', 'guru'])
                ->where('tahun_ajaran', $periode['tahun_ajaran'] ?? '')
                ->where('semester', $periode['semester'] ?? '')
                ->where('hari', $hari)
                ->when($kecualiId !== null, function ($query) use ($kecualiId): void {
                    $query->whereNotIn('id', is_array($kecualiId) ? $kecualiId : [$kecualiId]);
                })
                ->get()
                ->filter(fn (JadwalPelajaran $item): bool => $this->beririsan($this->waktu($item, $konfigurasi), $mulai, $selesai))
                ->values();
        }

        return $master->map(function (Ruangan $ruangan) use ($jadwalBentrok, $slotLengkap, $roomIdTerpilih): array {
            $bentrokItem = $slotLengkap
                ? $jadwalBentrok->first(function (JadwalPelajaran $item) use ($ruangan): bool {
                    return (int) $item->room_id === (int) $ruangan->id
                        || ($item->room_id === null && strcasecmp(trim((string) $item->ruang), $ruangan->kode) === 0);
                })
                : null;

            $nonaktif = $ruangan->status !== 'Aktif';
            $bentrok = $bentrokItem !== null;
            $statusKetersediaan = match (true) {
                $nonaktif => 'nonaktif',
                $bentrok => 'bentrok',
                default => 'tersedia',
            };

            $konflikRingkas = $bentrokItem === null
                ? ''
                : trim((string) $bentrokItem->kelas.' '.(string) $bentrokItem->jurusan).' · '.($bentrokItem->mataPelajaran?->nama ?? 'Pelajaran');

            return [
                'id' => (int) $ruangan->id,
                'kode' => $ruangan->kode,
                'status' => $ruangan->status,
                'tersedia' => ! $nonaktif && ! $bentrok,
                'bentrok' => $bentrok,
                'status_ketersediaan' => $statusKetersediaan,
                'dipilih_saat_ini' => $roomIdTerpilih !== null && (int) $ruangan->id === $roomIdTerpilih,
                'konflik_ringkas' => $konflikRingkas,
            ];
        })->values()->all();
    }

    /** @return Collection<int, JadwalPelajaran> */
    public function bentrokPerubahanSesi(SesiJamBelajar $sesi, string $mulai, string $selesai): Collection
    {
        $nomor = $this->jamBelajar->nomorPelajaran($sesi);

        $jadwalSesi = JadwalPelajaran::query()
            ->where('sesi_id', $sesi->id)
            ->with('guru')
            ->get();
        $kecuali = $jadwalSesi->modelKeys();

        return $jadwalSesi
            ->filter(function (JadwalPelajaran $jadwal) use ($mulai, $selesai, $nomor, $kecuali): bool {
                $cek = $this->cekBentrok([
                    'periode' => [
                        'tahun_ajaran' => $jadwal->tahun_ajaran,
                        'semester' => $jadwal->semester,
                    ],
                    'hari' => (string) $jadwal->hari,
                    'jam_mulai' => $mulai,
                    'jam_selesai' => $selesai,
                    'rombel' => $jadwal->kelas.'|'.$jadwal->jurusan,
                    'ruang' => (string) $jadwal->ruang,
                    'room_id' => $jadwal->room_id,
                    'sesi_label' => 'Sesi '.$nomor,
                ], $jadwal->guru, $kecuali);

                return ! $cek['aman'];
            })
            ->values();
    }

    /**
     * Detail konflik yang melibatkan satu jadwal beserta seluruh alternatif
     * penempatan untuk setiap jadwal yang terlibat.
     *
     * @param  array{tahun_ajaran: string, semester: string}  $periode
     * @return array{grup: array<string, mixed>, alternatif: array<int, array<string, mixed>>}|null
     */
    public function detailBentrok(int $jadwalId, array $periode): ?array
    {
        $konfigurasi = $this->jamBelajar->konfigurasi();
        $semua = $this->queryJadwal($periode)->get();
        $jadwal = $semua->firstWhere('id', $jadwalId);

        if ($jadwal === null) {
            return null;
        }

        $items = $this->urutanJadwal($semua, $konfigurasi)
            ->map(fn (JadwalPelajaran $item): array => $this->itemData($item, $semua, $konfigurasi));
        $grup = $this->grupBentrok($semua, $items, $semua, $konfigurasi)
            ->first(fn (array $item): bool => collect($item['items'])
                ->contains(fn (array $jadwalItem): bool => (int) $jadwalItem['id'] === $jadwalId));

        if ($grup === null) {
            return null;
        }

        $alternatif = collect($grup['items'])
            ->map(function (array $item) use ($semua, $konfigurasi): array {
                $model = $semua->firstWhere('id', $item['id']);

                return [
                    'id' => (int) $item['id'],
                    'guru' => (string) $item['guru'],
                    'mapel' => (string) $item['mapel'],
                    'kelas' => (string) $item['kelas'].($item['jurusan'] !== '' ? ' '.$item['jurusan'] : ''),
                    'ruang' => (string) $item['ruang'],
                    'hari' => (string) $item['hari'],
                    'sesi_label' => (string) $item['sesi_label'],
                    'jam' => (string) $item['label'],
                    'opsi' => $model === null ? [] : $this->alternatifPenempatan($model, $semua, $konfigurasi),
                ];
            })
            ->values()
            ->all();

        return ['grup' => $grup, 'alternatif' => $alternatif];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function alternatifPenempatan(
        JadwalPelajaran $jadwal,
        Collection $semua,
        JamBelajarKonfigurasi $konfigurasi,
    ): array {
        $ruang = trim((string) $jadwal->ruang);
        $hasil = [];

        foreach ($this->jamBelajar->hariAktif($konfigurasi) as $hari) {
            foreach ($this->jamBelajar->opsiPelajaran() as $sesi) {
                if ($hari === $jadwal->hari && (int) $sesi['id'] === (int) $jadwal->sesi_id) {
                    continue;
                }

                $mulai = (string) $sesi['mulai'];
                $selesai = (string) $sesi['selesai'];
                $evaluasi = $this->evaluasiSlot($semua, $jadwal, $hari, $mulai, $selesai, $konfigurasi);

                if (! $evaluasi['aman']) {
                    continue;
                }

                $hasil[] = [
                    'hari' => $hari,
                    'sesi_id' => (int) $sesi['id'],
                    'sesi_label' => 'Sesi '.(int) $sesi['nomor'].' · '.$sesi['nama'],
                    'jam' => $mulai.'–'.$selesai,
                    'ruang' => $ruang !== '' ? $ruang : '-',
                    'tersedia' => true,
                    'status_label' => 'Tersedia',
                    'keterangan' => 'Guru, kelas, dan ruangan tersedia pada waktu ini.',
                ];
            }
        }

        return $hasil;
    }

    /**
     * Pratinjau pemindahan tanpa menulis database.
     *
     * @param  array{tahun_ajaran: string, semester: string}  $periode
     * @return array<string, mixed>
     */
    public function pratinjauPemindahan(int $jadwalId, string $hari, int $sesiId, array $periode): array
    {
        $konfigurasi = $this->jamBelajar->konfigurasi();
        $semua = $this->queryJadwal($periode)->get();
        $jadwal = $semua->firstWhere('id', $jadwalId);

        if ($jadwal === null) {
            abort(404);
        }

        return $this->evaluasiPemindahan(
            $semua,
            $jadwal,
            $hari,
            SesiJamBelajar::query()->find($sesiId),
            $konfigurasi,
        );
    }

    /**
     * Simpan pemindahan setelah validasi ulang di dalam satu transaksi.
     *
     * @param  array{tahun_ajaran: string, semester: string}  $periode
     * @return array<string, mixed>
     */
    public function pindahkanJadwalBentrok(
        int $jadwalId,
        string $hari,
        int $sesiId,
        array $periode,
        User $actor,
    ): array {
        return DB::transaction(function () use ($jadwalId, $hari, $sesiId, $periode, $actor): array {
            $konfigurasi = $this->jamBelajar->konfigurasi();

            JadwalPelajaran::query()
                ->where('tahun_ajaran', $periode['tahun_ajaran'])
                ->where('semester', $periode['semester'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            $semua = $this->queryJadwal($periode)->get();
            $jadwal = $semua->firstWhere('id', $jadwalId);
            $sesi = SesiJamBelajar::query()->find($sesiId);

            if ($jadwal === null) {
                abort(404);
            }

            $pratinjau = $this->evaluasiPemindahan($semua, $jadwal, $hari, $sesi, $konfigurasi);

            if (! $pratinjau['aman']) {
                throw ValidationException::withMessages(['hari' => $pratinjau['pesan']]);
            }

            $target = [
                'hari' => $hari,
                'sesi_id' => (int) $sesi->id,
                'jam_mulai' => $pratinjau['sesudah']['mulai'],
                'jam_selesai' => $pratinjau['sesudah']['selesai'],
            ];
            $adaPerubahan = ! PerbandinganData::identik($jadwal, $target);

            $sebelum = [
                'id' => (int) $jadwal->id,
                'hari' => (string) $jadwal->hari,
                'sesi_id' => $jadwal->sesi_id === null ? null : (int) $jadwal->sesi_id,
                'jam_mulai' => substr((string) $jadwal->jam_mulai, 0, 5),
                'jam_selesai' => substr((string) $jadwal->jam_selesai, 0, 5),
            ];

            if ($adaPerubahan) {
                $jadwal->update($target);
            }

            $semuaBaru = $semua->map(function (JadwalPelajaran $item) use ($jadwal, $jadwalId): JadwalPelajaran {
                return (int) $item->id === $jadwalId ? $jadwal : $item;
            });
            $setelah = $this->evaluasiSlot(
                $semuaBaru,
                $jadwal,
                $hari,
                $pratinjau['sesudah']['mulai'],
                $pratinjau['sesudah']['selesai'],
                $konfigurasi,
            );

            if (! $setelah['aman']) {
                throw ValidationException::withMessages([
                    'hari' => 'Validasi ulang menemukan bentrok pada jadwal baru. Perubahan dibatalkan.',
                ]);
            }

            if ($adaPerubahan) {
                $this->catatRiwayat($actor, [
                    'batch' => (string) Str::uuid(),
                    'aksi' => 'pindahkan-bentrok',
                    'jumlah' => 1,
                    'guru' => $jadwal->guru?->name ?? '-',
                    'jadwal_id' => (int) $jadwal->id,
                    'sebelum' => $sebelum,
                    'sesudah' => $target,
                ]);
            }

            return [
                'id' => (int) $jadwal->id,
                'hari' => $hari,
                'sesi_id' => (int) $sesi->id,
                'jam_mulai' => $pratinjau['sesudah']['mulai'],
                'jam_selesai' => $pratinjau['sesudah']['selesai'],
                'validasi_ulang' => $setelah,
            ];
        });
    }

    /**
     * @param  Collection<int, JadwalPelajaran>  $semua
     * @return array<string, mixed>
     */
    private function evaluasiPemindahan(
        Collection $semua,
        JadwalPelajaran $jadwal,
        string $hari,
        ?SesiJamBelajar $sesi,
        JamBelajarKonfigurasi $konfigurasi,
    ): array {
        [$mulai, $selesai] = $this->validasiSesiTujuan($hari, $sesi, $konfigurasi);
        $evaluasi = $this->evaluasiSlot($semua, $jadwal, $hari, $mulai, $selesai, $konfigurasi);
        $sebelum = $this->detailJadwalKonflik($jadwal, $this->waktu($jadwal, $konfigurasi));
        $sesudah = $this->detailJadwalKonflik($jadwal, ['mulai' => $mulai, 'selesai' => $selesai]);
        $sesudah['hari'] = $hari;
        $sesudah['sesi_label'] = 'Sesi '.$this->jamBelajar->nomorPelajaran($sesi).' · '.$sesi->nama;
        $sesudah['jam'] = $mulai.'–'.$selesai;
        $sesudah['mulai'] = $mulai;
        $sesudah['selesai'] = $selesai;

        return [
            'aman' => $evaluasi['aman'],
            'pesan' => $evaluasi['aman']
                ? 'Jadwal baru tidak menimbulkan bentrok guru, kelas, atau ruangan.'
                : 'Jadwal baru masih mengalami bentrok. Pilih hari dan sesi lain.',
            'pemeriksaan' => $evaluasi['pemeriksaan'],
            'konflik' => $evaluasi['konflik'],
            'sebelum' => $sebelum,
            'sesudah' => $sesudah,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function validasiSesiTujuan(
        string $hari,
        ?SesiJamBelajar $sesi,
        JamBelajarKonfigurasi $konfigurasi,
    ): array {
        if (! in_array($hari, $this->jamBelajar->hariAktif($konfigurasi), true)) {
            throw ValidationException::withMessages(['hari' => 'Hari yang dipilih tidak tersedia.']);
        }

        if ($sesi === null
            || $sesi->jenis !== SesiJamBelajar::JENIS_PELAJARAN
            || (int) $sesi->jam_belajar_konfigurasi_id !== (int) $konfigurasi->id) {
            throw ValidationException::withMessages(['sesi_id' => 'Pilih sesi jam pelajaran yang tersedia.']);
        }

        $mulai = substr((string) $sesi->jam_mulai, 0, 5);
        $selesai = substr((string) $sesi->jam_selesai, 0, 5);
        $pesanWaktu = $this->jamBelajar->pesanKesalahanWaktu($hari, $mulai, $selesai, $konfigurasi);

        if ($pesanWaktu !== null) {
            throw ValidationException::withMessages(['sesi_id' => $pesanWaktu]);
        }

        return [$mulai, $selesai];
    }

    /**
     * @param  Collection<int, JadwalPelajaran>  $semua
     * @return array{aman: bool, pemeriksaan: array<int, array{label: string, aman: bool}>, konflik: array<int, array<string, mixed>>}
     */
    private function evaluasiSlot(
        Collection $semua,
        JadwalPelajaran $jadwal,
        string $hari,
        string $mulai,
        string $selesai,
        JamBelajarKonfigurasi $konfigurasi,
    ): array {
        $kelas = Kelas::normalize((string) $jadwal->kelas);
        $jurusan = trim((string) $jadwal->jurusan);
        $ruang = trim((string) $jadwal->ruang);
        $guruBentrok = collect();
        $kelasBentrok = collect();
        $ruangBentrok = collect();

        foreach ($semua as $calon) {
            if ((int) $calon->id === (int) $jadwal->id || (string) $calon->hari !== $hari) {
                continue;
            }

            if (! $this->beririsan($this->waktu($calon, $konfigurasi), $mulai, $selesai)) {
                continue;
            }

            if ((int) $calon->guru_id === (int) $jadwal->guru_id) {
                $guruBentrok->push($calon);
            }

            if (Kelas::normalize((string) $calon->kelas) === $kelas
                && $this->jurusanCocok($jurusan, trim((string) $calon->jurusan))) {
                $kelasBentrok->push($calon);
            }

            if ($ruang !== '' && $this->ruanganSama($calon, $jadwal)) {
                $ruangBentrok->push($calon);
            }
        }

        return [
            'aman' => $guruBentrok->isEmpty() && $kelasBentrok->isEmpty() && $ruangBentrok->isEmpty(),
            'pemeriksaan' => [
                ['label' => 'Guru tersedia', 'aman' => $guruBentrok->isEmpty()],
                ['label' => 'Kelas tidak ada pelajaran lain', 'aman' => $kelasBentrok->isEmpty()],
                ['label' => 'Ruangan tersedia', 'aman' => $ruangBentrok->isEmpty()],
            ],
            'konflik' => $this->detailKonflikCek($guruBentrok, $kelasBentrok, $ruangBentrok, $konfigurasi),
        ];
    }

    /**
     * Terapkan semua perubahan dalam satu transaksi dan simpan snapshot
     * supaya bisa dibatalkan dari riwayat.
     *
     * @param  array<int, array{id: int, sesi_id: int}>  $perubahan
     * @param  array{tahun_ajaran: string, semester: string}  $periode
     * @return array{batch: string, jumlah: int}
     */
    public function terapkanPerubahan(array $perubahan, User $guru, array $periode): array
    {
        return $this->terapkanPerubahanInt($perubahan, $guru, $periode, $guru);
    }

    /**
     * @param  array<int, array{id: int, sesi_id: int}>  $perubahan
     * @param  array{tahun_ajaran: string, semester: string}  $periode
     * @return array{batch: string, jumlah: int}
     */
    public function terapkanPerubahanAdmin(array $perubahan, array $periode, User $actor): array
    {
        return $this->terapkanPerubahanInt($perubahan, null, $periode, $actor);
    }

    /**
     * @param  array<int, array{id: int, sesi_id: int}>  $perubahan
     * @param  array{tahun_ajaran: string, semester: string}  $periode
     * @return array{batch: string, jumlah: int}
     */
    private function terapkanPerubahanInt(
        array $perubahan,
        ?User $pemilik,
        array $periode,
        User $actor,
    ): array {
        if ($perubahan === []) {
            throw ValidationException::withMessages(['perubahan' => 'Pilih minimal satu perubahan.']);
        }

        $ids = [];
        $sesiIds = [];

        foreach ($perubahan as $perubahanItem) {
            $id = (int) ($perubahanItem['id'] ?? 0);
            $sesiId = (int) ($perubahanItem['sesi_id'] ?? 0);

            if ($id <= 0 || $sesiId <= 0) {
                throw ValidationException::withMessages(['perubahan' => 'Perubahan tidak valid.']);
            }

            if (isset($ids[$id])) {
                throw ValidationException::withMessages(['perubahan' => 'Satu jadwal tidak boleh disesuaikan dua kali.']);
            }

            $ids[$id] = true;
            $sesiIds[$sesiId] = true;
        }

        $hasil = DB::transaction(function () use ($perubahan, $pemilik, $periode, $actor, $sesiIds): array {
            $konfigurasi = $this->jamBelajar->konfigurasi();

            JadwalPelajaran::query()
                ->where('tahun_ajaran', $periode['tahun_ajaran'])
                ->where('semester', $periode['semester'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            $semua = JadwalPelajaran::query()
                ->with(['mataPelajaran', 'sesi', 'guru'])
                ->where('tahun_ajaran', $periode['tahun_ajaran'])
                ->where('semester', $periode['semester'])
                ->get()
                ->keyBy('id');

            $sesiTersedia = SesiJamBelajar::query()
                ->whereIn('id', array_keys($sesiIds))
                ->get()
                ->keyBy('id');

            $rencana = [];

            foreach ($perubahan as $perubahanItem) {
                $id = (int) $perubahanItem['id'];
                $sesiId = (int) $perubahanItem['sesi_id'];
                $jadwal = $semua->get($id);
                $sesi = $sesiTersedia->get($sesiId);

                if ($jadwal === null || ($pemilik !== null && (int) $jadwal->guru_id !== (int) $pemilik->id)) {
                    abort(404);
                }

                if ($sesi === null
                    || $sesi->jenis !== SesiJamBelajar::JENIS_PELAJARAN
                    || (int) $sesi->jam_belajar_konfigurasi_id !== (int) $konfigurasi->id) {
                    throw ValidationException::withMessages(['sesi_id' => 'Pilih sesi jam pelajaran yang tersedia.']);
                }

                $mulai = substr((string) $sesi->jam_mulai, 0, 5);
                $selesai = substr((string) $sesi->jam_selesai, 0, 5);
                $pesanWaktu = $this->jamBelajar->pesanKesalahanWaktu((string) $jadwal->hari, $mulai, $selesai, $konfigurasi);

                if ($pesanWaktu !== null) {
                    throw ValidationException::withMessages(['sesi_id' => $pesanWaktu]);
                }

                $rencana[$id] = [
                    'jadwal' => $jadwal,
                    'sesi' => $sesi,
                    'mulai' => $mulai,
                    'selesai' => $selesai,
                ];
            }

            $konflikBaru = $this->konflikBaru($semua, $rencana, $konfigurasi, array_keys($rencana));

            if ($konflikBaru !== []) {
                throw ValidationException::withMessages([
                    'perubahan' => 'Perubahan menimbulkan bentrok: '.implode(' ', array_unique($konflikBaru)),
                ]);
            }

            $batch = (string) Str::uuid();
            $snapshots = [];

            foreach ($rencana as $id => $itemRencana) {
                /** @var JadwalPelajaran $jadwal */
                $jadwal = $itemRencana['jadwal'];
                /** @var SesiJamBelajar $sesi */
                $sesi = $itemRencana['sesi'];

                $target = [
                    'sesi_id' => (int) $sesi->id,
                    'jam_mulai' => $itemRencana['mulai'],
                    'jam_selesai' => $itemRencana['selesai'],
                ];

                if (PerbandinganData::identik($jadwal, $target)) {
                    continue;
                }

                $snapshots[] = [
                    'id' => (int) $id,
                    'hari' => (string) $jadwal->hari,
                    'sesi_id' => $jadwal->sesi_id === null ? null : (int) $jadwal->sesi_id,
                    'jam_mulai' => substr((string) $jadwal->jam_mulai, 0, 5),
                    'jam_selesai' => substr((string) $jadwal->jam_selesai, 0, 5),
                ];

                $jadwal->update($target);
            }

            if ($snapshots !== []) {
                $this->catatRiwayat($actor, [
                    'batch' => $batch,
                    'aksi' => 'sesuaikan',
                    'jumlah' => count($snapshots),
                    'snapshots' => $snapshots,
                    'dibatalkan' => false,
                ]);
            }

            return ['batch' => $batch, 'jumlah' => count($snapshots)];
        });

        return $hasil;

    }

    /**
     * Kembalikan jadwal ke snapshot sebelum penyesuaian.
     *
     * @return array{batch: string, jumlah: int}
     */
    public function batalkanPerubahan(string $batch, User $guru): array
    {
        return $this->batalkanPerubahanInt($batch, $guru, $guru);
    }

    /**
     * @return array{batch: string, jumlah: int}
     */
    public function batalkanPerubahanAdmin(string $batch, User $actor): array
    {
        return $this->batalkanPerubahanInt($batch, null, $actor);
    }

    /**
     * @return array{batch: string, jumlah: int}
     */
    private function batalkanPerubahanInt(string $batch, ?User $pemilik, User $actor): array
    {
        return DB::transaction(function () use ($batch, $pemilik, $actor): array {
            $log = ActivityLog::query()
                ->where('activity_type', 'jadwal_penyesuaian')
                ->when($pemilik !== null, fn ($query) => $query->where('user_id', $pemilik->id))
                ->where('description', 'like', self::RIWAYAT_PREFIX.'%')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get()
                ->first(function (ActivityLog $item) use ($batch): bool {
                    $data = $this->decodeRiwayat($item);

                    return $data !== null
                        && ($data['batch'] ?? '') === $batch
                        && ($data['aksi'] ?? '') === 'sesuaikan';
                });

            if ($log === null) {
                throw ValidationException::withMessages(['batch' => 'Riwayat perubahan tidak ditemukan.']);
            }

            $data = $this->decodeRiwayat($log);

            if (($data['dibatalkan'] ?? false) === true) {
                throw ValidationException::withMessages(['batch' => 'Perubahan ini sudah dibatalkan sebelumnya.']);
            }

            $snapshots = collect($data['snapshots'] ?? [])->values()->all();
            $ids = collect($snapshots)
                ->map(fn ($snapshot) => (int) ($snapshot['id'] ?? 0))
                ->filter(fn ($id) => $id > 0)
                ->values();

            $jadwalTarget = JadwalPelajaran::query()
                ->when($ids->isNotEmpty(), fn ($query) => $query->whereIn('id', $ids->all()))
                ->get(['id', 'tahun_ajaran', 'semester'])
                ->keyBy('id');

            foreach ($ids as $id) {
                if (! $jadwalTarget->has($id)) {
                    throw ValidationException::withMessages([
                        'batch' => 'Sebagian jadwal pada riwayat ini sudah tidak ada. Batalkan perubahan yang masih tersedia secara manual.',
                    ]);
                }
            }

            foreach ($jadwalTarget->groupBy(fn ($item) => $item->tahun_ajaran.'|'.$item->semester) as $kunci => $grup) {
                [$tahunAjaran, $semester] = explode('|', (string) $kunci, 2);
                JadwalPelajaran::query()
                    ->where('tahun_ajaran', $tahunAjaran)
                    ->where('semester', $semester)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id']);
            }

            $dipulihkan = 0;

            foreach ($snapshots as $snapshot) {
                $jadwal = JadwalPelajaran::query()->find((int) ($snapshot['id'] ?? 0));

                if ($jadwal === null || ($pemilik !== null && (int) $jadwal->guru_id !== (int) $pemilik->id)) {
                    throw ValidationException::withMessages([
                        'batch' => 'Sebagian jadwal pada riwayat ini tidak dapat dipulihkan karena akses atau data tidak valid.',
                    ]);
                }

                $sesiId = (int) ($snapshot['sesi_id'] ?? 0);
                if ($sesiId > 0) {
                    $sesi = SesiJamBelajar::query()->find($sesiId);
                    if ($sesi === null || $sesi->jenis !== SesiJamBelajar::JENIS_PELAJARAN) {
                        throw ValidationException::withMessages([
                            'batch' => 'Sesi asli pada riwayat ini tidak tersedia, sehingga pembatalan tidak dapat dilakukan.',
                        ]);
                    }
                }

                $target = [
                    'hari' => $snapshot['hari'] ?? $jadwal->hari,
                    'sesi_id' => $sesiId > 0 ? $sesiId : null,
                    'jam_mulai' => $snapshot['jam_mulai'] ?? $jadwal->jam_mulai,
                    'jam_selesai' => $snapshot['jam_selesai'] ?? $jadwal->jam_selesai,
                ];

                if (PerbandinganData::identik($jadwal, $target)) {
                    continue;
                }

                $jadwal->update($target);

                $dipulihkan++;
            }

            if ($dipulihkan > 0) {
                $data['dibatalkan'] = true;
                $log->update([
                    'description' => self::RIWAYAT_PREFIX.json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);

                $this->catatRiwayat($actor, [
                    'batch' => $batch,
                    'aksi' => 'batalkan',
                    'jumlah' => $dipulihkan,
                    'snapshots' => [],
                ]);
            }

            return ['batch' => $batch, 'jumlah' => $dipulihkan];
        });
    }

    /**
     * @return array<int, array{batch: string, aksi: string, jumlah: int, waktu: string, bisa_dibatalkan: bool}>
     */
    public function riwayat(User $guru): array
    {
        return ActivityLog::query()
            ->where('activity_type', 'jadwal_penyesuaian')
            ->where('user_id', $guru->id)
            ->where('description', 'like', self::RIWAYAT_PREFIX.'%')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(function (ActivityLog $log): ?array {
                $data = $this->decodeRiwayat($log);

                if ($data === null) {
                    return null;
                }

                return [
                    'batch' => (string) ($data['batch'] ?? ''),
                    'aksi' => (string) ($data['aksi'] ?? ''),
                    'jumlah' => (int) ($data['jumlah'] ?? 0),
                    'waktu' => $log->created_at?->timezone('Asia/Jakarta')->translatedFormat('d M H:i') ?? '-',
                    'bisa_dibatalkan' => ($data['aksi'] ?? '') === 'sesuaikan'
                        && ($data['dibatalkan'] ?? false) !== true,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{batch: string, aksi: string, jumlah: int, waktu: string, actor: string, guru: string, bisa_dibatalkan: bool}>
     */
    public function riwayatSemua(int $limit = 8): array
    {
        return ActivityLog::query()
            ->where('activity_type', 'jadwal_penyesuaian')
            ->where('description', 'like', self::RIWAYAT_PREFIX.'%')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(function (ActivityLog $log): ?array {
                $data = $this->decodeRiwayat($log);

                if ($data === null) {
                    return null;
                }

                return [
                    'batch' => (string) ($data['batch'] ?? ''),
                    'aksi' => (string) ($data['aksi'] ?? ''),
                    'jumlah' => (int) ($data['jumlah'] ?? 0),
                    'waktu' => $log->created_at?->timezone('Asia/Jakarta')->translatedFormat('d M H:i') ?? '-',
                    'actor' => (string) ($log->user_name ?? ''),
                    'guru' => (string) ($data['guru'] ?? '-'),
                    'bisa_dibatalkan' => ($data['aksi'] ?? '') === 'sesuaikan'
                        && ($data['dibatalkan'] ?? false) !== true,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Catat tambah/ubah/hapus jadwal dengan snapshot sebelum dan sesudah.
     *
     * @param  array<string, mixed>  $sebelum
     * @param  array<string, mixed>  $sesudah
     */
    public function catatPerubahanCrud(
        User $actor,
        string $aksi,
        array $sebelum,
        array $sesudah,
        ?JadwalPelajaran $jadwal = null,
    ): void {
        $this->catatRiwayat($actor, [
            'batch' => (string) Str::uuid(),
            'aksi' => $aksi,
            'jumlah' => 1,
            'guru' => $jadwal?->guru?->name ?? ($sesudah['guru'] ?? ($sebelum['guru'] ?? '-')),
            'jadwal_id' => $jadwal?->id,
            'sebelum' => $sebelum,
            'sesudah' => $sesudah,
        ]);
    }

    /**
     * @param  array<string, mixed>  $isi
     */
    private function catatRiwayat(User $guru, array $isi): void
    {
        $this->logger->record(
            'jadwal_penyesuaian',
            self::RIWAYAT_PREFIX.json_encode($isi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $guru,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeRiwayat(ActivityLog $log): ?array
    {
        $deskripsi = (string) $log->description;

        if (! str_starts_with($deskripsi, self::RIWAYAT_PREFIX)) {
            return null;
        }

        $data = json_decode(substr($deskripsi, strlen(self::RIWAYAT_PREFIX)), true);

        return is_array($data) ? $data : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function itemData(
        JadwalPelajaran $item,
        Collection $semua,
        JamBelajarKonfigurasi $konfigurasi,
        ?User $guru = null,
    ): array {
        $waktu = $this->waktu($item, $konfigurasi);
        $perluDisesuaikan = $waktu['label'] !== $waktu['tersimpan'];
        $jurusan = NamaJurusan::kanonik((string) $item->jurusan);
        $singkatan = $this->singkatanJurusan($jurusan);
        $warna = self::WARNA_JURUSAN[$singkatan] ?? ['bg' => '#EEF2F8', 'text' => '#334155'];
        $konflik = $this->konflikUntuk($item, $semua, $konfigurasi, $guru);

        return [
            'id' => (int) $item->id,
            'guru_id' => (int) $item->guru_id,
            'guru' => $item->guru?->name ?? 'Guru tidak tersedia',
            'hari' => (string) $item->hari,
            'sesi_id' => $item->sesi_id === null ? null : (int) $item->sesi_id,
            'sesi_nomor' => $this->nomorSesi($item->sesi),
            'sesi_label' => $item->sesi ? 'Sesi '.$this->nomorSesi($item->sesi) : 'Sesi —',
            'mulai' => $waktu['mulai'],
            'selesai' => $waktu['selesai'],
            'label' => $waktu['label'],
            'tersimpan' => $waktu['tersimpan'],
            'mapel' => $item->mataPelajaran?->nama ?? 'Mata Pelajaran',
            'mapel_id' => (int) $item->mata_pelajaran_id,
            'kelas' => Kelas::normalize((string) $item->kelas),
            'jurusan' => $jurusan,
            'jurusan_singkat' => $singkatan,
            'rombel_key' => Kelas::normalize((string) $item->kelas).'|'.$jurusan,
            'ruang' => trim((string) $item->ruang),
            'room_id' => $item->room_id === null ? null : (int) $item->room_id,
            'warna_bg' => $warna['bg'],
            'warna_teks' => $warna['text'],
            'perlu_disesuaikan' => $perluDisesuaikan,
            'bentrok' => $konflik !== [],
            'konflik' => $konflik,
            'status' => $perluDisesuaikan ? 'perlu_disesuaikan' : 'sesuai',
            'status_label' => $perluDisesuaikan ? 'Perlu disesuaikan' : 'Sesuai',
            'tahun_ajaran' => (string) $item->tahun_ajaran,
            'semester' => (string) $item->semester,
            'status_publish' => (string) $item->status,
            'status_publish_label' => $item->statusLabel(),
            'catatan' => $waktu['catatan'],
        ];
    }

    /**
     * Grup bentrok berdasarkan pasangan konflik nyata (guru, kelas, atau
     * ruangan). Dua jadwal yang hanya berbagi waktu tetapi tidak berbagi
     * sumber daya sengaja tidak digabungkan.
     *
     * @param  Collection<int, JadwalPelajaran>  $milik
     * @param  Collection<int, array<string, mixed>>  $items
     * @param  Collection<int, JadwalPelajaran>  $semua
     * @return Collection<int, array<string, mixed>>
     */
    private function grupBentrok(
        Collection $milik,
        Collection $items,
        Collection $semua,
        JamBelajarKonfigurasi $konfigurasi,
    ): Collection {
        $waktu = [];

        foreach ($semua as $jadwal) {
            $waktu[(int) $jadwal->id] = $this->waktu($jadwal, $konfigurasi);
        }

        $milikIds = array_map('intval', $milik->modelKeys());
        $sementara = [];

        foreach ($this->pasanganKonflik($semua, $waktu) as $konflik) {
            $anggota = array_values(array_intersect($konflik['ids'], $milikIds));

            if (count($anggota) < 2) {
                continue;
            }

            $awal = $waktu[$anggota[0]];
            $hari = (string) $semua->firstWhere('id', $anggota[0])?->hari;
            $kunci = $konflik['jenis'].'|'.$konflik['resource'].'|'.$hari.'|'.$awal['mulai'].'|'.$awal['selesai'];

            if (! isset($sementara[$kunci])) {
                $sementara[$kunci] = [
                    'ids' => [],
                    'hari' => $hari,
                    'mulai' => $awal['mulai'],
                    'selesai' => $awal['selesai'],
                    'jenis' => [],
                    'konflik' => [],
                ];
            }

            foreach ($anggota as $id) {
                if (! in_array($id, $sementara[$kunci]['ids'], true)) {
                    $sementara[$kunci]['ids'][] = $id;
                }
            }

            $sementara[$kunci]['jenis'][$konflik['jenis']] = $this->labelJenisBentrok($konflik['jenis'])[1];
            $sementara[$kunci]['konflik'][] = $konflik;
        }

        $grup = [];

        foreach ($sementara as $kunci => $data) {
            $ids = $data['ids'];
            sort($ids);
            $grupItems = $items->filter(fn (array $item) => in_array($item['id'], $ids, true))
                ->sortBy(fn (array $item) => $item['mulai'].$item['kelas'])
                ->values();
            $pertama = $grupItems->first();

            if ($pertama === null) {
                continue;
            }

            $kandidat = [];

            foreach ($grupItems->slice(1) as $item) {
                $model = $milik->firstWhere('id', $item['id']);

                if ($model === null) {
                    continue;
                }

                $kandidat[] = [
                    'id' => $item['id'],
                    'kelas' => $item['kelas'].($item['jurusan'] !== '' ? ' '.$item['jurusan'] : ''),
                    'sesi' => $this->sesiKosong($model, $milik, $semua, $konfigurasi),
                ];
            }

            $grup[] = [
                'id' => 'bentrok-'.substr(md5($kunci), 0, 12),
                'hari' => $data['hari'],
                'sesi_label' => $pertama['sesi_label'],
                'jam' => $data['mulai'].'–'.$data['selesai'],
                'jumlah' => $grupItems->count(),
                'items' => $grupItems->all(),
                'keep_id' => $pertama['id'],
                'keep_label' => $pertama['kelas'].($pertama['jurusan'] !== '' ? ' '.$pertama['jurusan'] : ''),
                'alternatif' => $kandidat,
                'jenis' => array_keys($data['jenis']),
                'jenis_label' => implode(' · ', array_values(array_unique($data['jenis']))),
                'konflik' => array_map(function (array $konflik): array {
                    [$kode, $judul] = $this->labelJenisBentrok((string) $konflik['jenis']);

                    return [
                        'jenis' => $kode,
                        'judul' => $judul,
                        'pesan' => $konflik['pesan'],
                        'jadwal' => $konflik['detail'],
                    ];
                }, $data['konflik']),
            ];
        }

        return collect($grup)
            ->sortBy(fn (array $grup) => Str::lower($grup['hari']).$grup['jam'].$grup['id'])
            ->values();
    }

    /**
     * Sesi yang benar-benar kosong untuk guru, ruang, dan kelas.
     *
     * @param  Collection<int, JadwalPelajaran>  $milik
     * @param  Collection<int, JadwalPelajaran>  $semua
     * @return array<int, array{id: int, label: string, waktu: string}>
     */
    private function sesiKosong(
        JadwalPelajaran $jadwal,
        Collection $milik,
        Collection $semua,
        JamBelajarKonfigurasi $konfigurasi,
    ): array {
        $kelas = Kelas::normalize((string) $jadwal->kelas);
        $jurusan = trim((string) $jadwal->jurusan);
        $ruang = trim((string) $jadwal->ruang);

        return $this->jamBelajar->opsiPelajaran()
            ->reject(fn (array $sesi) => (int) $sesi['id'] === (int) $jadwal->sesi_id)
            ->filter(function (array $sesi) use ($jadwal, $kelas, $jurusan, $ruang, $semua, $konfigurasi): bool {
                $mulai = $sesi['mulai'];
                $selesai = $sesi['selesai'];

                foreach ($semua as $calon) {
                    if ((int) $calon->id === (int) $jadwal->id || $calon->hari !== $jadwal->hari) {
                        continue;
                    }

                    if (! $this->beririsan($this->waktu($calon, $konfigurasi), $mulai, $selesai)) {
                        continue;
                    }

                    $samaGuru = (int) $calon->guru_id === (int) $jadwal->guru_id;
                    $samaRuang = $ruang !== '' && $this->ruanganSama($calon, $jadwal);
                    $samaKelas = Kelas::normalize((string) $calon->kelas) === $kelas
                        && $this->jurusanCocok($jurusan, trim((string) $calon->jurusan));

                    if ($samaGuru || $samaRuang || $samaKelas) {
                        return false;
                    }
                }

                return true;
            })
            ->take(3)
            ->map(fn (array $sesi) => [
                'id' => (int) $sesi['id'],
                'label' => $sesi['nama'],
                'waktu' => $sesi['mulai'].'–'.$sesi['selesai'],
            ])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, JadwalPelajaran>  $semua
     * @param  array<int, array{mulai: string, selesai: string}>  $rencana
     * @param  array<int, int>  $diubah
     * @return array<int, string>
     */
    private function konflikBaru(
        Collection $semua,
        array $rencana,
        JamBelajarKonfigurasi $konfigurasi,
        array $diubah,
    ): array {
        $waktuSekarang = [];
        $waktuRencana = [];

        foreach ($semua as $jadwal) {
            $id = (int) $jadwal->id;
            $waktuSekarang[$id] = $this->waktu($jadwal, $konfigurasi);
            $waktuRencana[$id] = isset($rencana[$id])
                ? ['mulai' => $rencana[$id]['mulai'], 'selesai' => $rencana[$id]['selesai']]
                : $waktuSekarang[$id];
        }

        $hariSekarang = [];
        $hariRencana = [];

        foreach ($semua as $jadwal) {
            $id = (int) $jadwal->id;
            $hariSekarang[$id] = (string) $jadwal->hari;
            $hariRencana[$id] = isset($rencana[$id]['hari'])
                ? (string) $rencana[$id]['hari']
                : $hariSekarang[$id];
        }

        $sekarang = $this->pasanganKonflik($semua, $waktuSekarang, $hariSekarang);
        $rencanaKonflik = $this->pasanganKonflik($semua, $waktuRencana, $hariRencana);
        $diubah = array_fill_keys($diubah, true);
        $hasil = [];

        foreach ($rencanaKonflik as $kunci => $detail) {
            $terlibat = collect($detail['ids'])->contains(fn (int $id) => isset($diubah[$id]));

            if ($terlibat) {
                $hasil[] = $detail['pesan'];
            }
        }

        return array_values(array_unique($hasil));
    }

    /**
     * @param  Collection<int, JadwalPelajaran>  $semua
     * @param  array<int, array{mulai: string, selesai: string}>  $waktu
     * @param  array<int, string>  $hari
     * @return array<string, array{ids: array<int, int>, pesan: string, jenis: string, resource: string, label: string, detail: array<int, array<string, mixed>>}>
     */
    private function pasanganKonflik(Collection $semua, array $waktu, array $hari = []): array
    {
        $daftar = $semua->values();
        $hasil = [];

        for ($i = 0; $i < $daftar->count(); $i++) {
            for ($j = $i + 1; $j < $daftar->count(); $j++) {
                /** @var JadwalPelajaran $a */
                $a = $daftar->get($i);
                /** @var JadwalPelajaran $b */
                $b = $daftar->get($j);
                $idA = (int) $a->id;
                $idB = (int) $b->id;
                $hariA = $hari[$idA] ?? (string) $a->hari;
                $hariB = $hari[$idB] ?? (string) $b->hari;

                if ($hariA !== $hariB) {
                    continue;
                }

                $wa = $waktu[$idA];
                $wb = $waktu[$idB];

                if (! ($wa['mulai'] < $wb['selesai'] && $wa['selesai'] > $wb['mulai'])) {
                    continue;
                }

                $namaA = $a->mataPelajaran?->nama ?? 'Mata Pelajaran';
                $namaB = $b->mataPelajaran?->nama ?? 'Mata Pelajaran';
                $kelasA = trim(Kelas::normalize((string) $a->kelas)
                    .(trim((string) $a->jurusan) !== '' ? ' '.trim((string) $a->jurusan) : ''));
                $kelasB = trim(Kelas::normalize((string) $b->kelas)
                    .(trim((string) $b->jurusan) !== '' ? ' '.trim((string) $b->jurusan) : ''));
                $alasan = [];

                if ((int) $a->guru_id === (int) $b->guru_id) {
                    $alasan['guru'] = [
                        'pesan' => 'Guru '.$a->guru?->name.' mengajar '.$namaA.' kelas '.$kelasA.' dan '.$namaB.' kelas '.$kelasB.' bersamaan',
                        'resource' => (string) (int) $a->guru_id,
                        'label' => $a->guru?->name ?? 'Guru tidak tersedia',
                    ];
                }

                $ruangA = trim((string) $a->ruang);
                $ruangB = trim((string) $b->ruang);
                if ($this->ruanganSama($a, $b)) {
                    $alasan['ruang'] = [
                        'pesan' => 'Ruang '.$ruangA.' dipakai kelas '.$kelasA.' dan '.$kelasB.' bersamaan',
                        'resource' => Str::lower($ruangA),
                        'label' => $ruangA,
                    ];
                }

                if (Kelas::normalize((string) $a->kelas) === Kelas::normalize((string) $b->kelas)
                    && $this->jurusanCocok(trim((string) $a->jurusan), trim((string) $b->jurusan))) {
                    $alasan['kelas'] = [
                        'pesan' => 'Kelas '.$kelasA.' menerima '.$namaA.' dan '.$namaB.' bersamaan',
                        'resource' => $this->rombelKey($a),
                        'label' => $kelasA,
                    ];
                }

                foreach ($alasan as $jenis => $info) {
                    $kunci = $jenis.':'.min($idA, $idB).':'.max($idA, $idB);
                    $hasil[$kunci] = [
                        'ids' => [$idA, $idB],
                        'pesan' => $info['pesan'],
                        'jenis' => $jenis,
                        'resource' => $info['resource'],
                        'label' => $info['label'],
                        'detail' => [
                            $this->detailJadwalKonflik($a, $wa),
                            $this->detailJadwalKonflik($b, $wb),
                        ],
                    ];
                }
            }
        }

        return $hasil;
    }

    /**
     * @param  array{mulai: string, selesai: string}  $waktu
     * @return array<string, mixed>
     */
    private function detailJadwalKonflik(JadwalPelajaran $jadwal, array $waktu): array
    {
        return [
            'id' => (int) $jadwal->id,
            'guru_id' => (int) $jadwal->guru_id,
            'guru' => $jadwal->guru?->name ?? 'Guru tidak tersedia',
            'mapel' => $jadwal->mataPelajaran?->nama ?? 'Mata Pelajaran',
            'kelas' => trim(Kelas::normalize((string) $jadwal->kelas)
                .(trim((string) $jadwal->jurusan) !== '' ? ' '.trim((string) $jadwal->jurusan) : '')),
            'ruang' => trim((string) $jadwal->ruang) !== '' ? trim((string) $jadwal->ruang) : '-',
            'hari' => (string) $jadwal->hari,
            'sesi_label' => $jadwal->sesi ? 'Sesi '.$this->nomorSesi($jadwal->sesi) : 'Sesi —',
            'jam' => $waktu['mulai'].'–'.$waktu['selesai'],
        ];
    }

    private function rombelKey(JadwalPelajaran $jadwal): string
    {
        return trim((string) $jadwal->jurusan).'|'.Kelas::normalize((string) $jadwal->kelas);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function labelJenisBentrok(string $jenis): array
    {
        return match ($jenis) {
            'guru' => ['guru', 'Bentrok Guru'],
            'kelas' => ['kelas', 'Bentrok Kelas'],
            'ruang' => ['ruang', 'Bentrok Ruangan'],
            default => [$jenis, 'Bentrok'],
        };
    }

    /**
     * @return array<int, string>
     */
    private function konflikUntuk(
        JadwalPelajaran $jadwal,
        Collection $semua,
        JamBelajarKonfigurasi $konfigurasi,
        ?User $guru = null,
    ): array {
        $waktu = $this->waktu($jadwal, $konfigurasi);
        $kelas = Kelas::normalize((string) $jadwal->kelas);
        $jurusan = trim((string) $jadwal->jurusan);
        $ruang = trim((string) $jadwal->ruang);
        $hasil = [];

        foreach ($semua as $calon) {
            if ((int) $calon->id === (int) $jadwal->id || $calon->hari !== $jadwal->hari) {
                continue;
            }

            if (! $this->beririsan($this->waktu($calon, $konfigurasi), $waktu['mulai'], $waktu['selesai'])) {
                continue;
            }

            $milikGuru = $guru === null || (int) $calon->guru_id === (int) $guru->id;
            $namaMapel = $milikGuru
                ? ($calon->mataPelajaran?->nama ?? 'Mata Pelajaran')
                : 'mata pelajaran lain';
            $kelasCalon = $milikGuru
                ? trim(Kelas::normalize((string) $calon->kelas)
                    .(trim((string) $calon->jurusan) !== '' ? ' '.trim((string) $calon->jurusan) : ''))
                : 'jadwal lain';

            if ((int) $calon->guru_id === (int) $jadwal->guru_id) {
                $hasil[] = 'Bentrok guru dengan '.$namaMapel.' kelas '.$kelasCalon;
            }

            if ($ruang !== '' && $this->ruanganSama($calon, $jadwal)) {
                $hasil[] = $milikGuru
                    ? 'Bentrok ruang '.$ruang.' dengan kelas '.$kelasCalon
                    : 'Bentrok ruang '.$ruang.' dengan jadwal lain';
            }

            if (Kelas::normalize((string) $calon->kelas) === $kelas
                && $this->jurusanCocok($jurusan, trim((string) $calon->jurusan))) {
                $hasil[] = $milikGuru
                    ? 'Bentrok kelas '.$kelas.' dengan '.$namaMapel
                    : 'Bentrok kelas '.$kelas.' dengan jadwal lain';
            }
        }

        return array_values(array_unique($hasil));
    }

    /**
     * @param  array{mulai: string, selesai: string}  $waktu
     */
    private function beririsan(array $waktu, string $mulai, string $selesai): bool
    {
        return $waktu['mulai'] < $selesai && $waktu['selesai'] > $mulai;
    }

    private function jurusanCocok(string $jurusan, string $calon): bool
    {
        if ($jurusan === '' || $calon === '') {
            return true;
        }

        return strcasecmp($jurusan, $calon) === 0;
    }

    /**
     * @return array{mulai: string, selesai: string, label: string, tersimpan: string, catatan: array<int, string>}
     */
    private function waktu(JadwalPelajaran $jadwal, JamBelajarKonfigurasi $konfigurasi): array
    {
        return $jadwal->infoWaktu($konfigurasi);
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function rombel(string $rombel): array
    {
        $bagian = explode('|', $rombel, 2);

        return [
            Kelas::normalize(trim((string) ($bagian[0] ?? ''))),
            trim((string) ($bagian[1] ?? '')),
        ];
    }

    private function nomorSesi(?SesiJamBelajar $sesi): int
    {
        if ($sesi === null) {
            return 0;
        }

        return $this->jamBelajar->nomorPelajaran($sesi);
    }

    private function singkatanJurusan(string $jurusan): string
    {
        $atas = Str::upper($jurusan);

        return match (true) {
            str_contains($atas, 'REKAYASA PERANGKAT LUNAK') || $atas === 'RPL' => 'RPL',
            str_contains($atas, 'TEKNIK KOMPUTER JARINGAN') || $atas === 'TKJ' => 'TKJ',
            default => Str::limit($atas, 12, ''),
        };
    }

    private function durasi(string $mulai, string $selesai): string
    {
        try {
            $menit = Carbon::createFromFormat('H:i', $mulai)->diffInMinutes(Carbon::createFromFormat('H:i', $selesai));
        } catch (\Throwable) {
            return '0 menit';
        }

        return $menit.' menit';
    }

    /**
     * @param  Collection<int, JadwalPelajaran>  $guruBentrok
     * @param  Collection<int, JadwalPelajaran>  $ruangBentrok
     * @param  Collection<int, JadwalPelajaran>  $kelasBentrok
     * @return array<int, array<string, mixed>>
     */
    private function detailKonflikCek(Collection $guruBentrok, Collection $ruangBentrok, Collection $kelasBentrok, JamBelajarKonfigurasi $konfigurasi): array
    {
        $detail = [];
        $tambah = function (string $jenis, JadwalPelajaran $item, string $judul, string $pesan) use (&$detail, $konfigurasi): void {
            $id = $jenis.':'.(int) $item->id;
            $waktu = $this->waktu($item, $konfigurasi);
            $detail[$id] = [
                'jenis' => $jenis,
                'judul' => $judul,
                'pesan' => $pesan,
                'jadwal' => [
                    'guru' => $item->guru?->name ?? 'Guru tidak tersedia',
                    'mapel' => $item->mataPelajaran?->nama ?? 'Mata Pelajaran',
                    'kelas' => trim((string) $item->kelas.' '.trim((string) $item->jurusan)),
                    'ruang' => trim((string) $item->ruang) !== '' ? (string) $item->ruang : '-',
                    'hari' => (string) $item->hari,
                    'jam' => $waktu['mulai'].'–'.$waktu['selesai'],
                ],
            ];
        };

        foreach ($guruBentrok as $item) {
            $tambah(
                'guru',
                $item,
                'Bentrok Guru',
                'Guru yang dipilih sudah memiliki jadwal mengajar pada hari dan waktu tersebut.',
            );
        }

        foreach ($kelasBentrok as $item) {
            $tambah(
                'kelas',
                $item,
                'Bentrok Kelas',
                'Kelas yang dipilih sudah memiliki mata pelajaran lain pada waktu yang sama.',
            );
        }

        foreach ($ruangBentrok as $item) {
            $tambah(
                'ruang',
                $item,
                'Bentrok Ruang',
                'Ruang yang dipilih sedang digunakan oleh kelas lain pada waktu tersebut.',
            );
        }

        return array_values($detail);
    }

    /**
     * @param  array<int, array<string, mixed>>  $detailKonflik
     */
    private function ringkasanPesanKonflik(array $detailKonflik): string
    {
        $jenis = collect($detailKonflik)->pluck('jenis')->unique()->values();
        if ($jenis->count() === 1) {
            return match ($jenis->first()) {
                'guru' => 'Guru yang dipilih sudah memiliki jadwal mengajar pada hari dan waktu tersebut.',
                'kelas' => 'Kelas yang dipilih sudah memiliki mata pelajaran lain pada waktu yang sama.',
                'ruang' => 'Ruang yang dipilih sedang digunakan oleh kelas lain pada waktu tersebut.',
                default => 'Ada bentrok pada jadwal yang dipilih.',
            };
        }

        return 'Ditemukan '.count($detailKonflik).' konflik jadwal. Periksa detail bentrok dan pilih rekomendasi yang tersedia.';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rekomendasiCekBentrok(
        array $periode,
        string $hari,
        string $mulai,
        string $selesai,
        ?User $guru,
        string $kelas,
        string $jurusan,
        string $ruang,
        int|array|null $kecualiId,
        JamBelajarKonfigurasi $konfigurasi,
        bool $guruBentrok,
        bool $kelasBentrok,
        bool $ruangBentrok,
        bool $ruangTidakValid = false,
    ): array {
        $rekomendasi = [];

        if ($ruangBentrok) {
            foreach ($this->ruangAlternatifTersedia($periode, $hari, $mulai, $selesai, $ruang, $kecualiId, $konfigurasi) as $ruangAlternatif) {
                if (! $this->slotAman($periode, $hari, $mulai, $selesai, $guru, $kelas, $jurusan, (string) $ruangAlternatif->kode, $kecualiId, $konfigurasi)) {
                    continue;
                }

                $rekomendasi[] = [
                    'jenis' => 'ruang',
                    'label' => 'Gunakan ruang '.$ruangAlternatif->label(),
                    'deskripsi' => 'Ruang tersedia pada sesi yang sama tanpa bentrok guru atau kelas.',
                    'nilai' => ['room_id' => (int) $ruangAlternatif->id],
                ];

                if (count($rekomendasi) >= 3) {
                    return $rekomendasi;
                }
            }
        }

        if ($ruangTidakValid) {
            return $rekomendasi;
        }

        foreach ($this->sesiAlternatifTersedia($periode, $hari, $mulai, $selesai, $guru, $kelas, $jurusan, $ruang, $kecualiId, $konfigurasi) as $sesiAlternatif) {
            $rekomendasi[] = [
                'jenis' => 'sesi',
                'label' => $sesiAlternatif['label'],
                'deskripsi' => $sesiAlternatif['deskripsi'],
                'nilai' => ['sesi_id' => $sesiAlternatif['sesi_id']],
            ];

            if (count($rekomendasi) >= 5) {
                break;
            }
        }

        return array_values($rekomendasi);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, Ruangan>
     */
    private function ruangAlternatifTersedia(array $periode, string $hari, string $mulai, string $selesai, string $ruangSaatIni, int|array|null $kecualiId, JamBelajarKonfigurasi $konfigurasi)
    {
        $ruangTerpakai = JadwalPelajaran::query()
            ->where('tahun_ajaran', $periode['tahun_ajaran'] ?? '')
            ->where('semester', $periode['semester'] ?? '')
            ->where('hari', $hari)
            ->when($kecualiId !== null, fn ($query) => $query->whereNotIn('id', is_array($kecualiId) ? $kecualiId : [$kecualiId]))
            ->get()
            ->filter(fn (JadwalPelajaran $item) => $this->beririsan($this->waktu($item, $konfigurasi), $mulai, $selesai));
        $roomIdsTerpakai = $ruangTerpakai->pluck('room_id')->filter()->map(fn ($id) => (int) $id)->all();
        $namaLegacyTerpakai = $ruangTerpakai->whereNull('room_id')->pluck('ruang')->map(fn ($nama) => Str::lower(trim((string) $nama)))->all();

        return Ruangan::query()
            ->where('status', 'Aktif')
            ->orderBy('kode')
            ->get()
            ->reject(fn (Ruangan $ruang): bool => strcasecmp((string) $ruang->kode, $ruangSaatIni) === 0
                || in_array((int) $ruang->id, $roomIdsTerpakai, true)
                || in_array(Str::lower((string) $ruang->kode), $namaLegacyTerpakai, true))
            ->take(5)
            ->values();
    }

    /**
     * @return array<int, array{sesi_id: int, label: string, deskripsi: string}>
     */
    private function sesiAlternatifTersedia(
        array $periode,
        string $hari,
        string $mulai,
        string $selesai,
        ?User $guru,
        string $kelas,
        string $jurusan,
        string $ruang,
        int|array|null $kecualiId,
        JamBelajarKonfigurasi $konfigurasi,
    ): array {
        return $this->jamBelajar->opsiPelajaran()
            ->reject(fn (array $sesi) => $sesi['mulai'] === $mulai && $sesi['selesai'] === $selesai)
            ->filter(fn (array $sesi) => $this->slotAman($periode, $hari, $sesi['mulai'], $sesi['selesai'], $guru, $kelas, $jurusan, $ruang, $kecualiId, $konfigurasi))
            ->take(4)
            ->map(fn (array $sesi) => [
                'sesi_id' => (int) $sesi['id'],
                'label' => $sesi['nama'].' · '.$sesi['mulai'].'–'.$sesi['selesai'],
                'deskripsi' => 'Pindahkan ke sesi ini. Guru, kelas, dan ruang tersedia.',
            ])
            ->values()
            ->all();
    }

    private function slotAman(
        array $periode,
        string $hari,
        string $mulai,
        string $selesai,
        ?User $guru,
        string $kelas,
        string $jurusan,
        string $ruang,
        int|array|null $kecualiId,
        JamBelajarKonfigurasi $konfigurasi,
    ): bool {
        $calon = JadwalPelajaran::query()
            ->with(['mataPelajaran', 'sesi', 'guru'])
            ->where('tahun_ajaran', $periode['tahun_ajaran'] ?? '')
            ->where('semester', $periode['semester'] ?? '')
            ->where('hari', $hari)
            ->when($kecualiId !== null, fn ($query) => $query->whereNotIn('id', is_array($kecualiId) ? $kecualiId : [$kecualiId]))
            ->get()
            ->filter(fn (JadwalPelajaran $item) => $this->beririsan($this->waktu($item, $konfigurasi), $mulai, $selesai));

        foreach ($calon as $item) {
            if ($guru !== null && (int) $item->guru_id === (int) $guru->id) {
                return false;
            }

            $ruangItem = trim((string) $item->ruang);
            if ($ruang !== '' && $ruangItem !== '' && strcasecmp($ruangItem, $ruang) === 0) {
                return false;
            }

            if (Str::upper(Kelas::normalize((string) $item->kelas)) === Str::upper($kelas)) {
                $jurusanItem = trim((string) $item->jurusan);
                if ($jurusan === '' || $jurusanItem === '' || $jurusanItem === $jurusan) {
                    return false;
                }
            }
        }

        return true;
    }

    private function ruanganSama(JadwalPelajaran $pertama, JadwalPelajaran $kedua): bool
    {
        if ($pertama->room_id !== null && $kedua->room_id !== null) {
            return (int) $pertama->room_id === (int) $kedua->room_id;
        }

        $namaPertama = trim((string) $pertama->ruang);
        $namaKedua = trim((string) $kedua->ruang);

        return $namaPertama !== '' && $namaKedua !== '' && strcasecmp($namaPertama, $namaKedua) === 0;
    }

    private function pesanBentrok(?JadwalPelajaran $bentrok, bool $guru): string
    {
        if ($bentrok === null) {
            return 'Ada bentrok pada jadwal yang dipilih.';
        }

        if ($guru) {
            return 'Guru sudah mengajar '.$bentrok->mataPelajaran?->nama.' kelas '.$bentrok->kelas.' pada jam ini.';
        }

        if (filled($bentrok->ruang)) {
            return 'Ruang '.$bentrok->ruang.' sedang dipakai pada jam ini.';
        }

        return 'Kelas '.$bentrok->kelas.' sudah memiliki pelajaran pada jam ini.';
    }
}
