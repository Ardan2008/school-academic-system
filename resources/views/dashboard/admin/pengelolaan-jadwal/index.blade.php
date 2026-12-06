@extends('layouts.dashboard')

@section('title', 'Pengelolaan Jadwal Pelajaran')
@section('subtitle', 'Pengelolaan Akademik')

@section('content')
    <x-dashboard.animations />

    @php
        $periodeLabel = \App\Support\Periode::label($periode['tahun_ajaran'], $periode['semester']);
        $bisaTambah = $guruOptions->isNotEmpty()
            && collect($penugasanOptions)->contains(fn (array $item) => $item['pairs'] !== []);
        $itemsTampil = $items;
        $perHariTampil = collect($hariAktif)
            ->mapWithKeys(fn (string $nama) => [
                $nama => collect($itemsTampil)->where('hari', $nama)->values()->all(),
            ])
            ->all();
        $perHariTimeline = collect($hariAktif)
            ->mapWithKeys(fn (string $nama) => [
                $nama => collect($itemsTimeline)->where('hari', $nama)->values()->all(),
            ])
            ->all();
        $jsonItems = json_encode($itemsTampil, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $jsonTimelineItems = json_encode($itemsTimeline, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $jsonSemuaItems = json_encode($analysis['items'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $jsonHari = json_encode($hariAktif, JSON_UNESCAPED_UNICODE);
        $jsonSesi = json_encode(
            collect($sesiGrid)->map(fn ($sesi) => [
                'id' => (int) $sesi->id,
                'nama' => $sesi->nama,
                'jenis' => $sesi->jenis,
                'mulai' => substr((string) $sesi->jam_mulai, 0, 5),
                'selesai' => substr((string) $sesi->jam_selesai, 0, 5),
            ])->values()->all(),
            JSON_UNESCAPED_UNICODE
        );
        $jsonTanggal = json_encode($tanggalPekan, JSON_UNESCAPED_UNICODE);
        $jsonBentrok = json_encode($bentrokGroups, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $jsonSaran = json_encode($saran, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $statsTampil = collect($stats)->map(function (array $stat) use ($itemsTampil): array {
            $stat['value'] = match ($stat['key']) {
                'total' => count($itemsTampil),
                'mapel' => collect($itemsTampil)->pluck('mapel_id')->filter()->unique()->count(),
                'guru' => collect($itemsTampil)->pluck('guru_id')->filter()->unique()->count(),
                'hari' => collect($itemsTampil)->pluck('hari')->filter()->unique()->count(),
                default => $stat['value'],
            };

            return $stat;
        })->all();
        $jumlahDraft = collect($itemsTampil)->where('status_publish', 'draft')->count();
        $jumlahPublished = collect($itemsTampil)->where('status_publish', 'published')->count();
        $jumlahTampilSiswa = collect($itemsTampil)->where('tampil_siswa', true)->count();
        $jumlahBelumTampilSiswa = count($itemsTampil) - $jumlahTampilSiswa;
        $adaMasalah = count($saran) > 0 || count($bentrokGroups) > 0 || count($catatanPerhatian) > 0;
        $jumlahKonflik = collect($bentrokGroups)->sum(fn (array $grup): int => count($grup['konflik'] ?? []));
        $jenisBentrok = collect($bentrokGroups)
            ->flatMap(fn (array $grup): array => array_map(
                fn (array $konflik): string => $konflik['judul'] ?? 'Bentrok',
                $grup['konflik'] ?? []
            ))
            ->unique()
            ->implode(', ');
        $queryExport = array_filter([
            'tahun_ajaran' => $periode['tahun_ajaran'],
            'semester' => $periode['semester'],
            'guru_id' => $filters['guru_id'] > 0 ? $filters['guru_id'] : null,
            'rombel' => $rombelTerpilih,
            'mapel_id' => $filters['mapel_id'] > 0 ? $filters['mapel_id'] : null,
            'ruang' => $filters['ruang'],
            'hari' => $hari,
            'status' => $filters['status'],
            'status_publish' => $filters['status_publish'],
            'cari' => $filters['cari'],
        ], fn ($nilai) => $nilai !== null && $nilai !== '');
    @endphp

    <div id="jadwal-pengelolaan-page"
         class="jadwal-guru-page"
         data-jadwal-page
           data-role="admin"
           data-sudut-pandang="{{ $sudutPandang }}"
           data-dashboard
           data-konfirmasi-popup="standar"
          data-master-tidak-lengkap="{{ implode('|', $masterTidakLengkap) }}"
         data-tahun-ajaran="{{ $periode['tahun_ajaran'] }}"
         data-semester="{{ $periode['semester'] }}"
         data-store-url="{{ route($routeNames['store']) }}"
         data-update-template="{{ route($routeNames['update'], '__ID__') }}"
         data-intent-url="{{ route($routeNames['intent']) }}"
           data-penugasan-url-template="{{ route('dashboard.admin.data-guru.penugasan', ['user' => '__ID__']) }}"
         data-buka-modal="{{ ($bukaModal || $errors->any()) ? '1' : '0' }}"
         data-errors-any="{{ $errors->any() ? '1' : '0' }}"
         data-mode-awal="{{ $formJadwal ? 'edit' : 'tambah' }}"
         data-guru-awal-id="{{ $formJadwal?->guru_id ?? '' }}"
         data-jam-lama="{{ $formJadwal ? substr((string) $formJadwal->jam_mulai, 0, 5).'–'.substr((string) $formJadwal->jam_selesai, 0, 5) : '' }}"
         data-mapel-awal-id="{{ $mapelForm?->id ?? '' }}"
         data-mapel-awal-nama="{{ $mapelForm?->nama ?? '' }}"
         data-old-guru-id="{{ old('guru_id', '') }}"
         data-old-mapel-id="{{ old('mata_pelajaran_id', '') }}"
          data-old-rombel="{{ old('rombel', '') }}"
          data-jam-masuk="{{ $jamOperasional['mulai'] }}"
          data-jam-selesai="{{ $jamOperasional['selesai'] }}"
          data-rentang-operasional="{{ json_encode($rentangOperasional, JSON_UNESCAPED_UNICODE) }}"
          data-rombel="{{ $rombelTerpilih }}"
          data-items="{{ $jsonItems }}"
          data-timeline-items="{{ $jsonTimelineItems }}"
          data-semua-items="{{ $jsonSemuaItems }}"
         data-hari-aktif="{{ $jsonHari }}"
         data-sesi="{{ $jsonSesi }}"
         data-tanggal="{{ $jsonTanggal }}"
         data-bentrok="{{ $jsonBentrok }}"
         data-saran="{{ $jsonSaran }}"
         data-hari-ini="{{ $hariIni ?? '' }}"
         data-hari-awal="{{ $hari ?? '' }}"
         data-now="{{ $nowLabel }}"
         data-today-iso="{{ $todayIso }}"
         data-week-start="{{ $pekanStartIso }}">

        @if (session('success'))
            <div data-flash-success="{{ session('success') }}" class="hidden"></div>
        @endif

        @if (session('error'))
            <div data-flash-error="{{ session('error') }}" class="hidden"></div>
        @elseif ($errors->any())
            <div data-flash-error="{{ $errors->first() }}" class="hidden"></div>
        @endif

        @if (session('warning'))
            <div data-flash-warning="{{ session('warning') }}" class="hidden"></div>
        @endif

        @if ($masterTidakLengkap !== [])
            <div class="jg-card mt-4 border border-[#F3B7B1] px-4 py-3.5 text-xs leading-relaxed" style="background:#FDECEC; color:#A3261C;" role="status">
                <p class="font-bold">Data master belum lengkap, sehingga jadwal belum dapat dibuat.</p>
                <p class="mt-1">Lengkapi terlebih dahulu: {{ implode(', ', $masterTidakLengkap) }}.</p>
            </div>
        @endif

        <div class="jg-card mt-4 px-5 py-4" data-reveal>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div class="min-w-0">
                    <p class="jg-eyebrow">Pengelolaan Akademik</p>
                    <h1 class="mt-1 text-lg font-bold jg-title sm:text-xl">Pengelolaan Jadwal Pelajaran</h1>
                    <p class="mt-1 text-xs leading-relaxed jg-muted sm:text-sm">
                        Atur jadwal mata pelajaran berdasarkan kelas dan periode pembelajaran.
                    </p>
                </div>
                <div class="shrink-0">
                    <p class="jg-eyebrow">Periode Pembelajaran</p>
                    <button type="button" class="jg-btn jg-btn-outline mt-1.5" data-periode-button aria-label="Periode pembelajaran {{ $periodeLabel }}">
                        <x-lucide-calendar-days class="h-4 w-4 text-[var(--jg-blue)]" aria-hidden="true" />
                        {{ $periodeLabel }}
                    </button>
                </div>
            </div>
            <x-ui.page-header-divider class="flex flex-wrap items-center gap-2">
                <div class="jg-segmented" role="group" aria-label="Pilihan tampilan jadwal">
                    <button type="button" class="jg-seg" data-view-pilih="minggu" aria-pressed="true">Minggu</button>
                    <button type="button" class="jg-seg" data-view-pilih="hari" aria-pressed="false">Hari</button>
                    <button type="button" class="jg-seg" data-view-pilih="daftar" aria-pressed="false">Daftar</button>
                </div>
                <button type="button" class="jg-btn jg-btn-outline" data-publikasikan-semua @disabled($jumlahDraft === 0)>
                    <x-lucide-send class="h-4 w-4" aria-hidden="true" />
                    Publikasikan Draft ({{ $jumlahDraft }})
                </button>
                <button type="button"
                        id="jadwal-ekspor"
                        data-ekspor
                        data-state="idle"
                        aria-live="polite"
                        data-export-url="{{ route($routeNames['export'], $queryExport) }}"
                        title="Unduh jadwal kelas dan periode sesuai filter dalam format Excel"
                        class="jg-ekspor relative inline-flex h-10 shrink-0 items-center justify-center gap-2 overflow-hidden whitespace-nowrap rounded-lg border border-blue-300 bg-white px-4 text-xs font-medium text-primary-60 transition hover:bg-blue-50 sm:h-9 sm:text-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-60">
                    <span data-ekspor-kilau class="jg-ekspor-kilau" aria-hidden="true"></span>
                    <x-lucide-download data-ekspor-ikon="idle" class="jg-ekspor-ikon h-4 w-4" aria-hidden="true" />
                    <svg data-ekspor-ikon="muat" class="jg-ekspor-ikon h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true">
                        <path d="M21 12a9 9 0 1 1-6.219-8.56" />
                    </svg>
                    <x-lucide-check data-ekspor-ikon="sukses" class="jg-ekspor-ikon h-4 w-4" aria-hidden="true" />
                    <span data-ekspor-label>Export Excel</span>
                </button>
                <button type="button" class="jg-btn jg-btn-primary" data-tambah-jadwal-trigger @disabled(! $bisaTambah)>
                    <x-lucide-plus class="h-4 w-4" aria-hidden="true" />
                    Tambah Jadwal
                </button>
            </x-ui.page-header-divider>
        </div>

        <form method="GET" action="{{ route($routeNames['index']) }}" class="mt-4 flex flex-col gap-4">
            <input type="hidden" name="tahun_ajaran" value="{{ $periode['tahun_ajaran'] }}">
            <input type="hidden" name="semester" value="{{ $periode['semester'] }}">
            <div class="jg-card p-4">
            <div class="rounded-xl border border-[var(--jg-line)] bg-[var(--jg-surface-soft)] px-3 py-3 sm:px-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <label for="filter-rombel-trigger" class="mb-1.5 block text-xs font-bold jg-title">Kelas / Rombel</label>
                        <x-ui.kelas-selector id="filter-rombel"
                                             name="rombel"
                                             title=""
                                             description="Jadwal, statistik, dan publikasi mengikuti kelas yang dipilih."
                                             placeholder="Semua kelas / rombel"
                                             wrapper-class="w-full"
                                             select-class="jg-select w-full"
                                             :options="$rombelOptions"
                                             :selected="$rombelTerpilih"
                                             :auto-submit="true" />
                    </div>
                    <div class="shrink-0 pt-6">
                        <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" style="background:#E8F1FF; color:#1B4F9E;">
                            Dipublikasikan · {{ $jumlahPublished }}
                        </span>
                        <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" style="background:#FFF1D6; color:#7A4300;">
                            Draft · {{ $jumlahDraft }}
                        </span>
                        <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" style="background:#E6F6ED; color:#17643A;" title="Jadwal yang memenuhi syarat tampil pada jadwal Siswa.">
                            Tampil di Siswa · {{ $jumlahTampilSiswa }}
                        </span>
                        <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" style="background:#FDECEC; color:#A3261C;" title="Jadwal yang belum memenuhi syarat tampil pada jadwal Siswa, termasuk Draft.">
                            Belum Tampil · {{ $jumlahBelumTampilSiswa }}
                        </span>
                    </div>
                </div>
            </div>
            </div>

            <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
                @foreach ($statsTampil as $stat)
                    <div class="jg-card p-4" data-reveal>
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="jg-eyebrow truncate">{{ $stat['label'] }}</p>
                                <p class="jg-stat-value mt-2" data-stat="{{ $stat['key'] }}" data-count="{{ $stat['value'] }}">{{ $stat['value'] }}</p>
                            </div>
                            <span class="jg-stat-icon shrink-0" style="background:{{ $stat['latar'] }}; color:{{ $stat['warna'] }};">
                                <x-dynamic-component :component="'lucide-'.$stat['icon']" class="h-5 w-5" aria-hidden="true" />
                            </span>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="jg-card p-4">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <label for="filter-hari" class="mb-1.5 block text-xs font-bold jg-title">Hari</label>
                    <select id="filter-hari" name="hari" class="jg-select w-full">
                        <option value="">Semua hari</option>
                        @foreach ($hariAktif as $namaHari)
                            <option value="{{ $namaHari }}" @selected($filters['hari'] === $namaHari)>{{ $namaHari }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="filter-mapel" class="mb-1.5 block text-xs font-bold jg-title">Mata pelajaran</label>
                    <select id="filter-mapel" name="mapel_id" class="jg-select w-full">
                        <option value="">Semua mata pelajaran</option>
                        @foreach ($mapelOptions as $opsiMapel)
                            <option value="{{ $opsiMapel->id }}" @selected($filters['mapel_id'] === (int) $opsiMapel->id)>{{ $opsiMapel->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="filter-guru" class="mb-1.5 block text-xs font-bold jg-title">Guru</label>
                    <select id="filter-guru" name="guru_id" class="jg-select w-full">
                        <option value="">Semua guru</option>
                        @foreach ($guruOptions as $opsiGuru)
                            <option value="{{ $opsiGuru->id }}" @selected($filters['guru_id'] === (int) $opsiGuru->id)>{{ $opsiGuru->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="filter-ruang" class="mb-1.5 block text-xs font-bold jg-title">Ruang</label>
                    <select id="filter-ruang" name="ruang" class="jg-select w-full">
                        <option value="">Semua ruang</option>
                        @foreach ($ruangOptions as $ruangOpsional)
                            <option value="{{ $ruangOpsional }}" @selected($filters['ruang'] === (string) $ruangOpsional)>{{ $ruangOpsional }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="filter-status" class="mb-1.5 block text-xs font-bold jg-title">Status</label>
                    <select id="filter-status" name="status" class="jg-select w-full">
                        <option value="">Semua status</option>
                        <option value="sesuai" @selected($filters['status'] === 'sesuai')>Sesuai</option>
                        <option value="perlu_disesuaikan" @selected($filters['status'] === 'perlu_disesuaikan')>Perlu disesuaikan</option>
                        <option value="bentrok" @selected($filters['status'] === 'bentrok')>Bentrok</option>
                        <option value="luar" @selected($filters['status'] === 'luar')>Di luar sesi</option>
                    </select>
                </div>
                <div>
                    <label for="filter-publikasi" class="mb-1.5 block text-xs font-bold jg-title">Publikasi</label>
                    <select id="filter-publikasi" name="status_publish" class="jg-select w-full">
                        <option value="">Semua publikasi</option>
                        <option value="draft" @selected($filters['status_publish'] === 'draft')>Draft</option>
                        <option value="published" @selected($filters['status_publish'] === 'published')>Dipublikasikan</option>
                    </select>
                </div>
                <div class="sm:col-span-2 xl:col-span-2">
                    <label for="filter-cari" class="mb-1.5 block text-xs font-bold jg-title">Cari</label>
                    <div class="flex gap-2">
                        <input id="filter-cari" type="search" name="cari" value="{{ $filters['cari'] }}" placeholder="Cari mata pelajaran, guru, kelas, atau ruang..." class="jg-input w-full" data-cari="utama">
                        <a href="{{ route($routeNames['index'], array_filter([
                               'tahun_ajaran' => $periode['tahun_ajaran'],
                               'semester' => $periode['semester'],
                               'view' => request()->query('view', ''),
                           ])) }}"
                           class="jg-btn jg-btn-outline jg-btn-reset-filter shrink-0"
                           data-filter-reset>
                            <x-lucide-rotate-ccw class="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span>Reset Filter</span>
                        </a>
                        <button type="submit" class="jg-btn jg-btn-outline shrink-0" data-cari-terapkan>Terapkan</button>
                    </div>
                </div>
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <label for="filter-periode" class="text-xs font-bold jg-title">Periode lain</label>
                <select id="filter-periode" class="jg-select jg-compact-select" onchange="if (this.value) { const [a, s] = this.value.split('|'); document.querySelector('input[name=tahun_ajaran]').value = a; document.querySelector('input[name=semester]').value = s; this.form.submit(); }">
                    <option value="">Pilih periode</option>
                    @foreach ($periodeOptions as $opsiPeriode)
                        <option value="{{ $opsiPeriode['tahun_ajaran'] }}|{{ $opsiPeriode['semester'] }}"
                            @selected($opsiPeriode['tahun_ajaran'] === $periode['tahun_ajaran'] && $opsiPeriode['semester'] === $periode['semester'])>
                            {{ $opsiPeriode['label'] }}
                        </option>
                    @endforeach
                </select>
            </div>
            </div>
        </form>

        @if ($adaMasalah)
            <div class="jg-banner mt-4 px-4 py-3.5 sm:px-5" role="status">
                <div class="flex min-w-0 flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl" style="background:{{ $jumlahKonflik > 0 ? '#FDECEC' : '#FFF1D6' }}; color:{{ $jumlahKonflik > 0 ? '#A3261C' : '#7A4300' }};">
                            <x-lucide-triangle-alert class="h-4 w-4" aria-hidden="true" />
                        </span>
                        <div class="min-w-0">
                            <p class="text-sm font-bold jg-title">
                                <span>{{ count($saran) }}</span> jadwal perlu disesuaikan dengan jam belajar terbaru
                            </p>
                            <p class="mt-0.5 truncate text-xs jg-muted">
                                Ditemukan <span data-banner-bentrok>{{ $jumlahKonflik }}</span> konflik pada filter ini.
                                @if ($jenisBentrok !== '')
                                    <span class="font-semibold text-[#A3261C]">{{ $jenisBentrok }}</span>
                                @endif
                            </p>
                        </div>
                    </div>
                    <div class="flex shrink-0 flex-wrap items-center gap-2">
                        <button type="button" class="jg-btn jg-btn-primary min-h-10" data-buka-penyesuaian>
                            <x-lucide-settings-2 class="h-4 w-4" aria-hidden="true" />
                            Lihat detail
                        </button>
                        <button type="button" class="jg-btn jg-btn-outline min-h-10" data-lihat-bentrok>
                            <x-lucide-alert-triangle class="h-4 w-4" aria-hidden="true" />
                            Lihat bentrok
                        </button>
                    </div>
                </div>
            </div>
        @endif

        <section class="jg-card mt-5 p-4" data-view-panel="daftar" data-cari-konten hidden>
            <div class="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" class="jg-filter-chip" data-list-filter="semua" aria-pressed="true" style="background:#1A6BDB; color:#fff;">
                        Semua · {{ $itemsTampil === [] ? 0 : count($itemsTampil) }}
                    </button>
                    <button type="button" class="jg-filter-chip" data-list-filter="perlu" aria-pressed="false" style="background:#FFF1D6; color:#7A4300;">
                        Perlu disesuaikan · {{ collect($itemsTampil)->where('perlu_disesuaikan', true)->count() }}
                    </button>
                    <button type="button" class="jg-filter-chip" data-list-filter="bentrok" aria-pressed="false" style="background:#FDECEC; color:#A3261C;">
                        Bentrok · {{ collect($itemsTampil)->where('bentrok', true)->count() }}
                    </button>
                </div>
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <label class="relative block">
                        <span class="sr-only">Cari jadwal kelas</span>
                        <x-lucide-search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[#5B6B82]" aria-hidden="true" />
                        <input type="search" class="jg-input jg-cari-daftar-admin w-full pl-9 sm:w-56" value="{{ $filters['cari'] }}" placeholder="Cari mata pelajaran, guru, kelas, atau ruang..." data-cari="daftar" data-list-search>
                    </label>
                    <label class="sr-only" for="daftar-hari-admin">Filter hari</label>
                    <select id="daftar-hari-admin" class="jg-select" data-list-hari>
                        <option value="">Semua hari</option>
                        @foreach ($hariAktif as $namaHari)
                            <option value="{{ $namaHari }}" @selected($filters['hari'] === $namaHari)>{{ $namaHari }}</option>
                        @endforeach
                    </select>
                    <label class="sr-only" for="daftar-kelas-admin-trigger">Kelas</label>
                    <x-ui.kelas-selector id="daftar-kelas-admin"
                                         title=""
                                         placeholder="Semua kelas"
                                         wrapper-class="w-full sm:w-48"
                                         select-class="jg-select w-full"
                                         :options="$rombelOptions"
                                         :selected="$rombelTerpilih"
                                         :select-attributes="['data-list-kelas' => '1']" />
                </div>
            </div>
            <x-ui.page-header-divider class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold jg-title">Daftar Jadwal Kelas</h2>
                    <p class="mt-0.5 text-xs jg-muted">Hari, waktu, mata pelajaran, guru, kelas, ruang, status, dan publikasi.</p>
                </div>
                <span class="text-[11px] font-semibold jg-muted">Halaman {{ $daftarJadwal->currentPage() }} dari {{ $daftarJadwal->lastPage() }}</span>
            </x-ui.page-header-divider>
            <div class="mt-3 overflow-x-auto" data-pagination-region="pengelolaan-jadwal-daftar">
                <table class="jg-table jg-table--pengelolaan w-full min-w-[1040px] text-left text-xs">
                    <thead data-pagination-header>
                        <tr>
                            <th class="px-3 py-2">Hari</th>
                            <th class="px-3 py-2">Waktu</th>
                            <th class="px-3 py-2">Mata Pelajaran</th>
                            <th class="px-3 py-2">Guru Pengampu</th>
                            <th class="px-3 py-2">Kelas</th>
                            <th class="px-3 py-2">Ruang</th>
                            <th class="px-3 py-2">Status</th>
                            <th class="px-3 py-2">Publikasi</th>
                            <th class="px-3 py-2 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody data-table-body>
                        @php
                            $opsiKelasDaftar = collect($rombelOptions)->pluck('label', 'value');
                        @endphp
                        @forelse ($daftarJadwal as $itemDaftar)
                            @php
                                $statusDaftar = $itemDaftar['status'] === 'bentrok' ? 'bentrok'
                                    : ($itemDaftar['perlu_disesuaikan'] ? 'perlu' : 'sesuai');
                                $kunciDaftar = \App\Support\Kelas::normalize((string) $itemDaftar['kelas']).'|'.trim((string) $itemDaftar['jurusan']);
                                $teksCariDaftar = strtolower(implode(' ', [
                                    (string) $itemDaftar['guru'],
                                    (string) $itemDaftar['mapel'],
                                    (string) $itemDaftar['kelas'],
                                    (string) $itemDaftar['jurusan'],
                                    (string) $itemDaftar['ruang'],
                                ]));
                            @endphp
                            <tr data-list-row
                                data-id="{{ $itemDaftar['id'] }}"
                                data-hari="{{ $itemDaftar['hari'] }}"
                                data-status="{{ $statusDaftar }}"
                                data-kelas-key="{{ $kunciDaftar }}"
                                data-search="{{ $teksCariDaftar }}"
                                data-delete-item="jadwal:{{ $itemDaftar['id'] }}">
                                <td class="whitespace-nowrap px-3 py-2 font-semibold jg-title">{{ $itemDaftar['hari'] }}</td>
                                <td class="whitespace-nowrap px-3 py-2 tabular-nums">{{ $itemDaftar['mulai'] }}–{{ $itemDaftar['selesai'] }}</td>
                                <td class="whitespace-nowrap px-3 py-2">{{ $itemDaftar['mapel'] }}</td>
                                <td class="whitespace-nowrap px-3 py-2">{{ $itemDaftar['guru'] }}</td>
                                <td class="whitespace-nowrap px-3 py-2">{{ $opsiKelasDaftar[$kunciDaftar] ?? ($itemDaftar['kelas'].' · '.$itemDaftar['jurusan']) }}</td>
                                <td class="whitespace-nowrap px-3 py-2">{{ $itemDaftar['ruang'] !== '' ? $itemDaftar['ruang'] : '—' }}</td>
                                <td class="whitespace-nowrap px-3 py-2">
                                    <span class="jg-status {{ $statusDaftar === 'bentrok' ? 'jg-status-bentrok' : ($statusDaftar === 'perlu' ? 'jg-status-perlu' : 'jg-status-sesuai') }}">
                                        {{ $itemDaftar['status_label'] }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2">
                                    <span class="jg-publikasi-badge {{ ($itemDaftar['status_publish'] ?? '') === 'published' ? 'jg-publikasi-badge--published' : 'jg-publikasi-badge--draft' }}">
                                        {{ ($itemDaftar['status_publish'] ?? '') === 'published' ? 'Dipublikasikan' : 'Draft' }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2">
                                    <div class="flex items-center justify-center gap-1.5">
                                        @if (($itemDaftar['status_publish'] ?? '') === 'draft')
                                            <button type="button" class="jg-icon-btn" data-publikasikan-jadwal data-id="{{ $itemDaftar['id'] }}" aria-label="Publikasikan jadwal {{ $itemDaftar['mapel'] }}" title="Publikasikan jadwal">
                                                <x-lucide-send class="h-4 w-4" aria-hidden="true" />
                                            </button>
                                        @endif
                                        <button type="button" class="jg-icon-btn jg-icon-btn--edit" data-edit-jadwal-trigger
                                                data-id="{{ $itemDaftar['id'] }}"
                                                data-guru-id="{{ $itemDaftar['guru_id'] }}"
                                                data-hari="{{ $itemDaftar['hari'] }}"
                                                data-mapel="{{ $itemDaftar['mapel_id'] }}"
                                                data-mapel-nama="{{ $itemDaftar['mapel'] }}"
                                                data-rombel="{{ $kunciDaftar }}"
                                                data-sesi-id="{{ $itemDaftar['sesi_id'] }}"
                                                data-mulai="{{ $itemDaftar['mulai'] }}"
                                                data-selesai="{{ $itemDaftar['selesai'] }}"
                                                data-ruang="{{ $itemDaftar['ruang'] }}"
                                                data-room-id="{{ $itemDaftar['room_id'] ?? '' }}"
                                                aria-label="Ubah jadwal {{ $itemDaftar['mapel'] }}" title="Ubah jadwal">
                                            <x-lucide-pencil class="h-4 w-4" aria-hidden="true" />
                                        </button>
                                        <form method="POST" action="{{ route($routeNames['destroy'], $itemDaftar['id']) }}"
                                              data-delete-form
                                              data-delete-kind="jadwal"
                                              data-delete-id="{{ $itemDaftar['id'] }}"
                                              data-delete-name="{{ $itemDaftar['mapel'] }}"
                                              data-delete-title="Hapus jadwal {{ $itemDaftar['mapel'] }} kelas {{ $itemDaftar['kelas'] }}?"
                                              data-delete-text="Jadwal {{ $itemDaftar['mapel'] }} pada {{ $itemDaftar['hari'] }} kelas {{ $itemDaftar['kelas'] }} akan dihapus. Siswa terkait menerima notifikasi perubahan."
                                              data-delete-loading="Menghapus jadwal..."
                                              data-delete-counter-key="jadwal:{{ $itemDaftar['hari'] }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="jg-icon-btn jg-icon-btn--hapus" aria-label="Hapus jadwal {{ $itemDaftar['mapel'] }}" title="Hapus jadwal">
                                                <x-lucide-trash-2 class="h-4 w-4" aria-hidden="true" />
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-3 py-6 text-center jg-muted">Tidak ada jadwal pada halaman ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="mt-3">
                    <x-ui.server-pagination :paginator="$daftarJadwal" label="jadwal" :show-empty-label="false" />
                </div>
            </div>
            <div class="jg-cari-kosong mt-4" data-cari-kosong hidden>
                <x-lucide-search class="h-5 w-5" aria-hidden="true" />
                <p class="mt-2 text-sm font-bold jg-title">Jadwal tidak ditemukan</p>
                <p class="mt-1 text-xs leading-relaxed jg-muted">Tidak ada jadwal yang cocok dengan kata kunci pencarian.</p>
            </div>
        </section>

        @if (($mode ?? 'guru') === 'admin')
            <div class="jg-card mt-5 flex flex-col items-center justify-center px-6 py-14 text-center jg-cari-kosong"
                 data-cari-kosong-global hidden>
                <x-lucide-search class="h-7 w-7" aria-hidden="true" />
                <h2 class="mt-4 text-base font-bold jg-title">Jadwal tidak ditemukan</h2>
                <p class="mt-1.5 max-w-md text-xs leading-relaxed jg-muted">
                    Tidak ada jadwal yang cocok dengan kata kunci pencarian. Coba gunakan kata kunci lain.
                </p>
            </div>
        @endif

        @if (empty($items))
            <div class="jg-card mt-5 flex flex-col items-center justify-center px-6 py-14 text-center" data-cari-konten>
                <span class="flex h-14 w-14 items-center justify-center rounded-2xl" style="background:#E8F1FF; color:#1A6BDB;">
                    <x-lucide-calendar-days class="h-7 w-7" aria-hidden="true" />
                </span>
                <h2 class="mt-4 text-base font-bold jg-title">Tidak Ada Jadwal</h2>
                <p class="mt-1.5 max-w-md text-xs leading-relaxed jg-muted">
                    Tidak ada jadwal yang cocok dengan filter pada periode ini.
                </p>
                <button type="button" class="jg-btn jg-btn-primary mt-4" data-tambah-jadwal-trigger @disabled(! $bisaTambah)>
                    <x-lucide-plus class="h-4 w-4" aria-hidden="true" />
                    Tambah Jadwal
                </button>
            </div>
        @else
            <div class="jg-content-shell jg-content-shell--support-bottom mt-5" data-cari-konten>
                <div class="jg-main-column min-w-0 space-y-4">
                    @include('dashboard.guru.jadwal-pelajaran.partials.grid', [
                        'items' => $itemsTampil,
                        'perHariTampil' => $perHariTampil,
                        'bisaKelola' => true,
                        'mode' => 'admin',
                        'sudutPandang' => $sudutPandang,
                    ])
                    @include('dashboard.guru.jadwal-pelajaran.partials.hari', [
                        'items' => $itemsTimeline,
                        'perHariTampil' => $perHariTimeline,
                        'hariAwal' => $hari ?? '',
                        'bisaKelola' => true,
                        'mode' => 'admin',
                        'sudutPandang' => $sudutPandang,
                    ])
                    @include('dashboard.guru.jadwal-pelajaran.partials.mobile', [
                        'items' => $itemsTimeline,
                        'perHariTampil' => $perHariTimeline,
                        'hariAwal' => $hari ?? '',
                        'bisaKelola' => true,
                        'mode' => 'admin',
                        'sudutPandang' => $sudutPandang,
                    ])
                </div>

                <aside class="jg-side-column min-w-0">
                    @include('dashboard.guru.jadwal-pelajaran.partials.panel-kanan', [
                        'items' => $itemsTampil,
                        'mode' => 'admin',
                        'sudutPandang' => $sudutPandang,
                    ])
                </aside>
            </div>
        @endif

        @include('dashboard.guru.jadwal-pelajaran.partials.penyesuaian', [
            'saran' => $saran,
            'bentrokGroups' => $bentrokGroups,
            'bisaKelola' => true,
            'mode' => 'admin',
        ])
        @if (($mode ?? 'admin') === 'admin')
            @include('dashboard.admin.pengelolaan-jadwal.partials.bentrok')
        @endif
        @include('dashboard.admin.pengelolaan-jadwal.partials.form', ['items' => $itemsTampil, 'sudutPandang' => $sudutPandang])
    </div>
@endsection
