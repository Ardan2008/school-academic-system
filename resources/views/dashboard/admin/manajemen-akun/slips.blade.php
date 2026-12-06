@extends('layouts.dashboard')

@section('title', 'Slip Password')
@section('subtitle', 'Dashboard Admin')

@section('content')
    <div class="mb-6 sm:mb-7">
        <a href="{{ route('dashboard.admin.manajemen-akun.index') }}" data-loading-back data-loading-text="Kembali..."
           class="no-print mb-4 inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-slate-600 transition hover:border-blue-200 hover:bg-blue-50 hover:text-primary-60 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-60">
            <x-lucide-arrow-left class="h-4 w-4" />
            Kembali
        </a>

        <div class="min-w-0">
            <h2 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Slip Password Akun</h2>
            <p class="mt-1.5 text-sm text-slate-500">Cara cepat membagikan kredensial login awal kepada guru dan siswa.</p>
        </div>
        <x-ui.page-header-divider class="no-print mt-4 flex shrink-0 flex-wrap items-center gap-2 sm:mt-5">
            <button type="button" id="slip-export" data-state="idle"
               data-export-url="{{ route('dashboard.admin.manajemen-akun.slips.export', request()->only(['role', 'jurusan', 'tingkat', 'kelas', 'search'])) }}"
               aria-live="polite"
               title="Unduh slip password yang sedang ditampilkan"
               class="no-print ekspor relative inline-flex h-10 items-center justify-center gap-2 overflow-hidden whitespace-nowrap rounded-lg border border-blue-300 bg-white px-4 text-xs font-medium text-primary-60 transition hover:bg-blue-50 sm:h-9 sm:text-sm">
                <span data-ekspor-kilau class="ekspor-kilau" aria-hidden="true"></span>
                <x-lucide-download data-ekspor-ikon="idle" class="ekspor-ikon h-4 w-4" />
                <svg data-ekspor-ikon="muat" class="ekspor-ikon h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none"
                    stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true">
                    <path d="M21 12a9 9 0 1 1-6.219-8.56" />
                </svg>
                <x-lucide-check data-ekspor-ikon="sukses" class="ekspor-ikon h-4 w-4" />
                <span data-ekspor-label>Export Excel</span>
            </button>
            <button type="button" onclick="window.print()"
                class="no-print inline-flex items-center gap-2 rounded-xl bg-primary-60 px-4 py-2.5 text-sm font-semibold text-white shadow-md shadow-primary-60/25 transition hover:bg-primary-70">
                <x-lucide-printer class="h-4 w-4" />
                Cetak Slip
            </button>
        </x-ui.page-header-divider>
    </div>

    <div data-pagination-region="slip-password" data-pagination-total="{{ $paginator->total() }}" data-pagination-per-page="{{ $paginator->perPage() }}" class="min-w-0">
    <div class="no-print mb-4 flex flex-wrap items-end gap-x-5 gap-y-3 sm:mb-5">
        <div class="flex min-w-0 flex-col gap-1.5">
            <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">Jenis Akun</span>
            <nav class="inline-flex w-fit max-w-full items-center gap-1 overflow-x-auto rounded-xl border border-slate-200 bg-slate-50 p-1" aria-label="Filter jenis akun slip password">
                @foreach (['all' => 'Semua', 'guru' => 'Guru', 'siswa' => 'Siswa'] as $jenis => $label)
                    @php($aktif = ($jenis === 'all' && ! $roleAktif) || $roleAktif === $jenis)
                    <a href="{{ route('dashboard.admin.manajemen-akun.slips', $jenis === 'all' ? [] : ['role' => $jenis]) }}"
                       data-pagination-filter
                       data-pagination-filter-total="{{ $jumlahJenisAkun[$jenis] }}"
                       @if ($aktif) aria-current="page" @endif
                       @class([
                           'inline-flex min-w-14 items-center justify-center rounded-lg px-4 py-2 text-sm transition-colors duration-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-60',
                           'bg-primary-60 font-semibold text-white shadow-sm shadow-primary-60/20' => $aktif,
                           'font-medium text-slate-600 hover:bg-primary-10 hover:text-primary-60' => ! $aktif,
                       ])>{{ $label }}</a>
                @endforeach
            </nav>
        </div>

        @if ($roleAktif === 'siswa')
            <div class="flex min-w-0 flex-col gap-1.5">
                <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">Tingkat Kelas</span>
                <nav class="inline-flex w-fit max-w-full items-center gap-1 overflow-x-auto rounded-xl border border-slate-200 bg-slate-50 p-1" aria-label="Filter tingkat kelas slip password">
                    @foreach (['all' => 'Semua', '10' => '10', '11' => '11', '12' => '12'] as $tingkat => $label)
                        @php($aktif = ($tingkat === 'all' && ! $tingkatAktif) || ($tingkat !== 'all' && (string) $tingkatAktif === (string) $tingkat))
                        <a href="{{ route('dashboard.admin.manajemen-akun.slips', array_filter(['role' => 'siswa', 'tingkat' => $tingkat === 'all' ? null : $tingkat])) }}"
                           data-pagination-filter
                           data-pagination-filter-total="{{ $jumlahTingkat[$tingkat] }}"
                           @if ($aktif) aria-current="page" @endif
                           @class([
                               'inline-flex min-w-14 items-center justify-center rounded-lg px-4 py-2 text-sm transition-colors duration-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-60',
                               'bg-primary-60 font-semibold text-white shadow-sm shadow-primary-60/20' => $aktif,
                               'font-medium text-slate-600 hover:bg-primary-10 hover:text-primary-60' => ! $aktif,
                           ])>{{ $label }}</a>
                    @endforeach
                </nav>
            </div>
        @endif
    </div>

    <div data-card-body data-pagination-skeleton-cards class="grid auto-rows-fr grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @forelse ($items as $item)
            @include('dashboard.admin.manajemen-akun.partials.slip-card', ['item' => $item])
        @empty
            <div class="sm:col-span-2 xl:col-span-3">
                <div class="flex flex-col items-center justify-center rounded-2xl border-2 border-dashed border-slate-200 bg-white/70 px-6 py-16 text-center">
                    <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-primary-10 text-primary-70">
                        <x-lucide-search-x class="h-7 w-7" />
                    </span>

                    <h3 class="mt-4 text-base font-semibold text-slate-900">Tidak Ada Akun</h3>
                    <p class="mt-1.5 max-w-md text-sm leading-relaxed text-slate-500">Tidak ada akun guru atau siswa yang cocok dengan filter saat ini.</p>
                </div>
            </div>
        @endforelse
    </div>
    <div data-pagination-controls class="no-print mt-4 rounded-xl border border-slate-100 bg-white px-4 py-3 shadow-sm sm:mt-5">
        <x-ui.server-pagination :paginator="$paginator" label="akun" />
    </div>
    <div data-print-cards class="hidden grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($printItems as $item)
            @include('dashboard.admin.manajemen-akun.partials.slip-card', ['item' => $item])
        @endforeach
    </div>
    </div>
@endsection

@push('scripts')
<style>
    .saskansa-pagination-skeleton .slip-card-icon {
        border-color: rgb(219 234 254 / .75);
        background: linear-gradient(100deg, #f1f5f9 25%, #e2e8f0 42%, #eff6ff 58%, #f1f5f9 75%);
        background-size: 220% 100%;
        animation: slip-shimmer 1.15s ease-in-out infinite;
    }

    .saskansa-pagination-skeleton .slip-card-icon svg { opacity: 0; }

    @keyframes slip-shimmer {
        to { background-position-x: -220%; }
    }

    @media (prefers-reduced-motion: reduce) {
        .saskansa-pagination-skeleton .slip-card-icon { animation: none; }
    }

    /* ===== Tombol export: tiga keadaan (diam, mengunduh, berhasil) =====
       Gaya semuanya dipandu atribut data-state, jadi JS cukup mengubah satu atribut. */

    .ekspor-ikon { transition: opacity .18s ease, transform .18s ease; }

    /* Ikon yang tidak dipakai pada keadaan sekarang disembunyikan. */
    .ekspor[data-state="idle"] [data-ekspor-ikon]:not([data-ekspor-ikon="idle"]),
    .ekspor[data-state="muat"] [data-ekspor-ikon]:not([data-ekspor-ikon="muat"]),
    .ekspor[data-state="sukses"] [data-ekspor-ikon]:not([data-ekspor-ikon="sukses"]) {
        display: none;
    }

    /* Keadaan mengunduh: tombol mati agar tidak bisa diklik dua kali. */
    .ekspor[data-state="muat"] {
        cursor: progress;
        border-color: rgb(191 219 254);
        background-color: rgb(239 246 255);
        translate: none;
        box-shadow: none;
    }

    .ekspor[data-state="muat"]:hover { transform: none; }
    .ekspor[data-state="muat"] [data-ekspor-label] { opacity: .75; }

    /* Keadaan berhasil: hijau sejenak sebagai tanda file sudah masuk. */
    .ekspor[data-state="sukses"] {
        cursor: default;
        border-color: rgb(167 243 208);
        background-color: rgb(236 253 245);
        color: rgb(4 120 87);
        translate: none;
        box-shadow: 0 6px 14px -10px rgb(16 185 129);
    }

    .ekspor[data-state="sukses"] [data-ekspor-ikon="sukses"] {
        animation: ekspor-pop .45s cubic-bezier(.34, 1.56, .64, 1);
    }

    @keyframes ekspor-pop {
        0%   { transform: scale(.3) rotate(-25deg); opacity: 0; }
        60%  { transform: scale(1.18) rotate(6deg); opacity: 1; }
        100% { transform: scale(1) rotate(0); opacity: 1; }
    }

    /* Cahaya bergerak melintas tombol selama proses berjalan. */
    .ekspor-kilau {
        position: absolute;
        inset: 0;
        pointer-events: none;
        opacity: 0;
        background: linear-gradient(100deg,
                transparent 20%,
                rgb(255 255 255 / .85) 50%,
                transparent 80%);
        transform: translateX(-100%);
    }

    .ekspor[data-state="muat"] .ekspor-kilau {
        opacity: 1;
        animation: ekspor-kilau 1.1s ease-in-out infinite;
    }

    @keyframes ekspor-kilau {
        0%   { transform: translateX(-100%); }
        100% { transform: translateX(100%); }
    }

    @media (prefers-reduced-motion: reduce) {
        .ekspor[data-state="muat"] .ekspor-kilau { animation: none; opacity: .5; }
        .ekspor[data-state="sukses"] [data-ekspor-ikon="sukses"] { animation: none; }
    }

    @media print {
        header, aside, #sidebar-backdrop, .no-print { display: none !important; }
        body { background: white; }
        .lg\:pl-64 { padding-left: 0 !important; }
        [data-pagination-region] { display: block !important; }
        [data-card-body], [data-pagination-controls] { display: none !important; }
        [data-print-cards] { display: grid !important; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
</style>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const tombol = document.getElementById('slip-export');
        if (!tombol) return;

        const exportUrl = new URL(tombol.dataset.exportUrl, window.location.href);
        const label = tombol.querySelector('[data-ekspor-label]');
        const LABEL_AWAL = label ? label.textContent.trim() : 'Export Excel';
        const KEMBALI_SUKSES_MS = 2400;

        let exportState = 'idle';
        let exportTimer = null;

        const setExportState = (state, text) => {
            clearTimeout(exportTimer);
            exportState = state;
            tombol.dataset.state = state;
            tombol.disabled = state === 'muat';

            if (text && label) label.textContent = text;
        };

        const namaBerkas = (disposisi) => {
            const cocok = /filename\*?=(?:UTF-8''|")?([^";]+)/i.exec(disposisi || '');

            return cocok
                ? decodeURIComponent(cocok[1].replace(/"/g, '').trim())
                : 'Slip_Password_Akun.xlsx';
        };

        const unduhBlob = (blob, nama) => {
            const objectUrl = URL.createObjectURL(blob);
            const tautan = document.createElement('a');
            tautan.href = objectUrl;
            tautan.download = nama;
            document.body.appendChild(tautan);
            tautan.click();
            tautan.remove();
            window.setTimeout(() => URL.revokeObjectURL(objectUrl), 1500);
        };

        tombol.addEventListener('click', async () => {
            if (exportState === 'muat') return;

            setExportState('muat', 'Menyiapkan…');

            try {
                const parameterAktif = new URL(window.location.href).searchParams;
                const roleAktif = parameterAktif.get('role');
                const filterAktif = roleAktif === 'siswa' ? parameterAktif.get('tingkat') : null;
                exportUrl.searchParams.delete('role');
                exportUrl.searchParams.delete('tingkat');
                exportUrl.searchParams.delete('page');
                if (roleAktif) exportUrl.searchParams.set('role', roleAktif);
                if (filterAktif) exportUrl.searchParams.set('tingkat', filterAktif);

                const respons = await fetch(exportUrl.toString(), {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    },
                });

                const tipe = respons.headers.get('Content-Type') || '';

                if (!respons.ok || !tipe.includes('spreadsheet')) {
                    if (respons.status === 403) {
                        throw new Error('Anda tidak punya akses untuk mengunduh data ini.');
                    }

                    if (respons.status === 419) {
                        throw new Error('Sesi Anda sudah habis. Muat ulang halaman lalu coba lagi.');
                    }

                    throw new Error('File Excel gagal dibuat. Silakan coba lagi.');
                }

                const blob = await respons.blob();
                if (blob.size === 0) {
                    throw new Error('File Excel kosong. Silakan coba lagi.');
                }

                unduhBlob(blob, namaBerkas(respons.headers.get('Content-Disposition')));

                const total = Number(respons.headers.get('X-Total-Slip') || 0);

                setExportState('sukses', total > 0 ? `${total} akun diunduh` : 'Tidak ada akun');
                exportTimer = setTimeout(() => {
                    setExportState('idle', LABEL_AWAL);
                }, KEMBALI_SUKSES_MS);

                window.saskansaToast?.success('Data slip password berhasil diunduh.', 'Export Berhasil');
            } catch (galat) {
                setExportState('idle', LABEL_AWAL);
                window.saskansaToast?.error(galat instanceof Error ? galat.message : 'Tidak dapat terhubung ke server.', 'Gagal Mengunduh');
            }
        });
    });
</script>
@endpush
