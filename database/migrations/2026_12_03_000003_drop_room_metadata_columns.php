<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ruangan')) {
            throw new RuntimeException('Tabel ruangan tidak ditemukan; migration dihentikan.');
        }

        $columnsToDrop = array_values(array_filter(
            ['jenis', 'kapasitas', 'keterangan'],
            fn (string $column): bool => Schema::hasColumn('ruangan', $column)
        ));

        if ($columnsToDrop !== []) {
            Schema::table('ruangan', function (Blueprint $table) use ($columnsToDrop): void {
                $table->dropColumn($columnsToDrop);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('ruangan')) {
            return;
        }

        $missingColumns = array_values(array_filter(
            ['jenis', 'kapasitas', 'keterangan'],
            fn (string $column): bool => ! Schema::hasColumn('ruangan', $column)
        ));

        if ($missingColumns === []) {
            return;
        }

        Schema::table('ruangan', function (Blueprint $table) use ($missingColumns): void {
            if (in_array('jenis', $missingColumns, true)) {
                $table->string('jenis', 60)->default('Ruangan Lainnya');
            }
            if (in_array('kapasitas', $missingColumns, true)) {
                $table->unsignedInteger('kapasitas')->nullable();
            }
            if (in_array('keterangan', $missingColumns, true)) {
                $table->text('keterangan')->nullable();
            }
        });
    }
};
