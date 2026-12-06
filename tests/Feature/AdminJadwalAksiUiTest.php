<?php

namespace Tests\Feature;

use App\Models\JadwalPelajaran;
use App\Models\User;
use Tests\TestCase;

class AdminJadwalAksiUiTest extends TestCase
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

    private function halamanAdmin(array $parameter = []): string
    {
        return (string) $this->actingAs($this->adminReadonly())
            ->get(route('dashboard.admin.jadwal-mengajar.index', $parameter))
            ->assertOk()
            ->getContent();
    }

    public function test_popup_dan_toast_admin_mengikuti_pengelolaan_jadwal(): void
    {
        $html = $this->halamanAdmin();
        $sumber = (string) file_get_contents(base_path('resources/views/dashboard/admin/jadwal-mengajar/index.blade.php'));
        $js = (string) file_get_contents(base_path('resources/js/jadwal-guru.js'));
        $app = (string) file_get_contents(base_path('resources/js/app.js'));

        foreach ([
            'id="jadwal-confirm-modal"',
            'jgconfirm fixed inset-0',
            'data-confirm-title',
            'data-confirm-text',
            'data-confirm-no',
            'data-confirm-yes',
            'Ya, Simpan',
        ] as $bagian) {
            $this->assertStringContainsString($bagian, $html);
        }

        $this->assertStringContainsString('data-flash-success', $sumber);
        $this->assertStringContainsString('data-flash-error', $sumber);
        $this->assertStringContainsString('const mintaKonfirmasiSimpan = (judul, teks) => new Promise((resolve) => {', $js);
        $this->assertStringContainsString("edit ? 'Simpan Perubahan?' : 'Simpan Jadwal?'", $js);
        $this->assertStringContainsString('if (!setuju) return;', $js);
        $this->assertStringContainsString('form.submit();', $js);
        $this->assertStringContainsString("document.querySelectorAll('[data-flash-success]')", $app);
        $this->assertStringContainsString("document.querySelectorAll('[data-flash-error]')", $app);
    }

    public function test_form_tanpa_label_kelas_ganda_dan_hari_memiliki_active_state(): void
    {
        $html = $this->halamanAdmin();

        $this->assertStringNotContainsString('class="ks-title">Daftar Kelas<', $html);
        $this->assertStringNotContainsString('>Daftar Kelas<', $html);
        $this->assertStringContainsString('class="jg-day-tab w-full"', $html);

        foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'] as $hari) {
            $this->assertStringContainsString('data-hari-pilih="'.$hari.'"', $html);
        }

        $jadwal = JadwalPelajaran::query()->firstOrFail();
        $edit = $this->halamanAdmin(['edit' => $jadwal->id]);
        $hariTersimpan = (string) $jadwal->hari;

        $this->assertStringContainsString('id="jadwal-hari" name="hari" value="'.$hariTersimpan.'"', $edit);

        preg_match_all('/data-hari-pilih="(Senin|Selasa|Rabu|Kamis|Jumat)"\s+aria-pressed="true"/', $edit, $cocok);

        $this->assertSame([$hariTersimpan], $cocok[1]);
    }

    public function test_kolom_aksi_hanya_edit_dan_hapus_tanpa_menu_titik(): void
    {
        $html = $this->halamanAdmin();

        $this->assertStringNotContainsString('data-more-toggle', $html);
        $this->assertStringNotContainsString('data-more-menu', $html);
        $this->assertStringNotContainsString('Menu aksi jadwal', $html);
        $this->assertStringContainsString('jg-icon-btn jg-icon-btn--edit', $html);
        $this->assertStringContainsString('jg-icon-btn jg-icon-btn--hapus', $html);
        $this->assertStringContainsString('data-edit-jadwal-trigger', $html);
        $this->assertStringContainsString('data-delete-form', $html);
        $this->assertStringContainsString('title="Ubah jadwal"', $html);
        $this->assertStringContainsString('title="Hapus jadwal"', $html);
    }

    public function test_hapus_menunggu_konfirmasi_dan_toast_setelah_server(): void
    {
        $html = $this->halamanAdmin();
        $app = (string) file_get_contents(base_path('resources/js/app.js'));
        $controller = (string) file_get_contents(base_path('app/Http/Controllers/Admin/PengelolaanJadwalController.php'));

        $this->assertStringContainsString('data-delete-title="Hapus jadwal', $html);
        $this->assertStringContainsString('data-delete-text="Jadwal', $html);
        $this->assertStringContainsString('const konfirmasiHapus = ({ title, text,', $app);
        $this->assertStringContainsString('showCancelButton: true', $app);

        $konfirmasi = strpos($app, 'const konfirmasi = await konfirmasiHapus(');
        $fetch = strpos($app, 'const response = await fetch(form.action');
        $sukses = strpos($app, 'notifikasiSukses(hasil.message');

        $this->assertNotFalse($konfirmasi);
        $this->assertNotFalse($fetch);
        $this->assertNotFalse($sukses);
        $this->assertLessThan($fetch, $konfirmasi);
        $this->assertLessThan($sukses, $fetch);

        $this->assertStringContainsString("'status' => 'success'", $controller);
        $this->assertStringContainsString("'message' => 'Jadwal berhasil dihapus.'", $controller);
        $this->assertStringContainsString("'message' => 'Gagal menghapus jadwal. Silakan coba lagi.'", $controller);
    }

    public function test_konfirmasi_hapus_menggunakan_popup_standar_jadwal(): void
    {
        $html = $this->halamanAdmin();
        $form = (string) file_get_contents(base_path('resources/views/dashboard/admin/pengelolaan-jadwal/partials/form.blade.php'));
        $komponen = (string) file_get_contents(base_path('resources/views/components/ui/konfirmasi-popup.blade.php'));
        $js = (string) file_get_contents(base_path('resources/js/jadwal-guru.js'));
        $app = (string) file_get_contents(base_path('resources/js/app.js'));

        $this->assertStringContainsString('data-konfirmasi-popup="standar"', $html);
        $this->assertStringContainsString('<x-ui.konfirmasi-popup />', $form);
        $this->assertStringNotContainsString('id="jadwal-confirm-modal"', $form);
        $this->assertStringContainsString('data-confirm-ikon="simpan"', $komponen);
        $this->assertStringContainsString('data-confirm-ikon="hapus"', $komponen);
        $this->assertStringContainsString('data-confirm-ikon="batalkan"', $komponen);
        $this->assertStringContainsString('Ya, Simpan', $komponen);

        $this->assertStringContainsString('export const konfirmasiPopupJadwal = {', $js);
        $this->assertStringContainsString("ikon = 'simpan', labelYa = 'Ya, Simpan'", $js);
        $this->assertStringContainsString('const ikonMap = {', $js);
        $this->assertStringContainsString("simpan: elemen('[data-confirm-ikon=\"simpan\"]', modal),", $js);
        $this->assertStringContainsString("hapus: elemen('[data-confirm-ikon=\"hapus\"]', modal),", $js);
        $this->assertStringContainsString("batalkan: elemen('[data-confirm-ikon=\"batalkan\"]', modal),", $js);
        $this->assertStringContainsString("Object.entries(ikonMap).forEach(([k, el]) => el?.classList.toggle('hidden', k !== ikon));", $js);
        $this->assertStringContainsString('if (labelYaEl) labelYaEl.textContent = labelYa;', $js);
        $this->assertStringContainsString("ikon: 'batalkan'", $js);
        $this->assertStringContainsString("labelYa: 'Ya, lanjutkan'", $js);

        $this->assertStringContainsString('const konfirmasiHapus = ({ title, text,', $app);
        $this->assertStringContainsString('const konfirmasi = await konfirmasiHapus({', $app);
        $this->assertStringContainsString('notifikasiSukses(hasil.message', $app);
        $this->assertStringContainsString('Promise.resolve(window.confirm(`${title}\\n\\n${text || \'\'}`))', $app);
    }

    public function test_popup_standar_juga_tersedia_di_pengelolaan_dan_jadwal_guru(): void
    {
        $pengelolaan = (string) file_get_contents(base_path('resources/views/dashboard/admin/pengelolaan-jadwal/index.blade.php'));
        $guru = (string) file_get_contents(base_path('resources/views/dashboard/guru/jadwal-pelajaran/index.blade.php'));

        $this->assertStringContainsString('data-konfirmasi-popup="standar"', $pengelolaan);
        $this->assertStringContainsString('data-konfirmasi-popup="standar"', $guru);
        $this->assertStringContainsString('<x-ui.konfirmasi-popup />', $guru);
    }
}
