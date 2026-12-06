<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('jadwal')->whereNull('status')->update(['status' => 'published']);

        Schema::table('jadwal', function (Blueprint $table): void {
            $table->string('status', 16)->default('draft')->change();
        });
    }

    public function down(): void
    {
        Schema::table('jadwal', function (Blueprint $table): void {
            $table->string('status', 16)->default('published')->change();
        });
    }
};
