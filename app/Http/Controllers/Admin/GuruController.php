<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\KelasRombel;
use App\Models\MataPelajaran;
use App\Models\PenugasanMengajar;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\PenugasanMengajarService;
use App\Services\XlsxExportService;
use App\Support\Credentials;
use App\Support\Kelas;
use App\Support\PasswordPolicy;
use App\Support\PerbandinganData;
use App\Support\ServerPagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Data Guru. Memakai akun guru sungguhan dari tabel users (role "guru"),
 * seperti Data Siswa memakai akun siswa. Export Excel ikut menampilkan
 * password awal supaya bisa langsung diserahkan ke guru.
 */
class GuruController extends Controller
{
    use ServerPagination;

    /** Status yang boleh dipilih admin pada halaman Data Guru. */
    protected const STATUSES = ['Aktif', 'Nonaktif', 'Cuti'];

    public function __construct(private readonly PenugasanMengajarService $penugasan) {}

    public function index(Request $request): View
    {
        $filters = $this->validatedFilter($request);

        $paginator = $this->paginateServer($this->queryFilteredBuilder($filters), $request, 10);
        $records = $paginator->getCollection()->load([
            'penugasanMengajar.mataPelajaran',
            'penugasanMengajar.kelas',
        ]);
        $mapelMaster = MataPelajaran::query()->get(['id', 'nama']);
        $guru = $records->map(fn (User $user) => $this->row($user, $mapelMaster));

        // Statistik dan pilihan filter bersifat global, dihitung dari query
        // ringan terpisah, bukan dari sepuluh baris halaman aktif.
        $global = $this->query();
        $count = fn (string $status) => (clone $global)->where('status', $status)->count();

        $stats = [
            [
                'key' => 'total',
                'label' => 'Total Guru',
                'value' => (clone $global)->count(),
                'icon' => 'lucide-users',
            ],
            [
                'key' => 'aktif',
                'label' => 'Guru Aktif',
                'value' => $count('Aktif'),
                'icon' => 'lucide-user-check',
            ],
            [
                'key' => 'nonaktif',
                'label' => 'Guru Nonaktif',
                'value' => $count('Nonaktif'),
                'icon' => 'lucide-user-x',
            ],
            [
                'key' => 'cuti',
                'label' => 'Guru Cuti',
                'value' => $count('Cuti'),
                'icon' => 'lucide-calendar-off',
            ],
        ];

        // Warna ikon per kartu supaya tiap status mudah dibedakan.
        $statTone = [
            'total' => ['bg-blue-100 text-primary-60', '#1E86FF'],
            'aktif' => ['bg-emerald-100 text-emerald-600', '#059669'],
            'nonaktif' => ['bg-red-100 text-red-500', '#EF4444'],
            'cuti' => ['bg-amber-100 text-amber-600', '#D97706'],
        ];

        $guruData = [
            'guru' => $guru->values(),
            'mapel' => $this->mapelList(),
            // Dipakai dropdown filter; diambil dari seluruh data guru.
            'filter_mapel' => $this->filterMapelOptions(),
            'mapel_options' => $this->penugasanMapelOptions(),
            'penugasan_kelas' => $this->penugasanKelasOptions(),
            'statuses' => self::STATUSES,
            'password_charsets' => Credentials::passwordCharsets(),
            'password_length' => Credentials::PASSWORD_LENGTH,
        ];

        return view('dashboard.admin.data-guru.index', [
            'guru' => $guru,
            'paginator' => $paginator,
            'filters' => $filters,
            'mapelList' => $this->mapelList(),
            'stats' => $stats,
            'statTone' => $statTone,
            'guruData' => $guruData,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $password = Credentials::ensureUniquePassword($data['password']);

        $user = DB::transaction(function () use ($data, $password): User {
            $user = User::create([
                'name' => $data['nama'],
                'email' => $data['email'],
                'password' => $password,
                'role' => 'guru',
                'nip' => $data['nis'],
                'nis' => null,
                'mata_pelajaran' => $data['mapel'],
                'status' => $data['status'],
                'initial_password' => Crypt::encryptString($password),
                'must_change_password' => true,
                'penugasan_diatur' => false,
            ]);

            if ($data['assignments_provided']) {
                $desired = $this->normalizeAssignmentGroups($data['assignments']);
                $this->syncAssignments($user, [], $desired, false);
                if ($desired === [] && $data['mapel'] !== '') {
                    // Keep a profile recommendation when the admin chose a
                    // subject but has not yet paired it with a rombel.
                    $user->forceFill(['mata_pelajaran' => $data['mapel']])->save();
                }
            }

            return $user;
        });

        $user->refresh();

        app(ActivityLogger::class)->record(
            ActivityLog::TIPE_DATA_GURU,
            "Menambahkan data guru {$user->name} (NIP {$user->nip}).",
            $request->user()
        );

        return response()->json([
            'status' => 'success',
            'message' => "Data guru {$data['nama']} berhasil ditambahkan.",
            'data' => [
                'guru' => $this->row($user),
                'password' => $password,
            ],
        ]);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $this->ensureGuru($user);

        $data = $this->validated($request, $user);
        $password = null;
        $passwordBerubah = $data['password'] !== null && $data['password'] !== ''
            && ! Hash::check($data['password'], (string) $user->password);

        $identik = PerbandinganData::identik(
            $user,
            [
                'nama' => $data['nama'],
                'email' => $data['email'],
                'nis' => $data['nis'],
                'status' => $data['status'],
                'mapel' => $data['mapel'],
                'mata_pelajaran_tersimpan' => $data['mapel'],
            ],
            [
                'nama' => 'name',
                'nis' => 'nip',
                'mata_pelajaran_tersimpan' => 'mata_pelajaran',
                'mapel' => function ($nilai, User $model) {
                    if ($this->penugasan->sudahDiatur($model)) {
                        return $this->penugasan->mapelDiampu($model)->pluck('nama')->implode(', ');
                    }

                    return trim((string) $model->mata_pelajaran);
                },
            ],
            ['password']
        );

        $assignmentsUnchanged = ! $data['assignments_provided'];
        if ($data['assignments_provided']) {
            $currentPairs = $this->assignmentPairs($user);
            $assignmentsUnchanged = $currentPairs === $this->normalizeAssignmentGroups($data['base_assignments'])
                && $currentPairs === $this->normalizeAssignmentGroups($data['assignments']);
        }
        if ($identik && $assignmentsUnchanged && ! $passwordBerubah) {
            return response()->json([
                'status' => 'success',
                'message' => "Data guru {$data['nama']} berhasil diperbarui.",
                'data' => [
                    'guru' => $this->row($user),
                    'password' => null,
                ],
            ]);
        }

        DB::transaction(function () use ($data, $user, &$password, $passwordBerubah, $request): void {
            $lockedGuru = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($data['assignments_provided']) {
                $base = $this->normalizeAssignmentGroups($data['base_assignments']);
                $desired = $this->normalizeAssignmentGroups($data['assignments']);
                $this->syncAssignments($lockedGuru, $base, $desired, (bool) $data['confirm_deletions']);
            } elseif ($request->exists('mapel_ids') && $this->penugasan->sudahDiatur($lockedGuru)) {
                $selectedMapelIds = array_values(array_unique(array_map('intval', $data['mapel_ids'])));
                $currentMapelIds = PenugasanMengajar::query()
                    ->where('guru_id', $lockedGuru->id)
                    ->distinct()
                    ->pluck('mata_pelajaran_id')
                    ->map(fn ($id) => (int) $id)
                    ->sort()
                    ->values()
                    ->all();
                $normalizedSelected = $selectedMapelIds;
                sort($normalizedSelected);
                $base = $this->assignmentPairs($lockedGuru);
                if ($base !== [] && count($selectedMapelIds) === 1 && $normalizedSelected !== $currentMapelIds) {
                    $newMapelId = $selectedMapelIds[0];
                    $desired = collect($base)
                        ->map(function (string $pair) use ($newMapelId): string {
                            [, $kelasId] = explode('|', $pair);
                            return $newMapelId.'|'.(int) $kelasId;
                        })
                        ->unique()
                        ->sort()
                        ->values()
                        ->all();
                    $this->syncAssignments($lockedGuru, $base, $desired, true);
                }
            }
            $values = [
                'name' => $data['nama'],
                'email' => $data['email'],
                'nip' => $data['nis'],
                'status' => $data['status'],
                'mata_pelajaran' => $data['mapel'],
            ];

            if ($passwordBerubah) {
                $password = Credentials::ensureUniquePassword($data['password']);
                $values['password'] = $password;
                $values['initial_password'] = Crypt::encryptString($password);
                $values['must_change_password'] = true;
            }

            $lockedGuru->update($values);
        });

        $user->refresh();

        app(ActivityLogger::class)->record(
            ActivityLog::TIPE_DATA_GURU,
            "Memperbarui data guru {$user->name}.",
            $request->user()
        );

        return response()->json([
            'status' => 'success',
            'message' => "Data guru {$data['nama']} berhasil diperbarui.",
            'data' => [
                'guru' => $this->row($user),
                'password' => $password,
            ],
        ]);
    }

    public function destroy(User $user): JsonResponse
    {
        $this->ensureGuru($user);

        $id = $user->id;
        $name = $user->name;

        $user->delete();

        app(ActivityLogger::class)->record(ActivityLog::TIPE_DATA_GURU, "Menghapus data guru {$name}.");

        return response()->json([
            'status' => 'success',
            'message' => "Data guru {$name} berhasil dihapus.",
            'data' => [
                'id' => $id,
            ],
        ]);
    }

    public function penugasan(User $user): JsonResponse
    {
        $this->ensureGuru($user);

        return response()->json([
            'status' => 'success',
            'data' => [
                'guru' => $this->row($user),
                'mapel' => $this->penugasanMapelOptions(),
                'kelas' => $this->penugasanKelasOptions(),
                'penugasan' => $this->penugasan->ringkasan($user)->values(),
            ],
        ]);
    }

    public function simpanPenugasan(Request $request, User $user): JsonResponse
    {
        $this->ensureGuru($user);

        if ($request->exists('penugasan') || $request->exists('mata_pelajaran_id') || $request->exists('kelas_ids')) {
            throw ValidationException::withMessages([
                'assignments' => 'Format penugasan lama tidak didukung. Muat ulang editor penugasan sebelum menyimpan.',
            ]);
        }

        $validated = $request->validate([
            'base_assignments' => ['present', 'array'],
            'base_assignments.*.mata_pelajaran_id' => ['required', 'integer', 'exists:mata_pelajaran,id'],
            'base_assignments.*.kelas_ids' => ['required', 'array', 'min:1'],
            'base_assignments.*.kelas_ids.*' => ['required', 'integer', 'exists:kelas,id'],
            'assignments' => ['present', 'array'],
            'assignments.*.mata_pelajaran_id' => ['required', 'integer', 'exists:mata_pelajaran,id'],
            'assignments.*.kelas_ids' => ['required', 'array', 'min:1'],
            'assignments.*.kelas_ids.*' => ['required', 'integer', 'exists:kelas,id'],
            'confirm_deletions' => ['sometimes', 'boolean'],
        ], [
            'base_assignments.required' => 'Snapshot penugasan awal tidak tersedia. Muat ulang editor.',
            'assignments.required' => 'Susunan penugasan tidak tersedia.',
            'assignments.*.mata_pelajaran_id.exists' => 'Mata pelajaran tidak ditemukan.',
            'assignments.*.kelas_ids.*.exists' => 'Kelas tidak ditemukan.',
        ]);

        $base = $this->normalizeAssignmentGroups($validated['base_assignments']);
        $desired = $this->normalizeAssignmentGroups($validated['assignments']);
        $confirmedDeletions = (bool) ($validated['confirm_deletions'] ?? false);

        DB::transaction(function () use ($user, $base, $desired, $confirmedDeletions): void {
            // Lock parent row too, including the empty-assignment case where
            // there are no child rows available to lock.
            $lockedGuru = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $this->syncAssignments($lockedGuru, $base, $desired, $confirmedDeletions);
        });

        $user->refresh();

        app(ActivityLogger::class)->record(
            ActivityLog::TIPE_DATA_GURU,
            "Memperbarui penugasan mengajar {$user->name}.",
            $request->user()
        );

        return response()->json([
            'status' => 'success',
            'message' => "Penugasan mengajar {$user->name} berhasil disimpan.",
            'data' => [
                'guru' => $this->row($user),
                'penugasan' => $this->penugasan->ringkasan($user)->values(),
            ],
        ]);
    }

    protected function assignmentPairs(User $user): array
    {
        return PenugasanMengajar::query()
            ->where('guru_id', $user->id)
            ->get(['mata_pelajaran_id', 'kelas_id'])
            ->map(fn ($row): string => (int) $row->mata_pelajaran_id.'|'.(int) $row->kelas_id)
            ->sort()
            ->values()
            ->all();
    }

    /** Sync only this teacher's pairs; caller owns a transaction and row lock. */
    protected function syncAssignments(User $guru, array $base, array $desired, bool $confirmDeletions): void
    {
        $current = $this->assignmentPairs($guru);
        if ($current !== $base) {
            abort(409, 'Penugasan berubah sejak editor dibuka. Muat ulang sebelum menyimpan agar perubahan terbaru tidak tertimpa.');
        }
        $add = array_values(array_diff($desired, $current));
        $remove = array_values(array_diff($current, $desired));
        if ($add !== [] && $guru->status !== User::STATUS_AKTIF) {
            throw ValidationException::withMessages(['assignments' => 'Penugasan baru hanya dapat diberikan kepada guru dengan status Aktif.']);
        }
        if ($remove !== [] && ! $confirmDeletions) {
            throw ValidationException::withMessages(['confirm_deletions' => 'Konfirmasi penghapusan diperlukan untuk pasangan penugasan yang dipilih.']);
        }
        foreach ($remove as $pair) {
            [$mapelId, $kelasId] = array_map('intval', explode('|', $pair));
            PenugasanMengajar::query()->where('guru_id', $guru->id)->where('mata_pelajaran_id', $mapelId)->where('kelas_id', $kelasId)->delete();
        }
        if ($add !== []) {
            $timestamp = now();
            PenugasanMengajar::query()->insert(array_map(function (string $pair) use ($guru, $timestamp): array {
                [$mapelId, $kelasId] = array_map('intval', explode('|', $pair));
                return ['guru_id' => $guru->id, 'mata_pelajaran_id' => $mapelId, 'kelas_id' => $kelasId, 'created_at' => $timestamp, 'updated_at' => $timestamp];
            }, $add));
        }
        $mapelIds = collect($desired)->map(fn (string $pair) => (int) explode('|', $pair)[0])->unique()->values();
        $mapelNames = MataPelajaran::query()->whereIn('id', $mapelIds)->orderBy('nama')->pluck('nama')->all();
        $guru->forceFill(['penugasan_diatur' => $desired !== [], 'mata_pelajaran' => $mapelNames !== [] ? implode(', ', $mapelNames) : null])->save();
    }

    /** @return array<int, string> */
    protected function normalizeAssignmentGroups(array $groups): array
    {
        $pairs = [];
        $seenSubjects = [];
        foreach ($groups as $group) {
            $subjectId = (int) $group['mata_pelajaran_id'];
            if (isset($seenSubjects[$subjectId])) {
                throw ValidationException::withMessages(['assignments' => 'Mata pelajaran yang sama tidak boleh muncul lebih dari satu grup.']);
            }
            $seenSubjects[$subjectId] = true;

            foreach ($group['kelas_ids'] as $classId) {
                $pair = $subjectId.'|'.(int) $classId;
                if (isset($pairs[$pair])) {
                    throw ValidationException::withMessages(['assignments' => 'Pasangan mata pelajaran dan rombel duplikat.']);
                }
                $pairs[$pair] = true;
            }
        }

        $normalized = array_keys($pairs);
        sort($normalized);
        return $normalized;
    }

    /**
     * Unduh daftar guru yang sedang difilter sebagai file Excel, lengkap
     * dengan password awal supaya bisa langsung diserahkan ke guru.
     */
    public function export(Request $request): Response
    {
        $guru = $this->query()
            ->get()
            ->filter(fn (User $user) => $this->lolosFilter($user, $request))
            ->values();

        $headers = ['No', 'NIP', 'Nama Guru', 'Email', 'Mata Pelajaran', 'Status', 'Password Awal', 'Status Password'];

        $baris = [];
        foreach ($guru as $i => $user) {
            $baris[] = [
                $i + 1,
                $user->nip,
                $user->name,
                $user->email,
                ($this->penugasan->sudahDiatur($user)
                    ? $this->penugasan->mapelDiampu($user)->pluck('nama')->implode(', ')
                    : trim((string) $user->mata_pelajaran)),
                $user->status,
                $user->visiblePassword() ?: 'sudah diubah',
                $user->must_change_password ? 'Belum ubah password' : 'Sudah ubah password',
            ];
        }

        $response = app(XlsxExportService::class)->download(
            'data-guru-'.now()->format('Ymd-His').'.xlsx',
            'Data Guru',
            $headers,
            $baris,
            [
                'subjudul' => 'Diunduh '.now()->format('d M Y H:i').' • '.$guru->count().' guru',
                // NIP tetap teks supaya angka awalnya tidak hilang.
                'text_columns' => [2],
            ]
        );

        $response->headers->set('Cache-Control', 'no-store, no-cache');
        $response->headers->set('Pragma', 'no-cache');

        // Dibaca tombol export untuk menampilkan berapa guru yang tersimpan.
        $response->headers->set('X-Total-Guru', (string) $guru->count());

        return $response;
    }

    protected function penugasanMapelOptions(): array
    {
        return MataPelajaran::query()
            ->orderBy('nama')
            ->get(['id', 'nama', 'kode'])
            ->map(fn (MataPelajaran $mapel) => [
                'id' => (int) $mapel->id,
                'nama' => (string) $mapel->nama,
                'kode' => $mapel->kode,
            ])
            ->values()
            ->all();
    }

    protected function penugasanKelasOptions(): array
    {
        $kelas = KelasRombel::query()->get(['id', 'jurusan', 'kelas'])->all();

        return collect(KelasRombel::urutkan($kelas))
            ->map(fn (KelasRombel $item) => [
                'id' => (int) $item->id,
                'jurusan' => (string) $item->jurusan,
                'kelas' => Kelas::normalize((string) $item->kelas),
                'label' => trim((string) $item->jurusan).' / '.Kelas::normalize((string) $item->kelas),
            ])
            ->values()
            ->all();
    }

    protected function labelMapel(User $user): string
    {
        return $this->penugasan->mapelDiampu($user)->pluck('nama')->implode(', ');
    }

    /**
     * Pilihan mata pelajaran untuk dropdown formulir, diambil dari Data Mata
     * Pelajaran supaya guru hanya bisa diampu pada mapel yang benar-benar
     * terdaftar sebagai master data.
     *
     * @return array<int, string>
     */
    protected function mapelList(): array
    {
        return MataPelajaran::query()
            ->orderBy('nama')
            ->get(['nama'])
            ->pluck('nama')
            ->map(fn (string $nama) => trim($nama))
            ->filter(fn (string $nama) => $nama !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Bentuk data yang dikirim ke frontend (satu sumber untuk tabel & modal).
     *
     * @return array{id: int, nip: string|null, nama: string, email: string|null, mapel: string|null, mapel_list: array<int, string>, kelas_diampu: array<int, array{id: int, nama: string, jurusan: string}>, kelas_detail: array<int, array{mata_pelajaran_id: int, nama: string, kode: mixed, kelas: array<int, array{id: int, nama: string, jurusan: string}>}>, status: string}
     */
    protected function row(User $user, ?Collection $mapelMaster = null): array
    {
        $label = $this->labelMapel($user);
        $profileMapelList = collect(explode(',', trim((string) $user->mata_pelajaran)))
            ->map(fn (string $nama) => trim($nama))->filter()->values()->all();
        $mapelList = collect(explode(',', $label))
            ->map(fn (string $nama) => trim($nama))
            ->filter(fn (string $nama) => $nama !== '')
            ->values()
            ->all();
        $kelasDetail = $this->penugasan->detailKelas($user);
        $kelasDiampu = $kelasDetail
            ->flatMap(fn (array $grup) => collect($grup['kelas']))
            ->unique(fn (array $kelas): int => $kelas['id'])
            ->values()
            ->all();

        $ringkasan = $this->penugasan->ringkasan($user);
        $mapelId = $ringkasan->count() === 1 ? (int) ($ringkasan->first()['mata_pelajaran_id'] ?? 0) : null;
        $kelasIds = $ringkasan->count() === 1 ? array_values($ringkasan->first()['kelas_ids'] ?? []) : [];

        return [
            'id' => $user->id,
            'nip' => $user->nip,
            'nama' => $user->name,
            'email' => $user->email,
            'mapel' => $label !== '' ? $label : null,
            'mapel_ids' => $this->mapelIdsForForm($user, $profileMapelList, $mapelMaster),
            'mapel_list' => $mapelList,
            'mata_pelajaran_id' => $mapelId ?: null,
            'kelas_ids' => $kelasIds,
            'penugasan_ada' => $this->penugasan->sudahDiatur($user),
            'kelas_diampu' => $kelasDiampu,
            'kelas_detail' => $kelasDetail->all(),
            'penugasan_groups' => $ringkasan->map(fn (array $group): array => [
                'mata_pelajaran_id' => (int) $group['mata_pelajaran_id'],
                'kelas_ids' => array_values(array_map('intval', $group['kelas_ids'])),
            ])->values()->all(),
            'status' => $user->status,
        ];
    }

    protected function query(): Builder
    {
        return User::query()
            ->where('role', 'guru')
            ->orderBy('nip')
            ->orderBy('name');
    }

    /**
     * Filter tabel dijalankan di SQL sebelum pagination. Aturannya mengikuti
     * penyaringan yang dulu dilakukan di browser.
     *
     * @param  array{q: string, status: string|null, mapel: string|null}  $filter
     */
    protected function queryFilteredBuilder(array $filter): Builder
    {
        $query = $this->query();

        if ($filter['status'] !== null) {
            $query->where('status', $filter['status']);
        }

        if ($filter['mapel'] !== null) {
            $mapel = $filter['mapel'];
            $nama = trim((string) (MataPelajaran::query()
                ->whereRaw('LOWER(nama) = LOWER(?)', [$mapel])
                ->value('nama') ?? $mapel));
            $mapelId = MataPelajaran::query()->where('nama', $nama)->value('id');
            $needle = addcslashes(str_replace(' ', '', mb_strtolower($nama)), '%_\\');

            $query->where(function (Builder $builder) use ($mapelId, $needle): void {
                $builder->where(function (Builder $assigned) use ($mapelId): void {
                    $assigned->where('penugasan_diatur', true)
                        ->whereExists(function ($sub) use ($mapelId): void {
                            $sub->selectRaw('1')
                                ->from('penugasan_mengajar')
                                ->whereColumn('penugasan_mengajar.guru_id', 'users.id')
                                ->where('penugasan_mengajar.mata_pelajaran_id', $mapelId);
                        });
                })->orWhere(function (Builder $legacy) use ($needle): void {
                    $legacy->where(function (Builder $belumDiatur): void {
                        $belumDiatur->whereNull('penugasan_diatur')
                            ->orWhere('penugasan_diatur', false);
                    })->whereRaw(
                        "CONCAT(',', LOWER(REPLACE(mata_pelajaran, ' ', '')), ',') LIKE ?",
                        ['%,'.$needle.',%']
                    );
                });
            });
        }

        if ($filter['q'] !== '') {
            $like = '%'.addcslashes($filter['q'], '%_\\').'%';

            $query->where(function (Builder $builder) use ($like): void {
                $builder->where('name', 'like', $like)
                    ->orWhere('nip', 'like', $like)
                    ->orWhere('email', 'like', $like);
            });
        }

        return $query;
    }

    /**
     * @return array{q: string, status: string|null, mapel: string|null}
     */
    protected function validatedFilter(Request $request): array
    {
        return [
            'q' => $this->queryText($request, 'q', 'search'),
            'status' => $this->queryValue($request, 'status'),
            'mapel' => $this->queryValue($request, 'mapel'),
        ];
    }

    protected function queryText(Request $request, string $key, ?string $fallback = null): string
    {
        $value = $request->query($key);
        if (($value === null || $value === '') && $fallback !== null) {
            $value = $request->query($fallback);
        }

        return trim(is_scalar($value) ? (string) $value : '');
    }

    protected function queryValue(Request $request, string $key): ?string
    {
        $value = $request->query($key);
        if (! is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    /**
     * Mata pelajaran yang benar-benar dipakai guru, diambil dari seluruh data
     * supaya pilihan dropdown tidak bergantung pada halaman aktif.
     *
     * @return array<int, string>
     */
    protected function filterMapelOptions(): array
    {
        $master = collect($this->mapelList())
            ->mapWithKeys(fn (string $nama) => [mb_strtolower($nama) => $nama]);

        $diatur = MataPelajaran::query()
            ->join('penugasan_mengajar', 'mata_pelajaran.id', '=', 'penugasan_mengajar.mata_pelajaran_id')
            ->join('users', 'users.id', '=', 'penugasan_mengajar.guru_id')
            ->where('users.role', 'guru')
            ->where('users.penugasan_diatur', true)
            ->distinct()
            ->orderBy('mata_pelajaran.nama')
            ->pluck('mata_pelajaran.nama');

        $belumDiatur = User::query()
            ->where('role', 'guru')
            ->where(function (Builder $query): void {
                $query->whereNull('penugasan_diatur')->orWhere('penugasan_diatur', false);
            })
            ->pluck('mata_pelajaran')
            ->flatMap(fn ($value) => collect(explode(',', (string) $value))
                ->map(fn (string $item) => trim($item)))
            ->filter(fn (string $nama) => $nama !== '')
            ->map(fn (string $nama) => $master[mb_strtolower($nama)] ?? null)
            ->filter();

        return $diatur->concat($belumDiatur)
            ->unique(fn (string $nama) => mb_strtolower($nama))
            ->sort(fn (string $a, string $b) => strcasecmp($a, $b))
            ->values()
            ->all();
    }

    /**
     * @param  array{nama: string, nis: string, email: string, mapel: string, status: string, password: string|null}
     */
    protected function validated(Request $request, ?User $user = null): array
    {
        $validated = $request->validate([
            'nis' => [
                'required',
                'string',
                'max:20',
                'regex:/^[A-Za-z0-9\-\/]+$/',
                Rule::unique('users', 'nip')->ignore($user?->id),
            ],
            'nama' => ['required', 'string', 'max:120'],
            'email' => [
                'required',
                'string',
                'email',
                'max:120',
                Rule::unique('users', 'email')->ignore($user?->id),
            ],
            'mapel_ids' => ['sometimes', 'array'],
            'mapel_ids.*' => ['required', 'integer', 'distinct', 'exists:mata_pelajaran,id'],
            'base_assignments' => ['present_with:assignments', 'array'],
            'base_assignments.*.mata_pelajaran_id' => ['required', 'integer', 'exists:mata_pelajaran,id'],
            'base_assignments.*.kelas_ids' => ['required', 'array', 'min:1'],
            'base_assignments.*.kelas_ids.*' => ['required', 'integer', 'distinct', 'exists:kelas,id'],
            'assignments' => ['sometimes', 'array'],
            'assignments.*.mata_pelajaran_id' => ['required', 'integer', 'distinct', 'exists:mata_pelajaran,id'],
            'assignments.*.kelas_ids' => ['required', 'array', 'min:1'],
            'assignments.*.kelas_ids.*' => ['required', 'integer', 'distinct', 'exists:kelas,id'],
            'confirm_deletions' => ['sometimes', 'boolean'],
            'mapel' => ['nullable', 'string', 'max:120'],
            'status' => ['required', Rule::in(self::STATUSES)],
            'password' => [
                'nullable',
                'string',
                'min:'.PasswordPolicy::MIN_LENGTH,
                'regex:/[A-Z]/',
                'regex:/[0-9]/',
            ],
        ], [
            'nis.required' => 'NIP wajib diisi.',
            'nis.regex' => 'NIP hanya boleh berisi huruf, angka, tanda hubung, atau garis miring.',
            'nis.unique' => 'NIP sudah dipakai guru lain.',
            'nama.required' => 'Nama guru wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah dipakai akun lain.',
            'status.in' => 'Status akun tidak valid.',
            'mapel_ids.*.exists' => 'Mata pelajaran yang dipilih tidak tersedia.',
            'mapel_ids.*.distinct' => 'Mata pelajaran tidak boleh dipilih lebih dari sekali.',
            'assignments.*.mata_pelajaran_id.exists' => 'Mata pelajaran tidak ditemukan.',
            'assignments.*.kelas_ids.*.exists' => 'Kelas tidak ditemukan.',
            'password.min' => 'Password minimal terdiri dari '.PasswordPolicy::MIN_LENGTH.' karakter.',
            'password.regex' => 'Password harus mengandung huruf besar dan angka.',
        ]);

        $mapelIds = $validated['mapel_ids'] ?? [];
        $mapelNames = $mapelIds !== []
            ? MataPelajaran::query()->whereIn('id', $mapelIds)->orderBy('nama')->pluck('nama')
                ->map(fn ($nama) => trim((string) $nama))->filter()->values()->all()
            : [trim((string) ($validated['mapel'] ?? ''))];
        $mapelNames = array_values(array_filter($mapelNames, fn (string $nama) => $nama !== ''));

        return [
            'nama' => trim($validated['nama']),
            'nis' => trim($validated['nis']),
            'email' => mb_strtolower(trim($validated['email'])),
            'mapel' => implode(', ', $mapelNames),
            'mapel_ids' => array_values(array_map('intval', $mapelIds)),
            'assignments_provided' => array_key_exists('assignments', $validated),
            'base_assignments' => $validated['base_assignments'] ?? [],
            'assignments' => $validated['assignments'] ?? [],
            'confirm_deletions' => (bool) ($validated['confirm_deletions'] ?? false),
            'status' => $validated['status'],
            'password' => $validated['password'] ?? null,
        ];
    }

    /** Pilihan mapel profil memakai master data; penugasan kelas tetap dikelola terpisah. */
    protected function mapelIdsForForm(User $user, array $mapelNames, ?Collection $mapelMaster = null): array
    {
        if ($this->penugasan->sudahDiatur($user)) {
            $ids = $user->relationLoaded('penugasanMengajar')
                ? $user->penugasanMengajar->pluck('mata_pelajaran_id')
                : $user->penugasanMengajar()->distinct()->pluck('mata_pelajaran_id');

            return $ids
                ->map(fn ($id) => (int) $id)->unique()->values()->all();
        }

        $namaProfil = collect($mapelNames)
            ->map(fn (string $nama) => mb_strtolower(trim($nama)))
            ->filter()
            ->unique()
            ->flip();

        return ($mapelMaster ?? MataPelajaran::query()->get(['id', 'nama']))
            ->groupBy(fn (MataPelajaran $mapel) => mb_strtolower(trim((string) $mapel->nama)))
            ->filter(fn ($items, string $nama) => $namaProfil->has($nama) && $items->count() === 1)
            ->map(fn ($items) => (int) $items->first()->id)
            ->values()
            ->all();
    }

    protected function ensureGuru(User $user): void
    {
        if ($user->role !== 'guru') {
            abort(404);
        }
    }

    /**
     * Filter yang sama seperti di browser supaya hasil export sama dengan
     * yang terlihat di tabel.
     */
    protected function lolosFilter(User $user, Request $request): bool
    {
        $status = trim((string) $request->input('status'));
        $mapel = trim((string) $request->input('mapel'));
        $q = trim((string) $request->input('q'));

        if ($status !== '' && $user->status !== $status) {
            return false;
        }

        if ($mapel !== '') {
            $mapelGuru = array_map('trim', explode(',', $this->labelMapel($user)));

            if (! in_array($mapel, $mapelGuru, true)) {
                return false;
            }
        }

        if ($q !== '') {
            $q = mb_strtolower($q);

            $cocok = str_contains(mb_strtolower($user->name), $q)
                || str_contains((string) $user->nip, $q)
                || str_contains(mb_strtolower((string) $user->email), $q);

            if (! $cocok) {
                return false;
            }
        }

        return true;
    }
}
