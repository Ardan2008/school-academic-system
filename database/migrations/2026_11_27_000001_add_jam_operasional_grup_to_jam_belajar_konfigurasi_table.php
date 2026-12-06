<?php

use App\Models\JamBelajarKonfigurasi;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columns = [
            'jam_masuk_senin_kamis' => fn (Blueprint $table) => $table->time('jam_masuk_senin_kamis')->default('06:45')->after('jam_selesai'),
            'jam_selesai_senin_kamis' => fn (Blueprint $table) => $table->time('jam_selesai_senin_kamis')->default('15:00')->after('jam_masuk_senin_kamis'),
            'jam_masuk_jumat' => fn (Blueprint $table) => $table->time('jam_masuk_jumat')->default('06:45')->after('jam_selesai_senin_kamis'),
            'jam_selesai_jumat' => fn (Blueprint $table) => $table->time('jam_selesai_jumat')->default('11:00')->after('jam_masuk_jumat'),
        ];
        foreach ($columns as $name => $addColumn) {
            if (! Schema::hasColumn('jam_belajar_konfigurasi', $name)) {
                Schema::table('jam_belajar_konfigurasi', $addColumn);
            }
        }

        $baris = DB::table('jam_belajar_konfigurasi')->orderBy('id')->first();

        if ($baris === null) {
            return;
        }

        $hariAktif = json_decode((string) $baris->hari_aktif, true);
        $hariAktif = is_array($hariAktif)
            ? array_values(array_intersect(JamBelajarKonfigurasi::HARI_OPERASIONAL, $hariAktif))
            : JamBelajarKonfigurasi::HARI_OPERASIONAL;

        if ($hariAktif === []) {
            $hariAktif = JamBelajarKonfigurasi::HARI_OPERASIONAL;
        }

        $jamMasuk = substr((string) $baris->jam_masuk, 0, 5);
        $jamSelesai = substr((string) $baris->jam_selesai, 0, 5);

        DB::table('jam_belajar_konfigurasi')
            ->where('id', $baris->id)
            ->update([
                'jam_masuk' => $jamMasuk,
                'jam_selesai' => $jamSelesai,
                'jam_masuk_senin_kamis' => $jamMasuk,
                'jam_selesai_senin_kamis' => $jamSelesai,
                'jam_masuk_jumat' => $jamMasuk,
                'jam_selesai_jumat' => min($jamSelesai, '11:00'),
                'hari_aktif' => json_encode($hariAktif),
            ]);
    }

    public function down(): void
    {
        // Keep any operating hours edited by Admin on rollback.
    }
};
