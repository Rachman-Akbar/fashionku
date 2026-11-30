<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

/**
 * Menghapus kategori induk harus ikut menghapus seluruh turunannya
 * (level 2 dan level 3), baik lewat tombol hapus satuan maupun bulk delete.
 */
class CategoryCascadeDeleteTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    private function createCategory(string $name, ?int $parentId = null): int
    {
        $parent = $parentId ? DB::table('categories')->find($parentId) : null;

        return (int) DB::table('categories')->insertGetId([
            'parent_id' => $parentId,
            'parent_scope_id' => $parentId ?? 0,
            'level' => $parent ? ((int) $parent->level + 1) : 1,
            'sort_order' => 1,
            'is_active' => true,
            'is_visible_in_menu' => true,
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)),
            'full_slug' => strtolower(str_replace(' ', '-', $name)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_hapus_induk_ikut_menghapus_anak_dan_cucu(): void
    {
        $this->actingAsSeller();

        $root = $this->createCategory('gaya hidup');
        $child = $this->createCategory('aksesori', $root);
        $grandchild = $this->createCategory('emas', $child);
        $lain = $this->createCategory('elektronik');

        $this->deleteJson("/api/v1/catalog/categories/{$root}")->assertOk();

        $this->assertSoftDeleted('categories', ['id' => $root]);
        $this->assertSoftDeleted('categories', ['id' => $child]);
        $this->assertSoftDeleted('categories', ['id' => $grandchild]);

        // Kategori lain tidak ikut terhapus.
        $this->assertDatabaseHas('categories', ['id' => $lain, 'deleted_at' => null]);
    }

    public function test_hapus_anak_tidak_menghapus_induknya(): void
    {
        $this->actingAsSeller();

        $root = $this->createCategory('gaya hidup');
        $child = $this->createCategory('aksesori', $root);

        $this->deleteJson("/api/v1/catalog/categories/{$child}")->assertOk();

        $this->assertSoftDeleted('categories', ['id' => $child]);
        $this->assertDatabaseHas('categories', ['id' => $root, 'deleted_at' => null]);
    }

    public function test_bulk_delete_induk_ikut_menghapus_turunannya(): void
    {
        $this->actingAsSeller();

        $root = $this->createCategory('gaya hidup');
        $child = $this->createCategory('aksesori', $root);
        $grandchild = $this->createCategory('emas', $child);

        $this->postJson('/api/v1/excel/category/bulk-delete', ['ids' => [(string) $root]])->assertOk();

        foreach ([$root, $child, $grandchild] as $id) {
            $this->assertNull(DB::table('categories')->where('id', $id)->value('deleted_at'));
            $this->assertDatabaseMissing('categories', ['id' => $id]);
        }
    }
}
