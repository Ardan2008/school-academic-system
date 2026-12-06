<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pengumpulan_tugas', 'jawaban')) {
            Schema::table('pengumpulan_tugas', function (Blueprint $table): void {
                $table->text('jawaban')->nullable()->after('dikumpulkan_at');
            });
        }
        if (! Schema::hasColumn('pengumpulan_tugas', 'umpan_balik')) {
            Schema::table('pengumpulan_tugas', function (Blueprint $table): void {
                $table->text('umpan_balik')->nullable()->after('nilai');
            });
        }
    }

    public function down(): void
    {
        // Keep any submitted answers and feedback on rollback.
    }
};
