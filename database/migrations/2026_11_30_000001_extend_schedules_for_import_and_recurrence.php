<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedules', function (Blueprint $table): void {
            if (! Schema::hasColumn('schedules', 'code')) {
                $table->string('code', 60)->nullable()->unique();
            }

            if (! Schema::hasColumn('schedules', 'image_url')) {
                $table->string('image_url')->nullable();
            }

            if (! Schema::hasColumn('schedules', 'assigned_to')) {
                // Tanpa constraint FK agar alteration tetap aman di SQLite.
                $table->uuid('assigned_to')->nullable()->index();
            }

            if (! Schema::hasColumn('schedules', 'recurrence_interval')) {
                $table->unsignedInteger('recurrence_interval')->default(1);
            }

            if (! Schema::hasColumn('schedules', 'recurrence_until')) {
                $table->date('recurrence_until')->nullable();
            }

            if (! Schema::hasColumn('schedules', 'recurrence_parent_id')) {
                $table->unsignedBigInteger('recurrence_parent_id')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('schedules', function (Blueprint $table): void {
            foreach (['recurrence_parent_id', 'recurrence_until', 'recurrence_interval', 'assigned_to', 'image_url', 'code'] as $column) {
                if (Schema::hasColumn('schedules', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
