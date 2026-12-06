<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('jadwal', 'tahun_ajaran')) {
            Schema::table('jadwal', function (Blueprint $table): void {
                $table->string('tahun_ajaran', 9)->nullable()->after('jurusan');
            });
        }

        if (! Schema::hasColumn('jadwal', 'semester')) {
            Schema::table('jadwal', function (Blueprint $table): void {
                $table->string('semester', 10)->nullable()->after('tahun_ajaran');
            });
        }

        $hasIndex = collect(Schema::getIndexes('jadwal'))
            ->contains(fn (array $index): bool => ($index['name'] ?? null) === 'jadwal_periode_hari_jam_index');

        if (! $hasIndex) {
            Schema::table('jadwal', function (Blueprint $table): void {
                $table->index(['tahun_ajaran', 'semester', 'hari', 'jam_mulai'], 'jadwal_periode_hari_jam_index');
            });
        }

        // Jadwal lama tidak menyimpan periode sumber. Keep both fields NULL so
        // an administrator can assign verified periods without inventing history.
    }

    public function down(): void
    {
        // Periode may have been assigned after migration. Keep the columns and
        // values on rollback rather than deleting historical decisions.
    }
};
