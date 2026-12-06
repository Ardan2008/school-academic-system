<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lampiran_pengumpulan_tugas')) {
            Schema::create('lampiran_pengumpulan_tugas', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('pengumpulan_tugas_id')->constrained('pengumpulan_tugas')->cascadeOnDelete();
                $table->string('file_path', 255)->unique();
                $table->string('nama_file', 255);
                $table->string('mime_type', 120);
                $table->string('ekstensi', 10);
                $table->unsignedBigInteger('ukuran_bytes');
                $table->timestamps();
                $table->index('pengumpulan_tugas_id', 'lampiran_pengumpulan_induk_index');
            });
        }

        $required = ['id', 'pengumpulan_tugas_id', 'file_path', 'nama_file', 'mime_type', 'ekstensi', 'ukuran_bytes', 'created_at', 'updated_at'];
        $missing = array_values(array_filter($required, fn (string $column): bool => ! Schema::hasColumn('lampiran_pengumpulan_tugas', $column)));
        if ($missing !== []) {
            throw new RuntimeException('Tabel lampiran_pengumpulan_tugas terbentuk sebagian; kolom tidak tersedia: '.implode(', ', $missing));
        }

        if (! Schema::hasIndex('lampiran_pengumpulan_tugas', ['file_path'], 'unique')) {
            $duplicates = DB::table('lampiran_pengumpulan_tugas')->select('file_path')->groupBy('file_path')->havingRaw('COUNT(*) > 1')->limit(10)->pluck('file_path')->all();
            if ($duplicates !== []) {
                throw new RuntimeException('Path lampiran duplikat ditemukan; unique index tidak ditambahkan. Periksa data sebelum melanjutkan.');
            }
            Schema::table('lampiran_pengumpulan_tugas', function (Blueprint $table): void {
                $table->unique('file_path', 'lampiran_pengumpulan_file_path_unique');
            });
        }

        $foreign = collect(Schema::getForeignKeys('lampiran_pengumpulan_tugas'))
            ->first(fn (array $key): bool => ($key['columns'] ?? []) === ['pengumpulan_tugas_id']);
        if ($foreign === null) {
            $orphans = DB::table('lampiran_pengumpulan_tugas as a')->leftJoin('pengumpulan_tugas as p', 'p.id', '=', 'a.pengumpulan_tugas_id')
                ->whereNull('p.id')->limit(20)->pluck('a.id')->all();
            if ($orphans !== []) {
                throw new RuntimeException('Foreign key lampiran.pengumpulan_tugas_id tidak ditambahkan karena induk tidak ditemukan. ID lampiran: '.implode(', ', $orphans));
            }
            Schema::table('lampiran_pengumpulan_tugas', function (Blueprint $table): void {
                $table->foreign('pengumpulan_tugas_id', 'lampiran_pengumpulan_tugas_id_foreign')
                    ->references('id')->on('pengumpulan_tugas')->cascadeOnDelete();
            });
        } elseif (($foreign['foreign_table'] ?? null) !== 'pengumpulan_tugas'
            || ($foreign['foreign_columns'] ?? []) !== ['id']
            || strtolower((string) ($foreign['on_delete'] ?? '')) !== 'cascade') {
            throw new RuntimeException('Foreign key lampiran_pengumpulan_tugas_id sudah ada tetapi tidak sesuai dengan pengumpulan_tugas.id ON DELETE CASCADE.');
        }
    }

    public function down(): void
    {
        // Keep attachment metadata; paths may refer to files already uploaded.
    }
};
