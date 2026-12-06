<?php

namespace App\Http\Controllers\Concerns;

use App\Models\LampiranPengumpulanTugas;
use App\Support\FilePengumpulan;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait MelayaniLampiranPengumpulan
{
    private function responseLampiranPengumpulan(LampiranPengumpulanTugas $lampiran, bool $unduh): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($lampiran->file_path), 404);

        $headers = [
            'Content-Type' => $lampiran->mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ];
        $nama = FilePengumpulan::namaAman($lampiran->nama_file);

        if ($unduh || ! FilePengumpulan::bisaDipratinjau($lampiran->mime_type)) {
            return $disk->download($lampiran->file_path, $nama, $headers);
        }

        return $disk->response($lampiran->file_path, $nama, $headers);
    }
}
