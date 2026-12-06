<?php

namespace Tests\Feature;

use App\Models\JadwalPelajaran;
use App\Models\JamBelajarKonfigurasi;
use App\Models\KelasRombel;
use App\Models\MataPelajaran;
use App\Models\PenugasanMengajar;
use App\Models\SesiJamBelajar;
use App\Models\User;
use App\Services\JamBelajar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminJamBelajarTest extends TestCase
{
    use RefreshDatabase;

    protected ?User $adminAccount = null;

    protected function admin(): User
    {
        return $this->adminAccount ??= User::factory()->admin()->create([
            'email' => 'admin@example.com',
            'must_change_password' => false,
        ]);
    }

    protected function konfigurasi(): JamBelajarKonfigurasi
    {
        return JamBelajarKonfigurasi::query()->firstOrFail();
    }

    protected function sesi(string $mulai): SesiJamBelajar
    {
        return SesiJamBelajar::query()->where('jam_mulai', $mulai)->firstOrFail();
    }

    protected function operasionalPayload(array $override = []): array
    {
        return array_merge([
            'jam_masuk_senin_kamis' => '06:30',
            'jam_selesai_senin_kamis' => '15:30',
            'jam_masuk_jumat' => '06:30',
            'jam_selesai_jumat' => '11:15',
            'keterangan' => 'Jam efektif sekolah.',
        ], $override);
    }

    protected function payload(array $override = []): array
    {
        return array_merge([
            'nama' => 'Jam Pelajaran Tambahan',
            'jenis' => SesiJamBelajar::JENIS_PELAJARAN,
            'urutan' => 7,
            'jam_mulai' => '11:00',
            'jam_selesai' => '11:45',
        ], $override);
    }

    protected function buatJadwal(
        User $guru,
        MataPelajaran $mapel,
        SesiJamBelajar $sesi,
        string $hari = 'Senin',
        string $ruang = 'R.101',
    ): JadwalPelajaran {
        return JadwalPelajaran::create([
            'kelas' => '12-1',
            'jurusan' => 'Rekayasa Perangkat Lunak',
            'hari' => $hari,
            'sesi_id' => $sesi->id,
            'jam_mulai' => substr((string) $sesi->jam_mulai, 0, 5),
            'jam_selesai' => substr((string) $sesi->jam_selesai, 0, 5),
            'mata_pelajaran_id' => $mapel->id,
            'guru_id' => $guru->id,
            'ruang' => $ruang,
        ]);
    }

    public function test_halaman_pengaturan_jam_belajar_tersendiri_menampilkan_pengaturan(): void
    {
        $this->actingAs($this->admin())
            ->get(route('dashboard.admin.jam-belajar.index'))
            ->assertOk()
            ->assertSee('Pengaturan Jam Belajar')
            ->assertSee('Jam Operasional Sekolah')
            ->assertSee('Senin–Kamis')
            ->assertSee('Jumat')
            ->assertSee('Jam Pelajaran 1')
            ->assertSee('Istirahat')
            ->assertSee('06:45')
            ->assertSee('15:00')
            ->assertSee('11:00')
            ->assertSee('Jam ke-3')
            ->assertSee('Jam ke-5')
            ->assertSee('id="jam-masuk-senin-kamis"', false)
            ->assertSee('id="jam-selesai-senin-kamis"', false)
            ->assertSee('id="jam-masuk-jumat"', false)
            ->assertSee('id="jam-selesai-jumat"', false)
            ->assertSee('name="hari_aktif[]"', false)
            ->assertDontSee('Sabtu')
            ->assertDontSee('Minggu')
            ->assertDontSee('value="Minggu"', false)
            ->assertDontSee('DATA MASTER')
            ->assertDontSee('PENGELOLAAN SEKOLAH')
            ->assertDontSee('MANAJEMEN');
    }

    public function test_halaman_data_kelas_tidak_lagi_menampilkan_pengaturan_jam_belajar(): void
    {
        $this->actingAs($this->admin())
            ->get(route('dashboard.admin.data-kelas.index'))
            ->assertOk()
            ->assertDontSee('Jam Operasional Sekolah')
            ->assertDontSee('Atur Jam Operasional')
            ->assertDontSee('Tambah Sesi');
    }

    public function test_admin_dapat_mengubah_jam_operasional(): void
    {
        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-kelas.jam-belajar.operasional.update'), $this->operasionalPayload())
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonStructure([
                'status',
                'data' => [
                    'konfigurasi' => [
                        'jam_masuk_senin_kamis',
                        'jam_selesai_senin_kamis',
                        'jam_masuk_jumat',
                        'jam_selesai_jumat',
                        'rentang',
                        'keterangan',
                        'hari_aktif',
                    ],
                ],
            ])
            ->assertJsonPath('data.konfigurasi.jam_masuk_senin_kamis', '06:30')
            ->assertJsonPath('data.konfigurasi.jam_selesai_senin_kamis', '15:30')
            ->assertJsonPath('data.konfigurasi.jam_masuk_jumat', '06:30')
            ->assertJsonPath('data.konfigurasi.jam_selesai_jumat', '11:15')
            ->assertJsonPath('data.konfigurasi.keterangan', 'Jam efektif sekolah.');

        $this->assertDatabaseHas('jam_belajar_konfigurasi', [
            'id' => $this->konfigurasi()->id,
            'jam_masuk_senin_kamis' => '06:30',
            'jam_selesai_senin_kamis' => '15:30',
            'jam_masuk_jumat' => '06:30',
            'jam_selesai_jumat' => '11:15',
            'keterangan' => 'Jam efektif sekolah.',
        ]);
    }

    public function test_admin_menyimpan_dua_rentang_operasional_yang_berbeda(): void
    {
        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-kelas.jam-belajar.operasional.update'), $this->operasionalPayload())
            ->assertOk()
            ->assertJsonPath('data.konfigurasi.jam_masuk_senin_kamis', '06:30')
            ->assertJsonPath('data.konfigurasi.jam_selesai_senin_kamis', '15:30')
            ->assertJsonPath('data.konfigurasi.jam_masuk_jumat', '06:30')
            ->assertJsonPath('data.konfigurasi.jam_selesai_jumat', '11:15');

        $data = app(JamBelajar::class)->dataAdmin()['konfigurasi'];

        $this->assertSame('06:30', $data['jam_masuk_senin_kamis']);
        $this->assertSame('15:30', $data['jam_selesai_senin_kamis']);
        $this->assertSame('06:30', $data['jam_masuk_jumat']);
        $this->assertSame('11:15', $data['jam_selesai_jumat']);
        $this->assertSame([
            'grup' => JamBelajarKonfigurasi::GRUP_SENIN_KAMIS,
            'hari' => JamBelajarKonfigurasi::HARI_SENIN_KAMIS,
            'mulai' => '06:30',
            'selesai' => '15:30',
        ], $data['rentang'][0]);
        $this->assertSame([
            'grup' => JamBelajarKonfigurasi::GRUP_JUMAT,
            'hari' => JamBelajarKonfigurasi::HARI_JUMAT,
            'mulai' => '06:30',
            'selesai' => '11:15',
        ], $data['rentang'][1]);

        $this->assertDatabaseHas('jam_belajar_konfigurasi', [
            'id' => $this->konfigurasi()->id,
            'jam_masuk_senin_kamis' => '06:30',
            'jam_selesai_senin_kamis' => '15:30',
            'jam_masuk_jumat' => '06:30',
            'jam_selesai_jumat' => '11:15',
        ]);

        $this->actingAs($this->admin())
            ->get(route('dashboard.admin.jam-belajar.index'))
            ->assertOk()
            ->assertSee('06:30')
            ->assertSee('15:30')
            ->assertSee('11:15')
            ->assertSee('jam_masuk_senin_kamis', false)
            ->assertSee('jam_selesai_senin_kamis', false)
            ->assertSee('jam_masuk_jumat', false)
            ->assertSee('jam_selesai_jumat', false);
    }

    public function test_modal_menampilkan_konfigurasi_operasional_terakhir(): void
    {
        $this->actingAs($this->admin())
            ->putJson(
                route('dashboard.admin.data-kelas.jam-belajar.operasional.update'),
                $this->operasionalPayload([
                    'jam_masuk_senin_kamis' => '06:30',
                    'jam_selesai_senin_kamis' => '14:45',
                    'jam_masuk_jumat' => '06:30',
                    'jam_selesai_jumat' => '10:45',
                ])
            )
            ->assertOk()
            ->assertJsonPath('data.konfigurasi.jam_masuk_senin_kamis', '06:30')
            ->assertJsonPath('data.konfigurasi.jam_selesai_senin_kamis', '14:45')
            ->assertJsonPath('data.konfigurasi.jam_masuk_jumat', '06:30')
            ->assertJsonPath('data.konfigurasi.jam_selesai_jumat', '10:45');

        $data = app(JamBelajar::class)->dataAdmin()['konfigurasi'];

        $this->assertSame('06:30', $data['jam_masuk_senin_kamis']);
        $this->assertSame('14:45', $data['jam_selesai_senin_kamis']);
        $this->assertSame('06:30', $data['jam_masuk_jumat']);
        $this->assertSame('10:45', $data['jam_selesai_jumat']);

        $this->actingAs($this->admin())
            ->get(route('dashboard.admin.jam-belajar.index'))
            ->assertOk()
            ->assertSee('id="jam-masuk-senin-kamis"', false)
            ->assertSee('id="jam-selesai-senin-kamis"', false)
            ->assertSee('id="jam-masuk-jumat"', false)
            ->assertSee('id="jam-selesai-jumat"', false)
            ->assertSee('jam_masuk_senin_kamis', false)
            ->assertSee('jam_selesai_senin_kamis', false)
            ->assertSee('jam_masuk_jumat', false)
            ->assertSee('jam_selesai_jumat', false)
            ->assertSee('06:30')
            ->assertSee('14:45')
            ->assertSee('10:45')
            ->assertDontSee('Sabtu')
            ->assertDontSee('value="Minggu"', false);
    }

    public function test_jam_operasional_tidak_boleh_membuat_sesi_luar_rentang(): void
    {
        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-kelas.jam-belajar.operasional.update'), $this->operasionalPayload([
                'jam_masuk_senin_kamis' => '08:00',
                'jam_selesai_senin_kamis' => '14:00',
                'jam_masuk_jumat' => '08:00',
                'jam_selesai_jumat' => '11:00',
            ]))
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['jam_selesai_senin_kamis']]);

        $this->assertSame('06:45', substr((string) $this->konfigurasi()->jam_masuk_senin_kamis, 0, 5));
        $this->assertSame('15:00', substr((string) $this->konfigurasi()->jam_selesai_senin_kamis, 0, 5));
        $this->assertSame('06:45', substr((string) $this->konfigurasi()->jam_masuk_jumat, 0, 5));
        $this->assertSame('11:00', substr((string) $this->konfigurasi()->jam_selesai_jumat, 0, 5));
    }

    public function test_jam_selesai_tidak_boleh_lebih_awal_atau_sama_dengan_jam_masuk(): void
    {
        $kasus = [
            [
                'perubahan' => [
                    'jam_masuk_senin_kamis' => '15:30',
                    'jam_selesai_senin_kamis' => '15:30',
                ],
                'field' => 'jam_selesai_senin_kamis',
            ],
            [
                'perubahan' => [
                    'jam_masuk_senin_kamis' => '16:00',
                    'jam_selesai_senin_kamis' => '15:30',
                ],
                'field' => 'jam_selesai_senin_kamis',
            ],
            [
                'perubahan' => [
                    'jam_masuk_jumat' => '11:15',
                    'jam_selesai_jumat' => '11:15',
                ],
                'field' => 'jam_selesai_jumat',
            ],
            [
                'perubahan' => [
                    'jam_masuk_jumat' => '12:00',
                    'jam_selesai_jumat' => '11:15',
                ],
                'field' => 'jam_selesai_jumat',
            ],
        ];

        foreach ($kasus as $item) {
            $this->actingAs($this->admin())
                ->putJson(
                    route('dashboard.admin.data-kelas.jam-belajar.operasional.update'),
                    $this->operasionalPayload($item['perubahan'])
                )
                ->assertStatus(422)
                ->assertJsonValidationErrors($item['field']);
        }

        $this->assertDatabaseHas('jam_belajar_konfigurasi', [
            'id' => $this->konfigurasi()->id,
            'jam_masuk_senin_kamis' => '06:45',
            'jam_selesai_senin_kamis' => '15:00',
            'jam_masuk_jumat' => '06:45',
            'jam_selesai_jumat' => '11:00',
        ]);
    }

    public function test_admin_dapat_menambah_sesi_dan_menolak_waktu_bentrok(): void
    {
        $this->actingAs($this->admin())
            ->postJson(route('dashboard.admin.data-kelas.jam-belajar.sesi.store'), $this->payload())
            ->assertCreated()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.sesi.waktu', '11:00–11:45')
            ->assertJsonCount(7, 'data.daftar_sesi')
            ->assertJsonFragment(['nama' => 'Jam Pelajaran Tambahan', 'waktu' => '11:00–11:45']);

        $this->assertDatabaseHas('sesi_jam_belajar', [
            'nama' => 'Jam Pelajaran Tambahan',
            'urutan' => 7,
            'jam_mulai' => '11:00',
            'jam_selesai' => '11:45',
        ]);

        $this->actingAs($this->admin())
            ->postJson(route('dashboard.admin.data-kelas.jam-belajar.sesi.store'), $this->payload([
                'nama' => 'Sesi Bentrok',
                'urutan' => 8,
                'jam_mulai' => '08:00',
                'jam_selesai' => '09:30',
            ]))
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['jam_mulai']]);
    }

    public function test_sesi_tidak_boleh_luar_jam_operasional_atau_urutan_tidak_sesuai_waktu(): void
    {
        $this->actingAs($this->admin())
            ->postJson(route('dashboard.admin.data-kelas.jam-belajar.sesi.store'), $this->payload([
                'jam_mulai' => '05:00',
                'jam_selesai' => '06:00',
            ]))
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['jam_mulai']]);

        $this->actingAs($this->admin())
            ->postJson(route('dashboard.admin.data-kelas.jam-belajar.sesi.store'), $this->payload([
                'urutan' => 1,
                'jam_mulai' => '12:00',
                'jam_selesai' => '12:45',
            ]))
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['urutan']]);

        $this->assertDatabaseMissing('sesi_jam_belajar', ['nama' => 'Jam Pelajaran Tambahan', 'jam_mulai' => '12:00']);
    }

    public function test_sesi_yang_hanya_cocok_senin_kamis_dapat_disimpan(): void
    {
        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-kelas.jam-belajar.operasional.update'), $this->operasionalPayload())
            ->assertOk();

        $this->actingAs($this->admin())
            ->postJson(route('dashboard.admin.data-kelas.jam-belajar.sesi.store'), $this->payload([
                'nama' => 'Sesi Khusus Senin–Kamis',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.sesi.jam_mulai', '11:00')
            ->assertJsonPath('data.sesi.jam_selesai', '11:45');

        $this->assertDatabaseHas('sesi_jam_belajar', [
            'nama' => 'Sesi Khusus Senin–Kamis',
            'jam_mulai' => '11:00',
            'jam_selesai' => '11:45',
        ]);

        $this->actingAs($this->admin())
            ->postJson(route('dashboard.admin.data-kelas.jam-belajar.sesi.store'), $this->payload([
                'nama' => 'Sesi Di Luar Operasional',
                'jam_mulai' => '15:45',
                'jam_selesai' => '16:30',
            ]))
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['jam_mulai']]);

        $this->assertDatabaseMissing('sesi_jam_belajar', [
            'nama' => 'Sesi Di Luar Operasional',
            'jam_mulai' => '15:45',
        ]);
    }

    public function test_admin_dapat_mengubah_sesi(): void
    {
        $sesi = $this->sesi('06:45');

        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-kelas.jam-belajar.sesi.update', $sesi), $this->payload([
                'nama' => 'Jam Pelajaran Pertama',
                'urutan' => 6,
                'jam_mulai' => '12:00',
                'jam_selesai' => '12:45',
            ]))
            ->assertOk()
            ->assertJsonPath('data.sesi.nama', 'Jam Pelajaran Pertama');

        $this->assertDatabaseHas('sesi_jam_belajar', [
            'id' => $sesi->id,
            'nama' => 'Jam Pelajaran Pertama',
            'jam_mulai' => '12:00',
            'jam_selesai' => '12:45',
        ]);
        $this->assertSame(
            range(1, 6),
            SesiJamBelajar::query()->orderBy('jam_mulai')->pluck('urutan')->map(fn ($value) => (int) $value)->all()
        );
    }

    public function test_sesi_yang_masih_dipakai_jadwal_tidak_boleh_dihapus(): void
    {
        $sesi = $this->sesi('06:45');
        $guru = User::factory()->guru()->create(['must_change_password' => false]);
        $mapel = MataPelajaran::factory()->nama('Matematika')->create();
        $jadwal = $this->buatJadwal($guru, $mapel, $sesi, 'Senin');

        $this->actingAs($this->admin())
            ->deleteJson(route('dashboard.admin.data-kelas.jam-belajar.sesi.destroy', $sesi))
            ->assertStatus(422)
            ->assertJsonPath('errors.sesi.0', 'Sesi '.$sesi->nama.' masih terhubung dengan 1 jadwal. Sesuaikan atau hapus jadwal terkait terlebih dahulu; sesi tidak dihapus.');

        $this->assertDatabaseHas('sesi_jam_belajar', ['id' => $sesi->id]);
        $this->assertDatabaseHas('jadwal', [
            'id' => $jadwal->id,
            'sesi_id' => $sesi->id,
            'jam_mulai' => '06:45',
            'jam_selesai' => '07:30',
        ]);
    }

    public function test_sesi_yang_belum_dipakai_dapat_dihapus_dan_urutan_rapih(): void
    {
        $sesi = $this->sesi('06:45');

        $this->actingAs($this->admin())
            ->deleteJson(route('dashboard.admin.data-kelas.jam-belajar.sesi.destroy', $sesi))
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('sesi_jam_belajar', ['id' => $sesi->id]);
        $this->assertSame(
            range(1, 5),
            SesiJamBelajar::query()->orderBy('urutan')->pluck('urutan')->map(fn ($value) => (int) $value)->all()
        );
    }

    public function test_guru_tidak_dapat_membuka_halaman_pengaturan_jam_belajar(): void
    {
        $guru = User::factory()->guru()->create(['must_change_password' => false]);

        $this->actingAs($guru, 'guru')
            ->get(route('dashboard.admin.jam-belajar.index'))
            ->assertForbidden();
    }

    public function test_admin_dapat_menonaktifkan_hari_belajar(): void
    {
        $hariAktif = ['Senin', 'Selasa', 'Rabu', 'Kamis'];

        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-kelas.jam-belajar.operasional.update'), $this->operasionalPayload([
                'hari_aktif' => $hariAktif,
            ]))
            ->assertOk()
            ->assertJsonPath('data.konfigurasi.hari_aktif', $hariAktif);

        $this->assertSame($hariAktif, $this->konfigurasi()->fresh()->hari_aktif);
    }

    public function test_hari_aktif_tidak_boleh_kosong(): void
    {
        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-kelas.jam-belajar.operasional.update'), $this->operasionalPayload([
                'hari_aktif' => [],
            ]))
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['hari_aktif']]);
    }

    public function test_hari_non_operasional_ditolak_backend(): void
    {
        foreach (['Sabtu', 'Minggu'] as $hari) {
            $this->actingAs($this->admin())
                ->putJson(route('dashboard.admin.data-kelas.jam-belajar.operasional.update'), $this->operasionalPayload([
                    'hari_aktif' => [$hari],
                ]))
                ->assertStatus(422)
                ->assertJsonValidationErrors('hari_aktif.0');
        }

        $this->assertSame(
            JamBelajarKonfigurasi::HARI_OPERASIONAL,
            $this->konfigurasi()->fresh()->hari_aktif
        );
    }

    public function test_sesi_istirahat_tidak_menambah_nomor_jam_pelajaran(): void
    {
        $this->actingAs($this->admin())
            ->postJson(route('dashboard.admin.data-kelas.jam-belajar.sesi.store'), $this->payload([
                'nama' => 'Istirahat Tambahan',
                'jenis' => SesiJamBelajar::JENIS_ISTIRAHAT,
                'jam_mulai' => '11:00',
                'jam_selesai' => '11:15',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.sesi.jenis', SesiJamBelajar::JENIS_ISTIRAHAT)
            ->assertJsonPath('data.sesi.nomor_pelajaran', 0)
            ->assertJsonPath('data.sesi.urutan', 7);

        $this->actingAs($this->admin())
            ->get(route('dashboard.admin.jam-belajar.index'))
            ->assertSee('Jam ke-5');
    }

    public function test_perubahan_sesi_terpakai_membutuhkan_konfirmasi_dan_menyinkronkan_jadwal(): void
    {
        $sesi = $this->sesi('06:45');
        $guru = User::factory()->guru()->create(['must_change_password' => false]);
        $mapel = MataPelajaran::factory()->nama('Matematika')->create();
        $jadwal = $this->buatJadwal($guru, $mapel, $sesi);
        $perubahan = $this->payload([
            'nama' => $sesi->nama,
            'urutan' => 6,
            'jam_mulai' => '11:00',
            'jam_selesai' => '11:45',
        ]);

        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-kelas.jam-belajar.sesi.update', $sesi), $perubahan)
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['jam_mulai']]);

        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-kelas.jam-belajar.sesi.update', $sesi), $perubahan + [
                'konfirmasi_perubahan' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.sesi.jam_mulai', '11:00');

        $this->assertDatabaseHas('jadwal', [
            'id' => $jadwal->id,
            'sesi_id' => $sesi->id,
            'jam_mulai' => '11:00',
            'jam_selesai' => '11:45',
        ]);
    }

    public function test_perubahan_waktu_sesi_yang_membuat_jadwal_bentrok_ditolak(): void
    {
        $sesi = $this->sesi('06:45');
        $guru = User::factory()->guru()->create(['must_change_password' => false]);
        $mapel = MataPelajaran::factory()->nama('Matematika')->create();
        $this->buatJadwal($guru, $mapel, $sesi);

        JadwalPelajaran::create([
            'kelas' => '12-1',
            'jurusan' => 'Rekayasa Perangkat Lunak',
            'hari' => 'Senin',
            'jam_mulai' => '11:30',
            'jam_selesai' => '12:15',
            'mata_pelajaran_id' => $mapel->id,
            'guru_id' => $guru->id,
            'ruang' => 'R.202',
        ]);

        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-kelas.jam-belajar.sesi.update', $sesi), $this->payload([
                'nama' => $sesi->nama,
                'urutan' => 6,
                'jam_mulai' => '11:00',
                'jam_selesai' => '11:45',
                'konfirmasi_perubahan' => true,
            ]))
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['jam_mulai']]);

        $this->assertDatabaseHas('sesi_jam_belajar', [
            'id' => $sesi->id,
            'jam_mulai' => '06:45',
            'jam_selesai' => '07:30',
        ]);
    }

    public function test_jam_operasional_tidak_boleh_membuat_jadwal_tersimpan_luar_rentang(): void
    {
        $guru = User::factory()->guru()->create(['must_change_password' => false]);
        $mapel = MataPelajaran::factory()->nama('Matematika')->create();
        $jadwal = JadwalPelajaran::create([
            'kelas' => '12-1',
            'jurusan' => 'Rekayasa Perangkat Lunak',
            'hari' => 'Jumat',
            'jam_mulai' => '11:00',
            'jam_selesai' => '11:30',
            'mata_pelajaran_id' => $mapel->id,
            'guru_id' => $guru->id,
            'ruang' => 'R.101',
        ]);
        $perubahan = $this->operasionalPayload([
            'jam_selesai_jumat' => '11:00',
        ]);

        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-kelas.jam-belajar.operasional.update'), $perubahan)
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['jam_selesai_jumat']]);

        $this->assertSame('11:00', substr((string) $this->konfigurasi()->jam_selesai_jumat, 0, 5));
        $this->assertDatabaseHas('jadwal', ['id' => $jadwal->id, 'jam_mulai' => '11:00', 'jam_selesai' => '11:30']);

        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-kelas.jam-belajar.operasional.update'), $perubahan + [
                'konfirmasi_jam_operasional' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.konfigurasi.jam_selesai_jumat', '11:00');

        $this->assertDatabaseHas('jam_belajar_konfigurasi', [
            'id' => $this->konfigurasi()->id,
            'jam_selesai_jumat' => '11:00',
        ]);
        $this->assertDatabaseHas('jadwal', [
            'id' => $jadwal->id,
            'hari' => 'Jumat',
            'jam_mulai' => '11:00',
            'jam_selesai' => '11:30',
        ]);
    }

    public function test_menonaktifkan_hari_berisi_jadwal_membutuhkan_konfirmasi(): void
    {
        $sesi = $this->sesi('06:45');
        $guru = User::factory()->guru()->create(['must_change_password' => false]);
        $mapel = MataPelajaran::factory()->nama('Matematika')->create();
        $jadwal = $this->buatJadwal($guru, $mapel, $sesi, 'Jumat');
        $hariAktif = ['Senin', 'Selasa', 'Rabu', 'Kamis'];
        $perubahan = $this->operasionalPayload([
            'hari_aktif' => $hariAktif,
        ]);

        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-kelas.jam-belajar.operasional.update'), $perubahan)
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['hari_aktif']]);

        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-kelas.jam-belajar.operasional.update'), $perubahan + [
                'konfirmasi_hari_nonaktif' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.konfigurasi.hari_aktif', $hariAktif);

        $this->assertSame($hariAktif, $this->konfigurasi()->fresh()->hari_aktif);
        $this->assertDatabaseHas('jadwal', ['id' => $jadwal->id, 'hari' => 'Jumat']);
    }

    public function test_jadwal_jumat_yang_melewati_batas_jumat_ditolak(): void
    {
        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-kelas.jam-belajar.operasional.update'), $this->operasionalPayload())
            ->assertOk();

        $sesiLewatJumat = $this->actingAs($this->admin())
            ->postJson(route('dashboard.admin.data-kelas.jam-belajar.sesi.store'), $this->payload([
                'nama' => 'Sesi Lewat Batas Jumat',
            ]))
            ->assertCreated()
            ->json('data.sesi.id');

        $kelas = KelasRombel::create([
            'kelas' => '12-1',
            'jurusan' => 'Rekayasa Perangkat Lunak',
        ]);
        $mapel = MataPelajaran::factory()->nama('Matematika')->create();
        $guru = User::factory()->guru()->create([
            'mata_pelajaran' => 'Matematika',
            'penugasan_diatur' => true,
            'must_change_password' => false,
        ]);
        PenugasanMengajar::create([
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'kelas_id' => $kelas->id,
        ]);

        $dataJadwal = [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'rombel' => '12-1|Rekayasa Perangkat Lunak',
            'hari' => 'Jumat',
            'sesi_id' => $sesiLewatJumat,
            'ruang' => 'R.101',
        ];
        $sesiJumatValid = $this->sesi('10:15');

        $this->actingAs($this->admin())
            ->post(route('dashboard.admin.jadwal-mengajar.store'), $dataJadwal)
            ->assertSessionHasErrors('sesi_id');

        $this->actingAs($this->admin())
            ->post(
                route('dashboard.admin.jadwal-mengajar.store'),
                array_replace($dataJadwal, ['sesi_id' => $sesiJumatValid->id])
            )
            ->assertRedirect(route('dashboard.admin.jadwal-mengajar.index'));

        $jadwal = JadwalPelajaran::query()
            ->where('guru_id', $guru->id)
            ->where('hari', 'Jumat')
            ->firstOrFail();

        $this->actingAs($this->admin())
            ->put(route('dashboard.admin.jadwal-mengajar.update', $jadwal), $dataJadwal)
            ->assertSessionHasErrors('sesi_id');

        $this->assertDatabaseHas('jadwal', [
            'id' => $jadwal->id,
            'sesi_id' => $sesiJumatValid->id,
            'hari' => 'Jumat',
            'jam_mulai' => '10:15',
            'jam_selesai' => '11:00',
        ]);
        $this->assertDatabaseMissing('jadwal', ['sesi_id' => $sesiLewatJumat]);
    }

    public function test_sesi_pelajaran_yang_dipakai_tidak_boleh_diubah_menjadi_istirahat(): void
    {
        $sesi = $this->sesi('06:45');
        $guru = User::factory()->guru()->create(['must_change_password' => false]);
        $mapel = MataPelajaran::factory()->nama('Matematika')->create();
        $this->buatJadwal($guru, $mapel, $sesi);

        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-kelas.jam-belajar.sesi.update', $sesi), $this->payload([
                'nama' => $sesi->nama,
                'jenis' => SesiJamBelajar::JENIS_ISTIRAHAT,
                'urutan' => 1,
                'jam_mulai' => '06:45',
                'jam_selesai' => '07:30',
            ]))
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['jenis']]);

        $this->assertDatabaseHas('sesi_jam_belajar', [
            'id' => $sesi->id,
            'jenis' => SesiJamBelajar::JENIS_PELAJARAN,
        ]);
    }

    public function test_guru_tidak_dapat_mengatur_jam_belajar(): void
    {
        $guru = User::factory()->guru()->create(['must_change_password' => false]);
        $sesi = $this->sesi('06:45');

        $this->actingAs($guru, 'guru')
            ->putJson(route('dashboard.admin.data-kelas.jam-belajar.operasional.update'), $this->operasionalPayload())
            ->assertForbidden();

        $this->actingAs($guru, 'guru')
            ->deleteJson(route('dashboard.admin.data-kelas.jam-belajar.sesi.destroy', $sesi))
            ->assertForbidden();
    }
}
