<?php

declare(strict_types=1);

namespace Tests\Feature\Seller;

use App\Domains\Identity\User\Domain\Entities\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\InteractsAsUser;
use Tests\TestCase;

/**
 * Import Excel relasional User ↔ Pelanggan.
 *
 * Skenario yang diuji:
 *  a. user admin tanpa data pelanggan,
 *  b. user buyer + data pelanggan dibuat otomatis,
 *  c. pelanggan baru + akun buyer dibuat otomatis,
 *  d. pelanggan baru ditautkan ke user buyer yang sudah ada (email sama),
 *  e. pelanggan saja tanpa akun user.
 */
class CustomerUserRelationImportTest extends TestCase
{
    use InteractsAsUser;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAsRole('admin');
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows  baris data termasuk heading di index 0
     */
    private function importSheet(string $module, array $rows): \Illuminate\Testing\TestResponse
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($rows);

        $path = tempnam(sys_get_temp_dir(), 'import-').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return $this->post('/api/v1/excel/'.$module.'/import', [
            'file' => new UploadedFile($path, 'import.xlsx', null, null, true),
            'import_mode' => 'upsert',
        ]);
    }

    private function userHeadings(): array
    {
        return [
            'avatar', 'nama', 'email', 'telepon', 'alamat', 'username', 'role',
            'kode_pelanggan', 'catatan_pelanggan', 'status_aktif', 'email_verified', 'catatan',
        ];
    }

    private function customerHeadings(): array
    {
        return [
            'kode_pelanggan', 'avatar', 'nama', 'email', 'telepon', 'alamat', 'catatan', 'aktif', 'buat_akun',
        ];
    }

    public function test_scenario_a_user_admin_tanpa_data_pelanggan(): void
    {
        $response = $this->importSheet('user', [
            $this->userHeadings(),
            ['', 'Admin Utama', 'admin.import@example.test', '', '', 'admin_utama', 'admin', 'PLG-X', 'catatan', 'ya', 'ya', ''],
        ]);

        $response->assertOk()->assertJsonPath('data.success_count', 1);

        $user = User::query()->where('email', 'admin.import@example.test')->firstOrFail();
        $this->assertTrue($user->hasRole('admin'));
        $this->assertDatabaseMissing('seller_customers', ['user_id' => $user->id]);
    }

    public function test_scenario_b_user_buyer_otomatis_membuat_pelanggan(): void
    {
        $response = $this->importSheet('user', [
            $this->userHeadings(),
            ['', 'Buyer Import', 'buyer.import@example.test', '08123456789', 'Jl. Melati 1', 'buyer_import', 'buyer', 'PLG-B', 'Catatan buyer', 'ya', 'ya', ''],
        ]);

        $response->assertOk()->assertJsonPath('data.success_count', 1);

        $user = User::query()->where('email', 'buyer.import@example.test')->firstOrFail();
        $this->assertTrue($user->hasRole('buyer'));

        $customer = DB::table('seller_customers')->where('user_id', $user->id)->first();
        $this->assertNotNull($customer);
        $this->assertSame('PLG-B', $customer->code);
        $this->assertSame('Catatan buyer', $customer->note);
        $this->assertSame('08123456789', $customer->phone_number);
        $this->assertSame('Jl. Melati 1', $customer->address);
        $this->assertSame('buyer.import@example.test', $customer->email);
    }

    public function test_scenario_c_pelanggan_baru_membuat_user_buyer(): void
    {
        $response = $this->importSheet('customer', [
            $this->customerHeadings(),
            ['PLG-C', '', 'Pelanggan Baru', 'pelanggan.baru@example.test', '0812', 'Jl. Kenanga', 'catatan', 'ya', 'ya'],
        ]);

        $response->assertOk()->assertJsonPath('data.success_count', 1);

        $user = User::query()->where('email', 'pelanggan.baru@example.test')->firstOrFail();
        $this->assertTrue($user->hasRole('buyer'));

        $this->assertDatabaseHas('seller_customers', [
            'user_id' => $user->id,
            'email' => 'pelanggan.baru@example.test',
            'code' => 'PLG-C',
        ]);
    }

    public function test_scenario_d_pelanggan_ditautkan_ke_buyer_yang_sudah_ada(): void
    {
        $buyer = $this->makeUser(['email' => 'sudah.ada@example.test', 'name' => 'Buyer Lama']);

        $response = $this->importSheet('customer', [
            $this->customerHeadings(),
            ['PLG-D', '', 'Buyer Lama', 'sudah.ada@example.test', '', '', 'dari import', 'ya', 'ya'],
        ]);

        $response->assertOk()->assertJsonPath('data.success_count', 1);

        $this->assertSame(1, User::query()->where('email', 'sudah.ada@example.test')->count());
        $this->assertDatabaseHas('seller_customers', [
            'user_id' => $buyer->id,
            'email' => 'sudah.ada@example.test',
            'code' => 'PLG-D',
        ]);
    }

    public function test_scenario_e_pelanggan_tanpa_akun_user(): void
    {
        $response = $this->importSheet('customer', [
            $this->customerHeadings(),
            ['PLG-E', '', 'Tanpa Akun', 'tanpa.akun.import@example.test', '0813', 'Jl. Mawar', '', 'ya', 'tidak'],
        ]);

        $response->assertOk()->assertJsonPath('data.success_count', 1);

        $this->assertDatabaseMissing('users', ['email' => 'tanpa.akun.import@example.test']);
        $this->assertDatabaseHas('seller_customers', [
            'email' => 'tanpa.akun.import@example.test',
            'user_id' => null,
            'code' => 'PLG-E',
        ]);
    }

    public function test_customer_import_menolak_email_user_non_buyer(): void
    {
        $admin = $this->makeUser(['email' => 'admin.lain@example.test'], ['admin']);

        $response = $this->importSheet('customer', [
            $this->customerHeadings(),
            ['PLG-F', '', 'Admin Lain', 'admin.lain@example.test', '', '', '', 'ya', 'ya'],
        ]);

        $response->assertOk()->assertJsonPath('data.success_count', 0)->assertJsonPath('data.error_count', 1);
        $this->assertDatabaseMissing('seller_customers', ['user_id' => $admin->id]);
    }

    public function test_menurunkan_buyer_menjadi_admin_menghapus_data_pelanggan(): void
    {
        $buyer = $this->makeUser(['email' => 'naik.jabatan@example.test'], ['buyer']);
        // Invarian: user buyer selalu punya baris pelanggan.
        $this->assertDatabaseMissing('seller_customers', ['user_id' => $buyer->id]);
        DB::table('seller_customers')->insert([
            'user_id' => $buyer->id,
            'email' => 'naik.jabatan@example.test',
            'name' => $buyer->name,
            'is_active' => true,
            'code' => 'PLG-H',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->importSheet('user', [
            $this->userHeadings(),
            ['', 'Naik Jabatan', 'naik.jabatan@example.test', '', '', '', 'admin', '', '', 'ya', 'ya', ''],
        ]);

        $response->assertOk()->assertJsonPath('data.success_count', 1);
        $this->assertDatabaseMissing('seller_customers', ['user_id' => $buyer->id]);
        $this->assertTrue($buyer->refresh()->hasRole('admin'));
    }

    public function test_export_pelanggan_menyertakan_pelanggan_tanpa_akun(): void
    {
        DB::table('seller_customers')->insert([
            'user_id' => null,
            'email' => 'mandiri@example.test',
            'name' => 'Pelanggan Mandiri',
            'is_active' => true,
            'code' => 'PLG-M',
            'note' => 'tanpa akun',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $export = new \App\Domains\Seller\Customers\Application\Excel\CustomerExport;
        $rows = $export->collection();

        $this->assertContains('buat_akun', $export->headings());
        $this->assertTrue($rows->contains(fn ($row): bool => ($row->email ?? null) === 'mandiri@example.test'));
    }

    public function test_import_user_membaca_gambar_avatar_tersemat(): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            $this->userHeadings(),
            ['', 'Buyer Bergambar', 'buyer.gambar@example.test', '', '', '', 'buyer', 'PLG-G', '', 'ya', 'ya', ''],
        ]);

        $image = imagecreatetruecolor(40, 40);
        imagefill($image, 0, 0, imagecolorallocate($image, 20, 120, 200));

        $drawing = new MemoryDrawing;
        $drawing->setName('Avatar');
        $drawing->setImageResource($image);
        $drawing->setRenderingFunction(MemoryDrawing::RENDERING_PNG);
        $drawing->setMimeType(MemoryDrawing::MIMETYPE_PNG);
        $drawing->setCoordinates('A2');
        $drawing->setWorksheet($sheet);

        $path = tempnam(sys_get_temp_dir(), 'import-img-').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        $response = $this->post('/api/v1/excel/user/import', [
            'file' => new UploadedFile($path, 'users.xlsx', null, null, true),
            'import_mode' => 'upsert',
        ]);

        $response->assertOk()->assertJsonPath('data.success_count', 1);

        $user = User::query()->where('email', 'buyer.gambar@example.test')->firstOrFail();
        $this->assertNotNull($user->avatar);
        $this->assertStringStartsWith('users/imports/', (string) $user->avatar);
        $this->assertTrue(Storage::disk('public')->exists((string) $user->avatar));
    }
}

