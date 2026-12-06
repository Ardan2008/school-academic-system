@extends('layouts.dashboard')

@section('title', 'Data Ruangan')
@section('subtitle', 'Dashboard Admin')

@section('content')
    <x-ui.page-header-divider aria-hidden="true"></x-ui.page-header-divider>
    <div id="ruangan-page" data-pagination-async>

        {{-- Kartu statistik --}}
        @php
            $statTone = [
                'total' => ['bg-blue-100 text-primary-60', '#1E86FF'],
                'aktif' => ['bg-emerald-100 text-emerald-600', '#059669'],
                'nonaktif' => ['bg-slate-100 text-slate-500', '#64748B'],
                'digunakan' => ['bg-amber-100 text-amber-600', '#D97706'],
            ];
        @endphp
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 xl:grid-cols-4">
            @foreach ($stats as $stat)
                @php
                    $statPill = $statTone[$stat['key']][0] ?? 'bg-blue-100 text-primary-60';
                    $statAccent = $statTone[$stat['key']][1] ?? '#1E86FF';
                @endphp
                <div data-reveal style="--d: {{ $loop->index * .08 }}s">
                    <x-ui.stat-card
                        :label="$stat['label']"
                        :value="$stat['value']"
                        :icon="$stat['icon']"
                        :tone="$statPill"
                        :accent="$statAccent"
                        :stat-key="$stat['key']"
                        value-class="ruangan-stat"
                        :count="true"
                    />
                </div>
            @endforeach
        </div>

        {{-- Tabel --}}
        <div data-reveal style="--d: .28s" class="mt-5 rounded-2xl border border-slate-100 bg-white shadow-md shadow-slate-200/60 sm:mt-6">

            {{-- Toolbar --}}
            <div class="rounded-t-2xl bg-slate-50 p-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <button type="button" id="ruangan-add"
                        class="inline-flex h-10 flex-1 items-center justify-center gap-2 whitespace-nowrap rounded-lg bg-primary-60 px-4 text-sm font-semibold text-white transition hover:bg-primary-70 sm:h-9 sm:flex-none">
                        <x-lucide-plus class="h-4 w-4" />
                        Tambah Ruangan
                    </button>
                </div>

                <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="relative w-full sm:w-64">
                        <x-lucide-search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-700" />
                        <input type="search" id="ruangan-search" value="{{ $filters['q'] }}" placeholder="Cari kode ruangan" autocomplete="off"
                            class="h-10 w-full rounded-lg border border-slate-300 bg-white pl-10 pr-10 text-base text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-primary-60 focus:ring-2 focus:ring-primary-60/20 sm:h-9 sm:text-sm [&::-webkit-search-cancel-button]:appearance-none [&::-webkit-search-decoration]:appearance-none">
                        <button
                            type="button"
                            id="ruangan-search-clear"
                            aria-label="Bersihkan pencarian"
                            class="absolute right-1.5 top-1/2 hidden -translate-y-1/2 items-center justify-center rounded-lg p-1.5 text-slate-400 transition-all duration-200 ease-out hover:bg-slate-400/15 hover:text-slate-600 focus-visible:outline-2 focus-visible:outline-blue-500 active:scale-90"
                        >
                            <x-lucide-x class="h-4 w-4" />
                        </button>
                    </div>

                    {{-- Tombol filter + panel popup --}}
                    <div class="relative flex justify-end" data-filter-root>
                        <button
                            type="button"
                            data-filter-toggle
                            aria-expanded="false"
                            aria-controls="ruangan-filter-panel"
                            class="inline-flex h-10 items-center gap-2 rounded-lg border border-slate-300 bg-white px-3.5 text-xs font-medium text-slate-600 transition hover:border-primary-60 hover:bg-blue-50 hover:text-primary-70 active:scale-[.98] data-[open=true]:border-primary-60 data-[open=true]:bg-blue-50 data-[open=true]:text-primary-70 sm:h-9"
                        >
                            <x-lucide-sliders-horizontal class="h-4 w-4" />
                            <span>Filter</span>
                            <span
                                data-filter-badge
                                class="hidden min-w-4 items-center justify-center rounded-full bg-primary-60 px-1.5 py-px text-[10px] font-semibold leading-4 text-white"
                            >0</span>
                        </button>

                        <div
                            id="ruangan-filter-panel"
                            data-filter-panel
                            data-open="false"
                            aria-hidden="true"
                            inert
                            class="invisible absolute left-0 top-full z-30 mt-2 w-full min-w-0 origin-top scale-95 rounded-2xl border border-slate-100 bg-white p-4 opacity-0 shadow-xl shadow-slate-900/10 transition-[opacity,transform,visibility] duration-200 ease-out sm:left-auto sm:right-0 sm:w-80 data-[open=true]:visible data-[open=true]:scale-100 data-[open=true]:opacity-100"
                        >
                            <p class="mb-3 text-[11px] font-semibold uppercase tracking-wide text-slate-400">Saring Data Ruangan</p>

                            @php
                                $filterSelect = 'h-10 w-full min-w-0 appearance-none rounded-lg border border-slate-200 bg-slate-50 px-3 pr-8 text-base text-slate-600 outline-none transition
                                    focus:border-primary-60 focus:bg-white focus:ring-2 focus:ring-primary-60/20
                                    sm:h-9 sm:text-sm';
                                $filterLabel = 'mb-1 block text-xs font-medium text-slate-600';
                            @endphp

                            <div class="space-y-3">
                                <div>
                                    <label for="ruangan-filter-status" class="{{ $filterLabel }}">Status</label>
                                    <div class="relative">
                                        <select id="ruangan-filter-status" data-filter-status class="{{ $filterSelect }}">
                                            <option value="">Semua Status</option>
                                            <option value="Aktif">Aktif</option>
                                            <option value="Nonaktif">Nonaktif</option>
                                        </select>
                                        <x-lucide-chevron-down class="pointer-events-none absolute right-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500" />
                                    </div>
                                </div>
                            </div>

                            <p data-filter-summary
                                class="mt-3 rounded-lg bg-slate-50 px-3 py-2 text-[11px] leading-relaxed text-slate-500"></p>

                            <div class="mt-3 flex items-center gap-2 border-t border-slate-100 pt-3">
                                <button type="button" data-filter-reset
                                    class="inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs font-medium text-slate-600 transition hover:bg-slate-50 active:scale-[.98]">
                                    <x-lucide-rotate-ccw class="h-3.5 w-3.5" />
                                    Reset
                                </button>
                                <button type="button" data-filter-done
                                    class="inline-flex h-9 flex-1 items-center justify-center rounded-lg bg-primary-60 px-3 text-xs font-semibold text-white transition hover:bg-primary-70 active:scale-[.98]">
                                    Terapkan
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Penanda region untuk paginasi server & pembaca test feature. --}}
            <div class="hidden" aria-hidden="true"
                data-pagination-region="data-ruangan"
                data-pagination-total="{{ $paginator->total() }}"
                data-pagination-per-page="{{ $paginator->perPage() }}"></div>

            {{-- Tabel: md ke atas --}}
            <div class="hidden overflow-x-auto overflow-y-hidden border-t border-slate-100 md:block">
                <table class="w-full text-center text-sm">
                    <thead>
                        <tr class="border-b border-slate-100 bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                            <th class="px-4 py-3.5 text-center font-semibold">No</th>
                            <th class="px-4 py-3.5 font-semibold">Kode Ruangan</th>
                            <th class="px-4 py-3.5 font-semibold">Status</th>
                            <th class="px-4 py-3.5 font-semibold">Penggunaan</th>
                            <th class="px-4 py-3.5 font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody data-table-body class="divide-y divide-slate-100 text-slate-800"></tbody>
                </table>
            </div>

            {{-- Daftar kartu: HP --}}
            <div data-card-body class="divide-y divide-slate-100 overflow-hidden border-t border-slate-100 px-4 md:hidden"></div>

            <x-ui.table-footer :paginator="$paginator" label="ruangan" :tampilSelalu="true" />
        </div>
    </div>

    {{-- ============ Modal Tambah / Edit Ruangan ============ --}}
    <div
        id="ruangan-modal"
        data-open="false"
        aria-hidden="true"
        inert
        class="rm fixed inset-0 z-60 flex items-end justify-center overflow-y-auto overscroll-contain bg-[#0F3D73]/60 p-0 sm:items-center sm:p-4 lg:left-64"
        role="dialog"
        aria-modal="true"
        aria-labelledby="ruangan-modal-title"
    >
        <div data-modal-backdrop class="rm-backdrop absolute inset-0"></div>

        <div
            data-modal-panel
            class="rm-panel relative z-10 flex max-h-[92dvh] w-full max-w-xl flex-col rounded-t-3xl bg-[#FAFAFA] shadow-2xl sm:max-h-[88dvh] sm:rounded-2xl"
        >
            <header class="flex shrink-0 items-start gap-3 px-6 pb-2 pt-6 sm:px-8 sm:pt-7">
                <div class="min-w-0 flex-1">
                    <h3 id="ruangan-modal-title" data-modal-title class="text-2xl font-bold leading-tight text-primary-70">Tambah Ruangan</h3>
                    <p data-modal-subtitle class="mt-1 text-sm text-primary-60">Lengkapi data ruangan yang akan ditambahkan</p>
                </div>
                <button
                    type="button"
                    data-modal-close
                    aria-label="Tutup"
                    class="rm-close -mr-2 -mt-1 shrink-0 rounded-lg p-1.5 text-primary-60 transition hover:bg-blue-50 active:scale-90"
                >
                    <x-lucide-x class="h-6 w-6" />
                </button>
            </header>

            <form id="ruangan-form" class="grid min-h-0 flex-1 grid-cols-1 content-start gap-x-8 gap-y-4 overflow-y-auto px-6 py-4 sm:grid-cols-2 sm:px-8" autocomplete="off" novalidate>
                @csrf

                @php
                    $rField = 'h-11 w-full rounded-md border border-slate-300 bg-white pl-10 pr-3 text-base text-slate-800 outline-none transition
                        placeholder:text-xs placeholder:text-slate-400
                        focus:border-primary-60 focus:ring-2 focus:ring-primary-60/20 sm:text-sm sm:placeholder:text-xs';
                    $rIcon  = 'pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-primary-60';
                    $rLabel = 'mb-1.5 block text-sm font-medium text-primary-70';
                @endphp

                <div class="sm:col-span-2">
                    <label for="rm-kode" class="{{ $rLabel }}">Kode Ruangan</label>
                    <div class="relative">
                        <x-lucide-door-open class="{{ $rIcon }}" />
                        <input type="text" id="rm-kode" name="kode" required maxlength="30"
                            class="{{ $rField }}" placeholder="Contoh: LAB.01">
                    </div>
                    <p class="mt-1 text-xs text-slate-500">Kode ruangan harus unik, misalnya LAB.01 atau R.012.</p>
                </div>

                <div class="sm:col-span-2">
                    <label for="rm-status" class="{{ $rLabel }}">Status</label>
                    <div class="relative">
                        <x-lucide-circle-check class="{{ $rIcon }}" />
                        <select id="rm-status" name="status" required
                            class="{{ $rField }} appearance-none pr-10 text-slate-800">
                            <option value="Aktif">Aktif</option>
                            <option value="Nonaktif">Nonaktif</option>
                        </select>
                        <x-lucide-chevron-down class="pointer-events-none absolute right-3 top-1/2 h-5 w-5 -translate-y-1/2 text-primary-60" />
                    </div>
                    <p class="mt-1 text-xs text-slate-500">Ruangan nonaktif tetap tersimpan, tetapi tidak dipakai untuk jadwal baru.</p>
                </div>

                <p data-modal-error
                    class="hidden items-center gap-2 rounded-lg border border-red-100 bg-red-50 px-3 py-2 text-xs text-red-600 sm:col-span-2"></p>
            </form>

            <footer class="mx-6 flex shrink-0 items-center justify-end gap-3 border-t border-slate-300 py-4 sm:mx-8">
                <button type="button" data-modal-close
                    class="rm-close inline-flex h-11 flex-1 items-center justify-center gap-2 rounded-md border border-primary-60 bg-white px-5 text-sm font-medium text-primary-70 transition hover:bg-blue-50 active:scale-[.98] sm:flex-none">
                    <x-lucide-x class="h-4 w-4" />
                    Batal
                </button>
                <button type="submit" form="ruangan-form" data-modal-save
                    class="inline-flex h-11 flex-1 items-center justify-center gap-2 rounded-md bg-primary-60 px-6 text-sm font-medium text-white shadow-md shadow-primary-60/25 transition hover:bg-primary-70 active:scale-[.98] disabled:cursor-not-allowed disabled:opacity-60 sm:flex-none">
                    <x-lucide-save class="h-4 w-4" />
                    <span data-modal-save-text>Simpan</span>
                </button>
            </footer>
        </div>
    </div>

    {{-- ============ Modal Detail Ruangan ============ --}}
    <div
        id="ruangan-detail-modal"
        data-open="false"
        aria-hidden="true"
        inert
        class="rm fixed inset-0 z-60 flex items-center justify-center overflow-y-auto overscroll-contain bg-[#0F3D73]/60 p-4 lg:left-64"
        role="dialog"
        aria-modal="true"
        aria-labelledby="ruangan-detail-title"
    >
        <div data-detail-backdrop class="rm-backdrop absolute inset-0"></div>

        <div class="rm-panel relative z-10 w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
            <header class="flex items-start gap-3">
                <div class="min-w-0 flex-1">
                    <h3 id="ruangan-detail-title" class="text-xl font-bold leading-tight text-primary-70">Detail Ruangan</h3>
                    <p class="mt-1 text-sm text-primary-60">Ringkasan master ruangan.</p>
                </div>
                <button type="button" data-detail-close aria-label="Tutup"
                    class="rm-close -mr-2 -mt-1 shrink-0 rounded-lg p-1.5 text-primary-60 transition hover:bg-blue-50 active:scale-90">
                    <x-lucide-x class="h-5 w-5" />
                </button>
            </header>

            <dl class="mt-5 space-y-3 text-sm">
                <div class="flex items-center justify-between gap-4 rounded-xl bg-slate-50 px-4 py-3">
                    <dt class="text-slate-500">Kode Ruangan</dt>
                    <dd data-detail-kode class="font-semibold text-slate-900">-</dd>
                </div>
                <div class="flex items-center justify-between gap-4 rounded-xl bg-slate-50 px-4 py-3">
                    <dt class="text-slate-500">Status</dt>
                    <dd data-detail-status>-</dd>
                </div>
                <div class="flex items-center justify-between gap-4 rounded-xl bg-slate-50 px-4 py-3">
                    <dt class="text-slate-500">Penggunaan</dt>
                    <dd data-detail-jadwal class="font-semibold text-slate-900">-</dd>
                </div>
            </dl>

            <div class="mt-5 flex flex-col gap-2 sm:flex-row">
                <a data-detail-link href="{{ route('dashboard.admin.data-ruangan.index') }}"
                    class="inline-flex h-10 flex-1 items-center justify-center gap-2 rounded-lg border border-blue-300 bg-white px-4 text-sm font-medium text-primary-60 transition hover:bg-blue-50">
                    <x-lucide-external-link class="h-4 w-4" />
                    Lihat Halaman Detail
                </a>
                <button type="button" data-detail-close
                    class="inline-flex h-10 flex-1 items-center justify-center rounded-lg bg-primary-60 px-4 text-sm font-semibold text-white transition hover:bg-primary-70">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <style>
        /* ===== Scroll reveal ===== */
        #ruangan-page.reveal-ready [data-reveal] {
            opacity: 0;
            transform: translateY(14px);
            filter: blur(2px);
            transition:
                opacity .6s cubic-bezier(.22, 1, .36, 1) var(--d, 0s),
                transform .6s cubic-bezier(.22, 1, .36, 1) var(--d, 0s),
                filter .6s cubic-bezier(.22, 1, .36, 1) var(--d, 0s);
            will-change: opacity, transform;
        }

        #ruangan-page.reveal-ready [data-reveal].is-visible {
            opacity: 1;
            transform: none;
            filter: none;
        }

        @media (max-width: 639px) {
            #ruangan-page [data-reveal]:not(.mt-5) { --d: 0s !important; }
        }

        /* ===== Tombol toolbar ===== */
        #ruangan-add {
            transition: translate .2s ease, box-shadow .2s ease, background-color .2s ease;
        }

        #ruangan-add:hover {
            translate: 0 -1px;
            box-shadow: 0 6px 14px -8px rgba(37, 99, 235, .55);
        }

        #ruangan-add svg { transition: transform .3s cubic-bezier(.22, 1, .36, 1); }
        #ruangan-add:hover svg { transform: rotate(90deg); }

        /* Ikon filter berputar saat panel terbuka */
        #ruangan-page [data-filter-toggle] svg:first-child {
            transition: transform .3s cubic-bezier(.22, 1, .36, 1);
        }

        #ruangan-page [data-filter-toggle][data-open="true"] svg:first-child {
            transform: rotate(180deg);
        }

        /* ===== Modal: muncul halus, isi ikut naik bertahap ===== */
        .rm {
            opacity: 0;
            pointer-events: none;
            transition: opacity .25s ease;
        }

        .rm[data-open="true"] {
            opacity: 1;
            pointer-events: auto;
        }

        .rm-backdrop {
            opacity: 0;
            transition: opacity .25s ease;
        }

        .rm[data-open="true"] .rm-backdrop {
            opacity: 1;
        }

        .rm-panel {
            opacity: 0;
            transform: translateY(28px) scale(.97);
            transition:
                opacity .32s cubic-bezier(.22, 1, .36, 1),
                transform .32s cubic-bezier(.22, 1, .36, 1);
        }

        .rm[data-open="true"] .rm-panel {
            opacity: 1;
            transform: none;
        }

        .rm-close { transition: transform .2s ease; }
        .rm-close:hover { transform: scale(1.06); }
        .rm-close:active { transform: scale(.94); }

        /* Isi formulir naik bertahap mengikuti --k yang diisi JavaScript */
        #ruangan-form > * {
            opacity: 0;
            transform: translateY(12px);
        }

        .rm[data-open="true"] #ruangan-form > * {
            animation: ruanganFieldIn .34s cubic-bezier(.22, 1, .36, 1) forwards;
            animation-delay: calc(.06s + var(--k, 0) * .045s);
        }

        @keyframes ruanganFieldIn {
            to { opacity: 1; transform: none; }
        }

        #ruangan-form #rm-status { background-image: none; }

        /* ===== Baris tabel & kartu ===== */
        .ruangan-row { animation: ruanganRowIn .38s cubic-bezier(.22, 1, .36, 1) backwards; }

        @keyframes ruanganRowIn {
            from { opacity: 0; transform: translateY(8px); }
        }

        [data-table-body][data-anim="on"] .ruangan-row,
        [data-card-body][data-anim="on"] .ruangan-card {
            animation-delay: calc(var(--i, 0) * .05s);
        }

        [data-table-body][data-anim="off"] .ruangan-row,
        [data-card-body][data-anim="off"] .ruangan-card {
            animation: none;
        }

        .ruangan-card { animation: ruanganRowIn .38s cubic-bezier(.22, 1, .36, 1) backwards; }

        .ruangan-row[data-flash="true"] td {
            animation: ruanganFlash 1.3s ease-out;
        }

        @keyframes ruanganFlash {
            0%   { background-color: #DBEAFE; }
            100% { background-color: transparent; }
        }

        .ruangan-stat[data-bump="true"] { animation: ruanganBump .45s cubic-bezier(.22, 1, .36, 1); }

        @keyframes ruanganBump {
            0%   { transform: scale(1); }
            45%  { transform: scale(1.14); color: #1E86FF; }
            100% { transform: scale(1); }
        }

        .ruangan-act { transition: translate .2s ease, box-shadow .2s ease; }
        .ruangan-act:hover { translate: 0 -1px; }

        .ruangan-act:disabled,
        .ruangan-act[data-disabled="true"] {
            cursor: not-allowed;
            opacity: .45;
            translate: none;
            box-shadow: none;
        }

        .ruangan-empty { animation: ruanganRowIn .3s ease-out; }

        @media (prefers-reduced-motion: reduce) {
            #ruangan-page.reveal-ready [data-reveal] {
                opacity: 1;
                transform: none;
                filter: none;
                transition: none;
            }

            #ruangan-add:hover { translate: none; }
            #ruangan-add:hover svg { transform: none; }
            .ruangan-act:hover { translate: none; }

            .rm, .rm-backdrop, .rm-panel, .ruangan-row, .ruangan-card, .ruangan-empty,
            .rm[data-open="true"] #ruangan-form > *,
            .ruangan-row[data-flash="true"] td,
            .ruangan-stat[data-bump="true"] {
                transition: none;
                animation: none;
            }

            .rm[data-open="true"] .rm-panel,
            .ruangan-row {
                opacity: 1;
                transform: none;
            }
        }
    </style>

    <script>
        (function () {
            // ===== Data dari PHP =====
            let data = @json($ruanganData);
            let filters = @json($filters);
            let paging = @json($pagingData);
            let stats = @json($statsData);

            let rows = (data.ruangan || []).slice();
            const perPage = 10;

            const root = document.getElementById('ruangan-page');
            const $ = (sel) => root.querySelector(sel);
            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
            }[c]));

            const state = {
                q: filters.q ?? '',
                status: filters.status ?? '',
                page: paging.current_page,
            };

            // Navigasi filter/pagination sepenuhnya lewat URL, supaya query
            // yang sama dipakai server saat menyiapkan halaman berikutnya.
            const paramsTanpaHalaman = () => {
                const params = new URLSearchParams(window.location.search);
                params.delete('page');

                return params;
            };

            const aturParam = (params, key, value) => {
                if (value) params.set(key, value);
                else params.delete(key);
            };

            const navigasi = (params) => {
                const query = params.toString();
                const url = new URL(query ? `${location.pathname}?${query}` : location.pathname, location.href);
                if (window.saskansaPagination?.navigasiHalamanAsync) {
                    window.saskansaPagination.navigasiHalamanAsync({ url, root });
                    return;
                }
                window.location.assign(url);
            };

            const refresh = (target) => {
                const url = new URL(target, window.location.href);
                if (window.saskansaPagination?.navigasiHalamanAsync) {
                    window.saskansaPagination.navigasiHalamanAsync({ url, root, paksa: true });
                    return;
                }
                window.location.assign(url);
            };

            const baseUrl = {!! json_encode(route('dashboard.admin.data-ruangan.index')) !!};
            const urlFor = (id) => (id ? baseUrl + '/' + id : baseUrl);

            // ===== Animasi angka (count up) =====
            const easeOutExpo = (t) => (t === 1 ? 1 : 1 - Math.pow(2, -10 * t));

            function countTo(el, from, to, ms) {
                cancelAnimationFrame(el._raf);
                if (reduceMotion || from === to) { el.textContent = to; return; }

                const t0 = performance.now();
                const step = (now) => {
                    const t = Math.min(1, (now - t0) / ms);
                    el.textContent = Math.round(from + (to - from) * easeOutExpo(t));
                    if (t < 1) el._raf = requestAnimationFrame(step);
                };
                el._raf = requestAnimationFrame(step);
            }

            // ===== Scroll reveal + angka statistik menghitung naik =====
            function initReveal() {
                if (!('IntersectionObserver' in window)) return;

                root.classList.add('reveal-ready');
                if (!reduceMotion) {
                    root.querySelectorAll('[data-count]').forEach((el) => { el.textContent = '0'; });
                }

                const observer = new IntersectionObserver((entries) => {
                    entries.forEach((entry) => {
                        if (!entry.isIntersecting) return;

                        const target = entry.target;
                        target.classList.add('is-visible');
                        observer.unobserve(target);

                        const delay = (parseFloat(getComputedStyle(target).getPropertyValue('--d')) || 0) * 1000;
                        target.querySelectorAll('[data-count]').forEach((el) => {
                            setTimeout(() => countTo(el, 0, Number(el.dataset.count), 1800), delay + 300);
                        });
                    });
                }, { threshold: 0.1, rootMargin: '0px 0px -30px 0px' });

                root.querySelectorAll('[data-reveal]').forEach((el) => observer.observe(el));
            }

            const ICON_EYE = '<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/></svg>';
            const ICON_EDIT = '<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z"/><path d="m15 5 4 4"/></svg>';
            const ICON_DEL = '<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg>';

            const badgeAktif = 'bg-emerald-100 text-emerald-700';
            const badgeNonaktif = 'bg-slate-100 text-slate-600';
            const badgeJadwal = 'bg-amber-100 text-amber-700';

            const pill = (cls, text) =>
                `<span class="inline-block whitespace-nowrap rounded-full px-2.5 py-0.5 text-[11px] font-medium ${cls}">${esc(text)}</span>`;

            const jumlahJadwal = (n) => (Number(n) === 1 ? '1 jadwal' : `${Number(n) || 0} jadwal`);
            const statusPill = (status) => pill(status === 'Aktif' ? badgeAktif : badgeNonaktif, status || '-');

            const actions = (r) => {
                const digunakan = Number(r.jadwal_count) > 0;
                const alasan = digunakan
                    ? `Hapus ${esc(r.kode)} - ruangan ini masih dipakai jadwal, jadi belum bisa dihapus.`
                    : `Hapus ${esc(r.kode)}`;

                return `
                    <div class="inline-flex items-center gap-2">
                        <button type="button" data-action="detail" data-id="${r.id}" aria-label="Detail ruangan ${esc(r.kode)}" title="Detail ${esc(r.kode)}"
                            class="ruangan-act flex h-8 w-8 items-center justify-center rounded-lg border border-blue-300 bg-white text-primary-60 transition hover:bg-blue-50 active:scale-90">${ICON_EYE}</button>
                        <button type="button" data-action="edit" data-id="${r.id}" aria-label="Ubah ruangan ${esc(r.kode)}" title="Ubah ${esc(r.kode)}"
                            class="ruangan-act flex h-8 w-8 items-center justify-center rounded-lg border border-blue-300 bg-white text-primary-60 transition hover:bg-blue-50 active:scale-90">${ICON_EDIT}</button>
                        <button type="button" data-action="delete" data-id="${r.id}" aria-label="Hapus ruangan ${esc(r.kode)}"
                            ${digunakan ? `disabled title="${alasan}"` : `title="${alasan}"`}
                            class="ruangan-act flex h-8 w-8 items-center justify-center rounded-lg border border-red-300 bg-white text-red-500 transition hover:bg-red-50 active:scale-90">${ICON_DEL}</button>
                    </div>`;
            };

            // ===== Template baris =====
            const rowTable = (r, no, i) => `
                <tr data-row-id="${r.id}" class="ruangan-row transition hover:bg-slate-50/70" style="--i:${i}">
                    <td class="px-4 py-3 text-center text-slate-500">${no}</td>
                    <td class="px-4 py-3 font-semibold text-slate-900">${esc(r.kode)}</td>
                    <td class="px-4 py-3">${statusPill(r.status)}</td>
                    <td class="px-4 py-3">
                        ${Number(r.jadwal_count) > 0 ? pill(badgeJadwal, jumlahJadwal(r.jadwal_count)) : '<span class="text-xs text-slate-400">Belum dipakai</span>'}
                    </td>
                    <td class="px-4 py-3">${actions(r)}</td>
                </tr>`;

            const rowCard = (r, i) => `
                <div data-row-id="${r.id}" class="ruangan-card py-4" style="--i:${i}">
                    <div class="flex items-center justify-between gap-3">
                        <p class="min-w-0 truncate font-semibold text-slate-900" title="${esc(r.kode)}">${esc(r.kode)}</p>
                        ${statusPill(r.status)}
                    </div>
                    <div class="mt-2">
                        ${Number(r.jadwal_count) > 0 ? pill(badgeJadwal, jumlahJadwal(r.jadwal_count)) : pill('bg-slate-100 text-slate-600', 'Belum dipakai')}
                    </div>
                    <div class="mt-3">${actions(r)}</div>
                </div>`;

            // ===== Halaman =====
            function render(animate = true) {
                const halaman = Math.max(1, Number(paging.current_page) || 1);
                const start = (halaman - 1) * perPage;

                tableBody.dataset.anim = animate ? 'on' : 'off';
                cardBody.dataset.anim = animate ? 'on' : 'off';

                if (!rows.length) {
                    const adaFilter = state.q.trim() !== '' || state.status !== '';
                    const msg = adaFilter
                        ? 'Tidak ada ruangan yang cocok dengan filter.'
                        : 'Belum ada data ruangan.';
                    const aksi = adaFilter
                        ? ' <button type="button" data-empty-reset class="ml-1 font-medium text-primary-60 underline underline-offset-2 hover:text-primary-70">Reset filter</button>'
                        : '';

                    tableBody.innerHTML = `<tr><td colspan="5" class="ruangan-empty px-4 py-12 text-center text-sm text-slate-400">${msg}${aksi}</td></tr>`;
                    cardBody.innerHTML = `<p class="ruangan-empty py-10 text-center text-sm text-slate-400">${msg}${aksi}</p>`;
                } else {
                    tableBody.innerHTML = rows.map((r, i) => rowTable(r, start + i + 1, i)).join('');
                    cardBody.innerHTML = rows.map((r, i) => rowCard(r, i)).join('');
                }

                if (flashId !== null) {
                    const done = () => { flashId = null; };
                    requestAnimationFrame(() => {
                        const el = root.querySelector(`[data-row-id="${flashId}"]`);
                        if (!el) return;
                        el.dataset.flash = 'true';
                        el.addEventListener('animationend', done, { once: true });
                        setTimeout(done, 1400);
                    });
                }
            }

            // Angka statistik bersifat global dan dikirim ulang setiap halaman dimuat.
            function updateStats() {
                const set = (key, val) => {
                    const el = root.querySelector(`[data-stat="${key}"]`);
                    if (!el) return;

                    const prev = Number(el.dataset.count);
                    const next = Number(val) || 0;
                    if (prev === next) return;

                    el.dataset.count = next;
                    countTo(el, Number(el.textContent) || prev, next, 800);

                    el.dataset.bump = 'false';
                    void el.offsetWidth;
                    el.dataset.bump = 'true';
                };

                set('total', stats.total);
                set('aktif', stats.aktif);
                set('nonaktif', stats.nonaktif);
                set('digunakan', stats.digunakan);
            }

            // ===== Elemen =====
            let flashId = null;
            let lastFocused = null;

            const tableBody = $('[data-table-body]');
            const cardBody  = $('[data-card-body]');

            const searchEl = $('#ruangan-search');
            const clearBtn = $('#ruangan-search-clear');
            const statusEl = $('[data-filter-status]');
            const summaryEl = $('[data-filter-summary]');

            const filterBtn   = $('[data-filter-toggle]');
            const filterPanel = $('[data-filter-panel]');
            const filterBadge = $('[data-filter-badge]');

            const syncSearchClear = () => clearBtn.classList.toggle('hidden', searchEl.value.length === 0);

            function refreshFilters() {
                statusEl.value = state.status || '';
            }

            function syncBadge() {
                const n = (state.status ? 1 : 0) + (state.q.trim() ? 1 : 0);

                filterBadge.classList.toggle('hidden', n === 0);
                filterBadge.textContent = n;
            }

            function syncSummary() {
                const total = Number(paging.total) || 0;
                const bagian = [];

                if (state.q.trim()) bagian.push(`kata kunci "${state.q.trim()}"`);
                if (state.status) bagian.push(`status ${state.status}`);

                summaryEl.textContent = bagian.length
                    ? `${total} ruangan cocok dengan ${bagian.join(' dan ')}.`
                    : `${total} ruangan terdaftar.`;
            }

            // ===== Filter =====
            const setPanel = (open) => {
                filterPanel.dataset.open = open ? 'true' : 'false';
                filterPanel.setAttribute('aria-hidden', open ? 'false' : 'true');
                filterPanel.toggleAttribute('inert', !open);
                filterBtn.dataset.open = open ? 'true' : 'false';
                filterBtn.setAttribute('aria-expanded', open ? 'true' : 'false');

                if (open) {
                    setTimeout(() => statusEl?.focus(), 30);
                } else {
                    statusEl.value = state.status;
                }
            };

            filterBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                setPanel(filterPanel.dataset.open !== 'true');
            });

            filterPanel.querySelector('[data-filter-done]').addEventListener('click', (e) => {
                e.stopPropagation();

                const params = paramsTanpaHalaman();
                aturParam(params, 'q', searchEl.value.trim());
                aturParam(params, 'status', statusEl.value);
                setPanel(false);
                navigasi(params);
            });

            filterPanel.querySelector('[data-filter-reset]').addEventListener('click', (e) => {
                e.stopPropagation();
                setPanel(false);
                navigasi(new URLSearchParams());
            });

            document.addEventListener('click', (e) => {
                if (filterPanel.dataset.open !== 'true') return;
                if (filterPanel.contains(e.target) || filterBtn.contains(e.target)) return;
                setPanel(false);
            });

            // Kotak pencarian + tombol bersihkan
            searchEl.addEventListener('input', syncSearchClear);

            searchEl.addEventListener('keydown', (e) => {
                if (e.key !== 'Enter') return;
                e.preventDefault();

                const params = paramsTanpaHalaman();
                aturParam(params, 'q', searchEl.value.trim());
                navigasi(params);
            });

            clearBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                searchEl.value = '';
                syncSearchClear();

                const params = paramsTanpaHalaman();
                params.delete('q');
                navigasi(params);
                searchEl.focus();
            });

            // ===== Modal tambah/edit =====
            const modal      = document.getElementById('ruangan-modal');
            const form       = document.getElementById('ruangan-form');
            const titleEl    = modal.querySelector('[data-modal-title]');
            const subtitleEl = modal.querySelector('[data-modal-subtitle]');
            const errorEl    = modal.querySelector('[data-modal-error]');
            const saveBtn    = modal.querySelector('[data-modal-save]');
            const saveText   = modal.querySelector('[data-modal-save-text]');
            const csrf       = form.querySelector('input[name="_token"]')?.value
                || document.querySelector('meta[name="csrf-token"]')?.content
                || '';

            const f = {
                kode: document.getElementById('rm-kode'),
                status: document.getElementById('rm-status'),
            };

            let mode = 'add';
            let editingId = null;
            let busy = false;

            const showError = (msg) => {
                errorEl.textContent = msg;
                errorEl.classList.toggle('hidden', !msg);
                errorEl.classList.toggle('flex', !!msg);
            };

            const setBusy = (value) => {
                busy = value;
                saveBtn.disabled = value;
                saveBtn.classList.toggle('opacity-60', value);
                saveText.textContent = value ? 'Menyimpan...' : (mode === 'edit' ? 'Simpan Perubahan' : 'Simpan');
            };

            const openModal = (r) => {
                mode = r ? 'edit' : 'add';
                editingId = r ? r.id : null;
                lastFocused = document.activeElement;

                form.reset();
                showError('');
                setBusy(false);

                if (r) {
                    titleEl.textContent = 'Edit Ruangan';
                    subtitleEl.textContent = `Perbarui data ruangan ${r.kode}`;
                    f.kode.value = r.kode ?? '';
                    f.status.value = r.status || 'Aktif';
                } else {
                    titleEl.textContent = 'Tambah Ruangan';
                    subtitleEl.textContent = 'Lengkapi data ruangan yang akan ditambahkan';
                    f.status.value = 'Aktif';
                }

                [...form.children].forEach((el, i) => el.style.setProperty('--k', i));

                modal.removeAttribute('inert');
                modal.setAttribute('aria-hidden', 'false');
                requestAnimationFrame(() => { modal.dataset.open = 'true'; });
                document.body.classList.add('overflow-hidden');
                setTimeout(() => f.kode.focus(), 260);
            };

            const closeModal = () => {
                if (modal.dataset.open !== 'true') return;

                modal.dataset.open = 'false';
                modal.setAttribute('aria-hidden', 'true');
                document.body.classList.remove('overflow-hidden');

                const finish = () => { modal.setAttribute('inert', ''); };
                modal.addEventListener('transitionend', finish, { once: true });
                setTimeout(finish, 400);
                lastFocused?.focus();
            };

            modal.querySelectorAll('[data-modal-close]').forEach((b) => b.addEventListener('click', closeModal));
            modal.querySelector('[data-modal-backdrop]').addEventListener('click', closeModal);

            // ===== Modal detail =====
            const detailModal = document.getElementById('ruangan-detail-modal');
            const detailKode = detailModal.querySelector('[data-detail-kode]');
            const detailStatus = detailModal.querySelector('[data-detail-status]');
            const detailJadwal = detailModal.querySelector('[data-detail-jadwal]');
            const detailLink = detailModal.querySelector('[data-detail-link]');
            let detailReturnFocus = null;

            const openDetail = (r) => {
                detailReturnFocus = document.activeElement;
                detailKode.textContent = r.kode ?? '-';
                detailStatus.innerHTML = statusPill(r.status);
                detailJadwal.textContent = jumlahJadwal(r.jadwal_count);
                detailLink.href = r.detail_url || baseUrl;

                detailModal.removeAttribute('inert');
                detailModal.setAttribute('aria-hidden', 'false');
                requestAnimationFrame(() => { detailModal.dataset.open = 'true'; });
                document.body.classList.add('overflow-hidden');
                setTimeout(() => detailModal.querySelector('[data-detail-close]')?.focus(), 30);
            };

            const closeDetail = () => {
                if (detailModal.dataset.open !== 'true') return;

                detailModal.dataset.open = 'false';
                detailModal.setAttribute('aria-hidden', 'true');
                document.body.classList.remove('overflow-hidden');

                const finish = () => { detailModal.setAttribute('inert', ''); };
                detailModal.addEventListener('transitionend', finish, { once: true });
                setTimeout(finish, 400);
                detailReturnFocus?.focus();
            };

            detailModal.querySelectorAll('[data-detail-close]').forEach((b) => b.addEventListener('click', closeDetail));
            detailModal.querySelector('[data-detail-backdrop]').addEventListener('click', closeDetail);

            document.addEventListener('keydown', (e) => {
                if (e.key !== 'Escape') return;

                if (filterPanel.dataset.open === 'true') {
                    setPanel(false);
                    return;
                }
                if (detailModal.dataset.open === 'true') {
                    closeDetail();
                    return;
                }
                if (modal.dataset.open === 'true') {
                    closeModal();
                }
            });

            $('#ruangan-add').addEventListener('click', () => openModal(null));

            // ===== Simpan ke server =====
            const jsonRequest = (url, method, payload = null) => fetch(url, {
                method,
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: payload === null ? undefined : JSON.stringify(payload),
            });

            const pesanGalat = (hasil, bawaan) => {
                const errors = hasil?.errors || {};

                return Object.values(errors).flat()[0]
                    || (hasil && hasil.message)
                    || bawaan;
            };

            const simpan = async (payload) => {
                const isAdd = mode === 'add';
                const loading = window.saskansaUi?.loading?.show(isAdd ? 'Menyimpan data ruangan...' : 'Memperbarui data ruangan...');

                setBusy(true);
                showError('');

                try {
                    const res = await jsonRequest(
                        urlFor(isAdd ? null : editingId),
                        isAdd ? 'POST' : 'PUT',
                        payload
                    );
                    const result = await res.json().catch(() => null);

                    if (!res.ok || !result || result.status !== 'success') {
                        showError(pesanGalat(result, 'Gagal menyimpan data. Coba lagi.'));
                        setBusy(false);
                        window.saskansaUi?.loading?.hide();
                        return;
                    }

                    setBusy(false);
                    window.saskansaUi?.loading?.hide();
                    closeModal();
                    window.saskansaUi?.toast?.success(result.message);

                    if (isAdd) {
                        // Bersihkan filter supaya ruangan baru pasti masuk halaman yang dituju.
                        searchEl.value = '';
                        state.q = '';
                        state.status = '';
                        statusEl.value = '';
                        syncSearchClear();
                        syncBadge();

                        const halaman = Math.max(1, Number(result.data?.page) || 1);
                        const params = new URLSearchParams();
                        if (halaman > 1) params.set('page', String(halaman));
                        const query = params.toString();
                        refresh(query ? `${location.pathname}?${query}` : location.pathname);
                    } else {
                        const params = new URLSearchParams(window.location.search);
                        params.delete('tambah');
                        params.delete('edit');
                        const query = params.toString();
                        refresh(query ? `${location.pathname}?${query}` : location.pathname);
                    }
                } catch (e) {
                    showError('Tidak dapat terhubung ke server. Silakan coba lagi.');
                    setBusy(false);
                    window.saskansaUi?.loading?.hide();
                }
            };

            form.addEventListener('submit', (e) => {
                e.preventDefault();
                if (busy) return;

                const kode = f.kode.value.trim();
                const status = f.status.value;

                if (!kode) {
                    showError('Kode ruangan wajib diisi.');
                    f.kode.focus();
                    return;
                }

                if (kode.length > 30) {
                    showError('Kode ruangan maksimal 30 karakter.');
                    f.kode.focus();
                    return;
                }

                const duplikat = rows.find((r) => String(r.id) !== String(editingId)
                    && String(r.kode).toLowerCase() === kode.toLowerCase());

                if (duplikat) {
                    showError(`Kode ruangan ${kode} sudah digunakan.`);
                    f.kode.focus();
                    return;
                }

                simpan({ kode, status });
            });

            // ===== Hapus =====
            const hapus = async (r) => {
                if (Number(r.jadwal_count) > 0) {
                    window.saskansaUi?.toast?.warning(
                        `Ruangan ${r.kode} masih dipakai ${jumlahJadwal(r.jadwal_count)}.`,
                        'Belum Bisa Dihapus'
                    );
                    return;
                }

                const ok = await window.saskansaUi?.confirmDelete({
                    title: 'Hapus ruangan?',
                    text: `Ruangan ${r.kode} akan dihapus dari daftar.`,
                });
                if (!ok) return;

                const loading = window.saskansaUi?.loading?.show('Menghapus data ruangan...');

                try {
                    const res = await jsonRequest(urlFor(r.id), 'DELETE');
                    const result = await res.json().catch(() => null);

                    if (!res.ok || !result || result.status !== 'success') {
                        window.saskansaUi?.loading?.hide();
                        window.saskansaUi?.error('Gagal Menghapus', pesanGalat(result, 'Data gagal dihapus. Silakan coba lagi.'));
                        return;
                    }

                    window.saskansaUi?.loading?.hide();
                    window.saskansaUi?.toast?.success(result.message);

                    const totalBaru = Math.max(0, Number(paging.total) - 1);
                    const halamanBaru = Math.max(1, Math.ceil(totalBaru / perPage));
                    const halaman = Math.min(Math.max(1, Number(paging.current_page) || 1), halamanBaru);
                    const params = paramsTanpaHalaman();
                    params.delete('tambah');
                    params.delete('edit');

                    if (halaman > 1) params.set('page', String(halaman));
                    else params.delete('page');

                    const query = params.toString();
                    refresh(query ? `${location.pathname}?${query}` : location.pathname);
                } catch (e) {
                    window.saskansaUi?.loading?.hide();
                    window.saskansaUi?.error('Gagal Menghapus', 'Tidak dapat terhubung ke server. Silakan coba lagi.');
                }
            };

            // ===== Aksi baris =====
            root.addEventListener('click', (e) => {
                const reset = e.target.closest('[data-empty-reset]');
                if (reset) {
                    navigasi(new URLSearchParams());
                    return;
                }

                const btn = e.target.closest('[data-action]');
                if (!btn) return;

                const r = rows.find((item) => String(item.id) === String(btn.dataset.id));
                if (!r) return;

                if (btn.dataset.action === 'detail') openDetail(r);
                else if (btn.dataset.action === 'edit') openModal(r);
                else if (btn.dataset.action === 'delete') hapus(r);
            });

            // ===== Paginasi async =====
            const terapkanPayload = (muatan) => {
                data = muatan.data;
                filters = muatan.filters;
                paging = muatan.paging;
                stats = muatan.stats;
                rows = (data.ruangan || []).slice();

                Object.assign(state, {
                    q: filters.q ?? '',
                    status: filters.status ?? '',
                    page: paging.current_page,
                });

                searchEl.value = state.q;
                syncSearchClear();
                refreshFilters();
                syncBadge();
                syncSummary();
                updateStats();
                render();
            };

            const daftarkanPagination = () => {
                window.saskansaPagination?.daftarkanHalamanAsync(
                    root,
                    { data: 'data', filters: 'filters', paging: 'paging', stats: 'stats' },
                    terapkanPayload
                );
            };

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', daftarkanPagination, { once: true });
            } else {
                daftarkanPagination();
            }

            // ===== Jalankan =====
            searchEl.value = state.q;
            syncSearchClear();
            refreshFilters();
            syncBadge();
            syncSummary();
            render();
            initReveal();

            // Tetap dukung tautan lama ?tambah=1 / ?edit=id.
            const awal = new URLSearchParams(window.location.search);
            if (awal.get('tambah') === '1') {
                setTimeout(() => openModal(null), 80);
            } else if (awal.get('edit')) {
                const r = rows.find((item) => String(item.id) === String(awal.get('edit')));
                if (r) setTimeout(() => openModal(r), 80);
            }
        })();
    </script>
@endsection
