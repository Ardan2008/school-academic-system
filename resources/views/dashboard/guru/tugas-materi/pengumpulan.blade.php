@extends('layouts.dashboard')

@section('title', 'Pengumpulan Tugas')
@section('subtitle', 'Dashboard Guru')

@section('content')
    <x-ui.page-header-divider aria-hidden="true"></x-ui.page-header-divider>
    <x-dashboard.animations />

    <div id="pengumpulan-tugas-page" data-dashboard>
        @if (session('success'))
            <div data-flash-success="{{ session('success') }}" class="hidden"></div>
        @endif

        @if ($errors->any())
            <div role="alert" class="mb-5 flex items-start gap-3 rounded-2xl border border-red-200 bg-red-50 p-4">
                <x-lucide-triangle-alert class="mt-0.5 h-5 w-5 shrink-0 text-red-600" />
                <p class="text-sm font-medium text-red-800">{{ $errors->first() }}</p>
            </div>
        @endif

        <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <a href="{{ route('dashboard.guru.tugas-materi.index', ['tab' => 'tugas']) }}"
               class="inline-flex w-fit items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-600 transition hover:bg-slate-50">
                <x-lucide-arrow-left class="h-4 w-4" />
                Kembali ke Tugas &amp; Materi
            </a>

            <span class="inline-flex w-fit items-center gap-2 rounded-xl border border-blue-100 bg-blue-50 px-3.5 py-2 text-xs font-medium text-primary-70">
                <x-lucide-school class="h-4 w-4 shrink-0" />
                Kelas {{ $tugas->kelas }}@if (filled($tugas->jurusan)) - {{ $tugas->jurusan }}@endif
            </span>
        </div>

        <div class="rounded-2xl border border-slate-100 bg-white p-4 shadow-sm sm:p-5">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <p class="text-xs font-medium uppercase tracking-wide text-primary-60">{{ $tugas->mataPelajaran?->nama ?? 'Mata pelajaran' }}</p>
                    <h2 class="mt-1 text-lg font-bold text-slate-900">{{ $tugas->judul }}</h2>
                    @if (filled($tugas->deskripsi))
                        <p class="mt-1 max-w-2xl text-sm leading-relaxed text-slate-500">{{ $tugas->deskripsi }}</p>
                    @endif
                </div>

                <div class="shrink-0 rounded-xl bg-slate-50 px-3.5 py-2.5 text-xs text-slate-600">
                    <p class="font-medium text-slate-700">Tenggat</p>
                    <p class="mt-0.5">{{ $tugas->deadline ? \App\Support\Waktu::tanggalJam($tugas->deadline) : 'Tanpa tenggat' }}</p>
                    <p class="mt-1 text-slate-400">{{ $tugas->labelDeadline() }}</p>
                </div>
            </div>
        </div>

        <div class="mt-4 overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-md shadow-slate-200/60" data-reveal>
            <div class="hidden overflow-x-auto md:block">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-100 bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                            <th class="w-14 px-4 py-3.5 text-center font-medium">No</th>
                            <th class="w-28 px-4 py-3.5 font-medium">NIS</th>
                            <th class="px-4 py-3.5 font-medium">Nama Siswa</th>
                            <th class="w-32 px-4 py-3.5 font-medium">Status Siswa</th>
                            <th class="w-44 px-4 py-3.5 font-medium">Dikumpulkan</th>
                            <th class="w-32 px-4 py-3.5 font-medium">Status</th>
                            <th class="w-72 px-4 py-3.5 font-medium">Penilaian</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-800">
                        @forelse ($siswa as $murid)
                            @php
                                $kumpul = $pengumpulan->get($murid->id);
                            @endphp
                            <tr class="transition hover:bg-blue-50/40">
                                <td class="px-4 py-3.5 text-center text-xs text-slate-500">{{ $loop->iteration }}</td>
                                <td class="px-4 py-3.5 tabular-nums text-slate-600">{{ $murid->nis ?? '—' }}</td>
                                <td class="px-4 py-3.5 font-medium text-slate-900">
                                    {{ $murid->name }}
                                    @if (filled($kumpul?->jawaban))
                                        <p class="mt-0.5 line-clamp-2 text-xs font-normal text-slate-500" title="{{ $kumpul->jawaban }}">Jawaban: {{ $kumpul->jawaban }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5">
                                    <span @class([
                                        'inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium',
                                        'bg-emerald-50 text-emerald-700' => $murid->statusLabel() === \App\Models\User::STATUS_AKTIF,
                                        'bg-amber-50 text-amber-700' => $murid->statusLabel() === \App\Models\User::STATUS_LULUS,
                                        'bg-slate-100 text-slate-600' => $murid->statusLabel() === \App\Models\User::STATUS_NONAKTIF,
                                    ])>
                                        {{ $murid->statusLabel() }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 text-slate-600">
                                    {{ $kumpul?->dikumpulkan_at ? \App\Support\Waktu::tanggalJam($kumpul->dikumpulkan_at) : '—' }}
                                    @if ($kumpul !== null)
                                        <button type="button" data-submission-detail
                                                data-detail-url="{{ route('dashboard.guru.tugas-materi.pengumpulan.detail', $kumpul) }}"
                                                class="mt-1 inline-flex items-center gap-1 rounded-lg border border-blue-100 bg-blue-50 px-2 py-1 text-[11px] font-semibold text-primary-70 transition hover:bg-blue-100">
                                            <x-lucide-eye class="h-3.5 w-3.5" /> Detail pengumpulan
                                        </button>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5">
                                    @if ($kumpul === null)
                                        <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-500">Belum mengumpulkan</span>
                                    @elseif ($kumpul->status === \App\Models\PengumpulanTugas::STATUS_DINILAI)
                                        <span class="inline-flex rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700">Dinilai</span>
                                    @else
                                        <span class="inline-flex rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-medium text-primary-70">Dikumpulkan</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5">
                                    @if ($kumpul === null)
                                        <span class="text-xs text-slate-400">Menunggu pengumpulan</span>
                                    @else
                                        <form method="POST" action="{{ route('dashboard.guru.tugas-materi.pengumpulan.update', $kumpul) }}"
                                              data-change-form
                                              class="space-y-2">
                                            @csrf
                                            @method('PUT')
                                            <div class="flex items-center gap-2">
                                                <input type="number" name="nilai" min="0" max="100" step="0.01"
                                                       value="{{ old('nilai', $kumpul->nilai) }}"
                                                       aria-label="Nilai {{ $murid->name }}"
                                                       class="h-9 w-24 rounded-lg border border-slate-200 bg-white px-2.5 text-sm text-slate-800 outline-none transition focus:border-primary-50 focus:ring-2 focus:ring-primary-50/30">
                                                <button type="submit"
                                                        data-change-save
                                                        disabled
                                                        class="inline-flex h-9 items-center justify-center gap-1 rounded-lg bg-primary-60 px-2.5 text-xs font-semibold text-white transition hover:bg-primary-70 disabled:cursor-not-allowed disabled:opacity-60">
                                                    <x-lucide-save class="h-3.5 w-3.5" />
                                                    Simpan
                                                </button>
                                            </div>
                                            <div>
                                                <label for="umpan-desktop-{{ $kumpul->id }}" class="sr-only">Umpan balik untuk {{ $murid->name }}</label>
                                                <textarea id="umpan-desktop-{{ $kumpul->id }}"
                                                          name="umpan_balik"
                                                          rows="2"
                                                          maxlength="2000"
                                                          placeholder="Umpan balik untuk siswa..."
                                                          class="w-full rounded-lg border border-slate-200 bg-white px-2.5 py-2 text-xs text-slate-800 placeholder-slate-400 outline-none transition focus:border-primary-50 focus:ring-2 focus:ring-primary-50/30"
                                                >{{ old('umpan_balik', $kumpul->umpan_balik) }}</textarea>
                                            </div>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-12 text-center">
                                    <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-primary-10 text-primary-70">
                                        <x-lucide-users class="h-6 w-6" />
                                    </span>
                                    <h3 class="mt-3 text-sm font-semibold text-slate-900">Belum Ada Siswa</h3>
                                    <p class="mt-1 text-sm text-slate-500">Belum ada siswa pada rombel tugas ini.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="divide-y divide-slate-100 md:hidden">
                @forelse ($siswa as $murid)
                    @php
                        $kumpul = $pengumpulan->get($murid->id);
                    @endphp
                    <div class="px-4 py-4">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-medium text-slate-900">{{ $murid->name }}</p>
                                <p class="mt-0.5 text-xs text-slate-500">{{ $murid->nis ?? '—' }} · {{ $murid->statusLabel() }}</p>
                                @if (filled($kumpul?->jawaban))
                                    <p class="mt-1 line-clamp-2 text-xs text-slate-500" title="{{ $kumpul->jawaban }}">Jawaban: {{ $kumpul->jawaban }}</p>
                                @endif
                            </div>
                            @if ($kumpul === null)
                                <span class="shrink-0 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-500">Belum</span>
                            @elseif ($kumpul->status === \App\Models\PengumpulanTugas::STATUS_DINILAI)
                                <span class="shrink-0 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700">Dinilai</span>
                            @else
                                <span class="shrink-0 rounded-full bg-blue-50 px-2.5 py-0.5 text-xs font-medium text-primary-70">Dikumpulkan</span>
                            @endif
                        </div>

                        <p class="mt-2 text-xs text-slate-500">
                            Dikumpulkan: {{ $kumpul?->dikumpulkan_at ? \App\Support\Waktu::tanggalJam($kumpul->dikumpulkan_at) : '—' }}
                        </p>

                        @if ($kumpul !== null)
                            <button type="button" data-submission-detail
                                    data-detail-url="{{ route('dashboard.guru.tugas-materi.pengumpulan.detail', $kumpul) }}"
                                    class="mt-2 inline-flex items-center gap-1 rounded-lg border border-blue-100 bg-blue-50 px-2.5 py-1.5 text-xs font-semibold text-primary-70 transition hover:bg-blue-100">
                                <x-lucide-eye class="h-3.5 w-3.5" /> Detail pengumpulan
                            </button>
                        @endif

                        @if ($kumpul !== null)
                            <form method="POST" action="{{ route('dashboard.guru.tugas-materi.pengumpulan.update', $kumpul) }}"
                                  data-change-form
                                  class="mt-3 space-y-2">
                                @csrf
                                @method('PUT')
                                <div class="flex items-center gap-2">
                                    <input type="number" name="nilai" min="0" max="100" step="0.01"
                                           value="{{ old('nilai', $kumpul->nilai) }}"
                                           aria-label="Nilai {{ $murid->name }}"
                                           class="h-9 w-24 rounded-lg border border-slate-200 bg-white px-2.5 text-sm text-slate-800 outline-none transition focus:border-primary-50 focus:ring-2 focus:ring-primary-50/30">
                                    <button type="submit"
                                            data-change-save
                                            disabled
                                            class="inline-flex h-9 items-center justify-center gap-1 rounded-lg bg-primary-60 px-2.5 text-xs font-semibold text-white transition hover:bg-primary-70 disabled:cursor-not-allowed disabled:opacity-60">
                                        <x-lucide-save class="h-3.5 w-3.5" />
                                        Simpan Nilai
                                    </button>
                                </div>
                                <div>
                                    <label for="umpan-mobile-{{ $kumpul->id }}" class="sr-only">Umpan balik untuk {{ $murid->name }}</label>
                                    <textarea id="umpan-mobile-{{ $kumpul->id }}"
                                              name="umpan_balik"
                                              rows="2"
                                              maxlength="2000"
                                              placeholder="Umpan balik untuk siswa..."
                                              class="w-full rounded-lg border border-slate-200 bg-white px-2.5 py-2 text-xs text-slate-800 placeholder-slate-400 outline-none transition focus:border-primary-50 focus:ring-2 focus:ring-primary-50/30"
                                    >{{ old('umpan_balik', $kumpul->umpan_balik) }}</textarea>
                                </div>
                            </form>
                        @endif
                    </div>
                @empty
                    <div class="px-4 py-12 text-center">
                        <h3 class="text-sm font-semibold text-slate-900">Belum Ada Siswa</h3>
                        <p class="mt-1 text-sm text-slate-500">Belum ada siswa pada rombel tugas ini.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    <div id="detail-pengumpulan-modal" data-submission-modal data-open="false" aria-hidden="true" inert
         class="fixed inset-0 z-[80] hidden items-center justify-center overflow-y-auto bg-slate-900/50 p-4 backdrop-blur-sm"
         role="dialog" aria-modal="true" aria-labelledby="detail-pengumpulan-title">
        <button type="button" data-submission-backdrop class="absolute inset-0 cursor-default" aria-label="Tutup detail pengumpulan"></button>
        <section class="relative z-10 flex max-h-[90dvh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
            <header class="flex items-start justify-between gap-4 border-b border-slate-100 px-5 py-4">
                <div class="min-w-0">
                    <p class="text-xs font-medium uppercase tracking-wide text-primary-60">Detail Pengumpulan</p>
                    <h2 id="detail-pengumpulan-title" data-submission-title class="mt-1 text-base font-bold text-slate-900">Pengumpulan siswa</h2>
                </div>
                <button type="button" data-submission-close class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600" aria-label="Tutup">
                    <x-lucide-x class="h-4.5 w-4.5" />
                </button>
            </header>
            <div class="min-h-0 flex-1 space-y-5 overflow-y-auto px-5 py-4">
                <div data-submission-error hidden class="rounded-xl border border-rose-100 bg-rose-50 px-3 py-2.5 text-xs text-rose-700" role="alert"></div>
                <dl class="grid gap-3 rounded-xl border border-slate-100 bg-slate-50 p-3 sm:grid-cols-2">
                    <div><dt class="text-xs text-slate-500">Nama siswa</dt><dd data-submission-student class="mt-0.5 text-sm font-semibold text-slate-800"></dd></div>
                    <div><dt class="text-xs text-slate-500">NIS</dt><dd data-submission-nis class="mt-0.5 text-sm font-semibold text-slate-800"></dd></div>
                    <div><dt class="text-xs text-slate-500">Kelas</dt><dd data-submission-class class="mt-0.5 text-sm font-semibold text-slate-800"></dd></div>
                    <div><dt class="text-xs text-slate-500">Waktu pengumpulan terakhir</dt><dd data-submission-time class="mt-0.5 text-sm font-semibold text-slate-800"></dd></div>
                </dl>
                <section>
                    <h3 class="text-xs font-bold text-slate-700">Jawaban / Catatan Pengumpulan</h3>
                    <p data-submission-answer class="mt-1 whitespace-pre-line rounded-xl border border-slate-100 bg-white p-3 text-sm leading-relaxed text-slate-700"></p>
                </section>
                <section>
                    <h3 class="text-xs font-bold text-slate-700">Lampiran File</h3>
                    <div data-submission-files class="mt-2 space-y-2"></div>
                    <p data-submission-no-files class="mt-2 rounded-xl border border-dashed border-slate-200 px-3 py-4 text-center text-xs text-slate-500" hidden>Tidak ada lampiran file.</p>
                </section>
            </div>
            <footer class="flex justify-end border-t border-slate-100 bg-white px-5 py-3.5">
                <button type="button" data-submission-close class="rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium text-slate-600 hover:bg-slate-50">Tutup</button>
            </footer>
        </section>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('form[data-change-form]').forEach((form) => {
                window.saskansaChange?.bind(form, { save: '[data-change-save]' });
            });

            const modal = document.querySelector('[data-submission-modal]');
            const fileList = modal.querySelector('[data-submission-files]');
            const close = () => {
                modal.dataset.open = 'false';
                modal.setAttribute('aria-hidden', 'true');
                modal.setAttribute('inert', '');
                modal.classList.add('hidden');
                modal.classList.remove('flex');
                document.body.classList.remove('overflow-hidden');
            };
            const text = (selector, value) => { modal.querySelector(selector).textContent = value || '—'; };
            const setOpen = () => {
                modal.dataset.open = 'true';
                modal.setAttribute('aria-hidden', 'false');
                modal.removeAttribute('inert');
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                document.body.classList.add('overflow-hidden');
                modal.querySelector('[data-submission-close]').focus();
            };

            document.querySelectorAll('[data-submission-close], [data-submission-backdrop]').forEach((button) => button.addEventListener('click', close));
            document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && modal.dataset.open === 'true') close(); });
            document.querySelectorAll('[data-submission-detail]').forEach((button) => button.addEventListener('click', async () => {
                const error = modal.querySelector('[data-submission-error]');
                error.hidden = true;
                fileList.replaceChildren();
                modal.querySelector('[data-submission-no-files]').hidden = true;
                text('[data-submission-title]', 'Memuat detail pengumpulan…');
                text('[data-submission-student]', 'Memuat…');
                setOpen();

                try {
                    const response = await fetch(button.dataset.detailUrl, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                    if (!response.ok) throw new Error(response.status === 404 || response.status === 403 ? 'Detail pengumpulan tidak tersedia atau Anda tidak berwenang membukanya.' : 'Detail pengumpulan gagal dimuat.');
                    const { pengumpulan } = await response.json();
                    text('[data-submission-title]', pengumpulan.siswa.nama);
                    text('[data-submission-student]', pengumpulan.siswa.nama);
                    text('[data-submission-nis]', pengumpulan.siswa.nis);
                    text('[data-submission-class]', pengumpulan.siswa.kelas);
                    text('[data-submission-time]', pengumpulan.dikumpulkan_at);
                    text('[data-submission-answer]', pengumpulan.jawaban || 'Siswa tidak memberikan catatan tambahan.');
                    const files = Array.isArray(pengumpulan.lampiran) ? pengumpulan.lampiran : [];
                    modal.querySelector('[data-submission-no-files]').hidden = files.length !== 0;
                    files.forEach((file) => {
                        const row = document.createElement('article');
                        row.className = 'flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-3 sm:flex-row sm:items-center sm:justify-between';
                        const copy = document.createElement('div');
                        copy.className = 'min-w-0';
                        const name = document.createElement('p');
                        name.className = 'truncate text-sm font-semibold text-slate-800';
                        name.textContent = file.nama;
                        const meta = document.createElement('p');
                        meta.className = 'mt-0.5 text-xs text-slate-500';
                        meta.textContent = [file.format, file.ukuran].filter(Boolean).join(' · ');
                        copy.append(name, meta);
                        const actions = document.createElement('div');
                        actions.className = 'flex shrink-0 gap-2';
                        if (file.bisa_dipratinjau) {
                            const open = document.createElement('a');
                            open.href = file.preview_url;
                            open.target = '_blank';
                            open.rel = 'noopener';
                            open.className = 'rounded-lg border border-slate-200 px-3 py-2 text-xs font-medium text-primary-70 hover:bg-slate-50';
                            open.textContent = 'Buka';
                            actions.append(open);
                        }
                        const download = document.createElement('a');
                        download.href = file.download_url;
                        download.className = 'rounded-lg bg-primary-60 px-3 py-2 text-xs font-semibold text-white hover:bg-primary-70';
                        download.textContent = 'Unduh';
                        actions.append(download);
                        row.append(copy, actions);
                        fileList.append(row);
                    });
                } catch (exception) {
                    error.textContent = exception.message || 'Detail pengumpulan gagal dimuat.';
                    error.hidden = false;
                }
            }));
        });
    </script>
@endsection
