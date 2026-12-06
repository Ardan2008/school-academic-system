<?php

namespace Tests\Feature;

use App\Models\KelasRombel;
use App\Models\MataPelajaran;
use App\Models\PenugasanMengajar;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuruPenugasanDeltaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $guru;
    private User $guruLain;
    private MataPelajaran $mapelSatu;
    private MataPelajaran $mapelDua;
    private KelasRombel $kelasSatu;
    private KelasRombel $kelasDua;
    private KelasRombel $kelasTiga;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        $this->admin = User::query()->create([
            'name' => 'Admin Uji', 'email' => 'admin.delta@example.test',
            'password' => 'password', 'role' => 'admin', 'status' => User::STATUS_AKTIF,
            'must_change_password' => false,
        ]);
        $this->guru = $this->buatGuru('Guru Delta');
        $this->guruLain = $this->buatGuru('Guru Lain');
        $this->mapelSatu = MataPelajaran::query()->create(['nama' => 'Matematika', 'kode' => 'MAT']);
        $this->mapelDua = MataPelajaran::query()->create(['nama' => 'Fisika', 'kode' => 'FIS']);
        $this->kelasSatu = KelasRombel::query()->create(['jurusan' => 'RPL', 'kelas' => '10-1']);
        $this->kelasDua = KelasRombel::query()->create(['jurusan' => 'RPL', 'kelas' => '11-1']);
        $this->kelasTiga = KelasRombel::query()->create(['jurusan' => 'TKJ', 'kelas' => '10-1']);
    }

    private function buatGuru(string $nama): User
    {
        static $number = 0;
        $number++;

        return User::query()->create([
            'name' => $nama, 'email' => 'guru'.$number.'.delta@example.test',
            'password' => 'password', 'role' => 'guru', 'nip' => 'D'.$number,
            'status' => User::STATUS_AKTIF, 'must_change_password' => false,
            'penugasan_diatur' => false,
        ]);
    }

    private function grup(int $mapelId, int ...$kelasIds): array
    {
        return ['mata_pelajaran_id' => $mapelId, 'kelas_ids' => $kelasIds];
    }

    private function pasangan(): array
    {
        return PenugasanMengajar::query()->where('guru_id', $this->guru->id)
            ->orderBy('mata_pelajaran_id')->orderBy('kelas_id')
            ->get(['mata_pelajaran_id', 'kelas_id'])
            ->map(fn ($row) => [(int) $row->mata_pelajaran_id, (int) $row->kelas_id])->all();
    }

    private function simpan(array $base, array $desired, bool $confirmDeletes = false)
    {
        return $this->simpanSebagai($this->admin, $base, $desired, $confirmDeletes);
    }

    private function simpanSebagai(User $admin, array $base, array $desired, bool $confirmDeletes = false)
    {
        $payload = ['base_assignments' => $base, 'assignments' => $desired];
        if ($confirmDeletes) $payload['confirm_deletions'] = true;

        return $this->actingAs($admin)->putJson(
            route('dashboard.admin.data-guru.penugasan.update', ['user' => $this->guru]),
            $payload
        );
    }

    public function test_menambah_mapel_kedua_dan_rombel_tanpa_menghapus_penugasan_lama(): void
    {
        $base = [$this->grup($this->mapelSatu->id, $this->kelasSatu->id)];
        $this->simpan([], $base)->assertOk();

        $desired = [
            $this->grup($this->mapelSatu->id, $this->kelasSatu->id, $this->kelasDua->id),
            $this->grup($this->mapelDua->id, $this->kelasTiga->id),
        ];
        $this->simpan($base, $desired)->assertOk();

        $this->assertSame([
            [$this->mapelSatu->id, $this->kelasSatu->id],
            [$this->mapelSatu->id, $this->kelasDua->id],
            [$this->mapelDua->id, $this->kelasTiga->id],
        ], $this->pasangan());
    }

    public function test_menghapus_satu_pasangan_saja_dengan_konfirmasi_eksplisit(): void
    {
        $base = [
            $this->grup($this->mapelSatu->id, $this->kelasSatu->id, $this->kelasDua->id),
            $this->grup($this->mapelDua->id, $this->kelasTiga->id),
        ];
        $this->simpan([], $base)->assertOk();
        $desired = [
            $this->grup($this->mapelSatu->id, $this->kelasDua->id),
            $this->grup($this->mapelDua->id, $this->kelasTiga->id),
        ];

        $this->simpan($base, $desired)->assertUnprocessable();
        $this->assertCount(3, $this->pasangan());
        $this->simpan($base, $desired, true)->assertOk();
        $this->assertSame([
            [$this->mapelSatu->id, $this->kelasDua->id],
            [$this->mapelDua->id, $this->kelasTiga->id],
        ], $this->pasangan());
    }

    public function test_mengubah_rombel_satu_mapel_tidak_mengubah_mapel_lain(): void
    {
        $base = [
            $this->grup($this->mapelSatu->id, $this->kelasSatu->id),
            $this->grup($this->mapelDua->id, $this->kelasTiga->id),
        ];
        $this->simpan([], $base)->assertOk();

        $desired = [
            $this->grup($this->mapelSatu->id, $this->kelasDua->id),
            $this->grup($this->mapelDua->id, $this->kelasTiga->id),
        ];
        $this->simpan($base, $desired, true)->assertOk();

        $this->assertSame([
            [$this->mapelSatu->id, $this->kelasDua->id],
            [$this->mapelDua->id, $this->kelasTiga->id],
        ], $this->pasangan());
    }

    public function test_tanpa_perubahan_dan_kosong_tanpa_konfirmasi_tidak_menghapus_data(): void
    {
        $base = [$this->grup($this->mapelSatu->id, $this->kelasSatu->id)];
        $this->simpan([], $base)->assertOk();
        $this->simpan($base, $base)->assertOk();
        $this->simpan($base, [])->assertUnprocessable();
        $this->assertSame([[$this->mapelSatu->id, $this->kelasSatu->id]], $this->pasangan());
    }

    public function test_menolak_grup_mapel_atau_pasangan_duplikat_dan_id_tidak_valid(): void
    {
        $group = $this->grup($this->mapelSatu->id, $this->kelasSatu->id);
        $this->simpan([], [$group, $group])->assertUnprocessable();
        $this->simpan([], [$this->grup($this->mapelSatu->id, $this->kelasSatu->id, $this->kelasSatu->id)])->assertUnprocessable();
        $this->simpan([], [$this->grup(99999, $this->kelasSatu->id)])->assertUnprocessable();
        $this->simpan([], [$this->grup($this->mapelSatu->id, 99999)])->assertUnprocessable();
        $this->assertSame([], $this->pasangan());
    }

    public function test_admin_kedua_dengan_snapshot_usang_ditolak_dan_guru_lain_tetap(): void
    {
        $adminKedua = User::query()->create([
            'name' => 'Admin Kedua', 'email' => 'admin.kedua@example.test',
            'password' => 'password', 'role' => 'admin', 'status' => User::STATUS_AKTIF,
            'must_change_password' => false,
        ]);
        $foreignPair = PenugasanMengajar::query()->create([
            'guru_id' => $this->guruLain->id, 'mata_pelajaran_id' => $this->mapelDua->id,
            'kelas_id' => $this->kelasDua->id,
        ]);
        $base = [];
        $this->simpanSebagai($this->admin, $base, [$this->grup($this->mapelSatu->id, $this->kelasSatu->id)])->assertOk();
        $this->simpanSebagai($adminKedua, $base, [$this->grup($this->mapelDua->id, $this->kelasTiga->id)])
            ->assertStatus(409)->assertJsonPath('message', 'Penugasan berubah sejak editor dibuka. Muat ulang sebelum menyimpan agar perubahan terbaru tidak tertimpa.');
        $this->assertDatabaseHas('penugasan_mengajar', ['id' => $foreignPair->id]);
        $this->assertSame([[$this->mapelSatu->id, $this->kelasSatu->id]], $this->pasangan());
    }

    public function test_perubahan_profil_guru_tidak_menyentuh_penugasan(): void
    {
        $group = $this->grup($this->mapelSatu->id, $this->kelasSatu->id);
        $this->simpan([], [$group])->assertOk();

        $this->actingAs($this->admin)->putJson(
            route('dashboard.admin.data-guru.update', ['user' => $this->guru]),
            [
                'nis' => $this->guru->nip,
                'nama' => 'Nama Guru Diperbarui',
                'email' => $this->guru->email,
                'mapel' => '',
                'status' => User::STATUS_AKTIF,
            ]
        )->assertOk();

        $this->assertSame([[$this->mapelSatu->id, $this->kelasSatu->id]], $this->pasangan());
    }

    public function test_payload_lama_ditolak_tanpa_memilih_elemen_pertama(): void
    {
        $this->actingAs($this->admin)->putJson(
            route('dashboard.admin.data-guru.penugasan.update', ['user' => $this->guru]),
            ['penugasan' => [
                $this->grup($this->mapelSatu->id, $this->kelasSatu->id),
                $this->grup($this->mapelDua->id, $this->kelasTiga->id),
            ]]
        )->assertUnprocessable()->assertJsonValidationErrors('assignments');

        $this->assertSame([], $this->pasangan());
    }

    public function test_penugasan_baru_hanya_dapat_diberikan_kepada_guru_aktif(): void
    {
        $this->guru->update(['status' => User::STATUS_NONAKTIF]);

        $this->simpan([], [$this->grup($this->mapelSatu->id, $this->kelasSatu->id)])
            ->assertUnprocessable()->assertJsonValidationErrors('assignments');
        $this->assertSame([], $this->pasangan());
    }

    public function test_kegagalan_setelah_perubahan_penugasan_membatalkan_seluruh_transaksi(): void
    {
        $base = [$this->grup($this->mapelSatu->id, $this->kelasSatu->id)];
        $this->simpan([], $base)->assertOk();
        User::updating(function (User $user): void {
            if ($user->isDirty('mata_pelajaran')) throw new \RuntimeException('Injected save failure');
        });

        try {
            $this->simpan($base, [$this->grup($this->mapelDua->id, $this->kelasTiga->id)], true)->assertServerError();
        } finally {
            User::flushEventListeners();
        }

        $this->assertSame([[$this->mapelSatu->id, $this->kelasSatu->id]], $this->pasangan());
    }

    public function test_endpoint_mengembalikan_semua_grup_mapel_untuk_editor(): void
    {
        $groups = [
            $this->grup($this->mapelSatu->id, $this->kelasSatu->id),
            $this->grup($this->mapelDua->id, $this->kelasTiga->id),
        ];
        $this->simpan([], $groups)->assertOk();
        $this->assertDatabaseCount('penugasan_mengajar', 2);

        $response = $this->actingAs($this->admin)->getJson(route('dashboard.admin.data-guru.penugasan', ['user' => $this->guru]))->assertOk();
        $this->assertCount(2, $response->json('data.penugasan'));
        $this->assertEqualsCanonicalizing(
            [$this->mapelSatu->id, $this->mapelDua->id],
            collect($response->json('data.penugasan'))->pluck('mata_pelajaran_id')->all()
        );
    }

    public function test_editor_admin_mengunci_mapel_dan_mempertahankan_kontrol_rombel(): void
    {
        $html = $this->actingAs($this->admin)
            ->get(route('dashboard.admin.data-guru.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('data-penugasan-tambah', $html);
        $this->assertStringNotContainsString('data-penugasan-review', $html);
        $this->assertStringNotContainsString('data-group-mapel-search', $html);
        $this->assertStringContainsString('aria-readonly="true"', $html);
        $this->assertStringContainsString('Mata pelajaran terkunci:', $html);
        $this->assertStringContainsString('data-p-kelas-filter', $html);
        $this->assertStringContainsString('data-p-kelas-search', $html);
        $this->assertStringNotContainsString('data-guru-penugasan-section', $html);
    }

    public function test_tambah_guru_dan_penugasan_disimpan_dalam_satu_proses(): void
    {
        $response = $this->actingAs($this->admin)->postJson(route('dashboard.admin.data-guru.store'), [
            'nis' => 'NEW-1', 'nama' => 'Guru Baru', 'email' => 'guru.baru@example.test',
            'status' => 'Aktif', 'password' => '', 'mapel_ids' => [$this->mapelSatu->id],
            'base_assignments' => [],
            'assignments' => [$this->grup($this->mapelSatu->id, $this->kelasSatu->id, $this->kelasDua->id)],
        ])->assertOk()->assertJsonPath('data.guru.penugasan_ada', true);

        $guruId = (int) $response->json('data.guru.id');
        $this->assertDatabaseCount('penugasan_mengajar', 2);
        $this->assertDatabaseHas('users', ['id' => $guruId, 'penugasan_diatur' => true]);
        $this->assertDatabaseHas('penugasan_mengajar', ['guru_id' => $guruId, 'mata_pelajaran_id' => $this->mapelSatu->id, 'kelas_id' => $this->kelasDua->id]);
    }

    public function test_tambah_guru_tanpa_rombel_tidak_membuat_penugasan_resmi(): void
    {
        $response = $this->actingAs($this->admin)->postJson(route('dashboard.admin.data-guru.store'), [
            'nis' => 'NEW-2', 'nama' => 'Guru Rekomendasi', 'email' => 'rekomendasi@example.test',
            'status' => 'Aktif', 'password' => '', 'mapel_ids' => [$this->mapelSatu->id],
            'base_assignments' => [], 'assignments' => [],
        ])->assertOk()->assertJsonPath('data.guru.penugasan_ada', false);

        $guruId = (int) $response->json('data.guru.id');
        $this->assertDatabaseHas('users', ['id' => $guruId, 'penugasan_diatur' => false, 'mata_pelajaran' => 'Matematika']);
        $this->assertDatabaseMissing('penugasan_mengajar', ['guru_id' => $guruId]);
    }

    public function test_edit_guru_menyinkronkan_hanya_penugasan_guru_tersebut(): void
    {
        $before = [$this->grup($this->mapelSatu->id, $this->kelasSatu->id)];
        $this->simpan([], $before)->assertOk();
        PenugasanMengajar::query()->create(['guru_id' => $this->guruLain->id, 'mata_pelajaran_id' => $this->mapelDua->id, 'kelas_id' => $this->kelasTiga->id]);
        $this->guruLain->forceFill(['penugasan_diatur' => true])->save();

        $this->actingAs($this->admin)->putJson(route('dashboard.admin.data-guru.update', ['user' => $this->guru]), [
            'nis' => $this->guru->nip, 'nama' => $this->guru->name, 'email' => $this->guru->email,
            'status' => 'Aktif', 'password' => '', 'mapel_ids' => [$this->mapelSatu->id, $this->mapelDua->id],
            'base_assignments' => $before,
            'assignments' => [$this->grup($this->mapelSatu->id, $this->kelasDua->id)],
            'confirm_deletions' => true,
        ])->assertOk()->assertJsonPath('data.guru.penugasan_ada', true);

        $this->assertDatabaseHas('penugasan_mengajar', ['guru_id' => $this->guru->id, 'kelas_id' => $this->kelasDua->id]);
        $this->assertDatabaseMissing('penugasan_mengajar', ['guru_id' => $this->guru->id, 'kelas_id' => $this->kelasSatu->id]);
        $this->assertDatabaseHas('penugasan_mengajar', ['guru_id' => $this->guruLain->id, 'mata_pelajaran_id' => $this->mapelDua->id, 'kelas_id' => $this->kelasTiga->id]);
    }
}
