{{-- Reusable pemilih kelas SASKANSA: filter (boleh Semua) atau form (wajib satu kelas). --}}
@props([
    'name' => null,
    'id' => null,
    'options' => [],
    'selected' => null,
    'mode' => 'filter',
    'title' => '',
    'description' => null,
    'placeholder' => null,
    'label' => null,
    'disabled' => false,
    'required' => false,
    'selectClass' => 'jg-select',
    'wrapperClass' => '',
    'selectAttributes' => [],
    'autoSubmit' => false,
    'selectedWithDetail' => false,
])

@php
    $id = $id ?: 'ks-'.bin2hex(random_bytes(5));
    $mode = $mode === 'form' ? 'form' : 'filter';
    $placeholder ??= $mode === 'filter' ? 'Semua Kelas' : 'Pilih Kelas';
    $selectedValue = (string) ($selected ?? '');
    $titleId = $title !== '' && $title !== null ? $id.'-title' : null;

    $normalOptions = collect($options ?? [])
        ->map(function ($item, $key) {
            $atribut = [];
            if (is_array($item)) {
                $value = (string) ($item['value'] ?? $key);
                $label = (string) ($item['label'] ?? $value);
                $tingkat = (string) ($item['tingkat'] ?? '');
                $detail = (string) ($item['detail'] ?? $item['jurusan'] ?? '');
                $atribut = is_array($item['attributes'] ?? null) ? $item['attributes'] : [];
            } elseif (is_object($item)) {
                $value = (string) ($item->value ?? $key);
                $label = (string) ($item->label ?? $value);
                $tingkat = (string) ($item->tingkat ?? '');
                $detail = (string) ($item->detail ?? $item->jurusan ?? '');
                $atribut = is_array($item->attributes ?? null) ? $item->attributes : [];
            } else {
                $value = (string) $item;
                $label = (string) $item;
                $tingkat = '';
                $detail = '';
            }

            if ($tingkat === '' && preg_match('/(?<!\d)(10|11|12)(?!\d)/', $label.' '.$value, $cocok) === 1) {
                $tingkat = $cocok[1];
            }

            return [
                'value' => $value,
                'label' => $label,
                'tingkat' => $tingkat,
                'detail' => $detail,
                'attributes' => $atribut,
                'search' => trim($label.' '.$detail.' '.$value),
            ];
        })
        ->filter(fn (array $item): bool => $item['value'] !== '')
        ->values();

    $selectedOption = $normalOptions->first(fn (array $item): bool => $item['value'] === $selectedValue);
    $selectedLabel = $selectedOption['label'] ?? $placeholder;
    $selectedDetail = trim((string) ($selectedOption['detail'] ?? ''));
    if ($selectedDetail === '' && str_contains($selectedValue, '|')) {
        $selectedDetail = trim(explode('|', $selectedValue, 2)[1] ?? '');
    }
    if ($selectedWithDetail && $selectedDetail !== '') {
        $selectedLabel .= " \u{2022} ".$selectedDetail;
    }
@endphp

<div class="ks {{ $wrapperClass }}"
     data-kelas-selector
     data-mode="{{ $mode }}"
     data-ks-selected-detail="{{ $selectedWithDetail ? 'true' : 'false' }}"
     @if ($autoSubmit) data-ks-auto-submit @endif>
    @if ($label !== null && $label !== '')
        <label for="{{ $id }}-trigger" class="ks-label">{{ $label }}</label>
    @endif

    @if ($titleId !== null)
        <p id="{{ $titleId }}" class="ks-title">{{ $title }}</p>
    @endif
    @if ($description !== null && $description !== '')
        <p class="ks-description">{{ $description }}</p>
    @endif

    <button type="button"
            id="{{ $id }}-trigger"
            class="ks-trigger"
            data-ks-trigger
            aria-haspopup="listbox"
            aria-controls="{{ $id }}-panel"
             aria-expanded="false"
             aria-label="{{ $label ?: ($titleId !== null ? $title : $placeholder) }}"
             @if ($titleId !== null) aria-labelledby="{{ $titleId }}" @endif
             @if ($required) aria-required="true" @endif
             @if ($disabled) disabled @endif>
            <span class="ks-trigger-text" data-ks-label title="{{ $selectedLabel }}">{{ $selectedLabel }}</span>
        <x-lucide-chevron-down class="ks-chevron" aria-hidden="true" />
    </button>

    <select id="{{ $id }}"
            name="{{ $name }}"
            class="{{ $selectClass }} ks-native"
            hidden
            data-ks-select
             @if ($disabled) disabled @endif
             @if ($required) data-ks-required @endif
             @foreach ($selectAttributes as $attribute => $value)
                {{ $attribute }}="{{ $value }}"
            @endforeach>
        <option value="" hidden>{{ $placeholder }}</option>
        @foreach ($normalOptions as $opsi)
            @php
                $opsiDetail = trim((string) ($opsi['detail'] ?? ''));
                $opsiLabel = $selectedWithDetail && $opsiDetail !== ''
                    ? $opsi['label']." \u{2022} ".$opsiDetail
                    : $opsi['label'];
            @endphp
            <option value="{{ $opsi['value'] }}"
                    data-tingkat="{{ $opsi['tingkat'] }}"
                    data-detail="{{ $selectedWithDetail ? '' : $opsi['detail'] }}"
                    @foreach ($opsi['attributes'] as $attribute => $nilai)
                        {{ $attribute }}="{{ $nilai }}"
                    @endforeach
                    @selected($selectedValue === $opsi['value'])>
                {{ $opsiLabel }}
            </option>
        @endforeach
    </select>

    <div id="{{ $id }}-panel" class="ks-panel" data-ks-panel role="dialog" aria-label="{{ $title !== '' && $title !== null ? $title : $placeholder }}" hidden>
        <div class="ks-search-wrap">
            <x-lucide-search class="ks-search-icon" aria-hidden="true" />
            <input type="search"
                   class="ks-search"
                   placeholder="Cari nama kelas..."
                   aria-label="Cari nama kelas"
                   autocomplete="off"
                   data-ks-search>
            <button type="button" class="ks-search-clear" data-ks-clear hidden aria-label="Hapus pencarian kelas">
                <x-lucide-x class="h-3.5 w-3.5" aria-hidden="true" />
            </button>
        </div>

        <div class="ks-levels" data-ks-levels role="group" aria-label="Filter tingkat kelas">
            <button type="button" class="ks-level" data-ks-level="all" aria-pressed="true">Semua</button>
            <button type="button" class="ks-level" data-ks-level="10" aria-pressed="false">10</button>
            <button type="button" class="ks-level" data-ks-level="11" aria-pressed="false">11</button>
            <button type="button" class="ks-level" data-ks-level="12" aria-pressed="false">12</button>
        </div>

        <p class="ks-count" data-ks-count aria-live="polite">{{ $normalOptions->count() }} kelas tersedia</p>

        <div id="{{ $id }}-list" class="ks-list" data-ks-list role="listbox">
            @if ($mode === 'filter')
                <button type="button"
                        class="ks-option"
                        data-ks-option
                        data-value=""
                        data-tingkat="all"
                        data-search="{{ $placeholder }}"
                        role="option"
                        aria-selected="{{ $selectedValue === '' ? 'true' : 'false' }}">
                    <span class="ks-option-text">{{ $placeholder }}</span>
                    <x-lucide-check class="ks-option-check" aria-hidden="true" />
                </button>
            @endif
            @foreach ($normalOptions as $opsi)
                <button type="button"
                        class="ks-option"
                        data-ks-option
                        data-value="{{ $opsi['value'] }}"
                        data-tingkat="{{ $opsi['tingkat'] }}"
                        data-search="{{ $opsi['search'] }}"
                        role="option"
                        aria-selected="{{ $selectedValue === $opsi['value'] ? 'true' : 'false' }}">
                    <span class="ks-option-main">
                        <span class="ks-option-text">{{ $opsi['label'] }}</span>
                        @if ($opsi['detail'] !== '')
                            <span class="ks-option-detail">{{ $opsi['detail'] }}</span>
                        @endif
                    </span>
                    <x-lucide-check class="ks-option-check" aria-hidden="true" />
                </button>
            @endforeach
        </div>

        <div class="ks-skeleton" data-ks-loading aria-hidden="true">
            <span></span><span></span><span></span>
        </div>
        <p class="ks-empty" data-ks-empty data-empty-default="Kelas tidak ditemukan" data-empty-assigned="Belum ada kelas yang ditugaskan." hidden>Kelas tidak ditemukan</p>
    </div>
</div>
