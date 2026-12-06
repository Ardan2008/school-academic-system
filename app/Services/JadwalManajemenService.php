<?php

namespace App\Services;

use App\Models\JadwalPelajaran;
use App\Models\KelasRombel as KelasModel;
use App\Models\Ruangan;
use App\Models\SesiJamBelajar;
use App\Models\User;
use App\Support\Kelas;
use App\Support\PerbandinganData;
use App\Support\Periode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

class JadwalManajemenService
{
    public function __construct(
        private readonly JadwalGuruService $jadwal,
        private readonly GuruAkademik $akademik,
        private readonly JamBelajar $jamBelajar,
        private readonly JadwalVisibilitasSiswaService $visibilitas,
    ) {}

    /**
     * @param  array{tahun_ajaran: string, semester: string}  $periode
     */
    public function kunciHari(array $periode, string $hari): void
    {
        JadwalPelajaran::query()
            ->where('tahun_ajaran', $periode['tahun_ajaran'])
            ->where('semester', $periode['semester'])
            ->where('hari', $hari)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);
    }

    /**
     * @param  array{tahun_ajaran: string, semester: string}|null  $periode
     */
    public function validator(Request $request, User $guru, ?JadwalPelajaran $jadwal = null, ?array $periode = null): Validator
    {
        $konfigurasi = $this->jamBelajar->konfigurasi();
        $hariAktif = $this->jamBelajar->hariAktif($konfigurasi);
        $periode ??= Periode::periodeSekarang();

        $validator = ValidatorFacade::make($request->all(), [
            'guru_id' => ['required', 'integer', 'exists:users,id'],
            'mata_pelajaran_id' => ['sometimes', 'nullable', 'integer', 'exists:mata_pelajaran,id'],
            'rombel' => ['required', 'string', 'max:80'],
            'hari' => ['required', 'string', Rule::in(JadwalPelajaran::HARI)],
            'sesi_id' => ['required', 'integer', 'exists:sesi_jam_belajar,id'],
            'room_id' => ['nullable', 'integer', 'exists:ruangan,id'],
            'ruang' => ['nullable', 'string', 'max:120', 'regex:/^[\pL\pN\s\-\.\/]+$/u'],
        ], [
            'guru_id.required' => 'Guru wajib dipilih.',
            'guru_id.exists' => 'Guru tidak ditemukan.',
            'mata_pelajaran_id.integer' => 'Mata pelajaran tidak valid.',
            'mata_pelajaran_id.exists' => 'Mata pelajaran tidak ditemukan.',
            'rombel.required' => 'Rombel wajib dipilih.',
            'hari.required' => 'Hari wajib dipilih.',
            'hari.in' => 'Pilih hari yang aktif pada pengaturan jam belajar.',
            'sesi_id.required' => 'Sesi jam pelajaran wajib dipilih.',
            'sesi_id.exists' => 'Sesi jam pelajaran tidak ditemukan.',
            'ruang.max' => 'Kode ruangan maksimal 120 karakter.',
            'ruang.regex' => 'Ruang hanya boleh berisi huruf, angka, spasi, tanda hubung, titik, dan garis miring.',
        ]);

        $validator->after(function (Validator $validator) use ($request, $guru, $jadwal, $konfigurasi, $periode): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ((int) $request->input('guru_id') !== (int) $guru->id) {
                $validator->errors()->add('guru_id', 'Guru jadwal tidak sesuai.');

                return;
            }

            if ($guru->status !== 'Aktif') {
                $validator->errors()->add('guru_id', 'Guru tidak aktif. Aktifkan akun guru sebelum membuat atau mengubah jadwal.');

                return;
            }

            $roomId = (int) $request->input('room_id', 0);
            if ($roomId > 0) {
                $ruangan = Ruangan::query()->find($roomId);
                if ($ruangan === null) {
                    $validator->errors()->add('room_id', 'Ruangan yang dipilih tidak ditemukan.');

                    return;
                }
                if ($ruangan->status !== 'Aktif') {
                    $validator->errors()->add('room_id', "Ruangan {$ruangan->kode} berstatus Nonaktif dan tidak dapat digunakan. Pilih ruangan aktif yang tersedia.");

                    return;
                }
                $request->merge(['ruang' => $ruangan->kode]);
            } elseif ($request->exists('room_id')) {
                $request->merge(['ruang' => '']);
            } else {
                $ruangKode = trim((string) $request->input('ruang', ''));
                if ($ruangKode !== '') {
                    $ruangan = Ruangan::query()
                        ->whereRaw('LOWER(kode) = ?', [mb_strtolower($ruangKode)])
                        ->first();
                    if ($ruangan !== null) {
                        if ($ruangan->status !== 'Aktif') {
                            $validator->errors()->add('ruang', "Ruangan {$ruangan->kode} berstatus Nonaktif dan tidak dapat digunakan. Pilih ruangan aktif yang tersedia.");

                            return;
                        }
                        $request->merge(['room_id' => $ruangan->id, 'ruang' => $ruangan->kode]);
                    }
                }
            }

            [$kelas, $jurusan] = $this->jadwal->rombel((string) $request->input('rombel'));

            $rombelAda = KelasModel::query()
                ->where('kelas', $kelas)
                ->when($jurusan !== '', fn (Builder $query) => $query->where('jurusan', $jurusan))
                ->exists();

            if (! $rombelAda) {
                $validator->errors()->add('rombel', 'Rombel tidak ditemukan.');

                return;
            }

            if (! $this->akademik->sudahDiatur($guru)) {
                $validator->errors()->add('guru_id', 'Guru belum memiliki penugasan mengajar. Atur melalui Data Guru → Penugasan Mengajar.');

                return;
            }

            $mapelDiminta = $request->input('mata_pelajaran_id');
            $mapelDimintaId = ($mapelDiminta === null || $mapelDiminta === '') ? 0 : (int) $mapelDiminta;
            $mapelDitugaskan = $this->akademik->pasanganMapelRombel($guru)
                ->filter(fn (array $item): bool => $item['kelas'] === Kelas::normalize($kelas)
                    && ($item['jurusan'] === '' || $item['jurusan'] === trim($jurusan)))
                ->pluck('mata_pelajaran_id')
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values();

            if ($mapelDitugaskan->isEmpty()) {
                $validator->errors()->add('mata_pelajaran_id', 'Guru belum memiliki penugasan mata pelajaran pada kelas/rombel ini.');

                return;
            }

            $mapelLamaId = (int) ($jadwal?->mata_pelajaran_id ?? 0);
            if ($mapelDitugaskan->count() > 1) {
                $mapelPilihanValid = $mapelDimintaId > 0 && $mapelDitugaskan->contains($mapelDimintaId);
                $mapelTersimpanMasihValid = $jadwal !== null
                    && $mapelDitugaskan->contains($mapelLamaId)
                    && $mapelDimintaId === 0;

                if (! $mapelPilihanValid && ! $mapelTersimpanMasihValid) {
                    $validator->errors()->add('mata_pelajaran_id', 'Ada beberapa mata pelajaran yang ditugaskan pada kelas ini. Periksa penugasan guru sebelum membuat jadwal.');

                    return;
                }

                $mapelId = $mapelPilihanValid ? $mapelDimintaId : $mapelLamaId;
            } else {
                $mapelId = (int) $mapelDitugaskan->first();

                if ($mapelDimintaId > 0 && $mapelDimintaId !== $mapelId) {
                    $validator->errors()->add('mata_pelajaran_id', 'Mata pelajaran tidak sesuai dengan penugasan guru pada kelas/rombel ini.');

                    return;
                }
            }

            $request->merge(['mata_pelajaran_id' => $mapelId]);

            $sesiId = (int) $request->input('sesi_id');
            $sesi = SesiJamBelajar::query()->find($sesiId);

            if ($sesi === null
                || $sesi->jenis !== SesiJamBelajar::JENIS_PELAJARAN
                || (int) $sesi->jam_belajar_konfigurasi_id !== (int) $konfigurasi->id) {
                $validator->errors()->add('sesi_id', 'Pilih sesi jam pelajaran yang tersedia.');

                return;
            }

            $jamMulai = substr((string) $sesi->jam_mulai, 0, 5);
            $jamSelesai = substr((string) $sesi->jam_selesai, 0, 5);
            $pesanWaktu = $this->jamBelajar->pesanKesalahanWaktu((string) $request->input('hari'), $jamMulai, $jamSelesai, $konfigurasi);

            if ($pesanWaktu !== null) {
                $validator->errors()->add('sesi_id', $pesanWaktu);

                return;
            }

            $duplikat = JadwalPelajaran::query()
                ->where('tahun_ajaran', $periode['tahun_ajaran'])
                ->where('semester', $periode['semester'])
                ->where('guru_id', $guru->id)
                ->where('mata_pelajaran_id', $mapelId)
                ->where('kelas', $kelas)
                ->where('jurusan', $jurusan)
                ->where('hari', $request->input('hari'))
                ->where('jam_mulai', $jamMulai)
                ->where('jam_selesai', $jamSelesai)
                ->when($jadwal !== null, fn (Builder $query) => $query->whereKeyNot($jadwal->id))
                ->exists();

            if ($duplikat) {
                $validator->errors()->add('hari', 'Jadwal yang sama sudah tersimpan.');

                return;
            }

            $cek = $this->jadwal->cekBentrok([
                'periode' => $periode,
                'hari' => $request->input('hari'),
                'jam_mulai' => $jamMulai,
                'jam_selesai' => $jamSelesai,
                'rombel' => $request->input('rombel'),
                'ruang' => $request->input('ruang'),
                'room_id' => $request->input('room_id'),
                'sesi_label' => 'Sesi '.$this->jamBelajar->nomorPelajaran($sesi),
            ], $guru, $jadwal?->id);

            if (! $cek['aman']) {
                $validator->errors()->add('hari', $cek['pesan']);
            }
        });

        return $validator;
    }

    public function peringatanPenugasan(Request $request): string
    {
        [$kelas, $jurusan] = $this->jadwal->rombel((string) $request->input('rombel'));
        $guruId = (int) $request->input('guru_id');

        return $this->visibilitas->alasanPenugasan(
            $guruId > 0 ? $guruId : null,
            (int) $request->input('mata_pelajaran_id'),
            $kelas,
            $jurusan,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{tahun_ajaran: string, semester: string}|null  $periode
     */
    public function dataJadwal(array $data, User $guru, ?array $periode = null): array
    {
        $periode ??= Periode::periodeSekarang();
        [$kelas, $jurusan] = $this->jadwal->rombel((string) ($data['rombel'] ?? ''));
        $sesiId = (int) ($data['sesi_id'] ?? 0);
        $sesi = SesiJamBelajar::query()->findOrFail($sesiId);

        return [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => (int) ($data['mata_pelajaran_id'] ?? 0),
            'kelas' => $kelas,
            'jurusan' => $jurusan,
            'hari' => (string) ($data['hari'] ?? ''),
            'sesi_id' => $sesiId,
            'jam_mulai' => substr((string) $sesi->jam_mulai, 0, 5),
            'jam_selesai' => substr((string) $sesi->jam_selesai, 0, 5),
            'ruang' => trim((string) ($data['ruang'] ?? '')),
            'room_id' => ($data['room_id'] ?? '') !== '' ? (int) $data['room_id'] : null,
            'tahun_ajaran' => $periode['tahun_ajaran'],
            'semester' => $periode['semester'],
        ];
    }

    /**
     * @param  array{tahun_ajaran: string, semester: string}|null  $periode
     */
    public function simpan(Request $request, User $guru, User $actor, ?array $periode = null): JadwalPelajaran
    {
        $data = $this->dataJadwal($request->all(), $guru, $periode);
        $data['status'] = JadwalPelajaran::STATUS_DRAFT;

        return DB::transaction(function () use ($data, $actor): JadwalPelajaran {
            $jadwal = JadwalPelajaran::query()->create($data);
            $jadwal->load(['guru', 'mataPelajaran']);

            $this->jadwal->catatPerubahanCrud(
                $actor,
                'tambah',
                [],
                $this->snapshot($jadwal),
                $jadwal,
            );

            return $jadwal;
        });
    }

    /**
     * @param  array{tahun_ajaran: string, semester: string}|null  $periode
     */
    public function ubah(Request $request, User $guru, JadwalPelajaran $jadwal, User $actor, ?array $periode = null): JadwalPelajaran
    {
        $sebelum = $this->snapshot($jadwal->loadMissing(['guru', 'mataPelajaran']));
        $data = $this->dataJadwal($request->all(), $guru, $periode);

        return DB::transaction(function () use ($jadwal, $data, $sebelum, $actor): JadwalPelajaran {
            if (! PerbandinganData::identik($jadwal, $data)) {
                $jadwal->update($data);
                $jadwal->load(['guru', 'mataPelajaran']);

                $this->jadwal->catatPerubahanCrud(
                    $actor,
                    'ubah',
                    $sebelum,
                    $this->snapshot($jadwal),
                    $jadwal,
                );
            }

            return $jadwal->loadMissing(['guru', 'mataPelajaran']);
        });
    }

    public function hapus(JadwalPelajaran $jadwal, User $actor): void
    {
        $sebelum = $this->snapshot($jadwal->loadMissing(['guru', 'mataPelajaran']));

        DB::transaction(function () use ($jadwal, $sebelum, $actor): void {
            $this->jadwal->catatPerubahanCrud(
                $actor,
                'hapus',
                $sebelum,
                [],
                $jadwal,
            );

            $jadwal->delete();
        });
    }

    /**
     * @param  array{tahun_ajaran: string, semester: string}  $periode
     * @return array{jumlah: int}
     */
    public function publikasikanSemua(array $periode, User $actor, string $rombel = ''): array
    {
        $query = JadwalPelajaran::query()
            ->where('tahun_ajaran', $periode['tahun_ajaran'])
            ->where('semester', $periode['semester'])
            ->where('status', JadwalPelajaran::STATUS_DRAFT);

        if ($rombel !== '') {
            $bagian = explode('|', $rombel, 2);
            $kelas = Kelas::normalize(trim($bagian[0] ?? ''));
            $jurusan = trim($bagian[1] ?? '');

            $query->where('kelas', $kelas)->where('jurusan', $jurusan);
        }

        $draft = $query->with(['guru', 'mataPelajaran'])->orderBy('id')->get();

        foreach ($draft as $jadwal) {
            try {
                $this->validasiPublikasi($jadwal);
            } catch (ValidationException $exception) {
                $pesan = 'Jadwal tidak memenuhi syarat.';
                foreach ($exception->errors() as $daftarPesan) {
                    $pesan = $daftarPesan[0] ?? $pesan;
                    break;
                }

                $identitas = trim(
                    (string) ($jadwal->mataPelajaran?->nama ?? 'Jadwal').' '.Kelas::normalize((string) $jadwal->kelas),
                );

                throw ValidationException::withMessages([
                    'jadwal_id' => 'Publikasi massal dibatalkan. '.$identitas.' tidak memenuhi syarat: '.$pesan,
                ]);
            }
        }

        $jumlah = 0;
        foreach ($draft as $jadwal) {
            $this->publikasikan($jadwal, $actor);
            $jumlah++;
        }

        return ['jumlah' => $jumlah];
    }

    public function publikasikan(JadwalPelajaran $jadwal, User $actor): JadwalPelajaran
    {
        $periode = [
            'tahun_ajaran' => (string) $jadwal->tahun_ajaran,
            'semester' => (string) $jadwal->semester,
        ];

        return DB::transaction(function () use ($jadwal, $actor, $periode): JadwalPelajaran {
            $this->kunciHari($periode, (string) $jadwal->hari);

            $terkunci = JadwalPelajaran::query()
                ->with(['guru', 'mataPelajaran'])
                ->whereKey($jadwal->id)
                ->lockForUpdate()
                ->first();

            if ($terkunci === null) {
                throw ValidationException::withMessages([
                    'jadwal_id' => 'Jadwal tidak ditemukan atau sudah dihapus.',
                ]);
            }

            if ($terkunci->isPublished()) {
                return $terkunci;
            }

            $this->validasiPublikasi($terkunci);

            $sebelum = $this->snapshot($terkunci);
            $terkunci->update([
                'status' => JadwalPelajaran::STATUS_PUBLISHED,
                'published_at' => now(),
                'published_by' => $actor->id,
            ]);
            $terkunci->load(['guru', 'mataPelajaran']);

            $this->jadwal->catatPerubahanCrud(
                $actor,
                'publikasi',
                $sebelum,
                $this->snapshot($terkunci),
                $terkunci,
            );

            return $terkunci;
        });
    }

    private function validasiPublikasi(JadwalPelajaran $jadwal): void
    {
        $konfigurasi = $this->jamBelajar->konfigurasi();

        if (! in_array($jadwal->hari, JadwalPelajaran::HARI, true)) {
            throw ValidationException::withMessages([
                'hari' => 'Hari jadwal tidak valid.',
            ]);
        }

        $sesi = SesiJamBelajar::query()->find((int) $jadwal->sesi_id);

        if ($sesi === null
            || $sesi->jenis !== SesiJamBelajar::JENIS_PELAJARAN
            || (int) $sesi->jam_belajar_konfigurasi_id !== (int) $konfigurasi->id) {
            throw ValidationException::withMessages([
                'sesi_id' => 'Sesi jam pelajaran jadwal tidak tersedia.',
            ]);
        }

        $jamMulai = substr((string) $jadwal->jam_mulai, 0, 5);
        $jamSelesai = substr((string) $jadwal->jam_selesai, 0, 5);
        $pesanWaktu = $this->jamBelajar->pesanKesalahanWaktu((string) $jadwal->hari, $jamMulai, $jamSelesai, $konfigurasi);

        if ($pesanWaktu !== null) {
            throw ValidationException::withMessages(['sesi_id' => $pesanWaktu]);
        }

        $cek = $this->jadwal->cekBentrok([
            'periode' => [
                'tahun_ajaran' => (string) $jadwal->tahun_ajaran,
                'semester' => (string) $jadwal->semester,
            ],
            'hari' => (string) $jadwal->hari,
            'rombel' => (string) $jadwal->kelas.'|'.(string) $jadwal->jurusan,
            'ruang' => (string) $jadwal->ruang,
                'room_id' => $jadwal->room_id,
            'jam_mulai' => substr((string) $jadwal->jam_mulai, 0, 5),
            'jam_selesai' => substr((string) $jadwal->jam_selesai, 0, 5),
            'sesi_label' => 'Sesi '.$this->jamBelajar->nomorPelajaran($sesi),
        ], $jadwal->guru, $jadwal->id);

        if (! $cek['aman']) {
            throw ValidationException::withMessages([
                'jadwal_id' => $cek['pesan'],
            ]);
        }

        $alasanPenugasan = $this->visibilitas->alasanPenugasan(
            $jadwal->guru_id === null ? null : (int) $jadwal->guru_id,
            (int) $jadwal->mata_pelajaran_id,
            (string) $jadwal->kelas,
            (string) $jadwal->jurusan,
        );

        if ($alasanPenugasan !== '') {
            throw ValidationException::withMessages([
                'jadwal_id' => $alasanPenugasan,
            ]);
        }
    }

    /** @return array<string, string> */
    public function snapshot(JadwalPelajaran $jadwal): array
    {
        return [
            'guru' => (string) ($jadwal->guru?->name ?? '-'),
            'mapel' => (string) ($jadwal->mataPelajaran?->nama ?? '-'),
            'rombel' => trim((string) $jadwal->kelas.($jadwal->jurusan ? ' '.$jadwal->jurusan : '')),
            'hari' => (string) $jadwal->hari,
            'jam' => substr((string) $jadwal->jam_mulai, 0, 5).'–'.substr((string) $jadwal->jam_selesai, 0, 5),
            'ruang' => trim((string) $jadwal->ruang) !== '' ? (string) $jadwal->ruang : '-',
        ];
    }
}
