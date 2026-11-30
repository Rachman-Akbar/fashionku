<?php

declare(strict_types=1);

namespace App\Domains\Seller\Schedule\Application\Excel;

use App\Domains\Seller\Schedule\Infrastructure\Persistence\Models\ScheduleModel;
use App\Domains\Shared\Excel\Application\Exports\BaseExport;
use App\Domains\Shared\Media\Application\Services\StoredImagePath;
use Illuminate\Support\Collection;

class ScheduleExport extends BaseExport
{
    protected int $imageColumnIndex = 1;

    protected string $imagePathColumn = 'image_url';

    protected int $rowHeight = 60;

    protected int $imageWidth = 50;

    protected int $imageHeight = 50;

    private ?Collection $rowsCache = null;

    public function __construct(protected ?Collection $schedules = null) {}

    public function collection(): Collection
    {
        return $this->rowsCache ??= ($this->schedules
            ?? ScheduleModel::query()
                ->with('assignedUser')
                ->whereNull('recurrence_parent_id')
                ->orderBy('date')
                ->orderBy('start_time')
                ->get());
    }

    public function headings(): array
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

    public function map($schedule): array
    {
        return [
            $schedule->code ?? '',
            $this->storedImagePath($schedule->image_url ?? null),
            $schedule->title ?? '',
            $schedule->description ?? '',
            $schedule->type ?? 'umum',
            $schedule->priority ?? 'normal',
            $schedule->status ?? 'todo',
            $schedule->color ?? '#10B981',
            $schedule->date ? \Carbon\Carbon::parse($schedule->date)->format('Y-m-d') : '',
            $this->timeValue($schedule->start_time ?? null),
            $this->timeValue($schedule->end_time ?? null),
            $schedule->is_all_day ? 'ya' : 'tidak',
            $schedule->capacity ?? 1,
            $this->assigneeValue($schedule),
            $schedule->recurrence ?? 'none',
            $schedule->recurrence_interval ?? 1,
            $schedule->recurrence_until ? \Carbon\Carbon::parse($schedule->recurrence_until)->format('Y-m-d') : '',
            $schedule->is_active ? 'ya' : 'tidak',
        ];
    }

    /**
     * Penanggung jawab selalu ditulis sebagai email karena email unik dan stabil
     * dipakai sebagai kunci pencarian saat import ulang.
     */
    private function assigneeValue(ScheduleModel $schedule): string
    {
        $email = $schedule->assignedUser?->email;

        return trim((string) ($email ?: ($schedule->assignee ?? '')));
    }

    private function timeValue(mixed $value): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return '';
        }

        return substr($value, 0, 5);
    }

    protected function getImagePath($row): ?string
    {
        return $this->storedImagePath($row->image_url ?? null) ?: null;
    }

    private function storedImagePath(mixed $value): string
    {
        return (string) (StoredImagePath::toStoragePath($value) ?? '');
    }
}
