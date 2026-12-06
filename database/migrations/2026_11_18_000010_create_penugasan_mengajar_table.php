<?php

use App\Support\Kelas;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('penugasan_mengajar')) {
            Schema::create('penugasan_mengajar', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('guru_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('mata_pelajaran_id')->constrained('mata_pelajaran')->cascadeOnDelete();
                $table->foreignId('kelas_id')->constrained('kelas')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['guru_id', 'mata_pelajaran_id', 'kelas_id'], 'penugasan_guru_mapel_kelas_unik');
                $table->index(['guru_id', 'mata_pelajaran_id'], 'penugasan_guru_mapel_index');
            });
        }

        $required = ['id', 'guru_id', 'mata_pelajaran_id', 'kelas_id', 'created_at', 'updated_at'];
        $missing = array_values(array_filter($required, fn (string $column): bool => ! Schema::hasColumn('penugasan_mengajar', $column)));
        if ($missing !== []) {
            throw new RuntimeException('Tabel penugasan_mengajar terbentuk sebagian; kolom tidak tersedia: '.implode(', ', $missing));
        }

        foreach ([
            'guru_id' => ['users', 'cascade'],
            'mata_pelajaran_id' => ['mata_pelajaran', 'cascade'],
            'kelas_id' => ['kelas', 'cascade'],
        ] as $column => [$parent, $onDelete]) {
            $foreign = collect(Schema::getForeignKeys('penugasan_mengajar'))
                ->first(fn (array $key): bool => ($key['columns'] ?? []) === [$column]);
            if ($foreign !== null) {
                if (($foreign['foreign_table'] ?? null) !== $parent
                    || ($foreign['foreign_columns'] ?? []) !== ['id']
                    || strtolower((string) ($foreign['on_delete'] ?? '')) !== $onDelete) {
                    throw new RuntimeException("Foreign key penugasan_mengajar.{$column} sudah ada tetapi tidak sesuai dengan {$parent}.id.");
                }
                continue;
            }

            $orphans = DB::table('penugasan_mengajar as assignment')
                ->leftJoin($parent, $parent.'.id', '=', 'assignment.'.$column)
                ->whereNull($parent.'.id')
                ->limit(20)
                ->pluck('assignment.id')
                ->all();
            if ($orphans !== []) {
                throw new RuntimeException("Foreign key penugasan_mengajar.{$column} tidak ditambahkan karena data induk tidak ditemukan. ID relasi: ".implode(', ', $orphans));
            }

            Schema::table('penugasan_mengajar', function (Blueprint $table) use ($column, $parent, $onDelete): void {
                $foreign = $table->foreign($column, 'penugasan_mengajar_'.$column.'_foreign')->references('id')->on($parent);
                if ($onDelete === 'cascade') {
                    $foreign->cascadeOnDelete();
                }
            });
        }

        $indexes = collect(Schema::getIndexes('penugasan_mengajar'));
        $unique = $indexes->first(fn (array $index): bool => ($index['columns'] ?? []) === ['guru_id', 'mata_pelajaran_id', 'kelas_id'] && ($index['unique'] ?? false));
        if ($unique === null) {
            $duplicates = DB::table('penugasan_mengajar')
                ->select('guru_id', 'mata_pelajaran_id', 'kelas_id')
                ->groupBy('guru_id', 'mata_pelajaran_id', 'kelas_id')
                ->havingRaw('COUNT(*) > 1')
                ->limit(20)
                ->get();
            if ($duplicates->isNotEmpty()) {
                throw new RuntimeException('Penugasan lama memiliki pasangan duplikat; unique index tidak ditambahkan. Periksa pasangan guru/mapel/kelas sebelum melanjutkan.');
            }

            Schema::table('penugasan_mengajar', function (Blueprint $table): void {
                $table->unique(['guru_id', 'mata_pelajaran_id', 'kelas_id'], 'penugasan_guru_mapel_kelas_unik');
            });
        }
        if (! Schema::hasIndex('penugasan_mengajar', ['guru_id', 'mata_pelajaran_id'])) {
            Schema::table('penugasan_mengajar', function (Blueprint $table): void {
                $table->index(['guru_id', 'mata_pelajaran_id'], 'penugasan_guru_mapel_index');
            });
        }

        if (! Schema::hasColumn('users', 'penugasan_diatur')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('penugasan_diatur')->default(false)->after('mata_pelajaran');
            });
        }

        $mapelGroups = DB::table('mata_pelajaran')->get(['id', 'nama'])
            ->groupBy(fn ($item): string => mb_strtolower(trim((string) $item->nama)));
        $mapel = $mapelGroups->filter(fn ($items): bool => $items->count() === 1)
            ->map(fn ($items) => $items->first());
        $ambiguousMapel = $mapelGroups->filter(fn ($items): bool => $items->count() > 1)->keys()->all();

        $kelasGroups = DB::table('kelas')->get(['id', 'jurusan', 'kelas'])
            ->groupBy(fn ($item): string => mb_strtolower(trim((string) $item->jurusan)).'|'.Kelas::normalize((string) $item->kelas));
        $kelas = $kelasGroups->filter(fn ($items): bool => $items->count() === 1)
            ->map(fn ($items) => $items->first());
        $ambiguousKelas = $kelasGroups->filter(fn ($items): bool => $items->count() > 1)->keys()->all();

        $unmapped = [];
        DB::table('users')->where('role', 'guru')->orderBy('id')->chunkById(100, function ($gurus) use ($mapel, $kelas, $ambiguousMapel, $ambiguousKelas, &$unmapped): void {
            foreach ($gurus as $guru) {
                $subjekIds = [];
                foreach (explode(',', (string) $guru->mata_pelajaran) as $namaMapel) {
                    $namaMapel = mb_strtolower(trim($namaMapel));
                    if ($namaMapel === '') {
                        continue;
                    }
                    if (in_array($namaMapel, $ambiguousMapel, true)) {
                        $unmapped[] = ['type' => 'ambiguous_subject_name', 'user_id' => (int) $guru->id, 'key' => $namaMapel];
                        continue;
                    }
                    $mapelItem = $mapel->get($namaMapel);
                    if ($mapelItem === null) {
                        $unmapped[] = ['type' => 'subject_not_found', 'user_id' => (int) $guru->id, 'key' => $namaMapel];
                        continue;
                    }
                    $subjekIds[] = (int) $mapelItem->id;
                }
                $subjekIds = array_values(array_unique($subjekIds));
                $jadwalGuru = DB::table('jadwal')->where('guru_id', $guru->id)->get(['id', 'mata_pelajaran_id', 'kelas', 'jurusan']);
                $semuaTerpetakan = $jadwalGuru->isNotEmpty();

                foreach ($jadwalGuru as $jadwal) {
                    $mapelId = (int) $jadwal->mata_pelajaran_id;
                    if (! in_array($mapelId, $subjekIds, true)) {
                        $semuaTerpetakan = false;
                        $unmapped[] = ['type' => 'schedule_subject_not_in_teacher_profile', 'jadwal_id' => (int) $jadwal->id, 'user_id' => (int) $guru->id, 'mata_pelajaran_id' => $mapelId];
                        continue;
                    }

                    $kunciKelas = mb_strtolower(trim((string) $jadwal->jurusan)).'|'.Kelas::normalize((string) $jadwal->kelas);
                    if (in_array($kunciKelas, $ambiguousKelas, true)) {
                        $semuaTerpetakan = false;
                        $unmapped[] = ['type' => 'ambiguous_class_key', 'jadwal_id' => (int) $jadwal->id, 'key' => $kunciKelas];
                        continue;
                    }

                    $kelasRombel = $kelas->get($kunciKelas);
                    if ($kelasRombel === null) {
                        $semuaTerpetakan = false;
                        $unmapped[] = ['type' => 'class_not_found', 'jadwal_id' => (int) $jadwal->id, 'key' => $kunciKelas];
                        continue;
                    }

                    DB::table('penugasan_mengajar')->insertOrIgnore([
                        'guru_id' => $guru->id,
                        'mata_pelajaran_id' => $mapelId,
                        'kelas_id' => $kelasRombel->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                if ($semuaTerpetakan) {
                    DB::table('users')->where('id', $guru->id)->update(['penugasan_diatur' => true]);
                }
            }
        });

        if ($unmapped !== []) {
            Log::warning('Backfill penugasan mengajar menyisakan data yang perlu keputusan Admin.', [
                'unmapped_count' => count($unmapped),
                'items' => $unmapped,
            ]);
        }
    }

    public function down(): void
    {
        // Penugasan hasil backfill dapat sudah diedit Admin; jangan hapus data.
    }
};
