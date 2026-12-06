<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('jadwal', 'sesi_id')) {
            Schema::table('jadwal', function (Blueprint $table): void {
                $table->foreignId('sesi_id')
                    ->nullable()
                    ->after('ruang');
            });
        }

        $sesiColumn = collect(Schema::getColumns('jadwal'))->firstWhere('name', 'sesi_id');
        if (! ($sesiColumn['nullable'] ?? false)) {
            throw new RuntimeException('jadwal.sesi_id sudah ada tetapi NOT NULL; backfill dihentikan agar jadwal lama tidak tertimpa.');
        }

        $foreign = collect(Schema::getForeignKeys('jadwal'))
            ->first(fn (array $key): bool => ($key['columns'] ?? []) === ['sesi_id']);
        if ($foreign === null) {
            $orphans = DB::table('jadwal as j')->leftJoin('sesi_jam_belajar as s', 's.id', '=', 'j.sesi_id')
                ->whereNotNull('j.sesi_id')->whereNull('s.id')->limit(20)->pluck('j.id')->all();
            if ($orphans !== []) {
                throw new RuntimeException('Foreign key jadwal.sesi_id tidak ditambahkan karena sesi tidak ditemukan; ID jadwal: '.implode(', ', $orphans));
            }
            Schema::table('jadwal', function (Blueprint $table): void {
                $table->foreign('sesi_id', 'jadwal_sesi_id_foreign')->references('id')->on('sesi_jam_belajar')->nullOnDelete();
            });
        } elseif (($foreign['foreign_table'] ?? null) !== 'sesi_jam_belajar'
            || ($foreign['foreign_columns'] ?? []) !== ['id']
            || strtolower((string) ($foreign['on_delete'] ?? '')) !== 'set null') {
            throw new RuntimeException('Foreign key jadwal.sesi_id sudah ada tetapi tidak sesuai dengan sesi_jam_belajar.id ON DELETE SET NULL.');
        }

        $konfigurasiId = (int) DB::table('jam_belajar_konfigurasi')->value('id');

        if ($konfigurasiId === 0) {
            return;
        }

        $unmapped = [];
        DB::table('jadwal')
            ->select('jam_mulai', 'jam_selesai')
            ->distinct()
            ->orderBy('jam_mulai')
            ->get()
            ->each(function (object $baris) use ($konfigurasiId, &$unmapped): void {
                $mulai = substr((string) $baris->jam_mulai, 0, 5);
                $selesai = substr((string) $baris->jam_selesai, 0, 5);

                $sesi = DB::table('sesi_jam_belajar')
                    ->where('jam_belajar_konfigurasi_id', $konfigurasiId)
                    ->where('jam_mulai', $mulai)
                    ->where('jam_selesai', $selesai)
                    ->first();

                if ($sesi === null) {
                    $startConflict = DB::table('sesi_jam_belajar')
                        ->where('jam_belajar_konfigurasi_id', $konfigurasiId)
                        ->where('jam_mulai', $mulai)
                        ->exists();

                    if ($startConflict) {
                        $unmapped = array_merge($unmapped, DB::table('jadwal')
                            ->whereNull('sesi_id')
                            ->whereRaw('substr(jam_mulai, 1, 5) = ?', [$mulai])
                            ->whereRaw('substr(jam_selesai, 1, 5) = ?', [$selesai])
                            ->pluck('id')->map(fn ($id): int => (int) $id)->all());
                        return;
                    }

                    $urutan = (int) DB::table('sesi_jam_belajar')
                        ->where('jam_belajar_konfigurasi_id', $konfigurasiId)
                        ->max('urutan') + 1;

                    $sesiId = DB::table('sesi_jam_belajar')->insertGetId([
                        'jam_belajar_konfigurasi_id' => $konfigurasiId,
                        'nama' => 'Sesi Tersimpan',
                        'jenis' => 'pelajaran',
                        'urutan' => $urutan,
                        'jam_mulai' => $mulai,
                        'jam_selesai' => $selesai,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } else {
                    $sesiId = (int) $sesi->id;
                }

                DB::table('jadwal')
                    ->whereNull('sesi_id')
                    ->whereRaw('substr(jam_mulai, 1, 5) = ?', [$mulai])
                    ->whereRaw('substr(jam_selesai, 1, 5) = ?', [$selesai])
                    ->update(['sesi_id' => $sesiId]);
            });

        if ($unmapped !== []) {
            Log::warning('Backfill sesi menyisakan jadwal dengan waktu mulai yang sama tetapi waktu selesai berbeda. Perlu keputusan Admin.', [
                'jadwal_ids' => array_values(array_unique($unmapped)),
            ]);
        }
    }

    public function down(): void
    {
        // Keep the relation because a later session may already be in use.
    }
};
