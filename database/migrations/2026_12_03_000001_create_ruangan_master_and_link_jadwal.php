<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tooLongLabels = DB::table('jadwal')->whereNotNull('ruang')->get(['id', 'ruang'])
            ->filter(fn ($row): bool => mb_strlen((string) $row->ruang) > 120)
            ->pluck('id')->values()->all();
        if ($tooLongLabels !== []) {
            throw new RuntimeException('Label jadwal.ruang melebihi kapasitas ruangan.nama (120); tidak ada relasi yang diubah. ID jadwal: '.implode(', ', $tooLongLabels));
        }

        if (! Schema::hasTable('ruangan')) {
            Schema::create('ruangan', function (Blueprint $table): void {
                $table->id();
                $table->string('kode', 30)->unique();
                $table->string('nama', 120);
                $table->string('jenis', 60)->default('Ruangan Lainnya');
                $table->unsignedInteger('kapasitas')->nullable();
                $table->string('lokasi', 120)->nullable();
                $table->text('keterangan')->nullable();
                $table->string('status', 20)->default('Aktif');
                $table->timestamps();
                $table->index(['status', 'nama']);
            });
        }

        $requiredRoomColumns = ['id', 'kode', 'nama', 'jenis', 'kapasitas', 'lokasi', 'keterangan', 'status', 'created_at', 'updated_at'];
        $missingRoomColumns = array_values(array_filter($requiredRoomColumns, fn (string $column): bool => ! Schema::hasColumn('ruangan', $column)));
        if ($missingRoomColumns !== []) {
            throw new RuntimeException('Tabel ruangan sudah ada tetapi strukturnya belum lengkap. Tidak ada data yang diubah; kolom yang perlu diperiksa: '.implode(', ', $missingRoomColumns));
        }

        $canonical = static fn (string $name): string => mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($name)));
        $existingGroups = DB::table('ruangan')->select('id', 'nama')->orderBy('id')->get()->groupBy(fn ($room): string => $canonical((string) $room->nama));
        $ambiguousExisting = $existingGroups->filter(fn ($items): bool => $items->count() > 1);
        if ($ambiguousExisting->isNotEmpty()) {
            $keys = $ambiguousExisting->keys()->implode(', ');
            throw new RuntimeException('Ada master ruangan yang hanya berbeda kapitalisasi atau spasi; tidak ada relasi yang diubah. Periksa nama: '.$keys);
        }
        $roomsByCanonical = $existingGroups->map(fn ($items) => (int) $items->first()->id);

        $roomIndexes = collect(Schema::getIndexes('ruangan'));
        $hasUniqueCode = $roomIndexes->contains(fn (array $index): bool => ($index['columns'] ?? []) === ['kode'] && ($index['unique'] ?? false));
        if (! $hasUniqueCode) {
            $duplicateCodes = DB::table('ruangan')->select('kode')->groupBy('kode')->havingRaw('COUNT(*) > 1')->limit(10)->pluck('kode')->all();
            if ($duplicateCodes !== []) {
                throw new RuntimeException('Tabel ruangan memiliki kode duplikat; unique index tidak ditambahkan. Periksa kode: '.implode(', ', $duplicateCodes));
            }
            Schema::table('ruangan', function (Blueprint $table): void {
                $table->unique('kode', 'ruangan_kode_unique');
            });
        }
        if (! Schema::hasIndex('ruangan', ['status', 'nama'])) {
            Schema::table('ruangan', function (Blueprint $table): void {
                $table->index(['status', 'nama'], 'ruangan_status_nama_index');
            });
        }

        if (! Schema::hasColumn('jadwal', 'room_id')) {
            Schema::table('jadwal', function (Blueprint $table): void {
                $table->unsignedBigInteger('room_id')->nullable()->after('ruang');
            });
        }

        $roomIdColumn = collect(Schema::getColumns('jadwal'))->firstWhere('name', 'room_id');
        if (! ($roomIdColumn['nullable'] ?? false)) {
            throw new RuntimeException('jadwal.room_id sudah ada tetapi NOT NULL. Migrasi dihentikan agar jadwal lama tidak tertimpa.');
        }

        $roomForeign = collect(Schema::getForeignKeys('jadwal'))
            ->first(fn (array $foreign): bool => ($foreign['columns'] ?? []) === ['room_id']);
        if ($roomForeign !== null) {
            if (($roomForeign['foreign_table'] ?? null) !== 'ruangan'
                || ($roomForeign['foreign_columns'] ?? []) !== ['id']
                || strtolower((string) ($roomForeign['on_delete'] ?? '')) !== 'restrict') {
                throw new RuntimeException('Foreign key jadwal.room_id sudah ada tetapi tidak sesuai dengan ruangan.id ON DELETE RESTRICT.');
            }
        } else {
            $orphanRoomIds = DB::table('jadwal as j')
                ->leftJoin('ruangan as r', 'r.id', '=', 'j.room_id')
                ->whereNotNull('j.room_id')
                ->whereNull('r.id')
                ->limit(20)
                ->pluck('j.id')
                ->all();
            if ($orphanRoomIds !== []) {
                throw new RuntimeException('Foreign key room_id tidak ditambahkan karena terdapat jadwal dengan ruangan yang tidak ditemukan. ID jadwal: '.implode(', ', $orphanRoomIds));
            }

            Schema::table('jadwal', function (Blueprint $table): void {
                $table->foreign('room_id', 'jadwal_room_id_foreign')->references('id')->on('ruangan')->restrictOnDelete();
            });
        }

        // Widening preserves every existing room label and avoids truncation.
        Schema::table('jadwal', function (Blueprint $table): void {
            $table->string('ruang', 120)->nullable()->change();
        });

        $rows = DB::table('jadwal')->select('id', 'ruang', 'room_id')->orderBy('id')->get();

        $legacyGroups = $rows
            ->filter(fn ($row): bool => $row->ruang !== null && trim((string) $row->ruang) !== '')
            ->groupBy(fn ($row): string => $canonical((string) $row->ruang));

        $nextLegacy = 1;
        foreach ($legacyGroups as $key => $items) {
            if (isset($roomsByCanonical[$key])) {
                $roomId = $roomsByCanonical[$key];
            } else {
                $displayName = trim((string) $items->first()->ruang);
                do {
                    $code = sprintf('LEGACY-%03d', $nextLegacy++);
                } while (DB::table('ruangan')->where('kode', $code)->exists());

                $roomId = (int) DB::table('ruangan')->insertGetId([
                    'kode' => $code,
                    'nama' => $displayName,
                    'jenis' => 'Ruangan Lainnya',
                    'kapasitas' => null,
                    'status' => 'Aktif',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $roomsByCanonical[$key] = $roomId;
            }

            foreach ($items as $row) {
                if ($row->room_id === null) {
                    DB::table('jadwal')->where('id', $row->id)->whereNull('room_id')->update(['room_id' => $roomId]);
                }
            }
        }
    }

    public function down(): void
    {
        // This migration adopts existing labels and may create Admin-managed
        // rooms after deployment. Dropping the relation/master would lose data.
    }
};
