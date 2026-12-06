<?php

namespace App\Models;

use App\Support\FilePengumpulan;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LampiranPengumpulanTugas extends Model
{
    protected $table = 'lampiran_pengumpulan_tugas';

    protected $fillable = [
        'pengumpulan_tugas_id',
        'file_path',
        'nama_file',
        'mime_type',
        'ekstensi',
        'ukuran_bytes',
    ];

    protected function casts(): array
    {
        return [
            'pengumpulan_tugas_id' => 'integer',
            'ukuran_bytes' => 'integer',
        ];
    }

    protected function ukuran(): Attribute
    {
        return Attribute::get(fn () => FilePengumpulan::ukuran($this->ukuran_bytes));
    }

    protected function bisaDipratinjau(): Attribute
    {
        return Attribute::get(fn () => FilePengumpulan::bisaDipratinjau($this->mime_type));
    }

    public function pengumpulan(): BelongsTo
    {
        return $this->belongsTo(PengumpulanTugas::class, 'pengumpulan_tugas_id');
    }
}
