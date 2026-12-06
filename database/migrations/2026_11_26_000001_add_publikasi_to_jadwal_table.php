<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('jadwal', 'status')) {
            Schema::table('jadwal', function (Blueprint $table): void {
                $table->string('status', 16)->default('published')->after('semester');
            });
        }
        if (! Schema::hasColumn('jadwal', 'published_at')) {
            Schema::table('jadwal', function (Blueprint $table): void {
                $table->timestamp('published_at')->nullable()->after('status');
            });
        }
        if (! Schema::hasColumn('jadwal', 'published_by')) {
            Schema::table('jadwal', function (Blueprint $table): void {
                $table->unsignedBigInteger('published_by')->nullable()->after('published_at');
            });
        }

        $publisherForeign = collect(Schema::getForeignKeys('jadwal'))
            ->first(fn (array $foreign): bool => ($foreign['columns'] ?? []) === ['published_by']);
        if ($publisherForeign === null) {
            $orphans = DB::table('jadwal as j')->leftJoin('users', 'users.id', '=', 'j.published_by')
                ->whereNotNull('j.published_by')->whereNull('users.id')->limit(20)->pluck('j.id')->all();
            if ($orphans !== []) {
                throw new RuntimeException('Foreign key jadwal.published_by tidak ditambahkan karena user penerbit tidak ditemukan; ID jadwal: '.implode(', ', $orphans));
            }
            Schema::table('jadwal', function (Blueprint $table): void {
                $table->foreign('published_by', 'jadwal_published_by_foreign')->references('id')->on('users')->nullOnDelete();
            });
        } elseif (($publisherForeign['foreign_table'] ?? null) !== 'users'
            || ($publisherForeign['foreign_columns'] ?? []) !== ['id']
            || strtolower((string) ($publisherForeign['on_delete'] ?? '')) !== 'set null') {
            throw new RuntimeException('Foreign key jadwal.published_by sudah ada tetapi tidak sesuai dengan users.id ON DELETE SET NULL.');
        }

        if (! Schema::hasIndex('jadwal', 'jadwal_status_periode_hari_index')) {
            Schema::table('jadwal', function (Blueprint $table): void {
                $table->index(['status', 'tahun_ajaran', 'semester', 'hari'], 'jadwal_status_periode_hari_index');
            });
        }
    }

    public function down(): void
    {
        // Keep publication state and audit references on rollback.
    }
};
