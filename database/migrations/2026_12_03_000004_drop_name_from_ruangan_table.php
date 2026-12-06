<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ruangan')) {
            throw new RuntimeException('Tabel ruangan tidak ditemukan; migration dihentikan.');
        }

        if (DB::table('ruangan')->exists()) {
            throw new RuntimeException('Tabel ruangan berisi data. Migration nama dihentikan tanpa mengubah skema.');
        }

        if (! Schema::hasColumn('ruangan', 'nama')) {
            return;
        }

        $indexes = collect(Schema::getIndexes('ruangan'));
        $dependentIndexes = $indexes->filter(fn (array $index): bool => in_array('nama', $index['columns'] ?? [], true));
        $unexpectedIndexes = $dependentIndexes->filter(fn (array $index): bool =>
            ($index['name'] ?? null) !== 'ruangan_status_nama_index'
            || ($index['columns'] ?? []) !== ['status', 'nama']
            || ($index['unique'] ?? false)
        );

        if ($unexpectedIndexes->isNotEmpty()) {
            throw new RuntimeException('Ditemukan indeks lain yang bergantung pada ruangan.nama; migration dihentikan agar indeks tak terkait tidak berubah.');
        }

        if ($dependentIndexes->isNotEmpty()) {
            Schema::table('ruangan', function (Blueprint $table): void {
                $table->dropIndex('ruangan_status_nama_index');
            });
        }

        Schema::table('ruangan', function (Blueprint $table): void {
            $table->dropColumn('nama');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('ruangan') || Schema::hasColumn('ruangan', 'nama')) {
            return;
        }

        Schema::table('ruangan', function (Blueprint $table): void {
            $table->string('nama', 120)->nullable();
        });

        DB::table('ruangan')->whereNull('nama')->update(['nama' => DB::raw('kode')]);

        Schema::table('ruangan', function (Blueprint $table): void {
            $table->string('nama', 120)->nullable(false)->change();
        });

        $indexes = collect(Schema::getIndexes('ruangan'));
        $hasStatusNameIndex = $indexes->contains(fn (array $index): bool =>
            ($index['name'] ?? null) === 'ruangan_status_nama_index'
            && ($index['columns'] ?? []) === ['status', 'nama']
            && ! ($index['unique'] ?? false)
        );

        if (! $hasStatusNameIndex) {
            Schema::table('ruangan', function (Blueprint $table): void {
                $table->index(['status', 'nama'], 'ruangan_status_nama_index');
            });
        }
    }
};
