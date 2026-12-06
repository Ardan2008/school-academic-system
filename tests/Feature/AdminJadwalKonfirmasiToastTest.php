<?php

namespace Tests\Feature;

use App\Models\JadwalPelajaran;
use App\Models\User;
use Tests\TestCase;

class AdminJadwalKonfirmasiToastTest extends TestCase
{
    protected function refreshApplication()
    {
        parent::refreshApplication();

        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.database', 'sistem-akademik-sekolah');
    }

    private function adminReadonly(): User
    {
        return User::query()
            ->where('role', 'admin')
            ->where('email', 'admin@saskansa.sch.id')
            ->firstOrFail();
    }

    private function jsJadwal(): string
    {
        return (string) file_get_contents(base_path('resources/js/jadwal-guru.js'));
    }

    public function test_popup_konfirmasi_mengikuti_desain_standar_pengelolaan_data(): void
    {
        $form = (string) file_get_contents(base_path('resources/views/components/ui/konfirmasi-popup.blade.php'));
        $partial = (string) file_get_contents(base_path('resources/views/dashboard/admin/pengelolaan-jadwal/partials/form.blade.php'));
        $css = (string) file_get_contents(base_path('resources/css/jadwal-guru.css'));
        $standar = (string) file_get_contents(base_path('resources/views/dashboard/admin/data-guru/index.blade.php'));

        foreach ([
            "'id' => 'jadwal-confirm-modal',",
            'id="{{ $id }}"',
            'jgconfirm fixed inset-0',
            'jgconfirm-backdrop absolute inset-0 bg-slate-900/50 backdrop-blur-sm',
            'jgconfirm-panel relative z-10 max-h-full w-full max-w-sm overflow-y-auto rounded-2xl bg-white p-5 text-center shadow-2xl sm:p-6',
            '<x-lucide-save class="h-5 w-5',
            'bg-blue-50 text-primary-60',
            'data-confirm-title',
            'data-confirm-text',
            'data-confirm-no',
            'data-confirm-yes',
            'border border-slate-200 py-3 text-sm font-medium',
            'bg-primary-60 hover:bg-primary-70 focus-visible:outline-primary-70',
            'Tidak',
            'Ya, Simpan',
        ] as $bagian) {
            $this->assertStringContainsString($bagian, $form);
        }

        $this->assertStringContainsString('<x-ui.konfirmasi-popup />', $partial);
        $this->assertStringNotContainsString('id="jadwal-confirm-modal"', $partial);

        foreach ([
            'bg-slate-900/50 backdrop-blur-sm',
            'max-h-full w-full max-w-sm overflow-y-auto rounded-2xl bg-white p-5 text-center shadow-2xl sm:p-6',
            '<x-lucide-save class="h-5 w-5"',
            'bg-blue-50 text-primary-60',
            'border border-slate-200 py-3 text-sm font-medium',
            'bg-primary-60 py-3 text-sm font-semibold',
            'Tidak',
            'Ya, Simpan',
        ] as $bagian) {
            $this->assertStringContainsString($bagian, $standar);
        }

        $this->assertStringContainsString('.jgconfirm {', $css);
        $this->assertStringContainsString('opacity .3s ease', $css);
        $this->assertStringContainsString('translateY(20px) scale(.97)', $css);
        $this->assertStringContainsString('cubic-bezier(.22, 1, .36, 1)', $css);
        $this->assertStringContainsString('@media (prefers-reduced-motion: reduce)', $css);

        $html = $this->actingAs($this->adminReadonly())
            ->get(route('dashboard.admin.pengelolaan-jadwal.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('id="jadwal-confirm-modal"', $html);
        $this->assertStringContainsString('Simpan Jadwal?', $html);
        $this->assertStringContainsString('Ya, Simpan', $html);
    }

    public function test_pilihan_tidak_membatalkan_pengiriman_form(): void
    {
        $js = $this->jsJadwal();

        $konfirmasi = strpos($js, 'const setuju = await mintaKonfirmasiSimpan(');
        $pembatalan = strpos($js, 'if (!setuju) return;');
        $pengiriman = strpos($js, 'form.submit();');

        $this->assertNotFalse($konfirmasi);
        $this->assertNotFalse($pembatalan);
        $this->assertNotFalse($pengiriman);
        $this->assertLessThan($pembatalan, $konfirmasi);
        $this->assertLessThan($pengiriman, $pembatalan);

        $this->assertStringContainsString('const mintaKonfirmasiSimpan = (judul, teks) => new Promise((resolve) => {', $js);
        $this->assertStringContainsString("edit ? 'Simpan Perubahan?' : 'Simpan Jadwal?'", $js);
        $this->assertStringContainsString("'Apakah Anda yakin ingin menyimpan perubahan jadwal pelajaran ini?'", $js);
        $this->assertStringContainsString("'Apakah Anda yakin ingin menyimpan jadwal pelajaran ini?'", $js);
        $this->assertStringContainsString('const padaTidak = () => tutup(false);', $js);
        $this->assertStringContainsString('const padaYa = () => tutup(true);', $js);
        $this->assertStringContainsString("document.addEventListener('keydown', padaKeydown);", $js);
        $this->assertStringContainsString('event.preventDefault();', $js);
        $this->assertStringContainsString('if (menungguKonfirmasi || sedangMenyimpan) return;', $js);
        $this->assertStringNotContainsString("tombolYa: 'Ya, Simpan'", $js);
    }

    public function test_toast_sukses_menggunakan_pesan_flash_backend(): void
    {
        $controller = (string) file_get_contents(base_path('app/Http/Controllers/Admin/PengelolaanJadwalController.php'));
        $app = (string) file_get_contents(base_path('resources/js/app.js'));

        $this->assertStringContainsString("->with('success', 'Jadwal pelajaran berhasil ditambahkan.')", $controller);
        $this->assertStringContainsString("->with('success', 'Jadwal pelajaran berhasil diperbarui.')", $controller);
        $this->assertStringContainsString("document.querySelectorAll('[data-flash-success]')", $app);
        $this->assertStringContainsString('toastApi.success(pesan, \'Berhasil\')', $app);

        foreach (['Jadwal pelajaran berhasil ditambahkan.', 'Jadwal pelajaran berhasil diperbarui.'] as $pesan) {
            $html = $this->actingAs($this->adminReadonly())
                ->withSession(['success' => $pesan])
                ->get(route('dashboard.admin.pengelolaan-jadwal.index'))
                ->assertOk()
                ->getContent();

            $this->assertStringContainsString('data-flash-success="'.$pesan.'"', $html);
        }
    }

    public function test_pemeriksaan_halaman_tidak_menambah_atau_mengubah_data_jadwal(): void
    {
        $sebelum = JadwalPelajaran::query()->count();

        $this->actingAs($this->adminReadonly())
            ->get(route('dashboard.admin.pengelolaan-jadwal.index'))
            ->assertOk();

        $this->assertSame($sebelum, JadwalPelajaran::query()->count());
    }

    public function test_tabel_daftar_jadwal_kelas_dan_jadwal_mengajar_memakai_desain_yang_konsisten(): void
    {
        $sumber = (string) file_get_contents(base_path('resources/views/dashboard/admin/pengelolaan-jadwal/index.blade.php'));
        $referensi = (string) file_get_contents(base_path('resources/views/dashboard/admin/jadwal-mengajar/index.blade.php'));
        $css = (string) file_get_contents(base_path('resources/css/jadwal-guru.css'));

        $this->assertStringContainsString('jg-table jg-table--pengelolaan w-full min-w-[1040px] text-left text-xs', $sumber);
        $this->assertStringContainsString('jg-table jg-table--mengajar w-full min-w-[640px] text-left text-xs', $referensi);
        $this->assertStringNotContainsString('jg-table--pengelolaan', $referensi);
        $this->assertStringNotContainsString('jg-table--mengajar', $sumber);

        foreach ([
            '.jg-table--pengelolaan,',
            '.jg-table--mengajar {',
            'background: var(--surface);',
            'border-collapse: separate;',
            '.jg-table--pengelolaan thead tr,',
            '.jg-table--mengajar thead tr {',
            'background: #EEF3FA;',
            '.jg-table--pengelolaan thead th,',
            '.jg-table--mengajar thead th {',
            'font-weight: 600;',
            'padding: 11px 14px;',
            'border-bottom: 1px solid #D9E3F0;',
            '.jg-table--pengelolaan tbody td,',
            '.jg-table--mengajar tbody td {',
            'border-bottom: 1px solid #EDF1F6;',
            '.jg-table--pengelolaan tbody tr[data-list-row]:hover td,',
            '.jg-table--mengajar tbody tr[data-list-row]:hover td {',
            'background: #F8FBFF;',
            '.jg-table--pengelolaan .jg-status,',
            '.jg-table--mengajar .jg-status,',
            '.jg-table--mengajar .jg-publikasi-badge {',
            '.jg-table--mengajar .jg-publikasi-badge--published {',
            '.jg-table--pengelolaan .jg-icon-btn {',
            '.jg-table--pengelolaan .jg-icon-btn:hover:not(:disabled) {',
            'transform: translateY(-1px);',
        ] as $bagian) {
            $this->assertStringContainsString($bagian, $css);
        }

        $this->assertStringNotContainsString('.jg-table {', $css);
        $this->assertStringNotContainsString('.jg-table thead', $css);
        $this->assertStringNotContainsString('.jg-table tbody', $css);

        foreach (['Hari', 'Waktu', 'Mata Pelajaran', 'Guru Pengampu', 'Kelas', 'Ruang', 'Status', 'Publikasi', 'Aksi'] as $kolom) {
            $this->assertStringContainsString('>'.$kolom.'</th>', $sumber);
        }

        $this->assertStringContainsString('<th class="px-3 py-2 text-center">Aksi</th>', $sumber);
        $this->assertStringContainsString('flex items-center justify-center gap-1.5', $sumber);
        $this->assertStringContainsString('class="jg-status {{', $sumber);
        $this->assertStringContainsString('jg-status-sesuai', $sumber);
        $this->assertStringContainsString('jg-status-perlu', $sumber);
        $this->assertStringContainsString('jg-status-bentrok', $sumber);
        $this->assertStringContainsString('class="jg-publikasi-badge {{', $sumber);
        $this->assertStringContainsString('jg-publikasi-badge--draft', $sumber);
        $this->assertStringContainsString('jg-publikasi-badge--published', $sumber);
        $this->assertStringNotContainsString('rounded-full px-2 py-0.5 text-[11px] font-bold" style=', $sumber);
        $this->assertStringContainsString('class="jg-icon-btn jg-icon-btn--edit" data-edit-jadwal-trigger', $sumber);
        $this->assertStringContainsString('class="jg-icon-btn jg-icon-btn--hapus" aria-label="Hapus jadwal', $sumber);

        $html = $this->actingAs($this->adminReadonly())
            ->get(route('dashboard.admin.pengelolaan-jadwal.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('jg-table jg-table--pengelolaan w-full min-w-[1040px] text-left text-xs', $html);
        $this->assertStringContainsString('jg-publikasi-badge', $html);
        $this->assertStringContainsString('jg-icon-btn jg-icon-btn--edit', $html);
    }

    public function test_tabel_daftar_jadwal_admin_jadwal_mengajar_mempertahankan_struktur_dan_badge(): void
    {
        $mengajar = (string) file_get_contents(base_path('resources/views/dashboard/admin/jadwal-mengajar/index.blade.php'));
        $css = (string) file_get_contents(base_path('resources/css/jadwal-guru.css'));

        $this->assertStringContainsString('jg-table jg-table--mengajar w-full min-w-[640px] text-left text-xs', $mengajar);
        $this->assertSame(8, substr_count($mengajar, '<th class="px-3 py-2">'));

        $posisiSebelumnya = -1;
        foreach (['Guru', 'Hari', 'Sesi', 'Mata Pelajaran', 'Kelas', 'Ruang', 'Status', 'Publikasi'] as $kolom) {
            $posisi = strpos($mengajar, '<th class="px-3 py-2">'.$kolom.'</th>');
            $this->assertNotFalse($posisi);
            $this->assertGreaterThan($posisiSebelumnya, $posisi);
            $posisiSebelumnya = $posisi;
        }

        $this->assertStringContainsString('class="jg-status jg-status-{{ $statusBadge }}"', $mengajar);
        $this->assertStringContainsString("? 'bentrok'", $mengajar);
        $this->assertStringContainsString("? 'perlu'", $mengajar);
        $this->assertStringContainsString(" : 'sesuai'", $mengajar);
        $this->assertStringContainsString('class="jg-publikasi-badge {{', $mengajar);
        $this->assertStringContainsString('jg-publikasi-badge--draft', $mengajar);
        $this->assertStringContainsString('jg-publikasi-badge--published', $mengajar);
        $this->assertStringNotContainsString('rounded-full px-2 py-0.5 text-[11px] font-bold" style=', $mengajar);

        foreach ([
            '.jg-table--mengajar .jg-status-sesuai {',
            '.jg-table--mengajar .jg-status-perlu {',
            '.jg-table--mengajar .jg-status-bentrok {',
            '.jg-table--mengajar .jg-publikasi-badge--draft {',
            '.jg-table--mengajar .jg-publikasi-badge--published {',
        ] as $bagian) {
            $this->assertStringContainsString($bagian, $css);
        }

        $html = $this->actingAs($this->adminReadonly())
            ->get(route('dashboard.admin.jadwal-mengajar.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('jg-table jg-table--mengajar w-full min-w-[640px] text-left text-xs', $html);
        $this->assertStringContainsString('jg-status jg-status-', $html);
        $this->assertStringContainsString('jg-publikasi-badge', $html);
    }
}
