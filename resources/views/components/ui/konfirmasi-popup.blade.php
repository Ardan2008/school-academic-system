@props([
    'id' => 'jadwal-confirm-modal',
    'title' => 'Simpan Jadwal?',
    'text' => 'Apakah Anda yakin ingin menyimpan jadwal pelajaran ini?',
    'confirmLabel' => 'Ya, Simpan',
    'cancelLabel' => 'Tidak',
    'variant' => 'safe',
    'icon' => 'simpan',
])

@php
    $isDanger = $variant === 'danger';
    $iconWrap = $isDanger ? 'bg-red-50 text-red-600' : 'bg-blue-50 text-primary-60';
    $confirmClass = $isDanger
        ? 'bg-red-600 hover:bg-red-700 focus-visible:outline-red-700'
        : 'bg-primary-60 hover:bg-primary-70 focus-visible:outline-primary-70';
@endphp

<div
    id="{{ $id }}"
    data-open="false"
    data-confirm-variant="{{ $isDanger ? 'danger' : 'safe' }}"
    aria-hidden="true"
    inert
    class="jgconfirm fixed inset-0 z-[90] flex items-center justify-center p-4"
>
    <div data-confirm-backdrop class="jgconfirm-backdrop absolute inset-0 bg-slate-900/50 backdrop-blur-sm"></div>

    <div
        data-confirm-panel
        role="dialog"
        aria-modal="true"
        aria-labelledby="{{ $id }}-title"
        class="jgconfirm-panel relative z-10 max-h-full w-full max-w-sm overflow-y-auto rounded-2xl bg-white p-5 text-center shadow-2xl sm:p-6"
    >
        <div data-confirm-icon-wrap class="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-full {{ $iconWrap }}">
            <x-lucide-save class="h-5 w-5 {{ $icon === 'simpan' ? '' : 'hidden' }}" data-confirm-ikon="simpan" aria-hidden="true" />
            <x-lucide-trash-2 class="h-5 w-5 {{ $icon === 'hapus' ? '' : 'hidden' }}" data-confirm-ikon="hapus" aria-hidden="true" />
            <x-lucide-rotate-ccw class="h-5 w-5 {{ $icon === 'batalkan' ? '' : 'hidden' }}" data-confirm-ikon="batalkan" aria-hidden="true" />
            <x-lucide-log-out class="h-5 w-5 {{ $icon === 'keluar' ? '' : 'hidden' }}" data-confirm-ikon="keluar" aria-hidden="true" />
            <x-lucide-shield-check class="h-5 w-5 {{ $icon === 'aman' ? '' : 'hidden' }}" data-confirm-ikon="aman" aria-hidden="true" />
        </div>

        <h3 id="{{ $id }}-title" data-confirm-title class="text-base font-semibold text-slate-900">
            {{ $title }}
        </h3>
        <p data-confirm-text class="mt-1.5 text-sm text-slate-500">
            {{ $text }}
        </p>

        <div class="mt-6 flex gap-3">
            <button
                type="button"
                data-confirm-no
                data-key-nav
                class="flex-1 rounded-xl border border-slate-200 py-3 text-sm font-medium
                       text-slate-600 transition hover:bg-slate-50
                       focus-visible:outline-2
                       focus-visible:outline-offset-2 focus-visible:outline-slate-400
                       sm:py-2.5"
            >
                {{ $cancelLabel }}
            </button>
            <button
                type="button"
                data-confirm-yes
                data-key-nav
                data-confirm-default="{{ $confirmLabel }}"
                class="flex-1 rounded-xl py-3 text-sm font-semibold text-white transition
                       focus-visible:outline-2 focus-visible:outline-offset-2
                       disabled:cursor-not-allowed disabled:opacity-60 sm:py-2.5 {{ $confirmClass }}"
            >
                <span data-confirm-yes-label>{{ $confirmLabel }}</span>
            </button>
        </div>

        <p class="mt-3 hidden text-center text-[11px] text-slate-400 sm:block">
            Gunakan <kbd class="rounded border border-slate-200 bg-slate-50 px-1 font-mono text-[10px] text-slate-500">&larr;</kbd><kbd class="rounded border border-slate-200 bg-slate-50 px-1 font-mono text-[10px] text-slate-500">&rarr;</kbd> untuk memilih, <kbd class="rounded border border-slate-200 bg-slate-50 px-1 font-mono text-[10px] text-slate-500">Enter</kbd> untuk konfirmasi.
        </p>
    </div>
</div>
