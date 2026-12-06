@php
    $bisaKelola = $bisaKelola ?? true;
    $sudutPandang = $sudutPandang ?? 'guru';
    $halamanJadwalMengajar = $halamanJadwalMengajar ?? false;
    $kelasUtama = $sudutPandang === 'kelas';
    $guruTerpilih = old('guru_id', $formJadwal?->guru_id ?? $guruOptions->first()?->id ?? '');
    $oldHariModal = old('hari', $formJadwal?->hari ?? '');
    $oldRombelModal = old('rombel', $formJadwal ? $formJadwal->kelas.'|'.$formJadwal->jurusan : '');
    $oldSesiIdModal = old('sesi_id', $formJadwal?->sesi_id ?? '');
    $oldRoomIdModal = old('room_id', $formJadwal?->room_id ?? '');
    $jamTersimpanModal = $formJadwal
        ? substr((string) $formJadwal->jam_mulai, 0, 5).'–'.substr((string) $formJadwal->jam_selesai, 0, 5)
        : '';
    $kelasTersedia = $kelasDropdown ?? [];
    $opsiKelasForm = collect($kelasTersedia)
        ->map(fn (array $item): array => [
            'value' => $item['value'],
            'label' => $item['label'],
            'attributes' => [
                'data-penugasan' => json_encode($item['penugasan'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'data-kelas-id' => (string) ($item['id'] ?? ''),
            ],
        ])
        ->all();
    $adaKelas = $kelasTersedia !== [];
    $penugasanPerGuru = collect($penugasanOptions ?? [])
        ->mapWithKeys(fn (array $item): array => [(int) $item['guru_id'] => $item['pairs'] ?? []])
        ->all();
    $sesiTerisi = collect($analysis['items'] ?? $items)
        ->filter(fn (array $item) => $item['hari'] === $oldHariModal
            && (int) $item['id'] !== (int) ($formJadwal?->id ?? 0)
            && $item['sesi_id'] !== null)
        ->mapWithKeys(fn (array $item) => [(int) $item['sesi_id'] => $item['guru'].' · '.$item['kelas']])
        ->all();
    $ruanganTersedia = $ruanganOptions ?? collect();
@endphp

<div id="jadwal-overlay"
     class="jg-overlay"
     data-open="false"
     data-form-overlay
     aria-hidden="true"
     inert>
    <div class="jg-panel jg-panel-form flex flex-col" role="dialog" aria-modal="true" aria-labelledby="jadwal-modal-title">
        <div class="flex items-start justify-between gap-3 border-b border-[var(--jg-line)] px-5 py-4">
            <div class="flex items-start gap-3">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl" style="background:#E8F1FF; color:#1A6BDB;">
                    <x-lucide-calendar-plus class="h-5 w-5" aria-hidden="true" />
                </span>
                <div>
                    <h2 id="jadwal-modal-title" class="text-base font-bold jg-title">
                        {{ $kelasUtama ? ($formJadwal ? 'Ubah Jadwal Kelas' : 'Tambah Jadwal Kelas') : ($formJadwal ? 'Ubah jadwal mengajar' : 'Tambah jadwal mengajar') }}
                    </h2>
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        <span class="rounded-full px-2 py-0.5 text-xs font-bold" style="background:#E8F1FF; color:#1B4F9E;">
                            {{ $kelasUtama ? 'Jadwal berbasis kelas / rombel' : 'Kelola seluruh jadwal guru' }}
                        </span>
                        <span class="rounded-full px-2 py-0.5 text-xs font-bold" style="background:#EEF2F8; color:#10294B;">
                            {{ \App\Support\Periode::label($periode['tahun_ajaran'], $periode['semester']) }}
                        </span>
                    </div>
                </div>
            </div>
            <button type="button" class="jg-icon-btn" data-tutup-jadwal-modal aria-label="Tutup form jadwal">
                <x-lucide-x class="h-4 w-4" aria-hidden="true" />
            </button>
        </div>

        @if ($errors->any())
            <div class="mx-5 mt-4 rounded-xl border border-[#F3B7B1] px-4 py-3 text-xs leading-relaxed" style="background:#FDECEC; color:#A3261C;" role="alert">
                <ul class="list-disc space-y-1 pl-4">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($formJadwal && ($formJadwal->status ?? 'draft') === 'published')
            <div class="mx-5 mt-4 rounded-xl border border-[#EAA72C] px-4 py-3 text-xs leading-relaxed" style="background:#FFF1D6; color:#7A4300;" role="status">
                Jadwal ini sudah dipublikasikan. Perubahan akan langsung terlihat oleh guru dan siswa.
            </div>
        @endif

        <form id="jadwal-form"
              method="POST"
              action="{{ $formJadwal ? route($routeNames['update'], $formJadwal->id) : route($routeNames['store']) }}"
              data-mode="{{ $formJadwal ? 'edit' : 'tambah' }}"
              data-jadwal-id="{{ $formJadwal?->id ?? '' }}"
              data-jam-lama="{{ $jamTersimpanModal }}"
              class="flex-1 space-y-4 px-5 py-4">
            @csrf
            @if ($formJadwal)
                @method('PUT')
            @endif

            <input type="hidden" name="tahun_ajaran" value="{{ old('tahun_ajaran', $periode['tahun_ajaran']) }}">
            <input type="hidden" name="semester" value="{{ old('semester', $periode['semester']) }}">

            @if ($kelasUtama)
                <div>
                    <label for="jadwal-rombel-trigger" class="mb-1.5 block text-xs font-bold jg-title">Kelas / Rombel <span class="text-[#A3261C]">*</span></label>
                    <x-ui.kelas-selector id="jadwal-rombel"
                                         name="rombel"
                                         mode="form"
                                         title=""
                                         description="Mata pelajaran dan guru mengikuti kelas yang dipilih."
                                         placeholder="Pilih kelas / rombel"
                                         wrapper-class="w-full"
                                         select-class="jg-select w-full"
                                         :options="$opsiKelasForm"
                                         :selected="$oldRombelModal"
                                         :required="true" />
                    <p class="mt-1 hidden text-xs jg-muted" data-kelas-loading>Memuat data kelas…</p>
                    <p class="mt-1 hidden text-xs jg-muted" data-kelas-kosong>Belum ada kelas yang ditugaskan kepada guru ini.</p>
                </div>

                <div>
                    <span class="mb-1.5 block text-xs font-bold jg-title">Hari <span class="text-[#A3261C]">*</span></span>
                    <input type="hidden" id="jadwal-hari" name="hari" value="{{ $oldHariModal }}">
                    <div class="grid grid-cols-5 gap-2" data-hari-grid>
                        @foreach ($hariAktif as $namaHari)
                            <button type="button" class="jg-day-tab w-full" data-hari-pilih="{{ $namaHari }}"
                                    aria-pressed="{{ $oldHariModal === $namaHari ? 'true' : 'false' }}">
                                {{ $namaHari }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <div>
                    <div class="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                        <span class="text-xs font-bold jg-title">Sesi / Waktu <span class="text-[#A3261C]">*</span></span>
                        <span class="text-xs jg-muted">Pilih sesi berurutan untuk jam pelajaran ganda</span>
                    </div>
                    <input type="hidden" id="jadwal-sesi" name="sesi_id" value="{{ $oldSesiIdModal }}">
                    <div class="jg-session-grid grid grid-cols-3 gap-2" data-sesi-grid>
                        @foreach ($sesiOptions as $opsiSesi)
                            @php
                                $terisiOleh = $sesiTerisi[(int) $opsiSesi['id']] ?? null;
                                $dipilih = (string) $oldSesiIdModal === (string) $opsiSesi['id'];
                            @endphp
                            <button type="button"
                                    class="jg-session-pilih flex min-h-16 flex-col justify-between"
                                    data-sesi-pilih
                                    data-id="{{ $opsiSesi['id'] }}"
                                    data-mulai="{{ $opsiSesi['mulai'] }}"
                                    data-selesai="{{ $opsiSesi['selesai'] }}"
                                    data-label="{{ $opsiSesi['label'] }}"
                                    aria-pressed="{{ $dipilih ? 'true' : 'false' }}">
                                <span class="flex items-start justify-between gap-1">
                                    <span class="text-xs font-bold jg-title">Sesi {{ $opsiSesi['nomor'] ?: $loop->iteration }}</span>
                                    @if ($dipilih)
                                        <x-lucide-check class="h-3.5 w-3.5 text-[var(--jg-blue)]" aria-hidden="true" />
                                    @endif
                                </span>
                                <span class="mt-1 block whitespace-nowrap text-xs tabular-nums jg-muted">{{ $opsiSesi['mulai'] }}–{{ $opsiSesi['selesai'] }}</span>
                                <span class="mt-0.5 block text-xs font-semibold text-[#0F6B3C]" data-sesi-status>
                                    {{ $terisiOleh !== null ? 'Terisi · '.$terisiOleh : ($dipilih ? 'Dipilih' : 'Kosong') }}
                                </span>
                            </button>
                        @endforeach
                    </div>
                    <p class="mt-1.5 text-xs jg-muted">
                        Senin–Kamis
                        <span class="whitespace-nowrap tabular-nums">{{ $rentangOperasional['Senin']['mulai'] ?? $jamOperasional['mulai'] }}–{{ $rentangOperasional['Senin']['selesai'] ?? $jamOperasional['selesai'] }}</span>
                        · Jumat
                        <span class="whitespace-nowrap tabular-nums">{{ $rentangOperasional['Jumat']['mulai'] ?? $jamOperasional['mulai'] }}–{{ $rentangOperasional['Jumat']['selesai'] ?? '11:00' }}</span>
                    </p>
                </div>

                <div>
                    <label for="jadwal-guru" class="mb-1.5 block text-xs font-bold jg-title">Guru Pengampu <span class="text-[#A3261C]">*</span></label>
                    <select id="jadwal-guru" name="guru_id" required class="jg-select w-full">
                        <option value="">Pilih guru</option>
                        @foreach ($guruOptions as $opsiGuru)
                            <option value="{{ $opsiGuru->id }}"
                                    data-penugasan="{{ json_encode($penugasanPerGuru[(int) $opsiGuru->id] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"
                                    data-penugasan-url="{{ route('dashboard.admin.data-guru.penugasan', $opsiGuru->id) }}"
                                    @selected((string) $guruTerpilih === (string) $opsiGuru->id)>{{ $opsiGuru->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="relative">
                    <label for="jadwal-mapel-tampil" class="mb-1.5 block text-xs font-bold jg-title">Mata Pelajaran</label>
                    <div class="relative">
                        <input id="jadwal-mapel-tampil" type="text" readonly aria-readonly="true" disabled tabindex="-1"
                               value="{{ $mapelForm?->nama ?? 'Pilih guru terlebih dahulu' }}"
                               class="h-11 w-full cursor-not-allowed select-none rounded-xl border border-[var(--jg-line)] bg-[var(--jg-surface-soft)] px-3 pr-9 text-[13px] text-[#5B6B82] outline-none disabled:cursor-not-allowed disabled:bg-[var(--jg-surface-soft)] disabled:text-[#5B6B82] disabled:opacity-100">
                        <x-lucide-lock class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[#8A98AC]" aria-hidden="true" />
                    </div>
                    <select id="jadwal-mapel-pilih" aria-label="Pilih mata pelajaran yang ditugaskan" class="jg-select hidden w-full"></select>
                    <input type="hidden" id="jadwal-mapel" name="mata_pelajaran_id" value="{{ $mapelForm?->id }}">
                    <p class="mt-1 hidden text-xs font-semibold text-[#7A4300]" data-mapel-loading>Memuat penugasan guru…</p>
                    <p class="mt-1 hidden text-xs text-[#A3261C]" data-mapel-kosong>Penugasan guru belum sesuai. Guru ini belum memiliki penugasan mengajar mata pelajaran pada kelas/rombel ini. Periksa menu Data Guru.</p>
                    <p class="mt-1 text-xs jg-muted">Mata pelajaran diambil otomatis dari penugasan guru yang dipilih.</p>
                </div>

                <div>
                    <label for="jadwal-ruang" class="mb-1.5 block text-xs font-bold jg-title">Ruangan</label>
                    <select id="jadwal-ruang" name="room_id" class="jg-select w-full">
                        <option value="">Tanpa ruangan</option>
                        @foreach ($ruanganTersedia as $ruangOpsional)
                            <option value="{{ $ruangOpsional->id }}" @selected((string) $oldRoomIdModal === (string) $ruangOpsional->id)>{{ $ruangOpsional->kode }}{{ $ruangOpsional->status === 'Aktif' ? '' : ' (Nonaktif · tidak dapat digunakan)' }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 hidden text-xs" data-ruang-status></p>
                    @error('room_id')<p class="mt-1 text-xs text-[#A3261C]">{{ $message }}</p>@enderror
                </div>
            @else
                <div>
                    <span class="mb-1.5 block text-xs font-bold jg-title">Hari <span class="text-[#A3261C]">*</span></span>
                    <input type="hidden" id="jadwal-hari" name="hari" value="{{ $oldHariModal }}">
                    <div class="grid grid-cols-5 gap-1.5" data-hari-grid style="grid-template-columns: repeat({{ count($hariAktif) }}, minmax(0, 1fr));">
                        @foreach ($hariAktif as $namaHari)
                            <button type="button" class="{{ $halamanJadwalMengajar ? 'jg-day-tab w-full' : 'jg-btn jg-btn-outline min-h-10 px-1! text-xs!' }}" data-hari-pilih="{{ $namaHari }}"
                                    aria-pressed="{{ $oldHariModal === $namaHari ? 'true' : 'false' }}">
                                {{ $namaHari }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <div>
                    <div class="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                        <span class="text-xs font-bold jg-title">Sesi <span class="text-[#A3261C]">*</span></span>
                        <span class="text-xs jg-muted">Pilih sesi berurutan untuk jam pelajaran ganda</span>
                    </div>
                    <input type="hidden" id="jadwal-sesi" name="sesi_id" value="{{ $oldSesiIdModal }}">
                    <div class="jg-session-grid grid grid-cols-3 gap-2" data-sesi-grid>
                        @foreach ($sesiOptions as $opsiSesi)
                            @php
                                $terisiOleh = $sesiTerisi[(int) $opsiSesi['id']] ?? null;
                                $dipilih = (string) $oldSesiIdModal === (string) $opsiSesi['id'];
                            @endphp
                            <button type="button"
                                    class="jg-session-pilih flex min-h-16 flex-col justify-between"
                                    data-sesi-pilih
                                    data-id="{{ $opsiSesi['id'] }}"
                                    data-mulai="{{ $opsiSesi['mulai'] }}"
                                    data-selesai="{{ $opsiSesi['selesai'] }}"
                                    data-label="{{ $opsiSesi['label'] }}"
                                    aria-pressed="{{ $dipilih ? 'true' : 'false' }}">
                                <span class="flex items-start justify-between gap-1">
                                    <span class="text-xs font-bold jg-title">Sesi {{ $opsiSesi['nomor'] ?: $loop->iteration }}</span>
                                    @if ($dipilih)
                                        <x-lucide-check class="h-3.5 w-3.5 text-[var(--jg-blue)]" aria-hidden="true" />
                                    @endif
                                </span>
                                <span class="mt-1 block whitespace-nowrap text-xs tabular-nums jg-muted">{{ $opsiSesi['mulai'] }}–{{ $opsiSesi['selesai'] }}</span>
                                <span class="mt-0.5 block text-xs font-semibold text-[#0F6B3C]" data-sesi-status>
                                    {{ $terisiOleh !== null ? 'Terisi · '.$terisiOleh : ($dipilih ? 'Dipilih' : 'Kosong') }}
                                </span>
                            </button>
                        @endforeach
                    </div>
                    <p class="mt-1.5 text-xs jg-muted">Jam operasional sekolah: <span class="whitespace-nowrap tabular-nums">{{ $jamOperasional['mulai'] }}–{{ $jamOperasional['selesai'] }}</span></p>
                </div>

                <div>
                    <label for="jadwal-guru" class="mb-1.5 block text-xs font-bold jg-title">Guru <span class="text-[#A3261C]">*</span></label>
                    <select id="jadwal-guru" name="guru_id" required class="jg-select w-full">
                        <option value="">Pilih guru</option>
                        @foreach ($guruOptions as $opsiGuru)
                            <option value="{{ $opsiGuru->id }}"
                                    data-penugasan="{{ json_encode($penugasanPerGuru[(int) $opsiGuru->id] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"
                                    @selected((string) $guruTerpilih === (string) $opsiGuru->id)>{{ $opsiGuru->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="jadwal-rombel-trigger" class="mb-1.5 block text-xs font-bold jg-title">Kelas <span class="text-[#A3261C]">*</span></label>
                        <x-ui.kelas-selector id="jadwal-rombel"
                                             name="rombel"
                                             mode="form"
                                             title=""
                                             placeholder="Pilih kelas"
                                             wrapper-class="w-full"
                                             select-class="jg-select w-full"
                                             :options="$opsiKelasForm"
                                             :selected="$oldRombelModal"
                                             :required="true" />
                        <p class="mt-1 hidden text-xs jg-muted" data-kelas-loading>Memuat data kelas…</p>
                        @if (! $adaKelas)
                            <p class="mt-1 text-xs jg-muted" data-kelas-kosong>Belum ada data kelas. Tambahkan data kelas terlebih dahulu.</p>
                        @endif
                    </div>

                    <div>
                        <label for="jadwal-ruang" class="mb-1.5 block text-xs font-bold jg-title">Ruangan</label>
                        <select id="jadwal-ruang" name="room_id" class="jg-select w-full">
                            <option value="">Tanpa ruangan</option>
                            @foreach ($ruanganTersedia as $ruangOpsional)
                                <option value="{{ $ruangOpsional->id }}" @selected((string) $oldRoomIdModal === (string) $ruangOpsional->id)>{{ $ruangOpsional->kode }}{{ $ruangOpsional->status === 'Aktif' ? '' : ' (Nonaktif · tidak dapat digunakan)' }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-xs" data-ruang-status></p>
                        @error('room_id')<p class="mt-1 text-xs text-[#A3261C]">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="relative">
                    <label for="jadwal-mapel-tampil" class="mb-1.5 block text-xs font-bold jg-title">Mata Pelajaran</label>
                    <div class="relative">
                        <input id="jadwal-mapel-tampil" type="text" readonly aria-readonly="true" disabled tabindex="-1"
                               value="{{ $mapelForm?->nama ?? 'Mata Pelajaran' }}"
                               class="h-11 w-full cursor-not-allowed select-none rounded-xl border border-[var(--jg-line)] bg-[var(--jg-surface-soft)] px-3 pr-9 text-[13px] text-[#5B6B82] outline-none disabled:cursor-not-allowed disabled:bg-[var(--jg-surface-soft)] disabled:text-[#5B6B82] disabled:opacity-100">
                        <x-lucide-lock class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[#8A98AC]" aria-hidden="true" />
                    </div>
                    <select id="jadwal-mapel-pilih" aria-label="Pilih mata pelajaran yang ditugaskan" class="jg-select hidden w-full"></select>
                    <input type="hidden" id="jadwal-mapel" name="mata_pelajaran_id" value="{{ $mapelForm?->id }}">
                    <p class="mt-1 hidden text-xs font-semibold text-[#7A4300]" data-mapel-loading>Mencari mata pelajaran…</p>
                    <p class="mt-1 hidden text-xs text-[#A3261C]" data-mapel-kosong>Penugasan guru belum sesuai. Guru ini belum memiliki penugasan mengajar mata pelajaran pada kelas/rombel ini. Periksa menu Data Guru.</p>
                    <p class="mt-1 text-xs jg-muted">Mata pelajaran mengikuti penugasan guru pada kelas yang dipilih.</p>
                </div>
            @endif

            <section class="jg-check-panel" data-check-panel data-check-state="idle" aria-live="polite">
                <header class="jg-check-header">
                    <span class="jg-check-shield" data-check-icon-wrap aria-hidden="true">
                        <x-lucide-shield-check class="h-4 w-4" data-check-icon />
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="jg-check-heading">
                            <h3 class="jg-check-title">Pemeriksaan bentrok</h3>
                            <span class="jg-check-badge" data-check-badge data-check-state-label>Menunggu data</span>
                        </div>
                        <p class="jg-check-message" data-check-pesan>Pilih hari, kelas, dan sesi untuk memeriksa bentrok.</p>
                    </div>
                </header>

                <div class="jg-check-summary hidden" data-check-ringkasan aria-label="Ringkasan jadwal">
                    <span class="jg-check-chip" data-check-hari></span>
                    <span class="jg-check-chip" data-check-sesi></span>
                    <span class="jg-check-chip jg-check-chip--time" data-check-jam></span>
                    <span class="jg-check-chip" data-check-durasi></span>
                </div>

                <div class="jg-check-results" data-check-results>
                    <article class="jg-check-result" data-check-card="guru" data-check-card-state="idle">
                        <span class="jg-check-result-icon" data-check-mark="guru" aria-hidden="true"><x-lucide-user-round class="h-4 w-4" /></span>
                        <span class="jg-check-result-copy"><span class="jg-check-result-label">Guru</span><strong data-check-result="guru">Menunggu</strong></span>
                    </article>
                    <article class="jg-check-result" data-check-card="ruang" data-check-card-state="idle">
                        <span class="jg-check-result-icon" data-check-mark="ruang" aria-hidden="true"><x-lucide-door-open class="h-4 w-4" /></span>
                        <span class="jg-check-result-copy"><span class="jg-check-result-label">Ruangan</span><strong data-check-result="ruang">Menunggu</strong></span>
                    </article>
                    <article class="jg-check-result" data-check-card="kelas" data-check-card-state="idle">
                        <span class="jg-check-result-icon" data-check-mark="kelas" aria-hidden="true"><x-lucide-book-open class="h-4 w-4" /></span>
                        <span class="jg-check-result-copy"><span class="jg-check-result-label">Kelas</span><strong data-check-result="kelas">Menunggu</strong></span>
                    </article>
                </div>

                <div class="jg-check-progress-wrap">
                    <div class="jg-check-progress-label">
                        <span data-check-progress-label>0 dari 3 pemeriksaan berhasil</span>
                        <span data-check-progress-percent>0%</span>
                    </div>
                    <div class="jg-check-progress-track" data-check-progressbar role="progressbar" aria-label="Progres pemeriksaan" aria-valuemin="0" aria-valuemax="3" aria-valuenow="0">
                        <span class="jg-check-progress-value" data-check-progress></span>
                    </div>
                </div>

                <div class="jg-check-conflicts hidden" data-check-konflik></div>
                <div class="mt-3 hidden" data-check-rekomendasi-wrap>
                    <p class="jg-check-recommendation-title">Rekomendasi penyesuaian</p>
                    <p class="mt-0.5 text-xs jg-muted">Pilih salah satu alternatif, lalu sistem akan memeriksa ulang.</p>
                    <div class="mt-2 space-y-2" data-check-rekomendasi></div>
                </div>
            </section>
        </form>

        <div class="sticky bottom-0 flex flex-wrap items-center justify-between gap-2 border-t border-[var(--jg-line)] bg-[var(--surface)] px-5 py-3">
            <button type="button" class="jg-btn jg-btn-ghost" data-tutup-jadwal-modal>Batal</button>
            <button type="submit" form="jadwal-form" id="jadwal-submit" class="jg-btn jg-btn-primary" data-simpan-utama>
                <x-lucide-save class="h-4 w-4" aria-hidden="true" />
                <span data-label-simpan>Simpan jadwal</span>
            </button>
        </div>
    </div>
</div>

<x-ui.konfirmasi-popup />
