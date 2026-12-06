<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

final class FilePengumpulan
{
    public const MAX_UKURAN_KB = 10240;

    public const MAX_FILE = 5;

    public const MIME = [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/vnd.ms-word'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'xls' => ['application/vnd.ms-excel'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'ppt' => ['application/vnd.ms-powerpoint'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
    ];

    public static function aturan(): array
    {
        return [
            'sometimes',
            'array',
            'max:'.self::MAX_FILE,
        ];
    }

    public static function aturanFile(): array
    {
        return [
            'file',
            'max:'.self::MAX_UKURAN_KB,
            'mimes:'.implode(',', array_keys(self::MIME)),
            'mimetypes:'.implode(',', array_unique(array_merge(...array_values(self::MIME)))),
        ];
    }

    public static function pesanValidasi(): array
    {
        return [
            'lampiran.array' => 'Daftar lampiran tidak valid.',
            'lampiran.max' => 'Maksimal 5 file dapat dikumpulkan.',
            'lampiran.*.file' => 'Salah satu lampiran tidak valid.',
            'lampiran.*.max' => 'Ukuran setiap file maksimal 10 MB.',
            'lampiran.*.mimes' => 'Format file tidak didukung. Gunakan PDF, DOC, DOCX, XLS, XLSX, PPT, PPTX, JPG, JPEG, atau PNG.',
            'lampiran.*.mimetypes' => 'Isi file tidak sesuai dengan format yang diizinkan.',
        ];
    }

    public static function ekstensi(UploadedFile $file): string
    {
        return strtolower((string) $file->getClientOriginalExtension());
    }

    public static function mime(UploadedFile $file): string
    {
        return strtolower((string) $file->getMimeType());
    }

    public static function namaAman(string $nama): string
    {
        $ekstensi = strtolower((string) pathinfo($nama, PATHINFO_EXTENSION));
        $dasar = (string) pathinfo($nama, PATHINFO_FILENAME);
        $dasar = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^A-Za-z0-9._ -]+/u', '_', $dasar)));

        return mb_substr($dasar !== '' ? $dasar : 'lampiran', 0, max(1, 220 - strlen($ekstensi) - 1)).'.'.$ekstensi;
    }

    public static function namaAcak(string $ekstensi): string
    {
        return date('Ymd').'_'.Str::random(32).'.'.$ekstensi;
    }

    public static function ukuran(?int $byte): string
    {
        if ($byte === null) {
            return '—';
        }

        if ($byte < 1024) {
            return $byte.' B';
        }

        $nilai = $byte / 1024;
        foreach (['KB', 'MB', 'GB'] as $satuan) {
            if ($nilai < 1024 || $satuan === 'GB') {
                return number_format($nilai, $nilai >= 100 ? 0 : 1, ',', '.').' '.$satuan;
            }
            $nilai /= 1024;
        }

        return number_format($nilai, 1, ',', '.').' GB';
    }

    public static function bisaDipratinjau(?string $mime): bool
    {
        return in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true);
    }
}
