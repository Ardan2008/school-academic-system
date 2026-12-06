<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columns = [
            'file_path' => fn (Blueprint $table) => $table->string('file_path', 255)->nullable()->after('deskripsi'),
            'nama_file' => fn (Blueprint $table) => $table->string('nama_file', 255)->nullable()->after('file_path'),
            'mime_type' => fn (Blueprint $table) => $table->string('mime_type', 120)->nullable()->after('nama_file'),
            'ekstensi' => fn (Blueprint $table) => $table->string('ekstensi', 20)->nullable()->after('mime_type'),
            'ukuran_bytes' => fn (Blueprint $table) => $table->unsignedBigInteger('ukuran_bytes')->nullable()->after('ekstensi'),
        ];
        foreach ($columns as $name => $addColumn) {
            if (! Schema::hasColumn('tugas', $name)) {
                Schema::table('tugas', $addColumn);
            }
        }
    }

    public function down(): void
    {
        // File metadata may already point to uploaded files; keep it on rollback.
    }
};
