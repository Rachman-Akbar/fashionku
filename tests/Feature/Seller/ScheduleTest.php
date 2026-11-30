<?php

declare(strict_types=1);

namespace Tests\Feature\Seller;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

final class ScheduleTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsSeller();
        $this->grantPermission('stock.manage');
        Storage::fake('public');
    }

    public function test_create_recurring_schedule_for_specific_user_generates_occurrences(): void
    {
        $assignee = $this->makeUser(['name' => 'Kurir Satu'], ['kurir']);

        $response = $this->postJson('/api/v1/seller/schedules', [
            'title' => 'Rute pengiriman',
            'type' => 'order',
            'date' => '2026-12-01',
            'start_time' => '09:00',
            'end_time' => '11:00',
            'assigned_to' => $assignee->id,
            'image_url' => '/storage/schedules/agenda.png',
            'recurrence' => 'weekly',
            'recurrence_interval' => 1,
            'recurrence_until' => '2026-12-22',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('success', true);

        $id = (int) $response->json('data.id');
        $this->assertGreaterThan(0, $id);

        $parent = DB::table('schedules')->where('id', $id)->first();
        $this->assertSame($assignee->id, $parent->assigned_to);
        $this->assertSame('schedules/agenda.png', $parent->image_url);
        $this->assertSame('weekly', $parent->recurrence);

        $this->assertDatabaseHas('schedules', [
            'recurrence_parent_id' => $id,
            'date' => '2026-12-08',
            'assigned_to' => $assignee->id,
        ]);
        $this->assertDatabaseHas('schedules', [
            'recurrence_parent_id' => $id,
            'date' => '2026-12-22',
        ]);
        $this->assertSame(3, DB::table('schedules')->where('recurrence_parent_id', $id)->count());

        $this->getJson('/api/v1/seller/schedules?assigned_to='.$assignee->id)
            ->assertOk()
            ->assertJsonPath('data.0.assigned_to_name', 'Kurir Satu');

        $this->getJson('/api/v1/seller/schedules/assignees')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Kurir Satu']);
    }

    public function test_schedule_excel_import_embeds_image_and_exports_it(): void
    {
        $assignee = $this->makeUser(['name' => 'Marketing Satu', 'email' => 'marketing@contoh.com'], ['marketing']);
        $imagePath = $this->makePngFile();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['kode_jadwal', 'image', 'judul', 'deskripsi', 'tipe', 'prioritas', 'status', 'warna', 'tanggal', 'mulai', 'selesai', 'seharian', 'kapasitas', 'penanggung_jawab', 'pengulangan', 'interval_pengulangan', 'ulangi_sampai', 'aktif'],
            ['JDW-IMP-01', '', 'Kampanye akhir tahun', 'Siapkan materi', 'umum', 'normal', 'todo', '#10B981', '2026-12-02', '08:00', '09:00', 'tidak', 1, $assignee->email, 'none', 1, '', 'ya'],
        ]);

        $drawing = new Drawing;
        $drawing->setPath($imagePath);
        $drawing->setCoordinates('B2');
        $drawing->setWorksheet($sheet);

        $this->post('/api/v1/excel/schedule/import/preview', [
            'file' => $this->makeUpload($spreadsheet),
            'import_mode' => 'upsert',
        ])->assertOk()->assertJsonPath('data.can_continue', true);

        $import = $this->post('/api/v1/excel/schedule/import', [
            'file' => $this->makeUpload($spreadsheet),
        ]);

        $import->assertOk();
        $import->assertJsonPath('data.success_count', 1);

        $schedule = DB::table('schedules')->where('code', 'JDW-IMP-01')->first();
        $this->assertNotNull($schedule);
        $this->assertSame($assignee->id, $schedule->assigned_to);
        $this->assertNotSame('', $schedule->image_url);
        Storage::disk('public')->assertExists($schedule->image_url);

        $export = $this->post('/api/v1/excel/schedule/export', [
            'ids' => [$schedule->id],
        ]);

        $export->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'schedule-export-').'.xlsx';
        file_put_contents($path, $export->streamedContent());

        $exportedSheet = IOFactory::load($path)->getActiveSheet();
        $rows = $exportedSheet->toArray(null, true, true, false);

        $this->assertSame('JDW-IMP-01', $rows[1][0]);
        $this->assertSame('Kampanye akhir tahun', $rows[1][2]);
        $this->assertSame('marketing@contoh.com', $rows[1][13]);
        $this->assertCount(1, $exportedSheet->getDrawingCollection());

        @unlink($path);
    }

    public function test_calendar_image_can_be_downloaded_as_png(): void
    {
        $this->postJson('/api/v1/seller/schedules', [
            'title' => 'Rapat bulanan',
            'type' => 'meeting',
            'date' => '2026-12-10',
            'start_time' => '10:00',
            'end_time' => '11:00',
        ])->assertCreated();

        $response = $this->get('/api/v1/seller/schedules/calendar-image?month=2026-12');

        $response->assertOk();
        $this->assertSame('image/png', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith("\x89PNG", (string) $response->getContent());
    }

    private function grantPermission(string $name): void
    {
        $roleId = DB::table('roles')->where('name', 'admin')->value('id');
        $now = now();

        $permissionId = DB::table('permissions')->insertGetId([
            'name' => $name,
            'description' => $name,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('role_permissions')->insert([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function makeUpload(Spreadsheet $spreadsheet): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'schedule-import-').'.xlsx';
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save($path);

        return new UploadedFile(
            $path,
            'schedule.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }

    private function makePngFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'schedule-image-').'.png';
        file_put_contents($path, $this->pngContents());

        return $path;
    }

    private function pngContents(): string
    {
        return (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=',
            true,
        );
    }
}
