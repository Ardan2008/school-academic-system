<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat tindak lanjut Admin atas permintaan bantuan dari pop-up
 * "Hubungi Tim IT Sekolah" di landing page. Satu permintaan bisa punya
 * beberapa balasan (misalnya email pertama gagal lalu dikirim ulang,
 * atau admin menambahkan info lanjutan).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('it_help_replies')) {
            Schema::create('it_help_replies', function (Blueprint $table) {
                $table->id();

                $table->foreignId('it_help_request_id')
                    ->constrained('it_help_requests')->cascadeOnDelete();

                // Admin yang menulis balasan.
                $table->foreignId('user_id')->nullable()
                    ->constrained('users')->nullOnDelete();

                $table->text('pesan');
                $table->string('status_pengiriman', 30)->default('terkirim');
                $table->timestamps();
            });
        } elseif (! Schema::hasColumn('it_help_replies', 'status_pengiriman')) {
            Schema::table('it_help_replies', function (Blueprint $table) {
                $table->string('status_pengiriman', 30)->default('terkirim')->after('pesan');
            });
        }

        foreach (['it_help_request_id', 'user_id', 'pesan', 'status_pengiriman'] as $column) {
            if (! Schema::hasColumn('it_help_replies', $column)) {
                throw new RuntimeException("Skema it_help_replies belum lengkap: kolom {$column} tidak tersedia.");
            }
        }

        $userColumn = collect(Schema::getColumns('it_help_replies'))->firstWhere('name', 'user_id');
        if (! ($userColumn['nullable'] ?? false)) {
            Schema::table('it_help_replies', function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id')->nullable()->change();
            });
        }

        $userForeign = collect(Schema::getForeignKeys('it_help_replies'))
            ->first(fn (array $foreign): bool => ($foreign['columns'] ?? []) === ['user_id']);

        if ($userForeign !== null) {
            if (($userForeign['foreign_table'] ?? null) !== 'users'
                || ($userForeign['foreign_columns'] ?? []) !== ['id']
                || strtolower((string) ($userForeign['on_delete'] ?? '')) !== 'set null') {
                throw new RuntimeException('Foreign key it_help_replies.user_id sudah ada tetapi tidak sesuai dengan users.id ON DELETE SET NULL.');
            }

            return;
        }

        $orphanIds = DB::table('it_help_replies as replies')
            ->leftJoin('users', 'users.id', '=', 'replies.user_id')
            ->whereNotNull('replies.user_id')
            ->whereNull('users.id')
            ->limit(20)
            ->pluck('replies.id')
            ->all();

        if ($orphanIds !== []) {
            throw new RuntimeException('Foreign key user_id tidak ditambahkan karena terdapat balasan dengan user yang tidak ditemukan. ID balasan: '.implode(', ', $orphanIds));
        }

        Schema::table('it_help_replies', function (Blueprint $table): void {
            $table->foreign('user_id', 'it_help_replies_user_id_foreign')
                ->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Tabel ini dapat sudah berisi riwayat sebelum migrasi tercatat.
        // Jangan menghapus riwayat balasan saat rollback.
    }
};
