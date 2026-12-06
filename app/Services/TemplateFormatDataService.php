<?php

namespace App\Services;

use App\Models\Jurusan;
use App\Models\KelasRombel;
use App\Models\MataPelajaran;
use App\Models\User;
use App\Support\Kelas;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use RuntimeException;
use ZipArchive;

/**
 * Template Excel untuk fitur Import Data di halaman Manajemen Akun.
 *
 * Struktur kolom mengikuti AccountImportService: NIP untuk Guru, NIS untuk
 * Siswa, Kelas+Jurusan untuk Kelas, Nama Jurusan untuk Jurusan, serta
 * Kode+Nama Mata Pelajaran untuk Mata Pelajaran. Header selalu diletakkan
 * di baris pertama supaya file bisa langsung diimpor tanpa penyesuaian.
 */
class TemplateFormatDataService
{
    public const TYPE_GURU = 'guru';

    public const TYPE_SISWA = 'siswa';

    public const TYPE_KELAS = 'kelas';

    public const TYPE_JURUSAN = 'jurusan';

    public const TYPE_MATA_PELAJARAN = 'mata_pelajaran';

    public const TYPE_RUANGAN = 'ruangan';

    /** @var array<string, array{label: string, description: string, file: string, icon: string, sheet: string}> */
    public const TYPES = [
        self::TYPE_GURU => [
            'label' => 'Data Guru',
            'description' => 'NIP, nama, email, mata pelajaran, kelas yang diampu, dan status guru.',
            'file' => 'Template_Data_Guru.xlsx',
            'icon' => 'user-round',
            'sheet' => 'Data Guru',
        ],
        self::TYPE_SISWA => [
            'label' => 'Data Siswa',
            'description' => 'NIS, nama, email, kelas, jurusan, dan status siswa.',
            'file' => 'Template_Data_Siswa.xlsx',
            'icon' => 'graduation-cap',
            'sheet' => 'Data Siswa',
        ],
        self::TYPE_KELAS => [
            'label' => 'Data Kelas',
            'description' => 'Nama kelas/rombel beserta jurusannya.',
            'file' => 'Template_Data_Kelas.xlsx',
            'icon' => 'school',
            'sheet' => 'Data Kelas',
        ],
        self::TYPE_JURUSAN => [
            'label' => 'Data Jurusan',
            'description' => 'Nama jurusan dan status aktifnya.',
            'file' => 'Template_Data_Jurusan.xlsx',
            'icon' => 'layers',
            'sheet' => 'Data Jurusan',
        ],
        self::TYPE_MATA_PELAJARAN => [
            'label' => 'Data Mata Pelajaran',
            'description' => 'Kode dan nama mata pelajaran.',
            'file' => 'Template_Data_Mata_Pelajaran.xlsx',
            'icon' => 'book-open',
            'sheet' => 'Data Mata Pelajaran',
        ],
        self::TYPE_RUANGAN => [
            'label' => 'Data Ruangan',
            'description' => 'Kode ruangan dan status ruangan.',
            'file' => 'Template_Data_Ruangan.xlsx',
            'icon' => 'door-open',
            'sheet' => 'Data Ruangan',
        ],
    ];

    /**
     * Pilihan template untuk modal di halaman Manajemen Akun.
     *
     * @return array<int, array{key: string, label: string, description: string, file: string, icon: string}>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::TYPES as $key => $meta) {
            $options[] = [
                'key' => $key,
                'label' => $meta['label'],
                'description' => $meta['description'],
                'file' => $meta['file'],
                'icon' => 'lucide-'.$meta['icon'],
            ];
        }

        return $options;
    }

    public static function isValidType(string $type): bool
    {
        return isset(self::TYPES[$type]);
    }

    /**
     * Bangun file unduhan: satu template menjadi .xlsx, beberapa template
     * digabung menjadi satu arsip .zip.
     *
     * @param  array<int, string>  $types
     * @return array{content: string, filename: string, mime: string}
     */
    public function download(array $types): array
    {
        $types = array_values(array_unique($types));

        foreach ($types as $type) {
            if (! self::isValidType($type)) {
                throw new InvalidArgumentException('Jenis template tidak dikenali.');
            }
        }

        if (count($types) === 0) {
            throw new InvalidArgumentException('Pilih minimal satu template.');
        }

        if (count($types) === 1) {
            $type = $types[0];

            return [
                'content' => $this->build($type),
                'filename' => self::TYPES[$type]['file'],
                'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ];
        }

        return [
            'content' => $this->buildZip($types),
            'filename' => 'Template_Format_Data_SASKANSA.zip',
            'mime' => 'application/zip',
        ];
    }

    /**
     * Buat satu file template .xlsx dan kembalikan isinya sebagai string.
     */
    public function build(string $type): string
    {
        if (! self::isValidType($type)) {
            throw new InvalidArgumentException('Jenis template tidak dikenali.');
        }

        $definition = $this->definition($type);

        $spreadsheet = new Spreadsheet;
        $dataSheet = $spreadsheet->getActiveSheet();
        $dataSheet->setTitle(self::TYPES[$type]['sheet']);

        $this->writeDataSheet($dataSheet, $definition);

        $guideSheet = $spreadsheet->createSheet();
        $guideSheet->setTitle('Petunjuk');
        $this->writeGuideSheet($guideSheet, $definition);

        $spreadsheet->setActiveSheetIndex(0);

        $path = tempnam(sys_get_temp_dir(), 'tpl');

        try {
            (new XlsxWriter($spreadsheet))->save($path);
            $content = file_get_contents($path);
        } finally {
            @unlink($path);
            $spreadsheet->disconnectWorksheets();
        }

        if ($content === false) {
            throw new RuntimeException('Template gagal dibuat.');
        }

        return $content;
    }

    /**
     * Gabungkan beberapa template .xlsx ke dalam satu file ZIP.
     *
     * @param  array<int, string>  $types
     */
    public function buildZip(array $types): string
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($path);

            throw new RuntimeException('Arsip ZIP gagal dibuat.');
        }

        foreach ($types as $type) {
            if (! self::isValidType($type)) {
                continue;
            }

            $zip->addFromString(self::TYPES[$type]['file'], $this->build($type));
        }

        $zip->close();

        $content = file_get_contents($path);
        @unlink($path);

        if ($content === false) {
            throw new RuntimeException('Arsip ZIP gagal dibaca.');
        }

        return $content;
    }

    /**
     * @return array{title: string, headers: array<int, string>, example: array<int, string>, text_columns: array<int, int>, guide: array<int, string>}
     */
    protected function definition(string $type): array
    {
        return match ($type) {
            self::TYPE_GURU => $this->guruDefinition(),
            self::TYPE_SISWA => $this->siswaDefinition(),
            self::TYPE_KELAS => $this->kelasDefinition(),
            self::TYPE_JURUSAN => $this->jurusanDefinition(),
            self::TYPE_RUANGAN => $this->ruanganDefinition(),
            default => $this->mataPelajaranDefinition(),
        };
    }

    /**
     * @return array{title: string, headers: array<int, string>, example: array<int, string>, text_columns: array<int, int>, guide: array<int, string>}
     */
    protected function guruDefinition(): array
    {
        return [
            'title' => 'Data Guru',
            'headers' => ['NIP', 'Nama', 'Email', 'Mata Pelajaran', 'Kelas yang Diampu', 'Status'],
            'example' => [
                '198001012005011001',
                'Budi Santoso, S.Pd.',
                'budi.santoso@saskansa.sch.id',
                $this->contohMataPelajaran(),
                $this->contohKelasDiampu(),
                'Aktif',
            ],
            'text_columns' => [1, 2, 3, 4, 5, 6],
            'guide' => [
                'Isi data mulai baris 2. Baris 1 berisi nama kolom dan tidak boleh diubah.',
                'NIP, Nama, Email, Mata Pelajaran, dan Status wajib diisi. Kelas yang Diampu boleh dikosongkan jika penugasan belum diatur.',
                'NIP hanya boleh berisi huruf, angka, tanda hubung (-), atau garis miring (/), maksimal 20 karakter, dan harus unik.',
                'Email harus berformat valid dan belum dipakai akun lain.',
                'Mata Pelajaran harus sudah terdaftar di menu Data Mata Pelajaran. Setiap guru hanya memiliki satu mata pelajaran.',
                'Kelas yang Diampu ditulis dalam satu sel, pisahkan beberapa kelas dengan titik koma (;). Contoh: 10-1 - Rekayasa Perangkat Lunak; 11-1 - Teknik Komputer Jaringan.',
                'Setiap kelas wajib mencantumkan identitas rombel dan nama jurusan lengkap sesuai data di sistem. Jangan gunakan singkatan jurusan.',
                'Kelas dan jurusan harus sudah terdaftar di Data Kelas dan Data Jurusan. Sistem tidak membuat kelas, jurusan, atau mata pelajaran baru secara otomatis.',
                'Status yang diperbolehkan: Aktif atau Nonaktif.',
                'Baris contoh hanya panduan. Ganti atau hapus baris contoh sebelum file diimpor.',
                'Simpan file sebagai .xlsx lalu impor melalui tombol Import di halaman Manajemen Akun.',
            ],
        ];
    }

    /**
     * @return array{title: string, headers: array<int, string>, example: array<int, string>, text_columns: array<int, int>, guide: array<int, string>}
     */
    protected function siswaDefinition(): array
    {
        $jurusan = $this->contohJurusan();

        return [
            'title' => 'Data Siswa',
            'headers' => ['NIS', 'Nama', 'Email', 'Kelas', 'Jurusan', 'Status'],
            'example' => [
                '2024001001',
                'Contoh Siswa Pertama',
                'contoh.siswa@saskansa.sch.id',
                $this->contohKelas($jurusan),
                $jurusan,
                'Aktif',
            ],
            'text_columns' => [1, 2, 3, 4, 5],
            'guide' => [
                'Isi data mulai baris 2. Baris 1 berisi nama kolom dan tidak boleh diubah.',
                'Semua kolom wajib diisi; jangan mengosongkan kolom mana pun.',
                'NIS hanya boleh berisi huruf, angka, tanda hubung (-), atau garis miring (/), maksimal 30 karakter.',
                'Kelas ditulis dengan angka: "12" untuk satu rombel atau "12-1" untuk tingkat dengan nomor rombel.',
                'Jurusan dan Kelas harus sudah terdaftar di menu Data Jurusan dan Data Kelas.',
                'Status yang diperbolehkan: Aktif, Nonaktif, atau Lulus.',
                'Baris contoh hanya panduan. Ganti atau hapus baris contoh sebelum file diimpor.',
                'Simpan file sebagai .xlsx lalu impor melalui tombol Import di halaman Manajemen Akun.',
            ],
        ];
    }

    /**
     * @return array{title: string, headers: array<int, string>, example: array<int, string>, text_columns: array<int, int>, guide: array<int, string>}
     */
    protected function kelasDefinition(): array
    {
        $jurusanRpl = $this->contohJurusan();
        $jurusanTkj = $this->contohJurusanAlternatif($jurusanRpl);
        $wali = $this->contohWaliKelas();

        return [
            'title' => 'Data Kelas',
            'headers' => ['No', 'Kelas', 'Jurusan', 'Wali Kelas'],
            'example' => ['1', '10-1', $jurusanRpl, $wali],
            'text_columns' => [1, 2, 3, 4],
            'guide' => [
                'Isi data mulai baris 2. Baris 1 berisi nama kolom dan tidak boleh diubah.',
                'Kolom No hanya nomor urut dan boleh diisi berurutan.',
                'Kolom Kelas, Jurusan, dan Wali Kelas wajib diisi sesuai kebutuhan data; kolom Wali Kelas boleh diisi "-" jika belum ada wali kelas.',
                'Kelas ditulis dalam satu identitas, contoh: 10-1, 10-2, 11-1, 12-1. Tingkat dan rombel digabung dalam kolom Kelas.',
                'Jurusan harus sudah terdaftar di menu Data Jurusan. Sistem tidak membuat jurusan baru secara otomatis.',
                'Wali Kelas harus cocok dengan nama Guru yang sudah terdaftar di sistem. Isi "-" atau kosongkan jika belum ada wali kelas.',
                'Satu kombinasi Kelas dan Jurusan hanya boleh didaftarkan satu kali.',
                'Jumlah siswa tidak diisi dari Excel; sistem menghitungnya otomatis dari data siswa aktual.',
                'Baris contoh hanya panduan. Ganti atau hapus baris contoh sebelum file diimpor.',
                'Simpan file sebagai .xlsx lalu impor melalui tombol Import di halaman Manajemen Akun.',
            ],
        ];
    }

    /**
     * @return array{title: string, headers: array<int, string>, example: array<int, string>, text_columns: array<int, int>, guide: array<int, string>}
     */
    protected function jurusanDefinition(): array
    {
        return [
            'title' => 'Data Jurusan',
            'headers' => ['No', 'Jurusan', 'Status'],
            'example' => ['1', $this->contohJurusan(), 'Aktif'],
            'text_columns' => [1, 2, 3],
            'guide' => [
                'Isi data mulai baris 2. Baris 1 berisi nama kolom dan tidak boleh diubah.',
                'Kolom No hanya nomor urut dan boleh diisi berurutan.',
                'Kolom Jurusan dan Status wajib diisi.',
                'Nama Jurusan maksimal 120 karakter dan tidak boleh sama dengan jurusan yang sudah terdaftar.',
                'Status yang diperbolehkan: Aktif atau Nonaktif.',
                'Jumlah kelas dan jumlah siswa tidak diisi dari Excel; sistem menghitungnya otomatis dari data aktual.',
                'Baris contoh hanya panduan. Ganti atau hapus baris contoh sebelum file diimpor.',
                'Simpan file sebagai .xlsx lalu impor melalui tombol Import di halaman Manajemen Akun.',
            ],
        ];
    }

    /**
     * @return array{title: string, headers: array<int, string>, example: array<int, string>, text_columns: array<int, int>, guide: array<int, string>}
     */
    protected function mataPelajaranDefinition(): array
    {
        return [
            'title' => 'Data Mata Pelajaran',
            'headers' => ['Kode', 'Nama Mata Pelajaran'],
            'example' => ['MAT', 'Matematika'],
            'text_columns' => [1, 2],
            'guide' => [
                'Isi data mulai baris 2. Baris 1 berisi nama kolom dan tidak boleh diubah.',
                'Semua kolom wajib diisi; jangan mengosongkan kolom mana pun.',
                'Kode maksimal 20 karakter dan hanya boleh berisi huruf, angka, tanda hubung (-), titik (.), atau garis miring (/).',
                'Nama Mata Pelajaran maksimal 120 karakter dan tidak boleh sama dengan mata pelajaran yang sudah terdaftar.',
                'Baris contoh hanya panduan. Ganti atau hapus baris contoh sebelum file diimpor.',
                'Simpan file sebagai .xlsx lalu impor melalui tombol Import di halaman Manajemen Akun.',
            ],
        ];
    }

    /**
     * @return array{title: string, headers: array<int, string>, example: array<int, string>, text_columns: array<int, int>, guide: array<int, string>}
     */
    protected function ruanganDefinition(): array
    {
        return [
            'title' => 'Data Ruangan',
            'headers' => ['Kode Ruangan', 'Status Ruangan'],
            'example' => ['E-201', 'Aktif'],
            'text_columns' => [1, 2],
            'guide' => [
                'Isi data mulai baris 2. Baris 1 berisi nama kolom dan tidak boleh diubah.',
                'Kolom Kode Ruangan dan Status Ruangan wajib diisi.',
                'Kode Ruangan maksimal 30 karakter dan harus unik (contoh: E-201, R.101, R.102).',
                'Status Ruangan yang diperbolehkan hanya Aktif atau Nonaktif.',
                'Data Ruangan tidak menggunakan kolom nama ruangan, jenis, kapasitas, atau deskripsi tambahan.',
                'Baris contoh hanya panduan. Ganti atau hapus baris contoh sebelum file diimpor.',
                'Simpan file sebagai .xlsx lalu impor melalui tombol Import di halaman Manajemen Akun.',
            ],
        ];
    }

    /**
     * Isi sheet data: header di baris 1 dan satu baris contoh di baris 2.
     *
     * @param  array{title: string, headers: array<int, string>, example: array<int, string>, text_columns: array<int, int>, guide: array<int, string>}  $definition
     */
    protected function writeDataSheet(Worksheet $ws, array $definition): void
    {
        $headers = $definition['headers'];
        $example = $definition['example'];
        $textColumns = array_flip($definition['text_columns']);
        $jumlahKolom = count($headers);
        $lastColumn = Coordinate::stringFromColumnIndex($jumlahKolom);

        foreach ($headers as $index => $header) {
            $ws->setCellValueExplicit([$index + 1, 1], (string) $header, DataType::TYPE_STRING);
        }

        $ws->getStyle("A1:{$lastColumn}1")->applyFromArray([
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => XlsxExportService::WARNA_PRIMARY],
            ],
            'font' => [
                'name' => 'Calibri',
                'size' => 11,
                'bold' => true,
                'color' => ['argb' => 'FFFFFFFF'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
        ]);
        $ws->getRowDimension(1)->setRowHeight(26);

        foreach ($example as $index => $value) {
            $column = $index + 1;
            $cell = $ws->getCell([$column, 2]);

            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            if (isset($textColumns[$column])) {
                $cell->getStyle()->getNumberFormat()->setFormatCode('@');
            }

            $cell->getStyle()->applyFromArray([
                'font' => [
                    'name' => 'Calibri',
                    'size' => 10,
                    'color' => ['argb' => XlsxExportService::WARNA_TULISAN],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_LEFT,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => XlsxExportService::WARNA_BARIS_GENAP],
                ],
            ]);
        }
        $ws->getRowDimension(2)->setRowHeight(22);

        // Baris kosong untuk pengisian data berikutnya (tetap bergaya tabel).
        for ($column = 1; $column <= $jumlahKolom; $column++) {
            $cell = $ws->getCell([$column, 3]);
            $cell->setValueExplicit('', DataType::TYPE_STRING);
            if (isset($textColumns[$column])) {
                $cell->getStyle()->getNumberFormat()->setFormatCode('@');
            }
            $cell->getStyle()->applyFromArray([
                'font' => ['name' => 'Calibri', 'size' => 10, 'color' => ['argb' => XlsxExportService::WARNA_TULISAN]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);
        }
        $ws->getRowDimension(3)->setRowHeight(22);

        $ws->getStyle("A1:{$lastColumn}3")->getBorders()->applyFromArray([
            'allBorders' => [
                'borderStyle' => Border::BORDER_THIN,
                'color' => ['argb' => XlsxExportService::WARNA_GARIS],
            ],
            'outline' => [
                'borderStyle' => Border::BORDER_THIN,
                'color' => ['argb' => XlsxExportService::WARNA_GARIS_TEBAL],
            ],
        ]);

        foreach ($headers as $index => $header) {
            $terpanjang = max(mb_strlen($header), mb_strlen((string) ($example[$index] ?? '')));
            $lebarMinimum = $header === 'Kelas yang Diampu' ? 48 : 14;

            $ws->getColumnDimensionByColumn($index + 1)
                ->setWidth(min(max($terpanjang + 4, $lebarMinimum), 60));
        }

        $ws->freezePane('A2');
        $ws->setAutoFilter("A1:{$lastColumn}3");
        $ws->getPageSetup()->setOrientation('landscape');
        $ws->getPageSetup()->setFitToWidth(1);
        $ws->getPageSetup()->setFitToHeight(0);
    }

    /**
     * Sheet petunjuk pengisian, dipisah dari sheet data supaya header data
     * tetap berada di baris pertama saat diimpor.
     *
     * @param  array{title: string, headers: array<int, string>, example: array<int, string>, text_columns: array<int, int>, guide: array<int, string>}  $definition
     */
    protected function writeGuideSheet(Worksheet $ws, array $definition): void
    {
        $ws->mergeCells('A1:B1');
        $ws->setCellValueExplicit('A1', 'Petunjuk Pengisian Template '.$definition['title'], DataType::TYPE_STRING);
        $ws->getStyle('A1')->applyFromArray([
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => XlsxExportService::WARNA_NAVY],
            ],
            'font' => [
                'name' => 'Calibri',
                'size' => 14,
                'bold' => true,
                'color' => ['argb' => 'FFFFFFFF'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $ws->getRowDimension(1)->setRowHeight(30);

        $ws->mergeCells('A2:B2');
        $kolomWajib = implode(', ', $definition['headers']);
        $catatan = $definition['title'] === 'Data Guru'
            ? 'Kolom wajib: NIP, Nama, Email, Mata Pelajaran, Status. Kelas yang Diampu boleh dikosongkan jika penugasan belum diatur.'
            : 'Kolom wajib: '.$kolomWajib.'.';
        $ws->setCellValueExplicit('A2', $catatan, DataType::TYPE_STRING);
        $ws->getStyle('A2')->applyFromArray([
            'font' => [
                'name' => 'Calibri',
                'size' => 10,
                'italic' => true,
                'color' => ['argb' => XlsxExportService::WARNA_TULISAN],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $ws->getRowDimension(2)->setRowHeight(20);

        $row = 4;

        foreach ($definition['guide'] as $index => $instruction) {
            $ws->setCellValueExplicit([1, $row], ($index + 1).'. '.$instruction, DataType::TYPE_STRING);
            $ws->getStyle([1, $row])->applyFromArray([
                'font' => [
                    'name' => 'Calibri',
                    'size' => 10,
                    'color' => ['argb' => XlsxExportService::WARNA_TULISAN],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_LEFT,
                    'vertical' => Alignment::VERTICAL_TOP,
                    'wrapText' => true,
                ],
            ]);
            $ws->getRowDimension($row)->setRowHeight(30);

            $row++;
        }

        $ws->getColumnDimension('A')->setWidth(105);
        $ws->getColumnDimension('B')->setWidth(20);
    }

    protected function contohMataPelajaran(): string
    {
        $nama = MataPelajaran::query()->orderBy('nama')->value('nama');

        return $nama !== null && trim((string) $nama) !== ''
            ? trim((string) $nama)
            : 'Matematika';
    }

    protected function contohJurusan(): string
    {
        $nama = Jurusan::query()->orderBy('nama')->value('nama');

        if ($nama === null || trim((string) $nama) === '') {
            $nama = KelasRombel::query()->orderBy('jurusan')->value('jurusan');
        }

        return $nama !== null && trim((string) $nama) !== ''
            ? trim((string) $nama)
            : 'Rekayasa Perangkat Lunak';
    }

    protected function contohJurusanAlternatif(string $selain = ''): string
    {
        $nama = Jurusan::query()
            ->when($selain !== '', fn ($q) => $q->where('nama', '!=', $selain))
            ->orderBy('nama')
            ->value('nama');

        if ($nama !== null && trim((string) $nama) !== '') {
            return trim((string) $nama);
        }

        return $selain !== 'Teknik Komputer Jaringan' ? 'Teknik Komputer Jaringan' : 'Rekayasa Perangkat Lunak';
    }

    protected function contohWaliKelas(): string
    {
        $nama = User::query()->where('role', 'guru')->orderBy('name')->value('name');

        return $nama !== null && trim((string) $nama) !== '' ? trim((string) $nama) : 'Budi Santoso, S.Pd.';
    }

    protected function contohKelas(string $jurusan): string
    {
        $kelas = KelasRombel::query()
            ->where('jurusan', $jurusan)
            ->orderBy('kelas')
            ->value('kelas');

        return $kelas !== null && trim((string) $kelas) !== ''
            ? Kelas::normalize((string) $kelas)
            : '12-1';
    }

    protected function contohKelasDiampu(): string
    {
        $rombel = KelasRombel::query()
            ->orderBy('jurusan')
            ->orderBy('kelas')
            ->get(['kelas', 'jurusan'])
            ->map(fn (KelasRombel $item) => Kelas::normalize((string) $item->kelas).' - '.trim((string) $item->jurusan))
            ->filter(fn (string $item) => ! str_starts_with($item, ' -') && ! str_ends_with($item, '- '))
            ->unique()
            ->values();

        if ($rombel->count() >= 2) {
            return $rombel->take(3)->implode('; ');
        }

        return '10-1 - Rekayasa Perangkat Lunak; 10-2 - Rekayasa Perangkat Lunak; 11-1 - Teknik Komputer Jaringan';
    }
}
