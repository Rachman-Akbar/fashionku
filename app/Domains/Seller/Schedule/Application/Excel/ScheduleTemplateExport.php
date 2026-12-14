<?php

declare(strict_types=1);

namespace App\Domains\Seller\Schedule\Application\Excel;

use App\Domains\Shared\Excel\Application\Templates\BaseTemplateExport;

class ScheduleTemplateExport extends BaseTemplateExport
{
    public function getSheetName(): string
    {
        return 'schedule';
    }

    public function getHeadings(): array
    {
        return [
            'kode_jadwal',
            'image',
            'judul',
            'deskripsi',
            'tipe',
            'prioritas',
            'status',
            'warna',
            'tanggal',
            'mulai',
            'selesai',
            'seharian',
            'kapasitas',
            'penanggung_jawab',
            'pengulangan',
            'interval_pengulangan',
            'ulangi_sampai',
            'aktif',
        ];
    }

    public function getExampleRows(): array
    {
        return [
            [
                'JDW-001',
                '',
                'Cek stok gudang',
                'Hitung fisik stok lalu catat selisihnya.',
                'stok',
                'high',
                'todo',
                '#F59E0B',
                '2026-12-01',
                '09:00',
                '11:00',
                'tidak',
                1,
                'marketing@contoh.com',
                'weekly',
                1,
                '2026-12-31',
                'ya',
            ],
            [
                'JDW-002',
                '',
                'Rapat evaluasi mingguan',
                '',
                'meeting',
                'normal',
                'todo',
                '#3B82F6',
                '2026-12-01',
                '14:00',
                '15:00',
                'tidak',
                10,
                'kurir@contoh.com',
                'monthly',
                1,
                '2027-03-01',
                'ya',
            ],
        ];
    }

    public function getColumnDescriptions(): array
    {
        return [
            ['kode_jadwal', 'Wajib', 'Teks unik', 'Kunci unik jadwal untuk import create/update/upsert. Contoh: JDW-001.'],
            ['image', 'Opsional', 'Gambar', 'Gambar/agenda jadwal disematkan di dalam sel ini, atau isi URL/path gambar.'],
            ['judul', 'Wajib', 'Teks', 'Judul jadwal.'],
            ['deskripsi', 'Opsional', 'Teks', 'Detail agenda atau catatan tambahan.'],
            ['tipe', 'Opsional', 'Teks', 'Jenis jadwal, contoh: umum, stok, transaksi, meeting. Default: umum.'],
            ['prioritas', 'Opsional', 'low/normal/high', 'Prioritas jadwal. Default: normal.'],
            ['status', 'Opsional', 'todo/in_progress/done', 'Status jadwal. Default: todo.'],
            ['warna', 'Opsional', 'Kode HEX', 'Warna tampilan kalender, contoh #10B981.'],
            ['tanggal', 'Wajib', 'YYYY-MM-DD', 'Tanggal mulai jadwal.'],
            ['mulai', 'Opsional', 'HH:MM', 'Jam mulai. Kosongkan jika seharian.'],
            ['selesai', 'Opsional', 'HH:MM', 'Jam selesai. Kosongkan jika seharian.'],
            ['seharian', 'Opsional', 'ya/tidak', 'Jadwal sepanjang hari. Default: tidak.'],
            ['kapasitas', 'Opsional', 'Angka minimal 1', 'Kapasitas jadwal. Default: 1.'],
            ['penanggung_jawab', 'Opsional', 'Email pengguna', 'Email pengguna yang ditugaskan (mis. marketing, kurir). Kosong berarti pembuat jadwal.'],
            ['pengulangan', 'Opsional', 'none/daily/weekly/monthly/yearly', 'Jadwal diulang setiap periode. Default: none.'],
            ['interval_pengulangan', 'Opsional', 'Angka 1-52', 'Selang pengulangan. Contoh: pengulangan=weekly dan interval=2 berarti tiap 2 minggu.'],
            ['ulangi_sampai', 'Opsional', 'YYYY-MM-DD', 'Batas akhir pengulangan. Wajib diisi jika pengulangan bukan none.'],
            ['aktif', 'Opsional', 'ya/tidak', 'Status aktif jadwal. Default: ya.'],
        ];
    }

    public function getImageColumnIndex(): int
    {
        return 1;
    }

    public function getExampleImagePath(): ?string
    {
        foreach (['images/placeholder-event.png', 'images/placeholder-promotion.png'] as $candidate) {
            $path = public_path($candidate);
            if (file_exists($path)) {
                return $path;
            }
        }

        return null;
    }
}
