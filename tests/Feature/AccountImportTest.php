<?php

namespace Tests\Feature;

use App\Models\Jurusan;
use App\Models\KelasRombel;
use App\Models\MataPelajaran;
use App\Models\Ruangan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class AccountImportTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        return User::factory()->create([
            'email' => 'administrator@example.com',
            'role' => 'admin',
            'must_change_password' => false,
        ]);
    }

    protected function import(array $files, ?object $actor = null)
    {
        $actor = $actor ?? $this->admin();

        return $this->actingAs($actor)
            ->withHeader('Accept', 'application/json')
            ->post(route('dashboard.admin.manajemen-akun.import'), $files);
    }

    protected function inspectImport(array $files, ?object $actor = null)
    {
        $actor = $actor ?? $this->admin();

        return $this->actingAs($actor)
            ->withHeader('Accept', 'application/json')
            ->post(route('dashboard.admin.manajemen-akun.import.inspect'), $files);
    }

    protected function spreadsheetUpload(array $rows, string $filename = 'data.xlsx', string $sheetTitle = 'Guru'): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->setTitle($sheetTitle);
        $spreadsheet->getActiveSheet()->fromArray($rows, null, 'A1');

        $path = sys_get_temp_dir().'/inspect-'.uniqid().'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_import_requires_admin(): void
    {
        $guru = User::factory()->create(['email' => 'guru@example.com', 'role' => 'guru', 'nip' => 'G001']);

        $this->actingAs($guru)
            ->post(route('dashboard.admin.manajemen-akun.import'), ['file' => UploadedFile::fake()->createWithContent('data.csv', 'x')])
            ->assertForbidden();
    }

    public function test_import_requires_file(): void
    {
        $this->import([])->assertStatus(422)->assertJsonPath('message', 'Pilih file terlebih dahulu.');
    }

    public function test_import_rejects_unsupported_format(): void
    {
        $response = $this->import(['file' => UploadedFile::fake()->createWithContent('data.pdf', 'x')])
            ->assertStatus(422);

        $this->assertStringContainsString('Format file tidak didukung', $response->json('message'));
    }

    public function test_import_rejects_unrecognized_header(): void
    {
        $csv = "Foo;Bar\n1;2\n";

        $response = $this->import(['file' => UploadedFile::fake()->createWithContent('data.csv', $csv)])
            ->assertStatus(422);

        $this->assertStringContainsString('Header file tidak dikenali', $response->json('message'));
    }

    public function test_import_guru_auto_detect_and_creates_account(): void
    {
        MataPelajaran::create(['kode' => 'MAT', 'nama' => 'Matematika']);
        Jurusan::create(['nama' => 'Rekayasa Perangkat Lunak', 'status' => 'aktif']);
        KelasRombel::create(['jurusan' => 'Rekayasa Perangkat Lunak', 'kelas' => '10-1']);

        $csv = "NIP;Nama;Email;Mata Pelajaran;Kelas yang Diampu;Status\n"
            ."198001;Ahmad Fauzi;ahmad@example.com;Matematika;10-1 - Rekayasa Perangkat Lunak;Aktif\n"
            ."198002;Budi Santoso;budi@example.com;Matematika;;Nonaktif\n";

        $response = $this->import(['file' => UploadedFile::fake()->createWithContent('guru.csv', $csv)]);

        $response->assertOk()
            ->assertJsonPath('data.type', 'guru')
            ->assertJsonPath('data.type_label', 'Guru')
            ->assertJsonPath('data.created', 2)
            ->assertJsonPath('data.skipped', 0)
            ->assertJsonPath('data.errors', 0);

        $guru = User::where('nip', '198001')->first();
        $this->assertNotNull($guru);
        $this->assertSame('guru', $guru->role);
        $this->assertSame('Ahmad Fauzi', $guru->name);
        $this->assertSame('ahmad@example.com', $guru->email);
        $this->assertSame('Matematika', $guru->mata_pelajaran);
        $this->assertTrue((bool) $guru->penugasan_diatur);
        $this->assertTrue($guru->must_change_password);
        $this->assertNotNull($guru->initial_password);
        $this->assertNotSame('', Crypt::decryptString($guru->initial_password));
        $this->assertDatabaseCount('penugasan_mengajar', 1);

        $guru2 = User::where('nip', '198002')->first();
        $this->assertNotNull($guru2);
        $this->assertSame('Nonaktif', $guru2->status);
        $this->assertFalse((bool) $guru2->penugasan_diatur);
    }

    public function test_import_guru_rejects_unknown_mapel_and_duplicate_nip(): void
    {
        MataPelajaran::create(['kode' => 'MAT', 'nama' => 'Matematika']);
        User::factory()->create(['role' => 'guru', 'nip' => '1001', 'email' => 'existing@example.com']);

        $csv = "NIP;Nama;Email;Mata Pelajaran;Kelas yang Diampu;Status\n"
            ."1001;Duplikat;duplikat@example.com;Matematika;;Aktif\n"
            ."1002;Mapel Asing;asing@example.com;Fisika Quantum;;Aktif\n";

        $response = $this->import(['file' => UploadedFile::fake()->createWithContent('guru.csv', $csv)])
            ->assertOk();

        $this->assertSame(0, $response->json('data.created'));
        $this->assertSame(2, $response->json('data.errors'));
        $this->assertStringContainsString('sudah terdaftar', collect($response->json('data.error_list'))->pluck('reason')->implode('|'));
        $this->assertStringContainsString('belum terdaftar', collect($response->json('data.error_list'))->pluck('reason')->implode('|'));
    }

    public function test_import_guru_handles_multiple_kelas_and_validates_kelas(): void
    {
        MataPelajaran::create(['kode' => 'MAT', 'nama' => 'Matematika']);
        Jurusan::create(['nama' => 'Rekayasa Perangkat Lunak', 'status' => 'aktif']);
        Jurusan::create(['nama' => 'Teknik Komputer Jaringan', 'status' => 'aktif']);
        KelasRombel::create(['jurusan' => 'Rekayasa Perangkat Lunak', 'kelas' => '10-1']);
        KelasRombel::create(['jurusan' => 'Teknik Komputer Jaringan', 'kelas' => '10-1']);
        KelasRombel::create(['jurusan' => 'Teknik Komputer Jaringan', 'kelas' => '11-1']);

        $csv = "NIP;Nama;Email;Mata Pelajaran;Kelas yang Diampu;Status\n"
            ."2001;Guru Multi;multi@example.com;Matematika;\"10-1 - Rekayasa Perangkat Lunak; 11-1 - Teknik Komputer Jaringan\";Aktif\n"
            ."2002;Guru Ambigu;ambigu@example.com;Matematika;10-1;Aktif\n"
            ."2003;Guru Tidak Ada;none@example.com;Matematika;12-1 - Rekayasa Perangkat Lunak;Aktif\n";

        $response = $this->import(['file' => UploadedFile::fake()->createWithContent('guru.csv', $csv)])->assertOk();

        $this->assertSame(0, $response->json('data.created'));
        $this->assertSame(2, $response->json('data.errors'));
        $this->assertDatabaseMissing('users', ['nip' => '2001']);
        $this->assertDatabaseMissing('users', ['nip' => '2002']);
        $this->assertDatabaseMissing('users', ['nip' => '2003']);
    }


    public function test_import_siswa_auto_detect_and_creates_account(): void
    {
        Jurusan::create(['nama' => 'RPL', 'status' => 'aktif']);
        KelasRombel::create(['jurusan' => 'RPL', 'kelas' => '12-1']);

        $csv = "NIS;Nama;Email;Kelas;Jurusan;Status\n"
            ."10001;Siti Aminah;;12 - 1;RPL;Aktif\n";

        $response = $this->import(['file' => UploadedFile::fake()->createWithContent('siswa.csv', $csv)])
            ->assertOk();

        $response->assertJsonPath('data.type', 'siswa')
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.errors', 0);

        $siswa = User::where('nis', '10001')->first();
        $this->assertNotNull($siswa);
        $this->assertSame('siswa', $siswa->role);
        $this->assertSame('Siti Aminah', $siswa->name);
        $this->assertSame('12-1', $siswa->kelas);
        $this->assertSame('RPL', $siswa->jurusan);
        $this->assertTrue($siswa->must_change_password);
        $this->assertNotSame('', Crypt::decryptString($siswa->initial_password));
    }

    public function test_import_siswa_validates_relations_format_and_duplicates(): void
    {
        Jurusan::create(['nama' => 'RPL', 'status' => 'aktif']);
        KelasRombel::create(['jurusan' => 'RPL', 'kelas' => '12-1']);

        $csv = "NIS;Nama;Email;Kelas;Jurusan\n"
            ."20001;Valid;;12-1;RPL\n"
            ."20001;Duplikat File;;12-1;RPL\n"
            ."20002;Kelas Invalid;;12A;RPL\n"
            ."20003;Kelas Belum Ada;;11-1;RPL\n"
            ."20004;Jurusan Invalid;;12-1;TKJ\n";

        $response = $this->import(['file' => UploadedFile::fake()->createWithContent('siswa.csv', $csv)])
            ->assertOk();

        $this->assertSame('siswa', $response->json('data.type'));
        $this->assertSame(1, $response->json('data.created'));
        $this->assertSame(1, $response->json('data.skipped'));
        $this->assertSame(3, $response->json('data.errors'));
        $this->assertDatabaseHas('users', ['nis' => '20001']);
        $this->assertDatabaseMissing('users', ['nis' => '20002']);
        $this->assertDatabaseMissing('users', ['nis' => '20003']);
        $this->assertDatabaseMissing('users', ['nis' => '20004']);
    }

    public function test_import_kelas_auto_detect_and_creates_record(): void
    {
        Jurusan::create(['nama' => 'RPL', 'status' => 'aktif']);
        User::factory()->create(['role' => 'guru', 'name' => 'Pak Wali', 'nip' => '9001', 'email' => 'wali@example.com']);

        $csv = "No;Kelas;Jurusan;Wali Kelas\n"
            ."1;10-1;RPL;Pak Wali\n"
            ."2;10-2;RPL;-\n";

        $response = $this->import(['file' => UploadedFile::fake()->createWithContent('kelas.csv', $csv)])
            ->assertOk();

        $response->assertJsonPath('data.type', 'kelas')->assertJsonPath('data.created', 2);
        $this->assertDatabaseHas('kelas', ['kelas' => '10-1', 'jurusan' => 'RPL']);
        $this->assertDatabaseHas('kelas', ['kelas' => '10-2', 'jurusan' => 'RPL', 'wali_kelas_id' => null]);
    }

    public function test_import_kelas_validates_jurusan_and_duplicate(): void
    {
        Jurusan::create(['nama' => 'RPL', 'status' => 'aktif']);
        KelasRombel::create(['jurusan' => 'RPL', 'kelas' => '10-1']);

        $csv = "Kelas;Jurusan\n10-1;RPL\n11-1;TKJ\n";

        $response = $this->import(['file' => UploadedFile::fake()->createWithContent('kelas.csv', $csv)])
            ->assertOk();

        $this->assertSame(0, $response->json('data.created'));
        $this->assertSame(1, $response->json('data.skipped'));
        $this->assertSame(1, $response->json('data.errors'));
    }

    public function test_import_jurusan_auto_detect_and_creates_record(): void
    {
        $csv = "No;Jurusan;Status\n1;Rekayasa Perangkat Lunak;Aktif\n2;Teknik Komputer Jaringan;nonaktif\n";

        $response = $this->import(['file' => UploadedFile::fake()->createWithContent('jurusan.csv', $csv)])
            ->assertOk();

        $response->assertJsonPath('data.type', 'jurusan')->assertJsonPath('data.created', 2);
        $this->assertDatabaseHas('jurusan', ['nama' => 'Rekayasa Perangkat Lunak', 'status' => 'aktif']);
        $this->assertDatabaseHas('jurusan', ['nama' => 'Teknik Komputer Jaringan', 'status' => 'nonaktif']);
    }

    public function test_import_jurusan_skips_duplicate(): void
    {
        Jurusan::create(['nama' => 'RPL', 'status' => 'aktif']);

        $csv = "Nama Jurusan;Status\nRPL;Aktif\n";

        $response = $this->import(['file' => UploadedFile::fake()->createWithContent('jurusan.csv', $csv)])
            ->assertOk();

        $this->assertSame(0, $response->json('data.created'));
        $this->assertSame(1, $response->json('data.skipped'));
    }

    public function test_import_mata_pelajaran_auto_detect_and_creates_record(): void
    {
        $csv = "Kode;Nama Mata Pelajaran\nMAT;Matematika\nBIN;Bahasa Indonesia\n";

        $response = $this->import(['file' => UploadedFile::fake()->createWithContent('mapel.csv', $csv)])
            ->assertOk();

        $response->assertJsonPath('data.type', 'mata_pelajaran')->assertJsonPath('data.created', 2);
        $this->assertDatabaseHas('mata_pelajaran', ['kode' => 'MAT', 'nama' => 'Matematika']);
        $this->assertDatabaseHas('mata_pelajaran', ['kode' => 'BIN', 'nama' => 'Bahasa Indonesia']);
    }

    public function test_import_mata_pelajaran_skips_duplicate_code_or_name(): void
    {
        MataPelajaran::create(['kode' => 'MAT', 'nama' => 'Matematika']);

        $csv = "Kode;Nama Mata Pelajaran\nMAT;Matematika Lanjut\nFIS;Matematika\n";

        $response = $this->import(['file' => UploadedFile::fake()->createWithContent('mapel.csv', $csv)])
            ->assertOk();

        $this->assertSame(0, $response->json('data.created'));
        $this->assertSame(2, $response->json('data.skipped'));
    }

    public function test_import_xlsx_guru_creates_accounts(): void
    {
        MataPelajaran::create(['kode' => 'MAT', 'nama' => 'Matematika']);

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['NIP', 'Nama', 'Email', 'Mata Pelajaran', 'Kelas yang Diampu', 'Status'],
            ['55501', 'Guru Xlsx', 'guru.xlsx@example.com', 'Matematika', '', 'Aktif'],
        ], null, 'A1');

        $path = sys_get_temp_dir().'/imp-'.uniqid().'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        $uploaded = new UploadedFile($path, 'guru.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $response = $this->import(['file' => $uploaded])->assertOk();

        $this->assertSame('guru', $response->json('data.type'));
        $this->assertSame(1, $response->json('data.created'));
        $this->assertDatabaseHas('users', ['nip' => '55501', 'role' => 'guru']);
    }

    public function test_import_guru_passwords_unique_in_batch_and_existing(): void
    {
        MataPelajaran::create(['kode' => 'MAT', 'nama' => 'Matematika']);

        User::factory()->create([
            'email' => 'lama@example.com',
            'role' => 'guru',
            'nip' => 'OLD1',
            'password' => 'Lama1234',
            'initial_password' => Crypt::encryptString('Lama1234'),
            'must_change_password' => true,
        ]);

        $csv = "NIP;Nama;Email;Mata Pelajaran;Kelas yang Diampu;Status\n"
            ."9001;Guru A;gurua@example.com;Matematika;;Aktif\n"
            ."9002;Guru B;gurub@example.com;Matematika;;Aktif\n"
            ."9003;Guru C;guruc@example.com;Matematika;;Aktif\n"
            ."9004;Guru D;gurud@example.com;Matematika;;Aktif\n";

        $this->import(['file' => UploadedFile::fake()->createWithContent('guru.csv', $csv)])->assertOk();

        $passwords = User::query()
            ->whereNotNull('initial_password')
            ->pluck('initial_password')
            ->map(fn (string $cipher) => Crypt::decryptString($cipher))
            ->all();

        $this->assertSame(count($passwords), count(array_unique($passwords)));
    }

    public function test_import_kelas_with_quoted_export_format(): void
    {
        Jurusan::create(['nama' => 'RPL', 'status' => 'aktif']);

        $csv = "Kelas;Jurusan\r\n=\"10-1\";RPL\r\n";

        $this->import(['file' => UploadedFile::fake()->createWithContent('kelas.csv', $csv)])
            ->assertOk();

        $this->assertDatabaseHas('kelas', ['kelas' => '10-1', 'jurusan' => 'RPL']);
    }

    public function test_inspect_xlsx_guru_reports_valid_worksheet(): void
    {
        MataPelajaran::create(['kode' => 'MAT', 'nama' => 'Matematika']);

        $uploaded = $this->spreadsheetUpload([
            ['NIP', 'Nama', 'Email', 'Mata Pelajaran', 'Kelas yang Diampu', 'Status'],
            ['55501', 'Guru Inspect', 'guru.inspect@example.com', 'Matematika', '', 'Aktif'],
        ]);

        $response = $this->inspectImport(['file' => $uploaded])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame('Guru', $response->json('data.worksheets.0.type_label'));
        $this->assertTrue($response->json('data.worksheets.0.processable'));
        $this->assertSame(1, $response->json('data.worksheets.0.valid_count'));
        $this->assertSame(1, $response->json('data.valid_rows'));
    }

    public function test_inspect_xlsx_reports_invalid_rows(): void
    {
        MataPelajaran::create(['kode' => 'MAT', 'nama' => 'Matematika']);

        $uploaded = $this->spreadsheetUpload([
            ['NIP', 'Nama', 'Email', 'Mata Pelajaran', 'Kelas yang Diampu', 'Status'],
            ['55502', 'Guru Tanpa Email', '', 'Matematika', '', 'Aktif'],
        ]);

        $response = $this->inspectImport(['file' => $uploaded])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame('invalid', $response->json('data.worksheets.0.status'));
        $this->assertSame(1, $response->json('data.worksheets.0.error_count'));
        $this->assertNotEmpty($response->json('data.worksheets.0.errors.0.reason'));
    }

    public function test_inspect_xlsx_reports_unrecognized_header(): void
    {
        $uploaded = $this->spreadsheetUpload([
            ['Foo', 'Bar'],
            ['1', '2'],
        ], 'salah-header.xlsx', 'Sheet1');

        $response = $this->inspectImport(['file' => $uploaded])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertFalse($response->json('data.worksheets.0.processable'));
        $this->assertSame(1, $response->json('data.worksheets.0.error_count'));
        $this->assertStringContainsString('Header tidak dikenali', (string) $response->json('data.worksheets.0.note'));
    }

    public function test_inspect_rejects_empty_file(): void
    {
        $response = $this->inspectImport([
            'file' => UploadedFile::fake()->createWithContent('kosong.csv', ''),
        ])->assertStatus(422);

        $this->assertStringContainsString('File kosong', (string) $response->json('message'));
    }

    public function test_inspect_rejects_corrupt_file(): void
    {
        $response = $this->inspectImport([
            'file' => UploadedFile::fake()->createWithContent('rusak.xlsx', "PK\x03\x04garbage"),
        ])->assertStatus(422);

        $this->assertStringContainsString('tidak dapat dibaca', (string) $response->json('message'));
    }

    public function test_import_and_inspect_ruangan_success_and_rejects_partial_invalid_rows(): void
    {
        $validFile = $this->spreadsheetUpload([
            ['Kode Ruangan', 'Status Ruangan'],
            ['E-201', 'Aktif'],
            ['R.102', 'Nonaktif'],
        ], 'ruangan-valid.xlsx', 'Data Ruangan');

        $this->inspectImport(['file' => $validFile])
            ->assertOk()
            ->assertJsonPath('data.worksheets.0.type', 'ruangan')
            ->assertJsonPath('data.worksheets.0.type_label', 'Data Ruangan')
            ->assertJsonPath('data.worksheets.0.processable', true)
            ->assertJsonPath('data.worksheets.0.valid_count', 2)
            ->assertJsonPath('data.worksheets.0.error_count', 0);

        $this->import(['file' => $validFile])
            ->assertOk()
            ->assertJsonPath('data.type', 'ruangan')
            ->assertJsonPath('data.created', 2)
            ->assertJsonPath('data.errors', 0);

        $this->assertDatabaseHas('ruangan', ['kode' => 'E-201', 'status' => 'Aktif']);
        $this->assertDatabaseHas('ruangan', ['kode' => 'R.102', 'status' => 'Nonaktif']);

        // Import yang mengandung 1 baris valid + 1 baris gagal harus membatalkan seluruh import (tidak ada simpan parsial).
        $invalidFile = $this->spreadsheetUpload([
            ['Kode Ruangan', 'Status Ruangan'],
            ['R.103', 'Aktif'],
            ['R.104', 'StatusSalah'],
            ['E-201', 'Aktif'],
        ], 'ruangan-invalid.xlsx', 'Data Ruangan');

        $this->import(['file' => $invalidFile])
            ->assertOk()
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.errors', 2);

        $this->assertDatabaseMissing('ruangan', ['kode' => 'R.103']);
        $this->assertSame(2, Ruangan::query()->count());
    }
}
