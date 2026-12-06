<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('activity_logs')) {
            Schema::create('activity_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('user_name', 150)->nullable();
                $table->string('role', 20);
                $table->string('activity_type', 50);
                $table->text('description');
                $table->string('ip_address', 45)->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index('created_at');
                $table->index('role');
                $table->index('activity_type');
            });
        }

        $required = ['id', 'user_id', 'user_name', 'role', 'activity_type', 'description', 'ip_address', 'created_at'];
        $missing = array_values(array_filter($required, fn (string $column): bool => ! Schema::hasColumn('activity_logs', $column)));
        if ($missing !== []) {
            throw new RuntimeException('Tabel activity_logs terbentuk sebagian; kolom tidak tersedia: '.implode(', ', $missing));
        }
    }

    public function down(): void
    {
        // Preserve the activity history on rollback.
    }
};
