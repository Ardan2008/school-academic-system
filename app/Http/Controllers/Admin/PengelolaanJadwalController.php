<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Guru\PenyesuaianJadwalRequest;
use App\Models\JadwalPelajaran;
use App\Models\KelasRombel;
use App\Models\MataPelajaran;
use App\Models\Ruangan;
use App\Models\SesiJamBelajar;
use App\Models\User;
use App\Services\GuruAkademik;
use App\Services\JadwalGuruService;
use App\Services\JadwalManajemenService;
use App\Services\JadwalVisibilitasSiswaService;
use App\Services\JamBelajar;
use App\Services\PenugasanMengajarService;
use App\Services\XlsxExportService;
use App\Support\Kelas;
use App\Support\NamaJurusan;
use App\Support\Periode;
use App\Support\StrukturKelas;
use App\Support\Waktu;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class PengelolaanJadwalController extends Controller
{
    public function __construct(
        private readonly GuruAkademik $akademik,
        private readonly JamBelajar $jamBelajar,
        private readonly JadwalGuruService $jadwalGuru,
        private readonly JadwalManajemenService $manajemen,
        private readonly PenugasanMengajarService $penugasan,
        private readonly JadwalVisibilitasSiswaService $visibilitas,
    ) {}

    public function index(Request $request): View
    {
        return view('dashboard.admin.pengelolaan-jadwal.index', $this->dataIndex($request));
    }

    /** @return array<string, mixed> */
    protected function dataIndex(Request $request, string $sudutPandang = 'kelas'): array
    {
        $admin = $this->admin($request);
        $periode = $this->periode($request);
        $konfigurasiJam = $this->jamBelajar->konfigurasi();
        $hariAktif = $this->jamBelajar->hariAktif($konfigurasiJam);
        $filters = $this->filters($request);
        $rombelTerpilih = $this->normalisasiRombel($filters['rombel']);
        $analysis = $this->jadwalGuru->analisisSemua($periode, $konfigurasiJam, $rombelTerpilih);
        $analysis['items'] = $this->visibilitas->tandaiSemua($analysis['items']);

        $filterTampil = $filters;
        $filterTampil['cari'] = '';
        $items = $this->filterItems($analysis['items'], $filterTampil, $hariAktif);
        $itemsTampil = $items;

        $filterTimeline = $filterTampil;
        $filterTimeline['hari'] = '';
        $itemsTimeline = $this->filterItems($analysis['items'], $filterTimeline, $hariAktif);

        $perHalaman = 10;
        $halamanAkhir = max(1, (int) ceil(count($items) / $perHalaman));
        $halamanSekarang = max(1, (int) $request->query('page', 1));

        if ($halamanSekarang > $halamanAkhir) {
            throw new HttpResponseException(redirect($request->fullUrlWithQuery(['page' => $halamanAkhir])));
        }

        $daftarJadwal = new LengthAwarePaginator(
            array_slice($items, ($halamanSekarang - 1) * $perHalaman, $perHalaman),
            count($items),
            $perHalaman,
            $halamanSekarang,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        $kelasMaster = collect(KelasRombel::urutkan(
            KelasRombel::query()->get(['id', 'kelas', 'jurusan'])->all(),
        ));
        $ruangOptions = JadwalPelajaran::query()
            ->whereNotNull('ruang')
            ->where('ruang', '!=', '')
            ->distinct()
            ->orderBy('ruang')
            ->pluck('ruang');

        $kelas = collect($items)
            ->map(fn (array $item): array => [
                'kelas' => Kelas::normalize((string) $item['kelas']),
                'jurusan' => trim((string) $item['jurusan']),
            ])
            ->unique(fn (array $item): string => $item['jurusan'].'|'.$item['kelas'])
            ->sort(fn (array $a, array $b): int => strcasecmp($a['jurusan'], $b['jurusan'])
                ?: StrukturKelas::bandingkanKelas($a['kelas'], $b['kelas']))
            ->values();
        $perHariTampil = collect($hariAktif)
            ->mapWithKeys(fn (string $nama) => [
                $nama => collect($itemsTampil)->where('hari', $nama)->values()->all(),
            ]);
        $perHariTimeline = collect($hariAktif)
            ->mapWithKeys(fn (string $nama) => [
                $nama => collect($itemsTimeline)->where('hari', $nama)->values()->all(),
            ]);

        $saran = $this->filterSaran($analysis['saran'], $filters);
        $bentrokGroups = $this->filterBentrok($analysis['bentrok'], $filters);
        $catatanPerhatian = $analysis['catatan'];

        $editId = trim((string) $request->query('edit', ''));
        $formJadwal = ctype_digit($editId)
            ? JadwalPelajaran::with(['guru', 'mataPelajaran', 'ruanganMaster'])->find((int) $editId)
            : null;
        $ruanganOptions = Ruangan::query()
            ->where(function ($query) use ($formJadwal): void {
                $query->where('status', 'Aktif');
                if ((int) $formJadwal?->room_id > 0) {
                    $query->orWhereKey((int) $formJadwal->room_id);
                }
            })
            ->orderBy('kode')
            ->get();
        $guruIdTersimpan = (int) ($formJadwal?->guru_id ?? 0);
        $guruIdLama = (int) old('guru_id', 0);

        $guruOptions = User::query()
            ->where('role', 'guru')
            ->where(function ($query) use ($guruIdTersimpan, $guruIdLama): void {
                $query->where('status', User::STATUS_AKTIF);

                if ($guruIdTersimpan > 0) {
                    $query->orWhere('id', $guruIdTersimpan);
                }

                if ($guruIdLama > 0 && $guruIdLama !== $guruIdTersimpan) {
                    $query->orWhere('id', $guruIdLama);
                }
            })
            ->orderBy('name')
            ->get(['id', 'name', 'penugasan_diatur', 'mata_pelajaran']);

        $mapelOptions = MataPelajaran::query()->orderBy('nama')->get(['id', 'nama', 'kode']);
        $mapelById = $mapelOptions->keyBy(fn (MataPelajaran $item) => (int) $item->id);

        $rombelOptions = $kelasMaster
            ->map(fn (KelasRombel $item): array => [
                'value' => Kelas::normalize((string) $item->kelas).'|'.NamaJurusan::kanonik(trim((string) $item->jurusan)),
                'label' => Kelas::normalize((string) $item->kelas)
                    .(trim((string) $item->jurusan) !== '' ? ' · '.NamaJurusan::kanonik(trim((string) $item->jurusan)) : ''),
                'tingkat' => (string) (Kelas::tingkat(Kelas::normalize((string) $item->kelas)) ?? ''),
                'detail' => NamaJurusan::kanonik(trim((string) $item->jurusan)),
            ])
            ->unique('value')
            ->sortBy('label', SORT_NATURAL)
            ->values();

        $penugasanOptions = $guruOptions
            ->map(function (User $guru) use ($mapelById): array {
                // Jadwal hanya boleh memakai pasangan eksplisit yang tersimpan
                // di penugasan_mengajar, sama dengan syarat backend.
                $pasangan = $this->penugasan->pasangan($guru);

                return [
                    'guru_id' => (int) $guru->id,
                    'guru' => (string) $guru->name,
                    'pairs' => $pasangan
                        ->map(function (array $item) use ($mapelById): array {
                            $namaMapel = $mapelById->get((int) $item['mata_pelajaran_id'])?->nama ?? 'Mata Pelajaran';

                            return [
                                'mapel_id' => (int) $item['mata_pelajaran_id'],
                                'mapel' => $namaMapel,
                                'rombel' => Kelas::normalize((string) $item['kelas']).'|'.NamaJurusan::kanonik((string) $item['jurusan']),
                                'label' => $namaMapel.' — '.Kelas::normalize((string) $item['kelas'])
                                    .(trim((string) $item['jurusan']) !== '' ? ' · '.NamaJurusan::kanonik((string) $item['jurusan']) : ' · Semua Jurusan'),
                            ];
                        })
                        ->values()
                        ->all(),
                ];
            })
            ->values();

        $penugasanPerKelas = [];
        foreach ($penugasanOptions as $penugasanGuru) {
            foreach ($penugasanGuru['pairs'] as $pasangan) {
                $penugasanPerKelas[$pasangan['rombel']][] = [
                    'guru_id' => $penugasanGuru['guru_id'],
                    'mapel_id' => $pasangan['mapel_id'],
                    'mapel' => $pasangan['mapel'],
                ];
            }
        }

        $kelasDropdown = $kelasMaster
            ->map(function (KelasRombel $item) use ($penugasanPerKelas): array {
                $jurusan = NamaJurusan::kanonik(trim((string) $item->jurusan));
                $kelas = Kelas::normalize((string) $item->kelas);
                $nilai = $kelas.'|'.$jurusan;

                return [
                    'id' => (int) $item->id,
                    'value' => $nilai,
                    'label' => $kelas.($jurusan !== '' ? ' · '.$jurusan : ' · Semua Jurusan'),
                    'penugasan' => $penugasanPerKelas[$nilai] ?? [],
                ];
            })
            ->values()
            ->all();

        $masterTidakLengkap = [];
        if ($guruOptions->isEmpty()) {
            $masterTidakLengkap[] = 'Data Guru';
        }
        if ($kelasMaster->isEmpty()) {
            $masterTidakLengkap[] = 'Data Kelas';
        }
        if ($mapelOptions->isEmpty()) {
            $masterTidakLengkap[] = 'Data Mata Pelajaran';
        }
        if (! collect($penugasanOptions)->contains(fn (array $item): bool => $item['pairs'] !== [])) {
            $masterTidakLengkap[] = 'Penugasan Mengajar';
        }

        $mapelForm = $mapelById->get((int) ($formJadwal?->mata_pelajaran_id ?? 0));

        $hari = in_array($filters['hari'], $hariAktif, true) ? $filters['hari'] : null;
        $hariIni = JadwalPelajaran::hariIni();
        $sesiOptions = $this->jamBelajar->opsiPelajaran();
        $sesiGrid = $this->jamBelajar->sesi()->values()->all();
        $rentangOperasional = collect($hariAktif)
            ->mapWithKeys(fn (string $namaHari) => [$namaHari => $konfigurasiJam->rentang($namaHari)])
            ->filter()
            ->all();

        if ($sesiOptions === []) {
            $masterTidakLengkap[] = 'Pengaturan Jam Belajar';
        }

        $sekarang = Waktu::zona(now())->locale('id');
        $senin = $sekarang->copy()->startOfWeek(Carbon::MONDAY);
        $tanggalPekan = collect($hariAktif)
            ->mapWithKeys(function (string $nama) use ($senin): array {
                $posisi = (int) array_search($nama, JadwalPelajaran::HARI, true);

                return [$nama => $senin->copy()->addDays($posisi)->translatedFormat('d M')];
            })
            ->all();

        $stats = [
            [
                'key' => 'mapel',
                'label' => 'Total Mata Pelajaran',
                'value' => collect($itemsTampil)->pluck('mapel_id')->filter()->unique()->count(),
                'icon' => 'book-open',
                'warna' => '#1B4F9E',
                'latar' => '#E8F1FF',
            ],
            [
                'key' => 'total',
                'label' => 'Total Jam Pelajaran',
                'value' => count($itemsTampil),
                'icon' => 'clock',
                'warna' => '#1A6BDB',
                'latar' => '#E8F1FF',
            ],
            [
                'key' => 'guru',
                'label' => 'Guru Pengampu',
                'value' => collect($itemsTampil)->pluck('guru_id')->filter()->unique()->count(),
                'icon' => 'users',
                'warna' => '#7A4300',
                'latar' => '#FFF1D6',
            ],
            [
                'key' => 'hari',
                'label' => 'Hari Belajar',
                'value' => collect($itemsTampil)->pluck('hari')->filter()->unique()->count(),
                'icon' => 'calendar-days',
                'warna' => '#0B6554',
                'latar' => '#DCF4EE',
            ],
        ];

        $routePrefix = $sudutPandang === 'guru'
            ? 'dashboard.admin.jadwal-mengajar'
            : 'dashboard.admin.pengelolaan-jadwal';
        $bukaModal = ($formJadwal !== null || $request->query('tambah') === '1')
            && ($request->query('sudut_pandang', '') === '' || $request->query('sudut_pandang') === $sudutPandang);

        return [
            'admin' => $admin,
            'periode' => $periode,
            'periodeOptions' => $this->periodeOptions(),
            'filters' => $filters,
            'mode' => 'admin',
            'bisaKelola' => true,
            'sudutPandang' => $sudutPandang,
            'items' => $items,
            'itemsTimeline' => $itemsTimeline,
            'perHariTimeline' => $perHariTimeline,
            'kelas' => $kelas,
            'analysis' => $analysis,
            'saran' => $saran,
            'bentrokGroups' => $bentrokGroups,
            'catatanPerhatian' => $catatanPerhatian,
            'hariAktif' => $hariAktif,
            'hari' => $hari,
            'hariIni' => $hariIni,
            'konfigurasiJam' => $konfigurasiJam,
            'guruOptions' => $guruOptions,
            'mapel' => $mapelOptions,
            'mapelForm' => $mapelForm,
            'mapelOptions' => $mapelOptions,
            'rombelOptions' => $rombelOptions,
            'penugasanOptions' => $penugasanOptions,
            'kelasDropdown' => $kelasDropdown,
            'kelasMaster' => $kelasMaster,
            'ruangOptions' => $ruangOptions,
            'ruanganOptions' => $ruanganOptions,
            'masterTidakLengkap' => $masterTidakLengkap,
            'daftarJadwal' => $daftarJadwal,
            'formJadwal' => $formJadwal,
            'sesiOptions' => $sesiOptions,
            'sesiGrid' => $sesiGrid,
            'jamOperasional' => [
                'mulai' => $konfigurasiJam->jamMasukLabel(),
                'selesai' => $konfigurasiJam->jamSelesaiLabel(),
            ],
            'pekanLabel' => $this->labelPekan($senin, $hariAktif),
            'tanggalPekan' => $tanggalPekan,
            'todayIso' => $sekarang->toDateString(),
            'pekanStartIso' => $senin->toDateString(),
            'nowLabel' => $sekarang->format('H:i'),
            'stats' => $stats,
            'bukaModal' => $bukaModal,
            'rombelTerpilih' => $rombelTerpilih,
            'rentangOperasional' => $rentangOperasional,
            'routeNames' => [
                'index' => $routePrefix.'.index',
                'export' => $routePrefix.'.export',
                'store' => $routePrefix.'.store',
                'update' => $routePrefix.'.update',
                'destroy' => $routePrefix.'.destroy',
                'intent' => $routePrefix.'.intent',
            ],
        ];
    }

    public function export(Request $request): Response
    {
        $this->admin($request);
        $periode = $this->periode($request);
        $konfigurasiJam = $this->jamBelajar->konfigurasi();
        $hariAktif = $this->jamBelajar->hariAktif($konfigurasiJam);
        $filters = $this->filters($request);

        $analysis = $this->jadwalGuru->analisisSemua($periode, $konfigurasiJam);
        $items = collect($this->filterItems($analysis['items'], $filters, $hariAktif))
            ->unique('id')
            ->values();

        $sekarang = Waktu::zona(now())->locale('id');
        $senin = $sekarang->copy()->startOfWeek(Carbon::MONDAY);
        $tanggalPekan = collect($hariAktif)
            ->mapWithKeys(function (string $nama) use ($senin): array {
                $posisi = (int) array_search($nama, JadwalPelajaran::HARI, true);

                return [$nama => $senin->copy()->addDays($posisi)->translatedFormat('d M')];
            })
            ->all();

        $baris = $items
            ->map(fn (array $item, int $indeks): array => [
                $indeks + 1,
                (string) $item['guru'],
                (string) $item['hari'],
                (string) ($tanggalPekan[$item['hari']] ?? '-'),
                (string) $item['sesi_label'],
                (string) $item['mulai'],
                (string) $item['selesai'],
                (string) $item['mapel'],
                (string) $item['kelas'],
                (string) $item['jurusan'],
                (string) $item['ruang'],
                (string) $item['status_label'],
            ])
            ->all();

        $judulSeri = [
            'No',
            'Guru',
            'Hari',
            'Tanggal',
            'Sesi',
            'Jam Mulai',
            'Jam Selesai',
            'Mata Pelajaran',
            'Kelas',
            'Jurusan',
            'Ruang',
            'Status',
        ];

        $keterangan = 'Periode '.Periode::label($periode['tahun_ajaran'], $periode['semester'])
            .' · Diunduh '.$sekarang->format('d M Y H:i')
            .' · '.$items->count().' jadwal'
            .($filters['guru_id'] > 0 ? ' · Guru dipilih' : '')
            .($filters['hari'] !== '' ? ' · '.$filters['hari'] : '');

        $response = app(XlsxExportService::class)->download(
            'jadwal-mengajar-admin-'.now()->format('Ymd-His').'.xlsx',
            'Jadwal Mengajar',
            $judulSeri,
            $baris,
            [
                'subjudul' => $keterangan,
                'sheet' => 'Jadwal Mengajar',
                'text_columns' => [2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12],
            ]
        );
        $response->headers->set('Cache-Control', 'no-store, no-cache');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Total-Jadwal', (string) $items->count());

        return $response;
    }

    public function store(Request $request): RedirectResponse
    {
        $admin = $this->admin($request);
        $periode = $this->periodeMutasi($request);

        try {
            $guru = $this->guruTarget($request);
        } catch (ValidationException $exception) {
            return redirect()->route($this->indexRoute($request), array_filter([
                'tambah' => 1,
                'tahun_ajaran' => $periode['tahun_ajaran'],
                'semester' => $periode['semester'],
            ]))
                ->withErrors($exception->errors())
                ->withInput()
                ->with('error', 'Gagal menambahkan jadwal. '.$this->pesanValidasi($exception));
        }

        $peringatan = null;
        try {
            $validator = DB::transaction(function () use ($request, $guru, $periode, $admin, &$peringatan) {
                $this->manajemen->kunciHari($periode, (string) $request->input('hari', ''));
                $validator = $this->manajemen->validator($request, $guru, null, $periode);

                if ($validator->fails()) {
                    return $validator;
                }

                $peringatan = $this->manajemen->peringatanPenugasan($request);
                $this->manajemen->simpan($request, $guru, $admin, $periode);

                return $validator;
            });
        } catch (ValidationException $exception) {
            return redirect()->route($this->indexRoute($request), array_filter([
                'tambah' => 1,
                'tahun_ajaran' => $periode['tahun_ajaran'],
                'semester' => $periode['semester'],
            ]))
                ->withErrors($exception->errors())
                ->withInput()
                ->with('error', 'Gagal menambahkan jadwal. '.$this->pesanValidasi($exception));
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route($this->indexRoute($request), array_filter([
                'tambah' => 1,
                'tahun_ajaran' => $periode['tahun_ajaran'],
                'semester' => $periode['semester'],
            ]))->with('error', 'Gagal menambahkan jadwal. Silakan coba lagi.');
        }

        if ($validator->errors()->isNotEmpty()) {
            return redirect()->route($this->indexRoute($request), array_filter([
                'tambah' => 1,
                'tahun_ajaran' => $periode['tahun_ajaran'],
                'semester' => $periode['semester'],
            ]))
                ->withErrors($validator->errors())
                ->withInput()
                ->with('error', 'Gagal menambahkan jadwal. '.$validator->errors()->first());
        }

        $redirect = redirect()->route($this->indexRoute($request))
            ->with('success', 'Jadwal pelajaran berhasil ditambahkan.');

        return $peringatan !== null && $peringatan !== ''
            ? $redirect->with('warning', 'Jadwal disimpan sebagai Draft, tetapi '.$peringatan)
            : $redirect;
    }

    public function update(Request $request, JadwalPelajaran $jadwal): RedirectResponse
    {
        $admin = $this->admin($request);
        $periode = $this->periodeMutasi($request);

        if (! $request->filled('guru_id') && $jadwal->guru_id !== null) {
            $request->merge(['guru_id' => $jadwal->guru_id]);
        }
        if (! $request->filled('mata_pelajaran_id') && $jadwal->mata_pelajaran_id !== null) {
            $request->merge(['mata_pelajaran_id' => $jadwal->mata_pelajaran_id]);
        }

        try {
            $guru = $this->guruTarget($request, $jadwal);
        } catch (ValidationException $exception) {
            return redirect()->route($this->indexRoute($request), array_filter([
                'edit' => $jadwal->id,
                'tahun_ajaran' => $periode['tahun_ajaran'],
                'semester' => $periode['semester'],
            ]))
                ->withErrors($exception->errors())
                ->withInput()
                ->with('error', 'Gagal memperbarui jadwal. '.$this->pesanValidasi($exception));
        }

        $peringatan = null;
        try {
            $validator = DB::transaction(function () use ($request, $guru, $jadwal, $periode, $admin, &$peringatan) {
                $this->manajemen->kunciHari($periode, (string) $request->input('hari', ''));
                $validator = $this->manajemen->validator($request, $guru, $jadwal, $periode);

                if ($validator->fails()) {
                    return $validator;
                }

                $peringatan = $this->manajemen->peringatanPenugasan($request);
                $this->manajemen->ubah($request, $guru, $jadwal, $admin, $periode);

                return $validator;
            });
        } catch (ValidationException $exception) {
            return redirect()->route($this->indexRoute($request), array_filter([
                'edit' => $jadwal->id,
                'tahun_ajaran' => $periode['tahun_ajaran'],
                'semester' => $periode['semester'],
            ]))
                ->withErrors($exception->errors())
                ->withInput()
                ->with('error', 'Gagal memperbarui jadwal. '.$this->pesanValidasi($exception));
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route($this->indexRoute($request), array_filter([
                'edit' => $jadwal->id,
                'tahun_ajaran' => $periode['tahun_ajaran'],
                'semester' => $periode['semester'],
            ]))->with('error', 'Gagal memperbarui jadwal. Silakan coba lagi.');
        }

        if ($validator->errors()->isNotEmpty()) {
            return redirect()->route($this->indexRoute($request), array_filter([
                'edit' => $jadwal->id,
                'tahun_ajaran' => $periode['tahun_ajaran'],
                'semester' => $periode['semester'],
            ]))
                ->withErrors($validator->errors())
                ->withInput()
                ->with('error', 'Gagal memperbarui jadwal. '.$validator->errors()->first());
        }

        $redirect = redirect()->route($this->indexRoute($request))
            ->with('success', 'Jadwal pelajaran berhasil diperbarui.');

        return $peringatan !== null && $peringatan !== ''
            ? $redirect->with('warning', 'Perubahan disimpan, tetapi '.$peringatan)
            : $redirect;
    }

    public function destroy(Request $request, JadwalPelajaran $jadwal): RedirectResponse|JsonResponse
    {
        $admin = $this->admin($request);

        try {
            DB::transaction(function () use ($jadwal, $admin): void {
                $periode = [
                    'tahun_ajaran' => (string) $jadwal->tahun_ajaran,
                    'semester' => (string) $jadwal->semester,
                ];
                $this->manajemen->kunciHari($periode, (string) $jadwal->hari);
                $this->manajemen->hapus($jadwal, $admin);
            });
        } catch (Throwable $exception) {
            report($exception);

            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Gagal menghapus jadwal. Silakan coba lagi.',
                ], 500);
            }

            return redirect()->route($this->indexRoute($request))
                ->with('error', 'Gagal menghapus jadwal. Silakan coba lagi.');
        }

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Jadwal berhasil dihapus.',
                'data' => ['id' => $jadwal->id],
            ]);
        }

        return redirect()->route($this->indexRoute($request))
            ->with('success', 'Jadwal berhasil dihapus.');
    }

    public function intent(Request $request): JsonResponse
    {
        $admin = $this->admin($request);
        $intent = trim((string) $request->input('intent', ''));
        $validator = Validator::make(
            $request->all(),
            PenyesuaianJadwalRequest::aturan(),
            PenyesuaianJadwalRequest::pesan(),
        );

        if ($validator->fails()) {
            $pesan = $validator->errors()->first();

            return response()->json([
                'status' => 'error',
                'message' => str_starts_with($intent, 'publikasikan')
                    ? 'Gagal memublikasikan jadwal. '.$pesan
                    : $pesan,
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        $periode = $this->periodeMutasi($request);

        try {
            if ($intent === 'ruangan-tersedia') {
                $jadwalId = (int) $request->input('jadwal_id', 0);
                $hari = (string) $request->input('hari', '');
                $sesi = SesiJamBelajar::query()->find((int) $request->input('sesi_id', 0));
                $roomIdTerpilih = (int) $request->input('room_id', 0);
                $mulai = $sesi === null ? '' : substr((string) $sesi->jam_mulai, 0, 5);
                $selesai = $sesi === null ? '' : substr((string) $sesi->jam_selesai, 0, 5);

                $ruanganTersedia = $this->jadwalGuru->ruanganUntukSlot(
                    $periode,
                    $hari,
                    $mulai,
                    $selesai,
                    $jadwalId > 0 ? $jadwalId : null,
                    $roomIdTerpilih > 0 ? $roomIdTerpilih : null,
                );

                return response()->json([
                    'status' => 'success',
                    'data' => [
                        'slot_lengkap' => $hari !== '' && $sesi !== null,
                        'ruangan' => $ruanganTersedia,
                    ],
                ]);
            }

            if ($intent === 'cek-bentrok') {
                $guru = $this->guruTarget($request);
                $jadwalId = (int) $request->input('jadwal_id', 0);
                $jadwal = $jadwalId > 0
                    ? JadwalPelajaran::query()->find($jadwalId)
                    : null;

                if ($jadwalId > 0 && $jadwal === null) {
                    throw ValidationException::withMessages([
                        'jadwal_id' => 'Jadwal tidak ditemukan atau sudah dihapus.',
                    ]);
                }

                $validatorJadwal = $this->manajemen->validator($request, $guru, $jadwal, $periode);
                $sesi = SesiJamBelajar::find((int) $request->input('sesi_id', 0));
                $hariCek = (string) $request->input('hari', '');
                $mulaiCek = $sesi === null ? '' : substr((string) $sesi->jam_mulai, 0, 5);
                $selesaiCek = $sesi === null ? '' : substr((string) $sesi->jam_selesai, 0, 5);
                $roomIdCek = (int) $request->input('room_id', 0);

                $hasil = $this->jadwalGuru->cekBentrok([
                    'periode' => $periode,
                    'hari' => $hariCek,
                    'rombel' => (string) $request->input('rombel', ''),
                    'ruang' => (string) $request->input('ruang', ''),
                    'room_id' => $request->input('room_id'),
                    'jam_mulai' => $mulaiCek,
                    'jam_selesai' => $selesaiCek,
                    'sesi_label' => $sesi === null
                        ? 'Sesi —'
                        : 'Sesi '.$this->jamBelajar->nomorPelajaran($sesi).' · '.$sesi->waktuLabel(),
                ], $guru, $jadwal?->id);

                $hasil['ruangan_tersedia'] = $this->jadwalGuru->ruanganUntukSlot(
                    $periode,
                    $hariCek,
                    $mulaiCek,
                    $selesaiCek,
                    $jadwal?->id,
                    $roomIdCek > 0 ? $roomIdCek : null,
                );

                if ($validatorJadwal->fails()) {
                    $hasil['aman'] = false;
                    $hasil['pesan'] = $validatorJadwal->errors()->first();
                }

                return response()->json(['status' => 'success', 'data' => $hasil]);
            }

            if ($intent === 'detail-bentrok') {
                $periode = $this->periodeMutasi($request);
                $jadwal = $this->jadwalIntent($request);
                $hasil = $this->jadwalGuru->detailBentrok((int) $jadwal->id, $periode);

                if ($hasil === null) {
                    throw ValidationException::withMessages([
                        'jadwal_id' => 'Jadwal ini tidak lagi mengalami bentrok. Muat ulang halaman jadwal.',
                    ]);
                }

                return response()->json(['status' => 'success', 'data' => $hasil]);
            }

            if ($intent === 'pratinjau-bentrok') {
                $periode = $this->periodeMutasi($request);
                $jadwal = $this->jadwalIntent($request);
                $hasil = $this->jadwalGuru->pratinjauPemindahan(
                    (int) $jadwal->id,
                    trim((string) $request->input('hari', '')),
                    (int) $request->input('sesi_id', 0),
                    $periode,
                );

                return response()->json(['status' => 'success', 'data' => $hasil]);
            }

            if ($intent === 'pindahkan-bentrok') {
                $periode = $this->periodeMutasi($request);
                $jadwal = $this->jadwalIntent($request);
                $hasil = $this->jadwalGuru->pindahkanJadwalBentrok(
                    (int) $jadwal->id,
                    trim((string) $request->input('hari', '')),
                    (int) $request->input('sesi_id', 0),
                    $periode,
                    $admin,
                );

                return response()->json([
                    'status' => 'success',
                    'message' => 'Jadwal berhasil dipindahkan dan divalidasi ulang.',
                    'data' => $hasil,
                ]);
            }

            if ($intent === 'sesuaikan-massal') {
                $hasil = $this->jadwalGuru->terapkanPerubahanAdmin(
                    $request->input('perubahan', []),
                    $periode,
                    $admin,
                );

                return response()->json([
                    'status' => 'success',
                    'message' => $hasil['jumlah'].' perubahan berhasil diterapkan.',
                    'data' => $hasil,
                ]);
            }

            if ($intent === 'publikasikan') {
                $jadwal = $this->jadwalIntent($request);
                $this->manajemen->publikasikan($jadwal, $admin);
                $pesan = 'Jadwal berhasil dipublikasikan.';
                $request->session()->flash('success', $pesan);

                return response()->json([
                    'status' => 'success',
                    'message' => $pesan,
                    'data' => ['id' => (int) $jadwal->id],
                ]);
            }

            if ($intent === 'publikasikan-semua') {
                $rombel = $this->normalisasiRombel((string) $request->input('rombel', ''));
                $hasil = $this->manajemen->publikasikanSemua($periode, $admin, $rombel);
                $pesan = $hasil['jumlah'] === 0
                    ? 'Tidak ada jadwal draft untuk dipublikasikan.'
                    : $hasil['jumlah'].' jadwal draft berhasil dipublikasikan.';
                $request->session()->flash('success', $pesan);

                return response()->json([
                    'status' => 'success',
                    'message' => $pesan,
                    'data' => $hasil,
                ]);
            }

            $hasil = $this->jadwalGuru->batalkanPerubahanAdmin((string) $request->input('batch', ''), $admin);

            return response()->json([
                'status' => 'success',
                'message' => $hasil['jumlah'].' jadwal berhasil dikembalikan.',
                'data' => $hasil,
            ]);
        } catch (ModelNotFoundException $exception) {
            $pesan = 'Jadwal tidak ditemukan. Muat ulang halaman dan coba lagi.';

            return response()->json([
                'status' => 'error',
                'message' => str_starts_with($intent, 'publikasikan') ? 'Gagal memublikasikan jadwal. '.$pesan : $pesan,
                'errors' => ['jadwal_id' => ['Jadwal tidak ditemukan atau sudah dihapus.']],
            ], 422);
        } catch (ValidationException $exception) {
            $pesan = $exception->errors()[array_key_first($exception->errors())][0] ?? 'Perubahan tidak valid.';

            return response()->json([
                'status' => 'error',
                'message' => str_starts_with($intent, 'publikasikan') ? 'Gagal memublikasikan jadwal. '.$pesan : $pesan,
                'errors' => $exception->errors(),
            ], 422);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'status' => 'error',
                'message' => str_starts_with($intent, 'publikasikan')
                    ? 'Gagal memublikasikan jadwal. Silakan coba lagi.'
                    : 'Perubahan jadwal gagal diterapkan. Silakan coba lagi.',
            ], 500);
        }
    }

    protected function pesanValidasi(ValidationException $exception): string
    {
        $errors = $exception->errors();

        return $errors[array_key_first($errors)][0] ?? 'Perubahan tidak valid.';
    }

    protected function jadwalIntent(Request $request): JadwalPelajaran
    {
        $jadwal = JadwalPelajaran::query()->find((int) $request->input('jadwal_id', 0));

        if ($jadwal === null) {
            throw ValidationException::withMessages([
                'jadwal_id' => 'Jadwal tidak ditemukan atau sudah dihapus.',
            ]);
        }

        return $jadwal;
    }

    protected function admin(Request $request): User
    {
        $admin = $request->user();

        if (! $admin instanceof User || $admin->role !== 'admin') {
            abort(403);
        }

        return $admin;
    }

    protected function sudutPandang(Request $request): string
    {
        $namaRute = (string) $request->route()?->getName();

        return str_contains($namaRute, 'dashboard.admin.jadwal-mengajar') ? 'guru' : 'kelas';
    }

    protected function indexRoute(Request $request): string
    {
        return $this->sudutPandang($request) === 'guru'
            ? 'dashboard.admin.jadwal-mengajar.index'
            : 'dashboard.admin.pengelolaan-jadwal.index';
    }

    protected function guruTarget(Request $request, ?JadwalPelajaran $jadwal = null): User
    {
        $id = $jadwal !== null
            ? (int) $request->input('guru_id', $jadwal->guru_id)
            : (int) $request->input('guru_id', 0);
        $guru = User::query()->find($id);

        if ($guru === null || $guru->role !== 'guru') {
            throw ValidationException::withMessages([
                'guru_id' => 'Guru tidak ditemukan.',
            ]);
        }

        return $guru;
    }

    /** @return array{tahun_ajaran: string, semester: string} */
    protected function periode(Request $request): array
    {
        $tahunAjaran = trim((string) $request->input('tahun_ajaran', ''));
        $semester = trim((string) $request->input('semester', ''));

        if (Periode::tahunAjaranValid($tahunAjaran) && Periode::semesterValid($semester)) {
            return ['tahun_ajaran' => $tahunAjaran, 'semester' => $semester];
        }

        return Periode::periodeSekarang();
    }

    /** @return array{tahun_ajaran: string, semester: string} */
    protected function periodeMutasi(Request $request): array
    {
        $tahunAjaran = trim((string) $request->input('tahun_ajaran', ''));
        $semester = trim((string) $request->input('semester', ''));

        if ($tahunAjaran === '' && $semester === '') {
            return Periode::periodeSekarang();
        }

        if (Periode::tahunAjaranValid($tahunAjaran) && Periode::semesterValid($semester)) {
            return ['tahun_ajaran' => $tahunAjaran, 'semester' => $semester];
        }

        throw ValidationException::withMessages([
            'tahun_ajaran' => Periode::formatMessage(),
        ]);
    }

    /** @return array<int, array{tahun_ajaran: string, semester: string, label: string}> */
    protected function periodeOptions(): array
    {
        $sekarang = Periode::periodeSekarang();
        $tahunAwal = (int) Periode::tahunAwal($sekarang['tahun_ajaran']);
        $daftar = [];

        foreach (range($tahunAwal - 2, $tahunAwal + 1) as $tahun) {
            $tahunAjaran = $tahun.'/'.($tahun + 1);

            foreach (Periode::SEMESTERS as $semester) {
                $daftar[] = [
                    'tahun_ajaran' => $tahunAjaran,
                    'semester' => $semester,
                    'label' => Periode::label($tahunAjaran, $semester),
                ];
            }
        }

        return $daftar;
    }

    protected function normalisasiRombel(string $nilai): string
    {
        $nilai = trim($nilai);
        if ($nilai === '') {
            return '';
        }

        $bagian = explode('|', $nilai, 2);
        if (count($bagian) !== 2) {
            return $nilai;
        }

        $pertama = Kelas::normalize(trim($bagian[0]));
        $kedua = NamaJurusan::kanonik($bagian[1]);

        if (Kelas::isValid($pertama)) {
            return $pertama.'|'.$kedua;
        }

        $keduaNormal = Kelas::normalize($bagian[1]);
        $pertamaJurusan = NamaJurusan::kanonik($pertama);

        return Kelas::isValid($keduaNormal) ? $keduaNormal.'|'.$pertamaJurusan : $nilai;
    }

    /** @param array<string, mixed> $item */
    protected function kunciRombelItem(array $item): string
    {
        return Kelas::normalize((string) ($item['kelas'] ?? '')).'|'.NamaJurusan::kanonik((string) ($item['jurusan'] ?? ''));
    }

    /** @return array{guru_id: int, rombel: string, mapel_id: int, ruang: string, hari: string, status: string, status_publish: string, cari: string} */
    protected function filters(Request $request): array
    {
        return [
            'guru_id' => max(0, (int) $request->query('guru_id', 0)),
            'rombel' => trim((string) $request->query('rombel', '')),
            'mapel_id' => max(0, (int) $request->query('mapel_id', 0)),
            'ruang' => trim((string) $request->query('ruang', '')),
            'hari' => trim((string) $request->query('hari', '')),
            'status' => trim((string) $request->query('status', '')),
            'status_publish' => trim((string) $request->query('status_publish', '')),
            'cari' => trim((string) $request->query('cari', '')),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array{guru_id: int, rombel: string, mapel_id: int, ruang: string, hari: string, status: string, status_publish: string, cari: string}  $filters
     * @param  array<int, string>  $hariAktif
     * @return array<int, array<string, mixed>>
     */
    protected function filterItems(array $items, array $filters, array $hariAktif): array
    {
        $cari = strtolower((string) preg_replace('/\s+/', ' ', trim($filters['cari'])));

        return array_values(array_filter($items, function (array $item) use ($filters, $hariAktif, $cari): bool {
            if ($filters['guru_id'] > 0 && (int) $item['guru_id'] !== $filters['guru_id']) {
                return false;
            }

            if ($filters['rombel'] !== ''
                && $this->normalisasiRombel($filters['rombel']) !== $this->kunciRombelItem($item)) {
                return false;
            }

            if ($filters['mapel_id'] > 0 && (int) $item['mapel_id'] !== $filters['mapel_id']) {
                return false;
            }

            if ($filters['ruang'] !== '' && strcasecmp((string) $item['ruang'], $filters['ruang']) !== 0) {
                return false;
            }

            if (in_array($filters['hari'], $hariAktif, true) && $item['hari'] !== $filters['hari']) {
                return false;
            }

            $status = $item['status'];
            if (($item['di_luar_sesi'] ?? false) && $status === 'sesuai') {
                $status = 'luar';
            }

            if ($filters['status'] !== '' && $status !== $filters['status']) {
                return false;
            }

            if ($filters['status_publish'] !== ''
                && (string) ($item['status_publish'] ?? '') !== $filters['status_publish']) {
                return false;
            }

            if ($cari !== '') {
                $kelas = (string) $item['kelas'];
                $jurusan = (string) $item['jurusan'];
                $jurusanSingkat = (string) ($item['jurusan_singkat'] ?? '');
                $haystack = strtolower(implode(' ', [
                    (string) $item['guru'],
                    (string) $item['mapel'],
                    $kelas,
                    $jurusan,
                    $jurusanSingkat,
                    (string) $item['ruang'],
                    str_replace('|', ' ', (string) $item['rombel_key']),
                    trim($kelas.' '.$jurusanSingkat),
                    trim($jurusanSingkat.' '.$kelas),
                    trim($kelas.' '.$jurusan),
                ]));

                if (! str_contains(preg_replace('/\s+/', ' ', $haystack), $cari)) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * @param  array<int, array<string, mixed>>  $saran
     * @param  array{guru_id: int, rombel: string, mapel_id: int, ruang: string, hari: string, status: string, status_publish: string, cari: string}  $filters
     * @return array<int, array<string, mixed>>
     */
    protected function filterSaran(array $saran, array $filters): array
    {
        return array_values(array_filter($saran, function (array $item) use ($filters): bool {
            if ($filters['guru_id'] > 0 && (int) ($item['guru_id'] ?? 0) !== $filters['guru_id']) {
                return false;
            }

            if ($filters['hari'] !== '' && $item['hari'] !== $filters['hari']) {
                return false;
            }

            if ($filters['rombel'] === '') {
                return true;
            }

            [$kelas] = explode('|', $this->normalisasiRombel($filters['rombel']), 2);

            return str_contains((string) ($item['kelas'] ?? ''), $kelas);
        }));
    }

    /**
     * @param  array<int, array<string, mixed>>  $bentrok
     * @param  array{guru_id: int, rombel: string, mapel_id: int, ruang: string, hari: string, status: string, status_publish: string, cari: string}  $filters
     * @return array<int, array<string, mixed>>
     */
    protected function filterBentrok(array $bentrok, array $filters): array
    {
        return array_values(array_filter($bentrok, function (array $grup) use ($filters): bool {
            if ($filters['hari'] !== '' && $grup['hari'] !== $filters['hari']) {
                return false;
            }

            if ($filters['rombel'] === '') {
                return true;
            }

            $rombel = $this->normalisasiRombel($filters['rombel']);

            return collect($grup['items'] ?? [])
                ->contains(fn (array $item): bool => $this->kunciRombelItem($item) === $rombel);
        }));
    }

    /**
     * @param  array<int, string>  $hariAktif
     */
    protected function labelPekan(Carbon $senin, array $hariAktif): string
    {
        $posisi = array_map(
            fn (string $nama) => (int) array_search($nama, JadwalPelajaran::HARI, true),
            $hariAktif,
        );
        $awal = $senin->copy()->addDays(min($posisi));
        $akhir = $senin->copy()->addDays(max($posisi));

        if ($awal->month === $akhir->month && $awal->year === $akhir->year) {
            return $awal->day.'–'.$akhir->day.' '.$akhir->translatedFormat('F Y');
        }

        if ($awal->year === $akhir->year) {
            return $awal->translatedFormat('d M').'–'.$akhir->translatedFormat('d M Y');
        }

        return $awal->translatedFormat('d M Y').'–'.$akhir->translatedFormat('d M Y');
    }
}
