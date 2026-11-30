<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_customers', function (Blueprint $table): void {
            // Foreign key harus dihapus sebelum unique index di MySQL.
            $table->dropForeign(['user_id']);
            $table->dropUnique(['user_id']);
            $table->foreignUuid('user_id')->nullable()->change();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->timestamp('user_linked_at')->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('seller_customers', function (Blueprint $table): void {
            $table->dropForeign(['user_id']);
            $table->dropColumn('user_linked_at');
            $table->foreignUuid('user_id')->nullable(false)->change();
            $table->unique(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }
};
