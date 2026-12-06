<?php

namespace Tests\Feature;

use App\Models\JadwalPelajaran;
use App\Models\KelasRombel;
use App\Models\MataPelajaran;
use App\Models\Materi;
use App\Models\PenugasanMengajar;
use App\Models\Tugas;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AdminPenugasanMengajarTest extends TestCase
{
    use RefreshDatabase;

    protected ?User $adminAccount = null;

    protected ?User $siswaAccount = null;

    /** @var array<int, int> */
    protected array $guruIdsDigunakan = [];

    /** @var array<int, int> */
    protected array $jadwalIdsDigunakan = [];

    /** @var array<int, int> */
    protected array $tugasIdsDigunakan = [];

    /** @var array<int, int> */
    protected array $materiIdsDigunakan = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'), 'Feature test harus memakai SQLite terisolasi.');
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    protected function normalisasiJurusan(string $jurusan): string
    {
        return match (strtoupper(trim($jurusan))) {
            'RPL', 'RKPL' => 'Rekayasa Perangkat Lunak',
            'TEKNIK', 'TKJ' => 'Teknik Komputer Jaringan',
            default => trim($jurusan),
        };
    }

    protected function admin(): User
    {
        if ($this->adminAccount === null) {
            $this->adminAccount = User::query()->create([
                'name' => 'Admin Uji', 'email' => 'admin.penugasan@example.test',
                'password' => 'password', 'role' => 'admin', 'status' => User::STATUS_AKTIF,
                'must_change_password' => false,
            ]);
        }

        return $this->adminAccount;
    }

    protected function guru(array $overrides = []): User
    {
        $number = count($this->guruIdsDigunakan) + 1;
        $guru = User::query()->create(array_merge([
            'name' => 'Guru Uji '.$number,
            'email' => 'guru.uji'.$number.'@example.test',
            'nip' => '90'.$number,
            'password' => 'password',
            'role' => 'guru',
            'mata_pelajaran' => 'Matematika',
            'penugasan_diatur' => false,
            'must_change_password' => false,
            'status' => User::STATUS_AKTIF,
        ], $overrides));

        $this->guruIdsDigunakan[] = $guru->id;

        PenugasanMengajar::query()->where('guru_id', $guru->id)->delete();

        return $guru;
    }

    protected function siswa(): User
    {
        return $this->siswaAccount ??= User::query()->create([
            'name' => 'Siswa Uji', 'email' => 'siswa.penugasan@example.test',
            'password' => 'password', 'role' => 'siswa', 'nis' => 'S123',
            'kelas' => '12-1', 'jurusan' => $this->normalisasiJurusan('RPL'),
            'status' => User::STATUS_AKTIF, 'must_change_password' => false,
        ]);
    }

    protected function mapel(string $nama): MataPelajaran
    {
        $kode = match ($nama) {
            'Matematika' => 'MTK',
            'Fisika' => 'FIS',
            'Bahasa Inggris' => 'BING',
            default => null,
        };

        return MataPelajaran::query()->firstOrCreate(['nama' => $nama], ['kode' => $kode]);
    }

    protected function kelas(string $kelas, string $jurusan): KelasRombel
    {
        return KelasRombel::query()->firstOrCreate([
            'kelas' => $kelas,
            'jurusan' => $this->normalisasiJurusan($jurusan),
        ]);
    }

    protected function jadwal(User $guru, MataPelajaran $mapel, array $overrides = []): JadwalPelajaran
    {
        $jadwal = JadwalPelajaran::query()->create(array_merge([
            'kelas' => '12-1',
            'jurusan' => $this->normalisasiJurusan('RPL'),
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'hari' => 'Senin',
            'jam_mulai' => '08:00',
            'jam_selesai' => '09:00',
            'ruang' => 'Uji',
            'status' => JadwalPelajaran::STATUS_PUBLISHED,
        ], $overrides));

        return $jadwal;
    }

    protected function tugas(User $guru, MataPelajaran $mapel, string $judul): Tugas
    {
        return Tugas::query()->create([
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'kelas' => '12-1',
            'jurusan' => $this->normalisasiJurusan('RPL'),
            'judul' => $judul,
            'deskripsi' => 'Deskripsi uji.',
            'deadline' => now()->addDays(2),
        ]);
    }

    protected function materi(User $guru, MataPelajaran $mapel, string $judul): Materi
    {
        $path = 'materi/'.str()->slug($judul).'.pdf';
        Storage::disk('local')->put($path, 'isi materi uji');

        return Materi::query()->create([
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'kelas' => '12-1',
            'jurusan' => $this->normalisasiJurusan('RPL'),
            'judul' => $judul,
            'deskripsi' => 'Deskripsi uji.',
            'tanggal' => now()->toDateString(),
            'file_path' => $path,
            'nama_file' => $judul.'.pdf',
            'mime_type' => 'application/pdf',
            'ekstensi' => 'pdf',
            'ukuran_bytes' => 14,
        ]);
    }

    protected function assertSemuaMapelMaster(TestResponse $response): void
    {
        $master = MataPelajaran::query()->orderBy('nama')->get(['id', 'nama']);

        $response->assertJsonCount($master->count(), 'data.mapel');

        foreach ($master as $index => $mapel) {
            $response
                ->assertJsonPath('data.mapel.'.$index.'.id', $mapel->id)
                ->assertJsonPath('data.mapel.'.$index.'.nama', $mapel->nama);
        }
    }

    protected function tetapkan(User $guru, array $penugasan): void
    {
        $snapshot = $this->actingAs($this->admin())
            ->getJson(route('dashboard.admin.data-guru.penugasan', ['user' => $guru]))
            ->assertOk()
            ->json('data.penugasan', []);

        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-guru.penugasan.update', ['user' => $guru]), [
                'base_assignments' => $snapshot,
                'assignments' => $penugasan,
                'confirm_deletions' => true,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }

    public function test_admin_dapat_melihat_daftar_penugasan_guru(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $matematika = $this->mapel('Matematika');
        $fisika = $this->mapel('Fisika');
        $kelas = $this->kelas('12-1', 'RPL');

        $response = $this->actingAs($admin)
            ->getJson(route('dashboard.admin.data-guru.penugasan', ['user' => $guru]))
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.guru.id', $guru->id)
            ->assertJsonPath('data.guru.nama', $guru->name)
            ->assertJsonStructure(['data' => ['mapel', 'kelas', 'penugasan']]);

        $this->assertSemuaMapelMaster($response);
        $this->assertTrue($matematika->exists);
        $this->assertTrue($fisika->exists);
        $this->assertTrue($kelas->exists);
    }

    public function test_dropdown_penugasan_berisi_semua_mapel_dari_master_data(): void
    {
        $guru = $this->guru();

        $response = $this->actingAs($this->admin())
            ->getJson(route('dashboard.admin.data-guru.penugasan', ['user' => $guru]))
            ->assertOk();

        $this->assertSemuaMapelMaster($response);
    }

    public function test_mata_pelajaran_profil_guru_dipetakan_ke_id_master_untuk_prefill(): void
    {
        $guru = $this->guru(['mata_pelajaran' => 'Fisika, Matematika, Nama Lama Tidak Valid']);
        $fisika = $this->mapel('Fisika');
        $matematika = $this->mapel('Matematika');

        $this->actingAs($this->admin())
            ->getJson(route('dashboard.admin.data-guru.penugasan', ['user' => $guru]))
            ->assertOk()
            ->assertJsonPath('data.guru.mapel_ids', [$fisika->id, $matematika->id])
            ->assertJsonPath('data.guru.mapel', 'Fisika, Matematika')
            ->assertJsonPath('data.guru.mapel_list', ['Fisika', 'Matematika']);
    }

    public function test_guru_tanpa_mapel_profil_mendapat_informasi_kosong_dan_tidak_dapat_memilih_mapel_di_modal(): void
    {
        $guru = $this->guru(['mata_pelajaran' => null]);
        $this->mapel('Matematika');

        $this->actingAs($this->admin())
            ->getJson(route('dashboard.admin.data-guru.penugasan', ['user' => $guru]))
            ->assertOk()
            ->assertJsonPath('data.guru.mapel_ids', [])
            ->assertJsonCount(1, 'data.mapel');

        $html = $this->actingAs($this->admin())
            ->get(route('dashboard.admin.data-guru.index'))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('data-penugasan-profil-mapel', $html);
        $this->assertStringContainsString('Mata pelajaran belum ditentukan pada profil guru', $html);
        $this->assertStringNotContainsString('data-group-mapel', $html);
    }

    public function test_penugasan_mendukung_beberapa_mapel_per_guru(): void
    {
        $guru = $this->guru(['mata_pelajaran' => 'Fisika, Matematika']);
        $fisika = $this->mapel('Fisika');
        $matematika = $this->mapel('Matematika');
        $kelas = $this->kelas('12-1', 'RPL');

        $response = $this->actingAs($this->admin())
            ->getJson(route('dashboard.admin.data-guru.penugasan', ['user' => $guru]))
            ->assertOk();

        $this->assertSemuaMapelMaster($response);

        $this->tetapkan($guru, [
            ['mata_pelajaran_id' => $fisika->id, 'kelas_ids' => [$kelas->id]],
            ['mata_pelajaran_id' => $matematika->id, 'kelas_ids' => [$kelas->id]],
        ]);

        $this->assertSame(2, PenugasanMengajar::query()->where('guru_id', $guru->id)->count());

        $this->assertDatabaseHas('penugasan_mengajar', [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $fisika->id,
            'kelas_id' => $kelas->id,
        ]);
        $this->assertDatabaseHas('penugasan_mengajar', [
                'guru_id' => $guru->id,
                'mata_pelajaran_id' => $matematika->id,
                'kelas_id' => $kelas->id,
        ]);
    }

    public function test_penugasan_menerima_mapel_yang_terdaftar_di_master_data(): void
    {
        $guru = $this->guru();
        $fisika = $this->mapel('Fisika');
        $kelas = $this->kelas('12-1', 'RPL');

        $snapshot = $this->actingAs($this->admin())->getJson(route('dashboard.admin.data-guru.penugasan', ['user' => $guru]))->assertOk()->json('data.penugasan', []);
        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-guru.penugasan.update', ['user' => $guru]), [
                'base_assignments' => $snapshot,
                'assignments' => [
                    ['mata_pelajaran_id' => $fisika->id, 'kelas_ids' => [$kelas->id]],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('penugasan_mengajar', [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $fisika->id,
            'kelas_id' => $kelas->id,
        ]);
    }

    public function test_dropdown_penugasan_tetap_menampilkan_semua_mapel_master(): void
    {
        $guru = $this->guru();

        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-guru.update', ['user' => $guru]), [
                'nis' => $guru->nip,
                'nama' => $guru->name,
                'email' => $guru->email,
                'mapel' => 'Fisika',
                'status' => User::STATUS_AKTIF,
            ])
            ->assertOk();

        $response = $this->actingAs($this->admin())
            ->getJson(route('dashboard.admin.data-guru.penugasan', ['user' => $guru]))
            ->assertOk();

        $this->assertSemuaMapelMaster($response);
    }

    public function test_penugasan_lama_tetap_dimuat_saat_mapel_data_guru_berubah(): void
    {
        $guru = $this->guru(['mata_pelajaran' => 'Fisika']);
        $fisika = $this->mapel('Fisika');
        $kelas = $this->kelas('12-1', 'RPL');

        $this->tetapkan($guru, [
            ['mata_pelajaran_id' => $fisika->id, 'kelas_ids' => [$kelas->id]],
        ]);

        $guru->update(['mata_pelajaran' => 'Matematika']);

        $response = $this->actingAs($this->admin())
            ->getJson(route('dashboard.admin.data-guru.penugasan', ['user' => $guru]))
            ->assertOk()
            ->assertJsonPath('data.penugasan.0.mata_pelajaran_id', $fisika->id)
            ->assertJsonPath('data.penugasan.0.nama', 'Fisika');

        $this->assertSemuaMapelMaster($response);
    }

    public function test_form_penugasan_menampilkan_mapel_terkunci_dan_hanya_memilih_rombel(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('dashboard.admin.data-guru.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('data-penugasan-tambah', $html);
        $this->assertStringNotContainsString('data-group-mapel', $html);
        $this->assertStringNotContainsString('data-group-mapel-search', $html);
        $this->assertStringContainsString('aria-readonly="true"', $html);
        $this->assertStringContainsString('Mata pelajaran terkunci:', $html);
        $this->assertStringContainsString('data-p-kelas-filter', $html);
        $this->assertStringContainsString('data-p-kelas-search', $html);
        $this->assertStringContainsString('data-penugasan-list', $html);
        $this->assertStringNotContainsString('data-penugasan-review', $html);
        $this->assertStringNotContainsString('Ringkasan perubahan', $html);
        $this->assertStringContainsString('freshGuru.mapel_ids', $html);
        $this->assertStringContainsString('data-penugasan-profil-mapel', $html);
        $this->assertStringContainsString('Mata pelajaran belum ditentukan pada profil guru.', $html);
    }

    public function test_pemilihan_kelas_guru_menggunakan_kartu_selectable(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('dashboard.admin.data-guru.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('Tahan Ctrl/Cmd', $html);
        $this->assertStringContainsString('data-p-kelas-wrap', $html);
        $this->assertStringContainsString('data-p-kelas-filter', $html);
        $this->assertStringContainsString('data-p-kelas-search', $html);
        $this->assertStringContainsString('data-p-kelas-selected', $html);
        $this->assertStringContainsString('data-p-kelas-count', $html);
        $this->assertStringContainsString('data-kelas-card', $html);
        $this->assertStringContainsString('max-h-48', $html);
        $this->assertStringContainsString('0 dipilih', $html);
    }

    public function test_halaman_admin_menampilkan_info_saat_data_guru_tanpa_mapel(): void
    {
        $this->actingAs($this->admin())
            ->get(route('dashboard.admin.data-guru.index'))
            ->assertOk()
            ->assertSee('data-penugasan-tanpa-mapel', false)
            ->assertSee('Mata pelajaran belum tersedia');
    }

    public function test_non_admin_tidak_bisa_mengakses_penugasan_guru(): void
    {
        $guru = $this->guru();
        $user = $this->guru();

        $this->actingAs($user)
            ->getJson(route('dashboard.admin.data-guru.penugasan', ['user' => $guru]))
            ->assertStatus(403);

        $this->actingAs($user)
            ->putJson(route('dashboard.admin.data-guru.penugasan.update', ['user' => $guru]), [
                'base_assignments' => [],
                'assignments' => [],
            ])
            ->assertStatus(403);
    }

    public function test_penugasan_hanya_untuk_akun_guru(): void
    {
        $siswa = $this->siswa();

        $this->actingAs($this->admin())
            ->getJson(route('dashboard.admin.data-guru.penugasan', ['user' => $siswa]))
            ->assertNotFound();

        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-guru.penugasan.update', ['user' => $siswa]), [
                'base_assignments' => [],
                'assignments' => [],
            ])
            ->assertNotFound();
    }

    public function test_admin_dapat_menyimpan_penugasan_baru(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $mapel = $this->mapel('Matematika');
        $kelas = $this->kelas('12-1', 'RPL');

        $this->actingAs($admin)
            ->putJson(route('dashboard.admin.data-guru.penugasan.update', ['user' => $guru]), [
                'base_assignments' => [],
                'assignments' => [
                    [
                        'mata_pelajaran_id' => $mapel->id,
                        'kelas_ids' => [$kelas->id],
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseHas('penugasan_mengajar', [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'kelas_id' => $kelas->id,
        ]);
        $this->assertTrue($guru->fresh()->penugasan_diatur);
    }

    public function test_validasi_menolak_mapel_atau_kelas_tidak_ditemukan(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();

        $this->actingAs($admin)
            ->putJson(route('dashboard.admin.data-guru.penugasan.update', ['user' => $guru]), [
                'base_assignments' => [],
                'assignments' => [
                    [
                        'mata_pelajaran_id' => 99999,
                        'kelas_ids' => [99999],
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['assignments.0.mata_pelajaran_id', 'assignments.0.kelas_ids.0']);
    }

    public function test_penugasan_duplikat_ditolak(): void
    {
        $admin = $this->admin();
        $guru = $this->guru();
        $mapel = $this->mapel('Matematika');
        $kelas = $this->kelas('12-1', 'RPL');

        $this->actingAs($admin)
            ->putJson(route('dashboard.admin.data-guru.penugasan.update', ['user' => $guru]), [
                'base_assignments' => [],
                'assignments' => [
                    ['mata_pelajaran_id' => $mapel->id, 'kelas_ids' => [$kelas->id]],
                    ['mata_pelajaran_id' => $mapel->id, 'kelas_ids' => [$kelas->id]],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('assignments');

        $this->assertSame(0, PenugasanMengajar::query()->where('guru_id', $guru->id)->count());
    }

    public function test_edit_penugasan_tidak_menghapus_data_akademik_lama(): void
    {
        Storage::fake('local');

        $guru = $this->guru(['mata_pelajaran' => 'Matematika, Fisika']);
        $mapelLama = $this->mapel('Matematika');
        $mapelBaru = $this->mapel('Fisika');
        $kelas = $this->kelas('12-1', 'RPL');
        $jadwal = $this->jadwal($guru, $mapelLama);
        $tugas = $this->tugas($guru, $mapelLama, 'Tugas Lama');
        $materi = $this->materi($guru, $mapelLama, 'Materi Lama');

        $this->tetapkan($guru, [
            ['mata_pelajaran_id' => $mapelLama->id, 'kelas_ids' => [$kelas->id]],
            ['mata_pelajaran_id' => $mapelBaru->id, 'kelas_ids' => [$kelas->id]],
        ]);

        $this->assertDatabaseHas('penugasan_mengajar', [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapelLama->id,
            'kelas_id' => $kelas->id,
        ]);
        $this->assertDatabaseHas('penugasan_mengajar', [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapelBaru->id,
            'kelas_id' => $kelas->id,
        ]);
        $this->assertDatabaseHas('jadwal', ['id' => $jadwal->id]);
        $this->assertDatabaseHas('tugas', ['id' => $tugas->id]);
        $this->assertDatabaseHas('materi', ['id' => $materi->id]);
    }

    public function test_form_guru_mengikuti_penugasan_admin(): void
    {
        $guru = $this->guru();
        $mapelDiampu = $this->mapel('Matematika');
        $mapelLain = $this->mapel('Fisika');
        $kelas = $this->kelas('12-1', 'RPL');
        $this->jadwal($guru, $mapelDiampu);
        $this->jadwal($guru, $mapelLain);

        $this->tetapkan($guru, [
            ['mata_pelajaran_id' => $mapelDiampu->id, 'kelas_ids' => [$kelas->id]],
        ]);
        $this->siswa();

        $html = $this->actingAs($guru)
            ->get(route('dashboard.guru.tugas-materi.index'))
            ->assertOk()
            ->assertDontSee('<select id="tugas-mapel"', false)
            ->getContent();
        $this->assertMatchesRegularExpression('/id="tugas-mapel-tampil"(?=[^>]*value="Matematika")(?=[^>]*disabled)(?=[^>]*tabindex="-1")(?=[^>]*cursor-not-allowed)(?=[^>]*select-none)/', $html);
        $this->assertMatchesRegularExpression('/<input type="hidden" id="tugas-mapel" name="mata_pelajaran_id" value="'.$mapelDiampu->id.'">/', $html);
        $this->assertDoesNotMatchRegularExpression('/<input type="hidden" id="tugas-mapel" name="mata_pelajaran_id" value="'.$mapelLain->id.'">/', $html);

        $html = $this->actingAs($guru)
            ->get(route('dashboard.guru.jadwal-pelajaran.index'))
            ->assertOk()
            ->assertDontSee('<select id="jadwal-mapel"', false)
            ->getContent();
        $this->assertStringContainsString('data-mapel-awal-nama="Matematika"', $html);
        $this->assertStringNotContainsString('id="jadwal-mapel-tampil"', $html);
        $this->assertStringNotContainsString('id="jadwal-mapel"', $html);
        $this->assertStringContainsString('data-buka-modal="0"', $html);

        $html = $this->actingAs($guru)
            ->get(route('dashboard.guru.input-nilai.index'))
            ->assertOk()
            ->assertDontSee('<select id="nilai-mapel"', false)
            ->getContent();
        $this->assertMatchesRegularExpression('/id="nilai-mapel-tampil"(?=[^>]*value="MTK · Matematika")(?=[^>]*disabled)(?=[^>]*tabindex="-1")(?=[^>]*cursor-not-allowed)(?=[^>]*select-none)/', $html);
        $this->assertMatchesRegularExpression('/<input type="hidden" id="nilai-mapel" name="mata_pelajaran_id" value="'.$mapelDiampu->id.'"[^>]*>/', $html);
        $this->assertDoesNotMatchRegularExpression('/<input type="hidden" id="nilai-mapel" name="mata_pelajaran_id" value="'.$mapelLain->id.'"[^>]*>/', $html);
    }

    public function test_penugasan_guru_diatur_tidak_menyembunyikan_guru_belum_diatur(): void
    {
        Storage::fake('local');

        $guruDiampu = $this->guru([
            'name' => 'Guru Matematika',
            'email' => 'guru.matematika@example.com',
            'nip' => '9002',
        ]);
        $guruLain = $this->guru([
            'name' => 'Guru Fisika',
            'email' => 'guru.fisika@example.com',
            'nip' => '9003',
            'mata_pelajaran' => 'Fisika',
        ]);
        $mapelDiampu = $this->mapel('Matematika');
        $mapelLain = $this->mapel('Fisika');
        $kelas = $this->kelas('12-1', 'RPL');
        $siswa = $this->siswa();
        $this->jadwal($guruDiampu, $mapelDiampu);
        $this->jadwal($guruLain, $mapelLain);
        $tugasDiampu = $this->tugas($guruDiampu, $mapelDiampu, 'Tugas Matematika');
        $tugasLain = $this->tugas($guruLain, $mapelLain, 'Tugas Fisika');
        $materiDiampu = $this->materi($guruDiampu, $mapelDiampu, 'Materi Matematika');
        $materiLain = $this->materi($guruLain, $mapelLain, 'Materi Fisika');

        $this->tetapkan($guruDiampu, [
            ['mata_pelajaran_id' => $mapelDiampu->id, 'kelas_ids' => [$kelas->id]],
        ]);
        $this->tetapkan($guruLain, []);

        $this->actingAs($siswa)
            ->get(route('dashboard.siswa.tugas-materi.index'))
            ->assertOk()
            ->assertSee('Tugas Matematika')
            ->assertSee('Tugas Fisika');

        $this->actingAs($siswa)
            ->get(route('dashboard.siswa.tugas-materi.index', ['tab' => 'materi']))
            ->assertOk()
            ->assertSee('Materi Matematika')
            ->assertSee('Materi Fisika');

        $this->actingAs($siswa)
            ->get(route('dashboard.siswa.jadwal-pelajaran.index'))
            ->assertOk()
            ->assertSee('Matematika')
            ->assertSee('Fisika');

        $this->actingAs($siswa)
            ->get(route('dashboard.siswa.tugas-materi.tugas.show', $tugasDiampu))
            ->assertOk();
        $this->actingAs($siswa)
            ->get(route('dashboard.siswa.tugas-materi.tugas.show', $tugasLain))
            ->assertOk();
        $this->actingAs($siswa)
            ->get(route('dashboard.siswa.tugas-materi.materi.show', $materiDiampu))
            ->assertOk();
        $this->actingAs($siswa)
            ->get(route('dashboard.siswa.tugas-materi.materi.show', $materiLain))
            ->assertOk();
    }

    public function test_beberapa_kelas_disimpan_tanpa_duplikat_dan_dimuat_ulang(): void
    {
        $guru = $this->guru(['mata_pelajaran' => 'Matematika, Fisika']);
        $matematika = $this->mapel('Matematika');
        $fisika = $this->mapel('Fisika');
        $kelasA = $this->kelas('12-1', 'RPL');
        $kelasB = $this->kelas('11-1', 'RPL');

        $this->tetapkan($guru, [
            [
                'mata_pelajaran_id' => $matematika->id,
                'kelas_ids' => [$kelasA->id, $kelasB->id],
            ],
            [
                'mata_pelajaran_id' => $fisika->id,
                'kelas_ids' => [$kelasB->id],
            ],
        ]);

        $this->assertSame(3, PenugasanMengajar::query()->where('guru_id', $guru->id)->count());

        $this->assertDatabaseHas('penugasan_mengajar', [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $fisika->id,
            'kelas_id' => $kelasB->id,
        ]);

        $response = $this->actingAs($this->admin())
            ->getJson(route('dashboard.admin.data-guru.penugasan', ['user' => $guru]))
            ->assertOk();
        $this->assertCount(2, $response->json('data.penugasan'));
        $bySubject = collect($response->json('data.penugasan'))->keyBy('mata_pelajaran_id');
        $this->assertEqualsCanonicalizing([$kelasA->id, $kelasB->id], $bySubject[$matematika->id]['kelas_ids']);
        $this->assertSame([$kelasB->id], $bySubject[$fisika->id]['kelas_ids']);
    }

    public function test_validasi_gagal_tidak_menghapus_penugasan_lama(): void
    {
        $guru = $this->guru();
        $mapel = $this->mapel('Matematika');
        $kelas = $this->kelas('12-1', 'RPL');

        $this->tetapkan($guru, [
            ['mata_pelajaran_id' => $mapel->id, 'kelas_ids' => [$kelas->id]],
        ]);

        $snapshot = $this->actingAs($this->admin())->getJson(route('dashboard.admin.data-guru.penugasan', ['user' => $guru]))->assertOk()->json('data.penugasan', []);
        $this->actingAs($this->admin())
            ->putJson(route('dashboard.admin.data-guru.penugasan.update', ['user' => $guru]), [
                'base_assignments' => $snapshot,
                'assignments' => [
                    ['mata_pelajaran_id' => 99999, 'kelas_ids' => [$kelas->id]],
                ],
            ])
            ->assertStatus(422);

        $this->assertSame(1, PenugasanMengajar::query()->where('guru_id', $guru->id)->count());

        $this->assertDatabaseHas('penugasan_mengajar', [
            'guru_id' => $guru->id,
            'mata_pelajaran_id' => $mapel->id,
            'kelas_id' => $kelas->id,
        ]);
    }

    public function test_penugasan_kosong_tetap_menyimpan_baris_guru_di_tabel_admin(): void
    {
        $guru = $this->guru();
        $mapel = $this->mapel('Matematika');
        $kelas = $this->kelas('12-1', 'RPL');

        $this->tetapkan($guru, [
            ['mata_pelajaran_id' => $mapel->id, 'kelas_ids' => [$kelas->id]],
        ]);
        $this->tetapkan($guru, []);

        $this->assertSame(0, PenugasanMengajar::query()->where('guru_id', $guru->id)->count());
        $this->assertFalse($guru->fresh()->penugasan_diatur);

        $this->actingAs($this->admin())
            ->get(route('dashboard.admin.data-guru.index'))
            ->assertOk()
            ->assertViewHas('guruData', function (array $data) use ($guru): bool {
                $baris = collect($data['guru'])->firstWhere('id', $guru->id);

                return $baris !== null
                    && $baris['mapel'] === null
                    && $baris['mapel_list'] === [];
            });
    }

    public function test_guru_belum_diatur_tetap_terlihat_di_siswa_setelah_guru_lain_diatur(): void
    {
        $guruDiatur = $this->guru([
            'name' => 'Guru Matematika',
            'email' => 'guru.matematika2@example.com',
            'nip' => '9101',
        ]);
        $guruLegacy = $this->guru([
            'name' => 'Guru Fisika Legacy',
            'email' => 'guru.fisika2@example.com',
            'nip' => '9102',
            'mata_pelajaran' => 'Fisika',
        ]);
        $matematika = $this->mapel('Matematika');
        $fisika = $this->mapel('Fisika');
        $kelas = $this->kelas('12-1', 'RPL');
        $siswa = $this->siswa();

        $this->tugas($guruDiatur, $matematika, 'Tugas Matematika Diatur');
        $this->tugas($guruLegacy, $fisika, 'Tugas Fisika Legacy');

        $this->tetapkan($guruDiatur, [
            ['mata_pelajaran_id' => $matematika->id, 'kelas_ids' => [$kelas->id]],
        ]);

        $this->actingAs($siswa)
            ->get(route('dashboard.siswa.tugas-materi.index'))
            ->assertOk()
            ->assertSee('Tugas Matematika Diatur')
            ->assertSee('Tugas Fisika Legacy');
    }

    public function test_penugasan_kosong_tetap_menampilkan_data_guru_belum_diatur(): void
    {
        $guru = $this->guru();
        $mapel = $this->mapel('Matematika');
        $kelas = $this->kelas('12-1', 'RPL');
        $siswa = $this->siswa();

        $this->tugas($guru, $mapel, 'Tugas Lama Guru Kosong');
        $this->tetapkan($guru, []);

        $this->actingAs($siswa)
            ->get(route('dashboard.siswa.tugas-materi.index'))
            ->assertOk()
            ->assertSee('Tugas Lama Guru Kosong');
    }

    public function test_tabel_data_guru_menampilkan_ringkasan_kelas_diampu(): void
    {
        $guru = $this->guru(['mata_pelajaran' => 'Matematika, Fisika']);
        $matematika = $this->mapel('Matematika');
        $kelasSatu = $this->kelas('12-1', 'RPL');
        $kelasDua = $this->kelas('12-2', 'RPL');
        $kelasTiga = $this->kelas('11-1', 'Teknik');

        $this->tetapkan($guru, [
            ['mata_pelajaran_id' => $matematika->id, 'kelas_ids' => [$kelasSatu->id, $kelasDua->id, $kelasTiga->id]],
        ]);

        $this->actingAs($this->admin())
            ->get(route('dashboard.admin.data-guru.index'))
            ->assertOk()
            ->assertSee('Kelas Diampu')
            ->assertSee('Lihat Detail Guru')
            ->assertViewHas('guruData', function (array $data) use ($guru): bool {
                $baris = collect($data['guru'])->firstWhere('id', $guru->id);
                $ids = collect($baris['kelas_diampu'] ?? [])->pluck('id')->all();

                return $baris !== null
                    && count($ids) === 3
                    && count(array_unique($ids)) === 3
                    && collect($baris['kelas_detail'])->pluck('nama')->sort()->values()->all() === ['Matematika'];
            });
    }

    public function test_popup_detail_kelas_diampu_menggunakan_data_penugasan_existing(): void
    {
        $guru = $this->guru(['mata_pelajaran' => 'Matematika, Fisika']);
        $matematika = $this->mapel('Matematika');
        $kelasSatu = $this->kelas('12-1', 'RPL');
        $kelasDua = $this->kelas('11-1', 'Teknik');

        $this->tetapkan($guru, [
            ['mata_pelajaran_id' => $matematika->id, 'kelas_ids' => [$kelasSatu->id, $kelasDua->id]],
        ]);

        $this->actingAs($this->admin())
            ->get(route('dashboard.admin.data-guru.index'))
            ->assertOk()
            ->assertSee('Detail Kelas yang Diampu')
            ->assertSee('data-kelas-detail-nama', false)
            ->assertSee('data-kelas-detail-nip', false)
            ->assertSee('data-kelas-detail-email', false)
            ->assertSee('data-kelas-detail-mapel', false)
            ->assertSee('data-kelas-detail-list', false)
            ->assertViewHas('guruData', function (array $data) use ($guru, $kelasSatu, $kelasDua): bool {
                $baris = collect($data['guru'])->firstWhere('id', $guru->id);
                $grup = collect($baris['kelas_detail'] ?? [])->keyBy('nama');

                return $baris !== null
                    && $baris['nama'] === $guru->name
                    && $baris['nip'] === $guru->nip
                    && $baris['email'] === $guru->email
                    && $grup->has('Matematika')
                    && ! $grup->has('Fisika')
                    && collect($grup->get('Matematika')['kelas'])->pluck('id')->all() === [$kelasSatu->id, $kelasDua->id];
            });
    }

    public function test_guru_tanpa_penugasan_tidak_memiliki_kelas_diampu(): void
    {
        $guru = $this->guru();

        $response = $this->actingAs($this->admin())
            ->get(route('dashboard.admin.data-guru.index'))
            ->assertOk();

        $response->assertSee('Belum ditugaskan')
            ->assertDontSee('ÃƒÂ¢Ã¢â€šÂ¬Ã¢â‚¬Â');
        $response->assertViewHas('guruData', function (array $data) use ($guru): bool {
                $baris = collect($data['guru'])->firstWhere('id', $guru->id);

                return $baris !== null
                    && $baris['kelas_diampu'] === []
                    && $baris['kelas_detail'] === [];
            });
    }
}
