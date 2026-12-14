<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

/**
 * Daftar kategori di-cache selama satu jam di repository. Dulu kunci yang
 * dibersihkan (`*_v4`) tidak sama dengan kunci yang dipakai menyimpan (`*_v5`),
 * sehingga kategori baru/ubahan/hapus tidak pernah muncul di tabel sampai
 * cache kedaluwarsa. Tes ini mengunci perilaku yang benar.
 */
class CategoryListCacheTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    private function manageNames(): array
    {
        $response = $this->getJson('/api/v1/catalog/categories/manage')->assertOk();

        $names = [];
        $walk = function (array $nodes) use (&$walk, &$names): void {
            foreach ($nodes as $node) {
                $names[] = $node['name'];
                $walk($node['children'] ?? []);
            }
        };
        $walk($response->json('data') ?? []);

        return $names;
    }

    public function test_category_baru_langsung_tampil_walau_tree_sudah_di_cache(): void
    {
        $this->actingAsSeller();

        // Panaskan cache lebih dulu (kondisi nyata saat admin membuka halaman).
        $this->manageNames();

        $this->postJson('/api/v1/catalog/categories', ['name' => 'Kategori Segar'])->assertCreated();

        $names = $this->manageNames();
        $this->assertContains('Kategori Segar', $names, 'Kategori baru harus langsung terlihat setelah cache dibersihkan.');
    }

    public function test_perubahan_nama_langsung_terlihat_setelah_cache_dipanaskan(): void
    {
        $this->actingAsSeller();

        $created = $this->postJson('/api/v1/catalog/categories', ['name' => 'Nama Awal'])->assertCreated();
        $id = (int) $created->json('data.id');

        $this->manageNames();

        $this->putJson("/api/v1/catalog/categories/{$id}", ['name' => 'Nama Baru'])->assertOk();

        $names = $this->manageNames();
        $this->assertContains('Nama Baru', $names);
        $this->assertNotContains('Nama Awal', $names);
    }

    public function test_kategori_yang_dihapus_langsung_hilang_dari_daftar(): void
    {
        $this->actingAsSeller();

        $created = $this->postJson('/api/v1/catalog/categories', ['name' => 'Kategori Sementara'])->assertCreated();
        $id = (int) $created->json('data.id');

        $this->manageNames();

        $this->deleteJson("/api/v1/catalog/categories/{$id}")->assertOk();

        $this->assertNotContains('Kategori Sementara', $this->manageNames());
    }
}
