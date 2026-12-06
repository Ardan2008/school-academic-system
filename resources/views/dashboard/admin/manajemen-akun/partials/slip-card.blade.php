@php($user = $item['user'])

<div class="slip-card flex h-full flex-col rounded-2xl border border-slate-100 bg-white p-5 shadow-sm sm:p-6 print:break-inside-avoid">
    <div class="flex items-center gap-3">
        <span class="slip-card-icon flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-10 text-primary-70">
            <x-lucide-key-round class="h-5 w-5" />
        </span>
        <div class="min-w-0">
            <p class="truncate text-sm font-semibold text-slate-900" title="{{ $user->name }}">{{ $user->name }}</p>
            <p class="truncate text-xs capitalize text-slate-500" title="{{ $user->role }}">{{ $user->role }}</p>
        </div>
        @if ($user->kelas)
            <span class="ml-auto shrink-0 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">
                {{ $user->kelas }}
            </span>
        @endif
    </div>

    <div class="mt-5 flex-1 space-y-3 border-t border-dashed border-slate-200 pt-4">
        <div>
            <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Email</p>
            <p class="mt-0.5 break-all text-sm font-medium text-slate-800">{{ $user->email }}</p>
        </div>
        <div>
            <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Password Awal</p>
            <p class="mt-0.5 font-mono text-sm font-medium text-slate-800">
                {{ $item['initial_password'] ?: '— sudah diubah —' }}
            </p>
        </div>
    </div>
</div>
