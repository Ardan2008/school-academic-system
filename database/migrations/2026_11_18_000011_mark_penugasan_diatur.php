<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The preceding migration now marks only teachers whose legacy
        // schedule rows were fully mapped. Re-marking every teacher with any
        // relation here could hide the unmapped part of a partial assignment.
        if (! Schema::hasColumn('users', 'penugasan_diatur')) {
            throw new RuntimeException('Kolom users.penugasan_diatur belum tersedia; jalankan migrasi pembentukan penugasan terlebih dahulu.');
        }
    }

    public function down(): void
    {
        // Keep the Admin-reviewed flags on rollback.
    }
};
