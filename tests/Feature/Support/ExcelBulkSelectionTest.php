<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

/**
 * Aksi "hapus terpilih" dan "export terpilih" mengirim primary key baris.
 *
 * Sebelumnya controller memakai kunci unik import (mis. users.email atau
 * orders.order_number), sehingga filter tidak pernah cocok dan aksi tidak
 * menghapus/mengekspor apa pun.
 */
class ExcelBulkSelectionTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    public function test_bulk_delete_menghapus_baris_berdasarkan_id(): void
    {
        $this->actingAsSeller();

        $first = $this->makeUser(['name' => 'Hapus Satu'], ['buyer']);
        $second = $this->makeUser(['name' => 'Hapus Dua'], ['buyer']);
        $untouched = $this->makeUser(['name' => 'Tetap Ada'], ['buyer']);

        $response = $this->postJson('/api/v1/excel/user/bulk-delete', [
            'ids' => [$first->id, $second->id],
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.deleted_count', 2);

        $this->assertDatabaseMissing('users', ['id' => $first->id]);
        $this->assertDatabaseMissing('users', ['id' => $second->id]);
        $this->assertDatabaseHas('users', ['id' => $untouched->id]);
    }

    public function test_export_terpilih_hanya_memuat_baris_yang_dipilih(): void
    {
        $this->actingAsSeller();

        $selected = $this->makeUser(['name' => 'Pilih Saya', 'email' => 'pilih@example.test'], ['buyer']);
        $this->makeUser(['name' => 'Jangan Pilih', 'email' => 'lewati@example.test'], ['buyer']);

        $response = $this->post('/api/v1/excel/user/export', [
            'ids' => [$selected->id],
        ]);

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('content-type'));

        $path = tempnam(sys_get_temp_dir(), 'export-').'.xlsx';
        file_put_contents($path, $response->streamedContent());

        $sheet = IOFactory::load($path)->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, false);

        $emails = [];
        foreach (array_slice($rows, 1) as $row) {
            foreach ($row as $value) {
                if (is_string($value) && str_contains($value, '@example.test')) {
                    $emails[] = $value;
                }
            }
        }

        @unlink($path);

        $this->assertContains('pilih@example.test', $emails);
        $this->assertNotContains('lewati@example.test', $emails);
    }
}
