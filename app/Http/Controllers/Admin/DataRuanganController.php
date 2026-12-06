<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\JadwalPelajaran;
use App\Models\Ruangan;
use App\Support\ServerPagination;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DataRuanganController extends Controller
{
    use ServerPagination;

    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $paginator = $this->paginateServer($this->queryFiltered($filters), $request, 10);
        $rows = $paginator->getCollection()
            ->map(fn (Ruangan $ruangan) => $this->baris($ruangan))
            ->values();
        $stats = $this->statistik();

        return view('dashboard.admin.data-ruangan.index', [
            'paginator' => $paginator,
            'stats' => $this->kartuStatistik($stats),
            'statsData' => $stats,
            'filters' => $filters,
            'ruanganData' => ['ruangan' => $rows],
            'pagingData' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'first_item' => $paginator->firstItem(),
                'last_item' => $paginator->lastItem(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(Ruangan $ruangan): View
    {
        $ruangan->load(['jadwal' => fn ($query) => $query
            ->with(['mataPelajaran', 'guru', 'sesi'])
            ->orderBy('tahun_ajaran')->orderBy('semester')->orderBy('hari')->orderBy('jam_mulai')]);

        return view('dashboard.admin.data-ruangan.show', compact('ruangan'));
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $ruangan = Ruangan::query()->create($this->validated($request));
        $message = "Ruangan {$ruangan->label()} berhasil ditambahkan.";

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => $message,
                'data' => [
                    'ruangan' => $this->baris($ruangan),
                    'page' => $this->halamanUntukKode($ruangan->kode),
                    'stats' => $this->statistik(),
                ],
            ], 201);
        }

        return redirect()->route('dashboard.admin.data-ruangan.index')->with('success', $message);
    }

    public function update(Request $request, Ruangan $ruangan): RedirectResponse|JsonResponse
    {
        $data = $this->validated($request, $ruangan);

        DB::transaction(function () use ($ruangan, $data): void {
            $ruangan->update($data);
            // Kolom lama dijaga sebagai snapshot kompatibilitas untuk laporan dan riwayat.
            JadwalPelajaran::query()->where('room_id', $ruangan->id)->update(['ruang' => $ruangan->kode]);
        });

        $message = "Ruangan {$ruangan->label()} berhasil diperbarui.";

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => $message,
                'data' => [
                    'ruangan' => $this->baris($ruangan->refresh()),
                    'stats' => $this->statistik(),
                ],
            ]);
        }

        return redirect()->route('dashboard.admin.data-ruangan.index')->with('success', $message);
    }

    public function destroy(Request $request, Ruangan $ruangan): RedirectResponse|JsonResponse
    {
        if ($ruangan->jadwal()->exists()) {
            $message = "Ruangan {$ruangan->label()} masih digunakan oleh jadwal. Nonaktifkan ruangan jika tidak ingin digunakan lagi.";

            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => $message], 422);
            }

            return redirect()->route('dashboard.admin.data-ruangan.index')->with('error', $message);
        }

        try {
            $ruangan->delete();
        } catch (QueryException) {
            $message = "Ruangan {$ruangan->label()} masih dipakai jadwal dan tidak dapat dihapus. Nonaktifkan ruangan sebagai gantinya.";

            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => $message], 422);
            }

            return redirect()->route('dashboard.admin.data-ruangan.index')->with('error', $message);
        }

        $message = "Ruangan {$ruangan->label()} berhasil dihapus.";

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => $message,
                'data' => [
                    'id' => $ruangan->id,
                    'stats' => $this->statistik(),
                ],
            ]);
        }

        return redirect()->route('dashboard.admin.data-ruangan.index')->with('success', $message);
    }

    /** @return array{q: string, status: string} */
    private function filters(Request $request): array
    {
        $cari = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        if (! in_array($status, ['', 'Aktif', 'Nonaktif'], true)) {
            $status = '';
        }

        return ['q' => $cari, 'status' => $status];
    }

    private function queryFiltered(array $filters)
    {
        $query = Ruangan::query()->withCount('jadwal')->orderBy('kode');

        if ($filters['q'] !== '') {
            $like = '%'.addcslashes(mb_strtolower($filters['q']), '%_\\').'%';
            $query->whereRaw('LOWER(kode) LIKE ?', [$like]);
        }

        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        return $query;
    }

    /** @return array<string, mixed> */
    private function baris(Ruangan $ruangan): array
    {
        if (! array_key_exists('jadwal_count', $ruangan->getAttributes())) {
            $ruangan->loadCount('jadwal');
        }

        return [
            'id' => (int) $ruangan->id,
            'kode' => $ruangan->kode,
            'status' => $ruangan->status,
            'jadwal_count' => (int) ($ruangan->jadwal_count ?? 0),
            'detail_url' => route('dashboard.admin.data-ruangan.show', $ruangan),
        ];
    }

    /** @return array{total: int, aktif: int, nonaktif: int, digunakan: int} */
    private function statistik(): array
    {
        return [
            'total' => Ruangan::query()->count(),
            'aktif' => Ruangan::query()->where('status', 'Aktif')->count(),
            'nonaktif' => Ruangan::query()->where('status', 'Nonaktif')->count(),
            'digunakan' => Ruangan::query()->whereHas('jadwal')->count(),
        ];
    }

    /** @return list<array{key: string, label: string, value: int, icon: string}> */
    private function kartuStatistik(array $stats): array
    {
        return [
            ['key' => 'total', 'label' => 'Total Ruangan', 'value' => $stats['total'], 'icon' => 'lucide-door-open'],
            ['key' => 'aktif', 'label' => 'Ruangan Aktif', 'value' => $stats['aktif'], 'icon' => 'lucide-circle-check'],
            ['key' => 'nonaktif', 'label' => 'Ruangan Nonaktif', 'value' => $stats['nonaktif'], 'icon' => 'lucide-circle-pause'],
            ['key' => 'digunakan', 'label' => 'Sedang Digunakan', 'value' => $stats['digunakan'], 'icon' => 'lucide-calendar-check'],
        ];
    }

    private function halamanUntukKode(string $kode): int
    {
        $sebelum = Ruangan::query()->where('kode', '<', $kode)->count();

        return max(1, intdiv($sebelum, 10) + 1);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Ruangan $ruangan = null): array
    {
        return Validator::make($request->all(), [
            'kode' => ['required', 'string', 'max:30', Rule::unique('ruangan', 'kode')->ignore($ruangan?->id)],
            'status' => ['required', 'string', Rule::in(['Aktif', 'Nonaktif'])],
        ], [
            'kode.required' => 'Kode ruangan wajib diisi.',
            'kode.unique' => 'Kode ruangan sudah digunakan.',
        ])->validate();
    }
}
