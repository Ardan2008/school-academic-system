@props(['id', 'name', 'value' => '', 'invalid' => false])

<input id="{{ $id }}" type="time" name="{{ $name }}" step="60" value="{{ $value }}"
       @if ($invalid) aria-invalid="true" @endif
       class="h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-800 outline-none transition focus:border-primary-50 focus:ring-2 focus:ring-primary-50/30">
