<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JamBelajarKonfigurasi extends Model
{
    use HasFactory;

    public const GRUP_SENIN_KAMIS = 'senin_kamis';

    public const GRUP_JUMAT = 'jumat';

    public const HARI_SENIN_KAMIS = ['Senin', 'Selasa', 'Rabu', 'Kamis'];

    public const HARI_JUMAT = ['Jumat'];

    public const HARI_OPERASIONAL = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'];

    protected $table = 'jam_belajar_konfigurasi';

    protected $fillable = [
        'jam_masuk',
        'jam_selesai',
        'jam_masuk_senin_kamis',
        'jam_selesai_senin_kamis',
        'jam_masuk_jumat',
        'jam_selesai_jumat',
        'keterangan',
        'hari_aktif',
    ];

    protected $casts = [
        'hari_aktif' => 'array',
    ];

    public function sesi(): HasMany
    {
        return $this->hasMany(SesiJamBelajar::class, 'jam_belajar_konfigurasi_id');
    }

    public function setHariAktifAttribute(mixed $nilai): void
    {
        $hari = is_array($nilai) ? array_map('strval', $nilai) : [];
        $bersih = array_values(array_intersect(self::HARI_OPERASIONAL, $hari));

        $this->attributes['hari_aktif'] = json_encode(
            $bersih === [] ? self::HARI_OPERASIONAL : $bersih
        );
    }

    public function grupUntuk(string $hari): ?string
    {
        if (in_array($hari, self::HARI_SENIN_KAMIS, true)) {
            return self::GRUP_SENIN_KAMIS;
        }

        if (in_array($hari, self::HARI_JUMAT, true)) {
            return self::GRUP_JUMAT;
        }

        return null;
    }

    /** @return array{mulai: string, selesai: string} */
    public function rentangGrup(string $grup): array
    {
        if ($grup === self::GRUP_JUMAT) {
            return [
                'mulai' => substr((string) ($this->jam_masuk_jumat ?? $this->jam_masuk), 0, 5),
                'selesai' => substr((string) ($this->jam_selesai_jumat ?? $this->jam_selesai), 0, 5),
            ];
        }

        return [
            'mulai' => substr((string) ($this->jam_masuk_senin_kamis ?? $this->jam_masuk), 0, 5),
            'selesai' => substr((string) ($this->jam_selesai_senin_kamis ?? $this->jam_selesai), 0, 5),
        ];
    }

    /** @return array{mulai: string, selesai: string}|null */
    public function rentang(string $hari): ?array
    {
        $grup = $this->grupUntuk($hari);

        return $grup === null ? null : $this->rentangGrup($grup);
    }

    /** @return array<int, array{grup: string, hari: array<int, string>, mulai: string, selesai: string}> */
    public function rentangSemua(): array
    {
        return [
            [
                'grup' => self::GRUP_SENIN_KAMIS,
                'hari' => self::HARI_SENIN_KAMIS,
                ...$this->rentangGrup(self::GRUP_SENIN_KAMIS),
            ],
            [
                'grup' => self::GRUP_JUMAT,
                'hari' => self::HARI_JUMAT,
                ...$this->rentangGrup(self::GRUP_JUMAT),
            ],
        ];
    }

    public function jamMasukLabel(): string
    {
        return $this->rentangGrup(self::GRUP_SENIN_KAMIS)['mulai'];
    }

    public function jamSelesaiLabel(): string
    {
        return $this->rentangGrup(self::GRUP_SENIN_KAMIS)['selesai'];
    }
}
