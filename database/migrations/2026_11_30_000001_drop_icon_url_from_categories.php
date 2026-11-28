<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kategori cukup punya satu media: `image_url`.
 * `icon_url` dihapus dari skema, permintaan HTTP, resource, dan UI.
 */
return new class extends Migration
{
    private const CATEGORY_MEDIA_CHECK = 'categories_level_media_check';

    public function up(): void
    {
        if (! Schema::hasColumn('categories', 'icon_url')) {
            return;
        }

        // Index pada kolom yang dibuang harus dilepas lebih dulu
        // (SQLite menolak drop column jika masih dipakai index).
        foreach (Schema::getIndexes('categories') as $index) {
            if (($index['primary'] ?? false) || empty(array_intersect($index['columns'], ['icon_url']))) {
                continue;
            }

            Schema::table('categories', function (Blueprint $table) use ($index): void {
                $table->dropIndex($index['name']);
            });
        }

        Schema::table('categories', function (Blueprint $table): void {
            $table->dropColumn('icon_url');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('categories', 'icon_url')) {
            return;
        }

        Schema::table('categories', function (Blueprint $table): void {
            $table->string('icon_url', 255)->nullable()->after('image_url');
        });

        // Kembalikan batasan lama supaya rollback konsisten dengan skema awal.
        if (DB::getDriverName() === 'mysql' && ! $this->categoryMediaCheckExists()) {
            DB::statement(
                'ALTER TABLE categories ADD CONSTRAINT '.self::CATEGORY_MEDIA_CHECK
                .' CHECK ((level = 3) OR (image_url IS NULL AND icon_url IS NULL))'
            );
        }
    }

    private function categoryMediaCheckExists(): bool
    {
        $row = DB::selectOne(
            'SELECT COUNT(*) AS total FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND CONSTRAINT_NAME = ?',
            ['categories', self::CATEGORY_MEDIA_CHECK]
        );

        return (int) ($row->total ?? 0) > 0;
    }
};
