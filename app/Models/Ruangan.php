<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ruangan extends Model
{
    protected $table = 'ruangan';

    protected $fillable = [
        'kode',
        'status',
    ];

    public function jadwal(): HasMany
    {
        return $this->hasMany(JadwalPelajaran::class, 'room_id');
    }

    public function label(): string
    {
        return trim((string) $this->kode);
    }
}
