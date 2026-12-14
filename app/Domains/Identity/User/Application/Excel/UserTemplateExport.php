<?php

declare(strict_types=1);

namespace App\Domains\Identity\User\Application\Excel;

use App\Domains\Shared\Excel\Application\Templates\BaseTemplateExport;

class UserTemplateExport extends BaseTemplateExport
{
    public function getSheetName(): string
    {
        return 'user';
    }

    public function getHeadings(): array
    {
        return [
            'avatar',
            'nama',
            'email',
            'telepon',
            'alamat',
            'username',
            'role',
            'kode_pelanggan',
            'catatan_pelanggan',
            'status_aktif',
            'email_verified',
            'catatan',
        ];
    }

    public function getExampleRows(): array
    {
        return [
            [
                '',
                'Budi Santoso',
                'budi@fashionku.com',
                '081234567890',
                'Jl. Sudirman No. 123, Jakarta',
                'budi_santoso',
                'buyer',
                'PLG-001',
                'Pelanggan setia sejak 2020',
                'ya',
                'ya',
                'Pelanggan',
            ],
            [
                '',
                'Siti Rahayu',
                'siti@fashionku.com',
                '082198765432',
                'Jl. Thamrin No. 45, Jakarta',
                'siti_rahayu',
                'buyer',
                'PLG-002',
                'Suka beli produk pakaian',
                'ya',
                'ya',
                'Pelanggan',
            ],
            [
                '',
                'Ahmad Wijaya',
                'ahmad@fashionku.com',
                '081312345678',
                '',
                'ahmad_wijaya',
                'admin',
                '',
                '',
                'ya',
                'ya',
                'Administrator',
            ],
        ];
    }

    public function getColumnDescriptions(): array
    {
        return [
            ['avatar', 'Opsional', 'Gambar', 'Foto profil user disematkan di dalam sel ini. Kosongkan jika tidak ada foto.'],
            ['nama', 'Wajib', 'Teks', 'Nama lengkap user. Contoh: Budi Santoso.'],
            ['email', 'Wajib', 'Email', 'Email user (unik, kunci relasi ke pelanggan). Digunakan untuk login. Contoh: budi@fashionku.com.'],
            ['telepon', 'Opsional', 'Teks', 'Nomor telepon/WhatsApp. Disimpan pada data pelanggan (hanya buyer).'],
            ['alamat', 'Opsional', 'Teks Panjang', 'Alamat pelanggan (hanya buyer).'],
            ['username', 'Opsional', 'Teks', 'Username untuk tampilan. Default: sama dengan nama.'],
            ['role', 'Opsional', 'Nama Role (lowercase)', 'Role user yang didukung: buyer atau admin. Nilai seller lama dipromosikan menjadi admin. Admin tidak memiliki data pelanggan.'],
            ['kode_pelanggan', 'Opsional', 'Kode Unik', 'Kode unik pelanggan (hanya untuk role buyer). Contoh: PLG-001. Kosongkan untuk dibuat otomatis.'],
            ['catatan_pelanggan', 'Opsional', 'Teks', 'Catatan pelanggan (hanya untuk role buyer).'],
            ['status_aktif', 'Opsional', 'ya/tidak', 'Status aktif user. Default: ya.'],
            ['email_verified', 'Opsional', 'ya/tidak', 'Status verifikasi email. Default: tidak.'],
            ['catatan', 'Opsional', 'Teks', 'Catatan tambahan.'],
        ];
    }

    public function getImageColumnIndex(): int
    {
        return 0;
    }

    public function getExampleImagePath(): ?string
    {
        $path = public_path('images/placeholder-user.png');

        return file_exists($path) ? $path : null;
    }
}
