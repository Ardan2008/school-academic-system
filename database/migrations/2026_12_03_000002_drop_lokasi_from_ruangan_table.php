<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('ruangan', 'lokasi')) {
            Schema::table('ruangan', function (Blueprint $table): void {
                $table->dropColumn('lokasi');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ruangan') && ! Schema::hasColumn('ruangan', 'lokasi')) {
            Schema::table('ruangan', function (Blueprint $table): void {
                $table->string('lokasi', 120)->nullable()->after('kapasitas');
            });
        }
    }
};
