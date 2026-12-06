<?php

namespace App\Services;

use App\Models\Jurusan;
use App\Models\KelasRombel;
use App\Models\MataPelajaran;
use App\Models\PenugasanMengajar;
use App\Models\Ruangan;
use App\Models\User;
use App\Support\Credentials;
use App\Support\Kelas;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

class AccountImportService
{
    public const MAX_ROWS = 5000;

    /** @var array<string, list<string>> */
    protected const HEADER_ALIASES = [
        'nip' => ['nip', 'nomor induk pegawai', 'no nip', 'nip guru'],
        'nis' => ['nis', 'nisn', 'nomor induk siswa', 'nomor induk siswa nasional', 'no nis', 'no nisn'],
        'nama' => ['nama', 'name', 'nama lengkap', 'nama_lengkap', 'full name', 'nama pegawai', 'peserta didik', 'peserta', 'nama siswa', 'nama guru'],
        'email' => ['email', 'surel', 'alamat email', 'alamat_email', 'e-mail', 'mail'],
        'kelas' => ['kelas', 'class', 'kelas/rombel', 'rombel', 'rombongan', 'tingkat', 'nama kelas'],
        'jurusan' => ['jurusan', 'program keahlian', 'paket keahlian', 'kompetensi keahlian', 'nama jurusan'],
        'mata_pelajaran' => ['mata pelajaran', 'mapel', 'pelajaran', 'nama mata pelajaran', 'nama mapel'],
        'kode' => ['kode', 'kode mapel', 'kode mata pelajaran', 'kode pelajaran'],
        'kode_ruangan' => ['kode ruangan', 'kode_ruangan', 'kode ruang', 'ruangan', 'room code'],
        'status' => ['status', 'status ruangan', 'status_ruangan', 'keaktifan', 'kondisi'],
        'wali_kelas' => ['wali kelas', 'wali_kelas', 'wali', 'nama wali kelas'],
        'kelas_diampu' => ['kelas yang diampu', 'kelas diampu', 'kelas ampuh', 'kelas diajar', 'kelas mengajar'],
    ];

    /**
     * Deteksi worksheet yang bisa diimpor dari satu workbook.
     *
     * @return array{file_name:string, worksheets:array<int,array<string,mixed>>, total_rows:int, valid_rows:int, error_rows:int}
     */
    public function inspect(string $path, string $extension, string $originalName = ''): array
    {
        $extension = strtolower($extension);
        if (! in_array($extension, ['xlsx', 'xls'], true)) {
            // CSV/TXT dianggap satu worksheet generik agar alur lama tetap aman.
            $result = $this->import($path, $extension);
            $label = $result['type_label'] ?? 'Data';
            return [
                'file_name' => $originalName !== '' ? $originalName : basename($path),
                'worksheets' => [[
                    'name' => $label,
                    'type' => $result['type'] ?? null,
                    'type_label' => $label,
                    'processable' => true,
                    'selected_default' => true,
                    'row_count' => count($result['created']) + count($result['skipped']) + count($result['errors']),
                    'valid_count' => count($result['created']) + count($result['skipped']),
                    'error_count' => count($result['errors']),
                    'errors' => array_slice($result['errors'], 0, 100),
                    'status' => count($result['errors']) === 0 ? 'valid' : 'invalid',
                    'note' => null,
                ]],
                'total_rows' => count($result['created']) + count($result['skipped']) + count($result['errors']),
                'valid_rows' => count($result['created']) + count($result['skipped']),
                'error_rows' => count($result['errors']),
            ];
        }

        $sheets = $this->readExcelSheets($path);
        if ($sheets === []) {
            throw new \RuntimeException('File kosong atau tidak dapat dibaca.');
        }

        $worksheets = [];
        foreach ($sheets as $sheetName => $rows) {
            $worksheets[] = $this->inspectWorksheet((string) $sheetName, is_array($rows) ? $rows : []);
        }

        return [
            'file_name' => $originalName !== '' ? $originalName : basename($path),
            'worksheets' => $worksheets,
            'total_rows' => array_sum(array_column($worksheets, 'row_count')),
            'valid_rows' => array_sum(array_column($worksheets, 'valid_count')),
            'error_rows' => array_sum(array_column($worksheets, 'error_count')),
        ];
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array<string, mixed>
     */
    protected function inspectWorksheet(string $sheetName, array $rows): array
    {
        $normalizedName = $this->cleanToken($sheetName);
        if ($normalizedName === 'petunjuk') {
            return [
                'name' => $sheetName,
                'type' => 'petunjuk',
                'type_label' => 'Petunjuk',
                'processable' => false,
                'selected_default' => false,
                'row_count' => 0,
                'valid_count' => 0,
                'error_count' => 0,
                'errors' => [],
                'status' => 'panduan',
                'note' => 'Worksheet panduan, tidak diproses.',
            ];
        }

        $rows = $this->trimTrailingEmptyRows($rows);
        if ($rows === []) {
            return $this->worksheetIssue($sheetName, 'Worksheet kosong atau tidak dapat dibaca.');
        }

        $headers = array_map(fn ($cell) => $this->cell($cell), $rows[0] ?? []);
        $headerMap = $this->buildHeaderMap($headers);
        if ($headerMap === null) {
            return $this->worksheetIssue($sheetName, 'Header tidak dikenali atau struktur kolom tidak sesuai template.');
        }

        $type = $this->detectType($headerMap);
        if ($type === null) {
            return $this->worksheetIssue($sheetName, 'Jenis worksheet tidak dikenali atau kolom wajib tidak lengkap.');
        }

        try {
            if ($type === 'guru') {
                $this->validateGuruHeaders($headers, $headerMap);
            }
        } catch (\RuntimeException $e) {
            return $this->worksheetIssue($sheetName, $e->getMessage(), $type);
        }

        $dataRows = array_slice($rows, 1);
        $truncated = false;
        if (count($dataRows) > self::MAX_ROWS) {
            $truncated = true;
            $dataRows = array_slice($dataRows, 0, self::MAX_ROWS);
        }

        $seen = [];
        $valid = 0;
        $errors = [];
        foreach ($dataRows as $index => $raw) {
            if ($this->isBlankRow($raw)) {
                continue;
            }
            $rowNumber = $index + 2;
            $result = $this->validateRowByType($type, $raw, $headerMap, $seen);
            $status = $result['status'] ?? 'error';
            unset($result['status']);
            if ($status === 'valid' || $status === 'created' || $status === 'skipped') {
                // skipped karena duplikat DB/file tetap dianggap masalah data saat preview import aman.
                if ($status === 'skipped') {
                    $errors[] = array_merge(['row' => $rowNumber], $result);
                } else {
                    $valid++;
                }
            } else {
                $errors[] = array_merge(['row' => $rowNumber], $result);
            }
        }

        $typeLabel = $this->typeLabel($type);
        $note = $truncated ? 'Hanya '.self::MAX_ROWS.' baris pertama yang diperiksa.' : null;

        return [
            'name' => $sheetName,
            'type' => $type,
            'type_label' => $typeLabel,
            'processable' => in_array($type, ['guru', 'siswa', 'kelas', 'jurusan', 'mata_pelajaran', 'ruangan'], true),
            'selected_default' => true,
            'row_count' => $valid + count($errors),
            'valid_count' => $valid,
            'error_count' => count($errors),
            'errors' => array_slice($errors, 0, 100),
            'status' => count($errors) === 0 ? 'valid' : 'invalid',
            'note' => $note,
        ];
    }

    /**
     * @param  array<int, mixed>  $raw
     * @param  array<string, int>  $headerMap
     * @param  array<string, true>  $seen
     * @return array{status:string, reason?:string, ...}
     */
    protected function validateRowByType(string $type, array $raw, array $headerMap, array &$seen): array
    {
        return match ($type) {
            'guru' => $this->validateGuruRow($raw, $headerMap, $seen),
            'siswa' => $this->validateSiswaRow($raw, $headerMap, $seen),
            'kelas' => $this->validateKelasRow($raw, $headerMap, $seen),
            'jurusan' => $this->validateJurusanRow($raw, $headerMap, $seen),
            'mata_pelajaran' => $this->validateMapelRow($raw, $headerMap, $seen),
            'ruangan' => $this->validateRuanganRow($raw, $headerMap, $seen),
            default => ['status' => 'error', 'reason' => 'Jenis worksheet tidak didukung.'],
        };
    }

    protected function worksheetIssue(string $sheetName, string $reason, ?string $type = null): array
    {
        return [
            'name' => $sheetName,
            'type' => $type,
            'type_label' => $type ? $this->typeLabel($type) : $sheetName,
            'processable' => false,
            'selected_default' => false,
            'row_count' => 0,
            'valid_count' => 0,
            'error_count' => 1,
            'errors' => [['row' => 1, 'reason' => $reason]],
            'status' => 'invalid',
            'note' => $reason,
        ];
    }

    protected function typeLabel(string $type): string
    {
        return match ($type) {
            'guru' => 'Guru',
            'siswa' => 'Siswa',
            'kelas' => 'Kelas',
            'jurusan' => 'Jurusan',
            'mata_pelajaran' => 'Mata Pelajaran',
            'ruangan' => 'Data Ruangan',
            default => $type,
        };
    }

    public function import(string $path, string $extension, ?array $selectedWorksheetNames = null): array
    {
        $extension = strtolower($extension);
        if (in_array($extension, ['xlsx', 'xls'], true)) {
            $sheets = $this->readExcelSheets($path);
            if ($sheets === []) {
                throw new \RuntimeException('File kosong atau tidak dapat dibaca.');
            }

            $selected = $selectedWorksheetNames;
            if ($selected === null) {
                $selected = array_keys($sheets);
            }
            $selected = array_values(array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : '', $selected), fn ($v) => $v !== ''));
            if ($selected === []) {
                throw new \RuntimeException('Pilih minimal satu worksheet untuk diimpor.');
            }

            $sheetMap = [];
            foreach ($sheets as $name => $rows) {
                $sheetMap[(string) $name] = is_array($rows) ? $rows : [];
            }

            $processable = [];
            foreach ($selected as $name) {
                if (! array_key_exists($name, $sheetMap)) {
                    throw new \RuntimeException("Worksheet \"{$name}\" tidak ditemukan di file.");
                }
                $inspection = $this->inspectWorksheet($name, $sheetMap[$name]);
                if (($inspection['type'] ?? null) === 'petunjuk') {
                    continue;
                }
                if (! ($inspection['processable'] ?? false)) {
                    throw new \RuntimeException("Worksheet \"{$name}\" tidak dapat diproses. {$inspection['note']}");
                }
                if (($inspection['error_count'] ?? 0) > 0) {
                    throw new \RuntimeException("Worksheet \"{$name}\" memiliki data bermasalah. Perbaiki data sebelum import.");
                }
                $processable[] = ['name' => $name, 'type' => $inspection['type'], 'type_label' => $inspection['type_label'], 'rows' => $sheetMap[$name]];
            }

            if ($processable === []) {
                throw new \RuntimeException('Tidak ada worksheet data yang dipilih untuk diimpor.');
            }

            $ordered = $this->orderWorksheetsByDependency($processable);
            $created = []; $skipped = []; $errors = []; $processed = [];
            foreach ($ordered as $sheet) {
                $result = $this->importRows($sheet['rows'], $sheet['type']);
                $created = array_merge($created, array_map(fn ($r) => $r + ['worksheet' => $sheet['name']], $result['created']));
                $skipped = array_merge($skipped, array_map(fn ($r) => $r + ['worksheet' => $sheet['name']], $result['skipped']));
                $errors = array_merge($errors, array_map(fn ($r) => $r + ['worksheet' => $sheet['name']], $result['errors']));
                $processed[] = ['name' => $sheet['name'], 'type' => $sheet['type'], 'type_label' => $sheet['type_label'], 'created' => count($result['created']), 'skipped' => count($result['skipped']), 'errors' => count($result['errors'])];
                if ($result['errors'] !== []) {
                    throw new \RuntimeException("Import dibatalkan karena worksheet \"{$sheet['name']}\" memiliki kesalahan.");
                }
            }

            return [
                'type' => count($processed) === 1 ? $processed[0]['type'] : 'workbook',
                'type_label' => count($processed) === 1 ? $processed[0]['type_label'] : 'Workbook',
                'created' => $created,
                'skipped' => $skipped,
                'errors' => $errors,
                'truncated' => false,
                'max_rows' => self::MAX_ROWS,
                'worksheets' => $processed,
            ];
        }

        return $this->importRows($this->readRows($path, $extension), null);
    }

    /**
     * @param  array<int, array{name:string,type:string,type_label:string,rows:array}>  $worksheets
     * @return array<int, array{name:string,type:string,type_label:string,rows:array}>
     */
    protected function orderWorksheetsByDependency(array $worksheets): array
    {
        $order = ['jurusan' => 1, 'mata_pelajaran' => 2, 'ruangan' => 3, 'kelas' => 4, 'guru' => 5, 'siswa' => 6];
        usort($worksheets, fn ($a, $b) => ($order[$a['type']] ?? 99) <=> ($order[$b['type']] ?? 99));
        return $worksheets;
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array<string, mixed>
     */
    protected function importRows(array $rows, ?string $forcedType): array
    {
        $rows = $this->trimTrailingEmptyRows($rows);

        if (count($rows) === 0) {
            throw new \RuntimeException('File kosong atau tidak dapat dibaca.');
        }

        $headers = array_map(fn ($cell) => $this->cell($cell), $rows[0] ?? []);
        $headerMap = $this->buildHeaderMap($headers);

        if ($headerMap === null) {
            throw new \RuntimeException(
                'Header file tidak dikenali. Pastikan baris pertama berisi header kolom yang sesuai (contoh: NIP/Nama/Email untuk Guru, NIS/Nama/Email/Kelas/Jurusan untuk Siswa, Kelas/Jurusan untuk Kelas, Nama Jurusan/Status untuk Jurusan, Kode/Nama Mata Pelajaran untuk Mata Pelajaran, atau Kode Ruangan/Status Ruangan untuk Data Ruangan).'
            );
        }

        $type = $forcedType ?? $this->detectType($headerMap);
        if ($type === null) {
            throw new \RuntimeException(
                'Jenis data tidak dapat dikenali atau kolom wajib tidak lengkap/ambigu. Gunakan header yang jelas: NIP untuk Guru; NIS untuk Siswa; Kelas dan Jurusan (dengan opsi Wali Kelas) untuk Kelas; Nama/Jurusan untuk Jurusan; Kode dan Nama Mata Pelajaran untuk Mata Pelajaran; Kode Ruangan dan Status Ruangan untuk Data Ruangan.'
            );
        }

        if ($type === 'guru') {
            $this->validateGuruHeaders($headers, $headerMap);
        }
        if ($type === 'ruangan') {
            $this->validateRuanganHeaders($headerMap);
        }

        $dataRows = array_slice($rows, 1);
        $truncated = false;
        if (count($dataRows) > self::MAX_ROWS) {
            $truncated = true;
            $dataRows = array_slice($dataRows, 0, self::MAX_ROWS);
        }

        $created = [];
        $skipped = [];
        $errors = [];
        $seen = [];

        if ($type === 'guru') {
            $validatedRows = [];

            foreach ($dataRows as $index => $raw) {
                $rowNumber = $index + 2;
                if ($this->isBlankRow($raw)) {
                    continue;
                }

                $result = $this->validateGuruRow($raw, $headerMap, $seen);
                $status = $result['status'] ?? 'error';
                unset($result['status']);

                if ($status === 'valid') {
                    $validatedRows[] = array_merge(['row' => $rowNumber], $result);
                } elseif ($status === 'skipped') {
                    $skipped[] = array_merge(['row' => $rowNumber], $result);
                } else {
                    $errors[] = array_merge(['row' => $rowNumber], $result);
                }
            }

            // Validasi seluruh file sebelum penyimpanan agar tidak ada import parsial.
            if ($errors === []) {
                foreach ($validatedRows as $row) {
                    $rowNumber = (int) $row['row'];
                    unset($row['row']);

                    try {
                        $result = DB::transaction(fn () => $this->storeValidatedGuruRow($row));
                    } catch (\Throwable $e) {
                        $result = ['status' => 'error', 'reason' => 'Gagal menyimpan data. Periksa isi baris dan coba lagi.'];
                    }

                    $status = $result['status'] ?? 'error';
                    unset($result['status']);

                    if ($status === 'created') {
                        $created[] = array_merge(['row' => $rowNumber], $result);
                    } elseif ($status === 'skipped') {
                        $skipped[] = array_merge(['row' => $rowNumber], $result);
                    } else {
                        $errors[] = array_merge(['row' => $rowNumber], $result);
                    }
                }
            }
        } elseif ($type === 'ruangan') {
            $validatedRows = [];

            foreach ($dataRows as $index => $raw) {
                $rowNumber = $index + 2;
                if ($this->isBlankRow($raw)) {
                    continue;
                }

                $result = $this->validateRuanganRow($raw, $headerMap, $seen);
                $status = $result['status'] ?? 'error';
                unset($result['status']);

                if ($status === 'valid') {
                    $validatedRows[] = array_merge(['row' => $rowNumber], $result);
                } elseif ($status === 'skipped') {
                    $skipped[] = array_merge(['row' => $rowNumber], $result);
                } else {
                    $errors[] = array_merge(['row' => $rowNumber], $result);
                }
            }

            if ($errors === [] && $validatedRows !== []) {
                DB::transaction(function () use ($validatedRows, &$created): void {
                    foreach ($validatedRows as $row) {
                        $ruangan = Ruangan::query()->create([
                            'kode' => $row['kode'],
                            'status' => $row['status_ruangan'],
                        ]);

                        $created[] = [
                            'row' => (int) $row['row'],
                            'name' => $ruangan->kode,
                            'identifier' => $ruangan->kode,
                            'detail' => $ruangan->status,
                        ];
                    }
                });
            }
        } else {
            foreach ($dataRows as $index => $raw) {
                $rowNumber = $index + 2; // baris 1 = header

                if ($this->isBlankRow($raw)) {
                    continue;
                }

                try {
                    // Setiap baris diproses dalam transaksi sendiri agar baris valid
                    // tetap tersimpan meski baris lain gagal, dan tidak ada data parsial.
                    $result = DB::transaction(fn () => match ($type) {
                        'siswa' => $this->importSiswaRow($raw, $headerMap, $seen),
                        'kelas' => $this->importKelasRow($raw, $headerMap, $seen),
                        'jurusan' => $this->importJurusanRow($raw, $headerMap, $seen),
                        'mata_pelajaran' => $this->importMapelRow($raw, $headerMap, $seen),
                        default => ['status' => 'error', 'reason' => 'Jenis data tidak didukung.'],
                    });
                } catch (\Throwable $e) {
                    $result = ['status' => 'error', 'reason' => 'Gagal menyimpan baris: '.$e->getMessage()];
                }

                $status = $result['status'] ?? 'error';
                unset($result['status']);

                if ($status === 'created') {
                    $created[] = array_merge(['row' => $rowNumber], $result);
                } elseif ($status === 'skipped') {
                    $skipped[] = array_merge(['row' => $rowNumber], $result);
                } else {
                    $errors[] = array_merge(['row' => $rowNumber], $result);
                }
            }
        }

        $typeLabel = $this->typeLabel($type);

        return [
            'type' => $type,
            'type_label' => $typeLabel,
            'created' => $created,
            'skipped' => $skipped,
            'errors' => $errors,
            'truncated' => $truncated,
            'max_rows' => self::MAX_ROWS,
        ];
    }

    /**
     * Deteksi jenis data dari header. Prioritas identitas kuat: NIP->Guru, NIS->Siswa.
     * Setelah itu cek struktur wajib per master data.
     */
    protected function detectType(array $headerMap): ?string
    {
        $has = fn (string $key) => array_key_exists($key, $headerMap);

        if ($has('nip')) {
            return $has('nama') ? 'guru' : null;
        }

        if ($has('nis')) {
            return ($has('nama') && $has('kelas') && $has('jurusan')) ? 'siswa' : null;
        }

        // Mata Pelajaran: wajib kode + (nama mata pelajaran / mapel). "nama" generik ambigu.
        if ($has('kode') && ($has('mata_pelajaran') || $has('mapel_nama'))) {
            return 'mata_pelajaran';
        }
        if ($has('kode') && $has('nama') && ! $has('kelas') && ! $has('jurusan') && ! $has('kelas_diampu')) {
            // fallback: kode + nama tanpa konteks kelas/jurusan -> mapel
            return 'mata_pelajaran';
        }

        // Kelas: wajib kelas + jurusan
        if ($has('kelas') && $has('jurusan') && ! $has('nis') && ! $has('nip') && ! $has('kelas_diampu')) {
            return 'kelas';
        }

        // Jurusan: header spesifik jurusan/nama jurusan (dan bukan kelas/mapel)
        if (($has('jurusan_nama') || ($has('nama') && $has('status') && ! $has('kelas') && ! $has('kode') && ! $has('kode_ruangan') && ! $has('kelas_diampu')))
            || ($has('jurusan') && ! $has('kelas') && ! $has('nis') && ! $has('nip') && ! $has('kode') && ! $has('kode_ruangan') && ! $has('nama') && ! $has('kelas_diampu'))) {
            return 'jurusan';
        }

        // Ruangan: header kode ruangan + status ruangan (atau kode + status tanpa konteks mapel/jurusan/kelas)
        if ($has('kode_ruangan') && $has('status')
            && ! $has('nip') && ! $has('nis') && ! $has('kelas') && ! $has('jurusan') && ! $has('mata_pelajaran')) {
            return 'ruangan';
        }
        if ($has('kode') && $has('status')
            && ! $has('mata_pelajaran') && ! $has('mapel_nama') && ! $has('nama') && ! $has('kelas') && ! $has('jurusan')) {
            return 'ruangan';
        }

        return null;
    }

    /**
     * @param  array<string, true>  $seen
     * @return array{status: string, reason?: string, ...}
     */
    protected function validateGuruRow(array $raw, array $headerMap, array &$seen): array
    {
        $nip = $this->cell($this->val($raw, $headerMap, 'nip'));
        $nama = $this->cell($this->val($raw, $headerMap, 'nama'));
        $email = mb_strtolower($this->cell($this->val($raw, $headerMap, 'email')));
        $mapelInput = $this->cell($this->val($raw, $headerMap, 'mata_pelajaran'));
        $kelasDiampuInput = $this->cell($this->val($raw, $headerMap, 'kelas_diampu'));
        $statusRaw = $this->cell($this->val($raw, $headerMap, 'status'));

        if ($nip === '' || $nama === '' || $email === '' || $mapelInput === '' || $statusRaw === '') {
            return ['status' => 'error', 'column' => 'Wajib', 'reason' => 'NIP, Nama, Email, Mata Pelajaran, dan Status wajib diisi untuk data Guru.'];
        }
        if (! preg_match('/^[A-Za-z0-9\-\/]+$/', $nip) || mb_strlen($nip) > 20) {
            return ['status' => 'error', 'column' => 'NIP', 'reason' => "Format NIP \"{$nip}\" tidak valid. NIP hanya boleh berisi huruf, angka, tanda hubung, atau garis miring, maksimal 20 karakter."];
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['status' => 'error', 'column' => 'Email', 'reason' => "Format email \"{$email}\" tidak valid."];
        }

        $status = $this->normalizeGuruImportStatus($statusRaw);
        if ($status === null) {
            return ['status' => 'error', 'column' => 'Status', 'reason' => "Status \"{$statusRaw}\" tidak valid. Gunakan Aktif atau Nonaktif."];
        }

        $mapelModel = $this->findMataPelajaran($mapelInput);
        if ($mapelModel === null) {
            return [
                'status' => 'error',
                'reason' => "Mata pelajaran \"{$mapelInput}\" belum terdaftar di Data Mata Pelajaran. Daftarkan mata pelajaran tersebut terlebih dahulu melalui menu Data Mata Pelajaran, lalu impor kembali.",
            ];
        }

        $kelasDiampu = $this->parseKelasDiampu($kelasDiampuInput);
        if ($kelasDiampu['error'] !== null) {
            return ['status' => 'error', 'column' => 'Kelas yang Diampu', 'reason' => $kelasDiampu['error']];
        }

        if (isset($seen['nip:'.$nip])) {
            return ['status' => 'error', 'column' => 'NIP', 'reason' => "NIP \"{$nip}\" duplikat di dalam file.", 'identifier' => $nip];
        }
        $seen['nip:'.$nip] = true;

        if (User::query()->where('nip', $nip)->exists()) {
            return ['status' => 'error', 'column' => 'NIP', 'reason' => "NIP \"{$nip}\" sudah terdaftar di sistem.", 'identifier' => $nip];
        }

        $finalEmail = $this->ensureUniqueEmail($email, $seen);
        if ($finalEmail === null) {
            return ['status' => 'error', 'column' => 'Email', 'reason' => "Email \"{$email}\" sudah dipakai akun lain atau duplikat dalam file.", 'identifier' => $nip];
        }

        return [
            'status' => 'valid',
            'nip' => mb_substr($nip, 0, 20),
            'nama' => mb_substr($nama, 0, 120),
            'email' => $finalEmail,
            'status_guru' => $status,
            'mapel_id' => (int) $mapelModel->id,
            'mapel_nama' => (string) $mapelModel->nama,
            'kelas_ids' => $kelasDiampu['kelas_ids'],
        ];
    }

    /**
     * @param  array{nip: string, nama: string, email: string, status_guru: string, mapel_id: int, mapel_nama: string, kelas_ids: array<int, int>}  $row
     * @return array{status: string, reason?: string, ...}
     */
    protected function storeValidatedGuruRow(array $row): array
    {
        $password = Credentials::generateUniquePassword();

        $user = User::create([
            'name' => $row['nama'],
            'email' => $row['email'],
            'password' => $password,
            'role' => 'guru',
            'nip' => $row['nip'],
            'nis' => null,
            'mata_pelajaran' => mb_substr($row['mapel_nama'], 0, 120),
            'status' => $row['status_guru'],
            'initial_password' => Crypt::encryptString($password),
            'must_change_password' => true,
            'penugasan_diatur' => $row['kelas_ids'] !== [],
        ]);

        if ($row['kelas_ids'] !== []) {
            $now = now();
            $rows = array_map(fn (int $kelasId) => [
                'guru_id' => $user->id,
                'mata_pelajaran_id' => $row['mapel_id'],
                'kelas_id' => $kelasId,
                'created_at' => $now,
                'updated_at' => $now,
            ], $row['kelas_ids']);

            PenugasanMengajar::query()->insert($rows);
        }

        return [
            'status' => 'created',
            'name' => $row['nama'],
            'identifier' => $row['nip'],
            'email' => $row['email'],
            'password' => $password,
            'detail' => $row['kelas_ids'] !== []
                ? 'Mapel: '.$row['mapel_nama'].'; Kelas: '.count($row['kelas_ids'])
                : 'Mapel: '.$row['mapel_nama'],
        ];
    }

    /**
     * Cari mata pelajaran berdasarkan nama atau kode, toleran huruf besar/kecil dan spasi berlebih.
     */
    protected function findMataPelajaran(string $input): ?MataPelajaran
    {
        $needle = $this->normalizeCompare($input);
        if ($needle === '') {
            return null;
        }

        foreach (MataPelajaran::query()->get(['id', 'kode', 'nama']) as $mapel) {
            if ($this->normalizeCompare((string) $mapel->nama) === $needle) {
                return $mapel;
            }
            if ($mapel->kode !== null && $this->normalizeCompare((string) $mapel->kode) === $needle) {
                return $mapel;
            }
        }

        return null;
    }

    protected function normalizeCompare(string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);

        return mb_strtolower($value);
    }

    /**
     * @param array<string, true> $seen
     * @return array{status: string, reason?: string, ...}
     */
    protected function validateSiswaRow(array $raw, array $headerMap, array &$seen): array
    {
        $nis = $this->cell($this->val($raw, $headerMap, 'nis'));
        $nama = $this->cell($this->val($raw, $headerMap, 'nama'));
        $email = mb_strtolower($this->cell($this->val($raw, $headerMap, 'email')));
        $kelasRaw = $this->cell($this->val($raw, $headerMap, 'kelas'));
        $jurusanInput = $this->cell($this->val($raw, $headerMap, 'jurusan'));
        $status = $this->normalizeSiswaStatus($this->cell($this->val($raw, $headerMap, 'status')));

        if ($nis === '' || $nama === '' || $kelasRaw === '' || $jurusanInput === '') {
            return ['status' => 'error', 'reason' => 'NIS, Nama, Kelas, dan Jurusan wajib diisi untuk data Siswa.'];
        }
        if (! preg_match('/^[A-Za-z0-9\-\/]+$/', $nis)) {
            return ['status' => 'error', 'reason' => "Format NIS \"{$nis}\" tidak valid (hanya huruf, angka, tanda hubung, atau garis miring)."];
        }
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['status' => 'error', 'column' => 'Email', 'reason' => "Format email \"{$email}\" tidak valid."];
        }

        $kelas = Kelas::normalize($kelasRaw);
        if (! Kelas::isValid($kelas)) {
            return ['status' => 'error', 'reason' => Kelas::formatMessage()];
        }

        $jurusanModel = $this->findJurusan($jurusanInput);
        if ($jurusanModel === null) {
            return [
                'status' => 'error',
                'reason' => "Jurusan \"{$jurusanInput}\" belum terdaftar di Data Jurusan. Daftarkan jurusan tersebut terlebih dahulu melalui menu Data Jurusan, lalu impor kembali.",
            ];
        }
        $jurusan = $jurusanModel->nama;

        $kelasModel = $this->findKelasRombel($jurusan, $kelas);
        if ($kelasModel === null) {
            return [
                'status' => 'error',
                'reason' => "Kelas \"{$kelas}\" pada jurusan \"{$jurusan}\" belum terdaftar di Data Kelas. Daftarkan kelas tersebut terlebih dahulu melalui menu Data Kelas, lalu impor kembali.",
            ];
        }

        if (isset($seen['nis:'.$nis])) {
            return ['status' => 'skipped', 'reason' => "NIS \"{$nis}\" duplikat di dalam file.", 'identifier' => $nis];
        }
        $seen['nis:'.$nis] = true;

        if (User::query()->where('nis', $nis)->exists()) {
            return ['status' => 'skipped', 'reason' => "NIS \"{$nis}\" sudah terdaftar di sistem.", 'identifier' => $nis];
        }

        $finalEmail = $email !== '' ? $email : Credentials::generateEmail($nama);
        $finalEmail = $this->ensureUniqueEmail($finalEmail, $seen);
        if ($finalEmail === null) {
            $target = $email !== '' ? $email : '(otomatis)';
            return ['status' => 'skipped', 'reason' => "Email \"{$target}\" sudah dipakai akun lain atau duplikat dalam file.", 'identifier' => $nis];
        }

        return ['status' => 'valid', 'nama' => mb_substr($nama, 0, 120), 'email' => $finalEmail, 'nis' => mb_substr($nis, 0, 30), 'kelas' => $kelas, 'jurusan' => mb_substr($jurusan, 0, 120), 'status_siswa' => $status];
    }

    /**
     * @param array<string, true> $seen
     * @return array{status: string, reason?: string, ...}
     */
    protected function importSiswaRow(array $raw, array $headerMap, array &$seen): array
    {
        $row = $this->validateSiswaRow($raw, $headerMap, $seen);
        if (($row['status'] ?? '') !== 'valid') return $row;
        unset($row['status']);
        $password = Credentials::generateUniquePassword();
        User::create(['name'=>$row['nama'],'email'=>$row['email'],'password'=>$password,'role'=>'siswa','nis'=>$row['nis'],'nip'=>null,'kelas'=>$row['kelas'],'jurusan'=>$row['jurusan'],'mata_pelajaran'=>null,'status'=>$row['status_siswa'],'initial_password'=>Crypt::encryptString($password),'must_change_password'=>true]);
        return ['status'=>'created','name'=>$row['nama'],'identifier'=>$row['nis'],'email'=>$row['email'],'password'=>$password,'detail'=>$row['kelas'].' - '.$row['jurusan']];
    }

    protected function findJurusan(string $input): ?Jurusan
    {
        $needle = $this->normalizeCompare($input);
        if ($needle === '') {
            return null;
        }

        foreach (Jurusan::query()->get(['id', 'nama']) as $j) {
            if ($this->normalizeCompare((string) $j->nama) === $needle) {
                return $j;
            }
        }

        return null;
    }

    protected function findKelasRombel(string $jurusanNama, string $kelasNormalized): ?KelasRombel
    {
        foreach (KelasRombel::query()->where('jurusan', $jurusanNama)->get(['id', 'jurusan', 'kelas']) as $k) {
            if (Kelas::normalize((string) $k->kelas) === $kelasNormalized) {
                return $k;
            }
        }

        return null;
    }

    /**
     * @param array<string, true> $seen
     * @return array{status: string, reason?: string, ...}
     */
    protected function validateKelasRow(array $raw, array $headerMap, array &$seen): array
    {
        $kelasRaw = $this->cell($this->val($raw, $headerMap, 'kelas'));
        $jurusanInput = $this->cell($this->val($raw, $headerMap, 'jurusan'));
        $waliNama = $this->cell($this->val($raw, $headerMap, 'wali_kelas'));
        if (in_array(mb_strtolower($waliNama), ['-', 'belum ada'], true)) {
            $waliNama = '';
        }

        if ($kelasRaw === '' || $jurusanInput === '') {
            return ['status' => 'error', 'reason' => 'Kelas dan Jurusan wajib diisi untuk data Kelas.'];
        }

        $kelas = Kelas::normalize($kelasRaw);
        if (! Kelas::isValid($kelas)) {
            return ['status' => 'error', 'reason' => Kelas::formatMessage()];
        }

        $jurusanModel = $this->findJurusan($jurusanInput);
        if ($jurusanModel === null) {
            return [
                'status' => 'error',
                'reason' => "Jurusan \"{$jurusanInput}\" belum terdaftar di Data Jurusan. Daftarkan jurusan tersebut terlebih dahulu melalui menu Data Jurusan, lalu impor kembali.",
            ];
        }
        $jurusan = $jurusanModel->nama;

        $waliId = null;
        if ($waliNama !== '') {
            $wali = $this->findGuruByName($waliNama);
            if ($wali === null) {
                return [
                    'status' => 'error',
                    'reason' => "Wali kelas \"{$waliNama}\" tidak ditemukan pada akun Guru. Pastikan guru tersebut sudah terdaftar, lalu impor kembali.",
                ];
            }
            $waliId = $wali->id;
        }

        $key = $jurusan.'|'.$kelas;
        if (isset($seen['kelas:'.$key])) {
            return ['status' => 'skipped', 'reason' => "Kelas \"{$kelas}\" pada jurusan \"{$jurusan}\" duplikat di dalam file.", 'identifier' => $key];
        }
        $seen['kelas:'.$key] = true;

        if (KelasRombel::query()->where('jurusan', $jurusan)->where('kelas', $kelas)->exists()) {
            return ['status' => 'skipped', 'reason' => "Kelas \"{$kelas}\" pada jurusan \"{$jurusan}\" sudah terdaftar.", 'identifier' => $key];
        }

        return ['status'=>'valid','kelas'=>$kelas,'jurusan'=>mb_substr($jurusan,0,120),'wali_kelas_id'=>$waliId,'wali_nama'=>$waliNama];
    }

    /**
     * @param array<string, true> $seen
     * @return array{status: string, reason?: string, ...}
     */
    protected function importKelasRow(array $raw, array $headerMap, array &$seen): array
    {
        $row = $this->validateKelasRow($raw, $headerMap, $seen);
        if (($row['status'] ?? '') !== 'valid') return $row;
        unset($row['status']);
        KelasRombel::create(['jurusan'=>$row['jurusan'],'kelas'=>$row['kelas'],'wali_kelas_id'=>$row['wali_kelas_id']]);
        return ['status'=>'created','name'=>$row['kelas'],'identifier'=>$row['jurusan'],'detail'=>$row['wali_nama']!=='' ? 'Wali: '.$row['wali_nama'] : 'Tanpa wali kelas'];
    }

    protected function findGuruByName(string $name): ?User
    {
        $needle = $this->normalizeCompare($name);
        if ($needle === '') {
            return null;
        }

        foreach (User::query()->where('role', 'guru')->get(['id', 'name']) as $guru) {
            if ($this->normalizeCompare((string) $guru->name) === $needle) {
                return $guru;
            }
        }

        return null;
    }

    /**
     * @param array<string, true> $seen
     * @return array{status: string, reason?: string, ...}
     */
    protected function validateJurusanRow(array $raw, array $headerMap, array &$seen): array
    {
        $nama = $this->cell($this->val($raw, $headerMap, 'jurusan_nama'));
        if ($nama === '') {
            $nama = $this->cell($this->val($raw, $headerMap, 'jurusan'));
        }
        if ($nama === '') {
            $nama = $this->cell($this->val($raw, $headerMap, 'nama'));
        }
        $statusRaw = $this->cell($this->val($raw, $headerMap, 'status'));
        $status = $this->normalizeJurusanStatus($statusRaw);

        if ($nama === '' || $statusRaw === '') {
            return ['status' => 'error', 'reason' => 'Jurusan dan Status wajib diisi untuk data Jurusan.'];
        }

        $key = $this->normalizeCompare($nama);
        if (isset($seen['jurusan:'.$key])) {
            return ['status' => 'skipped', 'reason' => "Jurusan \"{$nama}\" duplikat di dalam file.", 'identifier' => $nama];
        }
        $seen['jurusan:'.$key] = true;

        if ($this->findJurusan($nama) !== null) {
            return ['status' => 'skipped', 'reason' => "Jurusan \"{$nama}\" sudah terdaftar di sistem.", 'identifier' => $nama];
        }

        return ['status'=>'valid','nama'=>mb_substr($nama,0,120),'status_jurusan'=>$status];
    }

    /**
     * @param array<string, true> $seen
     * @return array{status: string, reason?: string, ...}
     */
    protected function importJurusanRow(array $raw, array $headerMap, array &$seen): array
    {
        $row = $this->validateJurusanRow($raw, $headerMap, $seen);
        if (($row['status'] ?? '') !== 'valid') return $row;
        unset($row['status']);
        Jurusan::create(['nama'=>$row['nama'],'status'=>$row['status_jurusan']]);
        return ['status'=>'created','name'=>$row['nama'],'identifier'=>$row['nama'],'detail'=>$row['status_jurusan']==='aktif'?'Aktif':'Nonaktif'];
    }

    /**
     * @param array<string, true> $seen
     * @return array{status: string, reason?: string, ...}
     */
    protected function validateMapelRow(array $raw, array $headerMap, array &$seen): array
    {
        $kode = mb_strtoupper($this->cell($this->val($raw, $headerMap, 'kode')));
        $nama = $this->cell($this->val($raw, $headerMap, 'mata_pelajaran'));
        if ($nama === '') {
            $nama = $this->cell($this->val($raw, $headerMap, 'nama'));
        }

        if ($kode === '' || $nama === '') {
            return ['status' => 'error', 'reason' => 'Kode dan Nama Mata Pelajaran wajib diisi.'];
        }
        if (! preg_match('/^[A-Za-z0-9\-\.\/]+$/', $kode)) {
            return ['status' => 'error', 'reason' => "Format kode mata pelajaran \"{$kode}\" tidak valid."];
        }

        $kodeKey = $this->normalizeCompare($kode);
        $namaKey = $this->normalizeCompare($nama);

        if (isset($seen['mapel_kode:'.$kodeKey]) || isset($seen['mapel_nama:'.$namaKey])) {
            return ['status' => 'skipped', 'reason' => "Mata pelajaran \"{$nama}\" ({$kode}) duplikat di dalam file.", 'identifier' => $kode];
        }
        $seen['mapel_kode:'.$kodeKey] = true;
        $seen['mapel_nama:'.$namaKey] = true;

        $existingByName = $this->findMataPelajaran($nama);
        $existingByCode = $this->findMataPelajaran($kode);
        if ($existingByCode !== null) {
            return ['status' => 'skipped', 'reason' => "Kode mata pelajaran \"{$kode}\" sudah terdaftar di sistem.", 'identifier' => $kode];
        }
        if ($existingByName !== null) {
            return ['status' => 'skipped', 'reason' => "Nama mata pelajaran \"{$nama}\" sudah terdaftar di sistem.", 'identifier' => $nama];
        }

        return ['status'=>'valid','kode'=>mb_substr($kode,0,20),'nama'=>mb_substr($nama,0,120)];
    }

    /**
     * @param array<string, true> $seen
     * @return array{status: string, reason?: string, ...}
     */
    protected function importMapelRow(array $raw, array $headerMap, array &$seen): array
    {
        $row = $this->validateMapelRow($raw, $headerMap, $seen);
        if (($row['status'] ?? '') !== 'valid') return $row;
        unset($row['status']);
        MataPelajaran::create(['kode'=>$row['kode'],'nama'=>$row['nama']]);
        return ['status'=>'created','name'=>$row['nama'],'identifier'=>$row['kode'],'detail'=>$row['kode']];
    }

    /**
     * @param  array<string, true>  $seen
     * @return array{status: string, reason?: string, kode?: string, status_ruangan?: string, identifier?: string, column?: string}
     */
    protected function validateRuanganRow(array $raw, array $headerMap, array &$seen): array
    {
        $kode = trim($this->cell($this->val($raw, $headerMap, 'kode_ruangan') ?: $this->val($raw, $headerMap, 'kode')));
        $statusRaw = trim($this->cell($this->val($raw, $headerMap, 'status')));

        if ($kode === '' || $statusRaw === '') {
            return [
                'status' => 'error',
                'column' => 'Wajib',
                'reason' => 'Kode Ruangan dan Status Ruangan wajib diisi.',
            ];
        }

        if (mb_strlen($kode) > 30) {
            return [
                'status' => 'error',
                'column' => 'Kode Ruangan',
                'reason' => "Kode ruangan \"{$kode}\" maksimal 30 karakter.",
                'identifier' => $kode,
            ];
        }

        if (preg_match('/\p{C}/u', $kode)) {
            return [
                'status' => 'error',
                'column' => 'Kode Ruangan',
                'reason' => "Format kode ruangan \"{$kode}\" tidak valid.",
                'identifier' => $kode,
            ];
        }

        $statusNormalized = match (mb_strtolower($statusRaw)) {
            'aktif', 'active' => 'Aktif',
            'nonaktif', 'non aktif', 'non-aktif', 'tidak aktif', 'inactive' => 'Nonaktif',
            default => null,
        };

        if ($statusNormalized === null) {
            return [
                'status' => 'error',
                'column' => 'Status Ruangan',
                'reason' => "Status ruangan \"{$statusRaw}\" tidak valid. Gunakan Aktif atau Nonaktif.",
                'identifier' => $kode,
            ];
        }

        $kodeKey = $this->normalizeCompare($kode);
        if (isset($seen['ruangan_kode:'.$kodeKey])) {
            return [
                'status' => 'error',
                'column' => 'Kode Ruangan',
                'reason' => "Kode ruangan \"{$kode}\" duplikat di dalam file.",
                'identifier' => $kode,
            ];
        }
        $seen['ruangan_kode:'.$kodeKey] = true;

        $existsInDb = Ruangan::query()
            ->whereRaw('LOWER(kode) = ?', [mb_strtolower($kode)])
            ->exists();
        if ($existsInDb) {
            return [
                'status' => 'error',
                'column' => 'Kode Ruangan',
                'reason' => "Kode ruangan \"{$kode}\" sudah terdaftar di sistem.",
                'identifier' => $kode,
            ];
        }

        return [
            'status' => 'valid',
            'kode' => $kode,
            'status_ruangan' => $statusNormalized,
        ];
    }

    /**
     * @param  array<string, int>  $headerMap
     */
    protected function validateRuanganHeaders(array $headerMap): void
    {
        $hasKode = array_key_exists('kode_ruangan', $headerMap) || array_key_exists('kode', $headerMap);
        $hasStatus = array_key_exists('status', $headerMap);

        if (! $hasKode || ! $hasStatus) {
            throw new \RuntimeException(
                'Header Template Data Ruangan tidak valid. Kolom wajib: Kode Ruangan dan Status Ruangan.'
            );
        }
    }

    /**
     * Pastikan email unik di DB dan di batch. $seen diisi untuk email baru.
     * @param array<string, true> $seen
     */
    protected function ensureUniqueEmail(string $email, array &$seen): ?string
    {
        $key = mb_strtolower($email);
        if (isset($seen['email:'.$key]) || User::query()->where('email', $key)->exists()) {
            return null;
        }
        $seen['email:'.$key] = true;

        return $key;
    }

    protected function normalizeGuruStatus(string $status): string
    {
        $s = mb_strtolower(trim($status));
        if ($s === '' || $s === 'aktif' || $s === 'active') {
            return 'Aktif';
        }
        if (in_array($s, ['nonaktif', 'non aktif', 'tidak aktif', 'inactive'], true)) {
            return 'Nonaktif';
        }
        if ($s === 'cuti') {
            return 'Cuti';
        }

        return 'Aktif';
    }

    protected function normalizeGuruImportStatus(string $status): ?string
    {
        $s = mb_strtolower(trim($status));

        if (in_array($s, ['aktif', 'active'], true)) {
            return 'Aktif';
        }

        if (in_array($s, ['nonaktif', 'non aktif', 'tidak aktif', 'inactive'], true)) {
            return 'Nonaktif';
        }

        return null;
    }

    /**
     * @return array{kelas_ids: array<int, int>, error: string|null}
     */
    protected function parseKelasDiampu(string $value): array
    {
        $value = trim($value);

        if ($value === '') {
            return ['kelas_ids' => [], 'error' => null];
        }

        $tokens = preg_split('/[;\n\r]+/', $value) ?: [];
        $kelasIds = [];
        $seen = [];

        foreach ($tokens as $token) {
            $token = preg_replace('/\s+/u', ' ', trim((string) $token)) ?? trim((string) $token);
            if ($token === '') {
                continue;
            }

            // Format yang diharapkan: "ROMBEL - Nama Jurusan" (mis. 10-1 - Rekayasa Perangkat Lunak)
            $parts = preg_split('/\s+-\s+/u', $token, 2) ?: [];
            $kelasRaw = trim((string) ($parts[0] ?? ''));
            $jurusanRaw = trim((string) ($parts[1] ?? ''));

            if ($kelasRaw === '' || $jurusanRaw === '') {
                return [
                    'kelas_ids' => [],
                    'error' => "Format kelas \"{$token}\" tidak valid. Gunakan format: 10-1 - Nama Jurusan; 10-2 - Nama Jurusan.",
                ];
            }

            $kelas = Kelas::normalize($kelasRaw);
            if (! Kelas::isValid($kelas)) {
                return ['kelas_ids' => [], 'error' => "Format kelas \"{$kelasRaw}\" tidak valid. Gunakan format rombel seperti 10-1."];
            }

            $jurusan = $this->findJurusan($jurusanRaw);
            if ($jurusan === null) {
                return [
                    'kelas_ids' => [],
                    'error' => "Jurusan \"{$jurusanRaw}\" pada kelas \"{$token}\" belum terdaftar di Data Jurusan.",
                ];
            }

            $rombelMatches = KelasRombel::query()
                ->where('jurusan', $jurusan->nama)
                ->get(['id', 'kelas', 'jurusan'])
                ->filter(fn (KelasRombel $item) => Kelas::normalize((string) $item->kelas) === $kelas)
                ->values();

            if ($rombelMatches->count() === 0) {
                return [
                    'kelas_ids' => [],
                    'error' => "Kelas \"{$kelas} - {$jurusan->nama}\" belum terdaftar di Data Kelas.",
                ];
            }

            if ($rombelMatches->count() > 1) {
                return [
                    'kelas_ids' => [],
                    'error' => "Kelas \"{$kelas} - {$jurusan->nama}\" ambigu di Data Kelas. Periksa data kelas yang duplikat.",
                ];
            }

            $kelasId = (int) $rombelMatches->first()->id;
            if (isset($seen[$kelasId])) {
                return [
                    'kelas_ids' => [],
                    'error' => "Kelas \"{$kelas} - {$jurusan->nama}\" dituliskan lebih dari satu kali pada baris yang sama.",
                ];
            }

            $seen[$kelasId] = true;
            $kelasIds[] = $kelasId;
        }

        return ['kelas_ids' => $kelasIds, 'error' => null];
    }

    protected function normalizeSiswaStatus(string $status): string
    {
        $s = mb_strtolower(trim($status));
        if ($s === '' || $s === 'aktif' || $s === 'active') {
            return User::STATUS_AKTIF;
        }
        if (in_array($s, ['nonaktif', 'non aktif', 'tidak aktif', 'inactive'], true)) {
            return User::STATUS_NONAKTIF;
        }
        if (in_array($s, ['lulus', 'alumni', 'graduate', 'graduated'], true)) {
            return User::STATUS_LULUS;
        }

        return User::STATUS_AKTIF;
    }

    protected function normalizeJurusanStatus(string $status): string
    {
        $s = mb_strtolower(trim($status));
        if ($s === '' || $s === 'aktif' || $s === 'active') {
            return 'aktif';
        }
        if (in_array($s, ['nonaktif', 'non aktif', 'tidak aktif', 'inactive'], true)) {
            return 'nonaktif';
        }

        return 'aktif';
    }

    protected function validateGuruHeaders(array $headers, array $headerMap): void
    {
        $required = ['nip', 'nama', 'email', 'mata_pelajaran', 'kelas_diampu', 'status'];
        $normalized = array_map(fn ($cell) => $this->cleanToken($this->cell($cell)), $headers);
        $expected = ['nip', 'nama', 'email', 'mata pelajaran', 'kelas yang diampu', 'status'];
        $isExactTemplate = count($normalized) >= 6 && array_slice($normalized, 0, 6) === $expected;

        foreach ($required as $key) {
            if (! array_key_exists($key, $headerMap)) {
                throw new \RuntimeException(
                    'Header Template Data Guru tidak valid. Kolom wajib: NIP, Nama, Email, Mata Pelajaran, Kelas yang Diampu, Status. Unduh template terbaru dari Manajemen Akun.'
                );
            }
        }

        if (! $isExactTemplate) {
            throw new \RuntimeException(
                'Struktur Template Data Guru tidak sesuai. Gunakan template terbaru dengan urutan kolom: NIP, Nama, Email, Mata Pelajaran, Kelas yang Diampu, Status.'
            );
        }
    }

    /**
     * @return array<string, int>|null
     */
    protected function buildHeaderMap(array $header): ?array
    {
        $normalized = array_map(fn ($cell) => $this->cleanToken($this->cell($cell)), $header);
        $map = [];

        foreach (self::HEADER_ALIASES as $key => $aliases) {
            $cleanedAliases = array_map(fn ($alias) => $this->cleanToken($alias), $aliases);

            foreach ($normalized as $index => $cell) {
                if ($cell !== '' && in_array($cell, $cleanedAliases, true)) {
                    $map[$key] = $index;
                    break;
                }
            }
        }

        // Penanda spesifik untuk disambiguasi
        foreach ($normalized as $index => $cell) {
            if (in_array($cell, ['nama jurusan', 'jurusan nama'], true)) {
                $map['jurusan_nama'] = $index;
            }
            if (in_array($cell, ['nama mata pelajaran', 'nama mapel'], true)) {
                $map['mapel_nama'] = $index;
            }
            if (in_array($cell, ['kelas yang diampu', 'kelas diampu', 'kelas ampuh', 'kelas diajar', 'kelas mengajar'], true)) {
                $map['kelas_diampu'] = $index;
            }
        }

        if (count($map) === 0) {
            return null;
        }

        // Minimal harus ada salah satu kunci identitas/struktur yang kita kenal
        $known = ['nip', 'nis', 'kelas', 'jurusan', 'jurusan_nama', 'kode', 'kode_ruangan', 'mata_pelajaran', 'mapel_nama', 'nama'];
        foreach ($known as $k) {
            if (isset($map[$k])) {
                return $map;
            }
        }

        return null;
    }

    protected function val(array $raw, array $headerMap, string $field): string
    {
        if (! isset($headerMap[$field])) {
            return '';
        }

        $v = $raw[$headerMap[$field]] ?? '';

        return $this->cell($v);
    }

    protected function readRows(string $path, string $extension): array
    {
        $extension = strtolower($extension);

        if (in_array($extension, ['csv', 'txt'], true)) {
            return $this->readCsv($path);
        }

        if (in_array($extension, ['xlsx', 'xls'], true)) {
            return $this->readExcel($path);
        }

        return [];
    }

    protected function readCsv(string $path): array
    {
        $rows = [];

        $handle = @fopen($path, 'r');
        if ($handle === false) {
            return $rows;
        }

        $firstLine = fgets($handle);
        rewind($handle);
        $delimiter = $this->detectDelimiter($firstLine);
        $delimiter = $delimiter === '' ? ',' : $delimiter;

        while (($data = fgetcsv($handle, length: 0, separator: $delimiter, escape: '')) !== false) {
            $rows[] = $data;
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @return array<string, array<int, array<int, mixed>>>
     */
    protected function readExcelSheets(string $path): array
    {
        $sheets = [];

        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($path);

            foreach ($spreadsheet->getAllSheets() as $sheet) {
                $rows = [];
                $highestRow = $sheet->getHighestDataRow();
                $highestColumn = $sheet->getHighestDataColumn();
                $highestColumnIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestColumn ?: 'A');

                for ($row = 1; $row <= $highestRow; $row++) {
                    $rowData = [];
                    for ($col = 1; $col <= $highestColumnIndex; $col++) {
                        $cell = $sheet->getCell([$col, $row]);
                        $value = $cell->getValue();

                        if (is_string($value) && str_starts_with(trim($value), '=')) {
                            $cached = $cell->getOldCalculatedValue();
                            $value = $cached ?? '';
                        }

                        if (is_float($value) || is_int($value)) {
                            $value = $this->stringifyNumericCell($value);
                        }

                        $rowData[] = $value;
                    }
                    $rows[] = $rowData;
                }

                $sheets[(string) $sheet->getTitle()] = $rows;
            }

            $spreadsheet->disconnectWorksheets();
        } catch (\Throwable $e) {
            return [];
        }

        return $sheets;
    }

    protected function readExcel(string $path): array
    {
        $sheets = $this->readExcelSheets($path);
        if ($sheets === []) {
            return [];
        }

        return array_values($sheets)[0] ?? [];
    }

    protected function stringifyNumericCell(float|int $value): string
    {
        if (is_float($value)) {
            if (fmod($value, 1.0) === 0.0 && abs($value) <= 1.0e15) {
                return number_format($value, 0, '', '');
            }

            $string = rtrim(rtrim(sprintf('%.15F', $value), '0'), '.');

            return $string === '' ? '0' : $string;
        }

        return (string) $value;
    }

    protected function detectDelimiter(?string $line): string
    {
        if ($line === null) {
            return ',';
        }

        $line = $this->stripBom($line);
        $counts = [
            ';' => substr_count($line, ';'),
            ',' => substr_count($line, ','),
            "\t" => substr_count($line, "\t"),
        ];

        arsort($counts);

        return (string) array_key_first($counts);
    }

    protected function trimTrailingEmptyRows(array $rows): array
    {
        while (count($rows) > 0 && $this->isBlankRow($rows[count($rows) - 1])) {
            array_pop($rows);
        }

        return $rows;
    }

    protected function isBlankRow(mixed $row): bool
    {
        if (! is_array($row)) {
            return trim((string) $row) === '';
        }

        foreach ($row as $cell) {
            if ($this->cell($cell) !== '') {
                return false;
            }
        }

        return true;
    }

    protected function cell(mixed $value): string
    {
        $value = (string) ($value ?? '');

        return $this->stripBom(trim($value));
    }

    protected function cleanToken(string $value): string
    {
        $value = mb_strtolower($value);
        $value = preg_replace('/[^a-z0-9]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }

    protected function stripBom(string $value): string
    {
        $value = preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;
        $value = str_replace("\u{FEFF}", '', $value);

        return $value;
    }
}
