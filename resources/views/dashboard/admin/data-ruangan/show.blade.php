@extends('layouts.dashboard')

@section('title', 'Detail Ruangan')
@section('subtitle', 'Dashboard Admin')

@section('content')
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div><h2 class="text-xl font-bold text-slate-900">Detail Ruangan</h2><p class="mt-1 text-sm text-slate-500">Informasi master dan jadwal yang menggunakan ruangan ini.</p></div>
        <a href="{{ route('dashboard.admin.data-ruangan.index') }}" class="inline-flex h-10 items-center gap-2 rounded-lg border border-slate-200 px-4 text-sm font-medium text-slate-600 hover:bg-slate-50"><x-lucide-arrow-left class="h-4 w-4" /> Kembali</a>
    </div>
    <section class="rounded-2xl border border-slate-100 bg-white p-5 shadow-sm sm:p-6">
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ([['Kode Ruangan', $ruangan->kode], ['Status', $ruangan->status]] as [$label, $value])
                <div><p class="text-xs font-medium uppercase tracking-wide text-slate-400">{{ $label }}</p><p class="mt-1 text-sm font-semibold text-slate-800">{{ $value }}</p></div>
            @endforeach
        </div>
    </section>
    <section class="mt-5 overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-sm">
        <header class="border-b border-slate-100 px-5 py-4"><h3 class="font-semibold text-slate-900">Jadwal Terkait</h3><p class="mt-1 text-xs text-slate-500">{{ $ruangan->jadwal->count() }} jadwal tersimpan</p></header>
        <div class="overflow-x-auto"><table class="w-full min-w-[720px] text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-4 py-3">Periode</th><th class="px-4 py-3">Hari</th><th class="px-4 py-3">Waktu</th><th class="px-4 py-3">Kelas</th><th class="px-4 py-3">Mata Pelajaran</th><th class="px-4 py-3">Guru</th></tr></thead><tbody class="divide-y divide-slate-100">
            @forelse ($ruangan->jadwal as $jadwal)
                <tr><td class="px-4 py-3">{{ $jadwal->periodeLabel() }}</td><td class="px-4 py-3">{{ $jadwal->hari }}</td><td class="px-4 py-3">{{ $jadwal->jamLabel() }}</td><td class="px-4 py-3">{{ $jadwal->kelas }}{{ $jadwal->jurusan ? ' · '.$jadwal->jurusan : '' }}</td><td class="px-4 py-3">{{ $jadwal->mataPelajaran?->nama ?? '—' }}</td><td class="px-4 py-3">{{ $jadwal->guru?->name ?? '—' }}</td></tr>
            @empty
                <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">Belum ada jadwal yang menggunakan ruangan ini.</td></tr>
            @endforelse
        </tbody></table></div>
    </section>
@endsection
