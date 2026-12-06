<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kolom reference_key dipakai notifikasi yang berasal dari satu peristiwa
     * nyata (mis. satu pengumuman atau satu tenggat tugas) supaya pemeriksaan
     * berkala tidak pernah menyisipkan baris ganda untuk peristiwa yang sama.
     * Baris lama tetap NULL dan tidak terganggu karena MySQL mengizinkan
     * beberapa nilai NULL pada indeks unik.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('notifications', 'reference_key')) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->string('reference_key', 120)->nullable()->after('url');
            });
        }

        if (! Schema::hasIndex('notifications', ['user_id', 'reference_key'], 'unique')) {
            $duplicates = DB::table('notifications')->whereNotNull('reference_key')
                ->select('user_id', 'reference_key')->groupBy('user_id', 'reference_key')
                ->havingRaw('COUNT(*) > 1')->limit(10)->get();
            if ($duplicates->isNotEmpty()) {
                throw new RuntimeException('Pasangan user/reference_key duplikat ditemukan; unique index tidak ditambahkan. Periksa notifikasi sebelum melanjutkan.');
            }
            Schema::table('notifications', function (Blueprint $table): void {
                $table->unique(['user_id', 'reference_key'], 'notifications_user_reference_unique');
            });
        }
    }

    public function down(): void
    {
        // Keep deduplication keys on rollback so existing notifications remain intact.
    }
};
