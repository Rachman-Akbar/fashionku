<?php

declare(strict_types=1);

namespace App\Domains\Seller\Schedule\Application\Excel;

use App\Domains\Identity\User\Domain\Entities\User;
use App\Domains\Seller\Schedule\Application\Services\ScheduleRecurrenceService;
use App\Domains\Seller\Schedule\Infrastructure\Persistence\Models\ScheduleModel;
use App\Domains\Shared\Excel\Application\Imports\BaseImport;
use App\Domains\Shared\Excel\Application\Services\SheetImageExtractor;
use App\Domains\Shared\Media\Application\Services\StoredImagePath;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\WithColumns;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\BeforeImport;
use Maatwebsite\Excel\Columns\Image as ImageColumn;

class ScheduleImport extends BaseImport implements WithColumns, WithEvents
{
    protected string $modelClass = ScheduleModel::class;

    protected string $uniqueKey = 'kode_jadwal';

    protected bool $extractImages = true;

    protected int $imageColumnIndex = 1;

    protected string $imageStoragePath = 'schedules/imports';

    protected array $relationMappings = [];

    /** Workbook aktif; dibutuhkan untuk membaca gambar yang disematkan. */
    public $spreadsheet;

    public string $importMode = 'upsert';

    private SheetImageExtractor $images;

    private ScheduleRecurrenceService $recurrences;

    private ?string $workbookPath = null;

    private bool $imagesIndexed = false;

    private int $skippedCount = 0;

    public function __construct()
    {
        $this->images = new SheetImageExtractor;
        $this->recurrences = app(ScheduleRecurrenceService::class);
    }

    public function model(): string
    {
        return ScheduleModel::class;
    }

    public function uniqueKey(): string
    {
        return 'kode_jadwal';
    }

    protected function getDatabaseKeyColumn(): string
    {
        return 'code';
    }

    /**
     * Kode jadwal dicocokkan tanpa memandang huruf besar/kecil agar import
     * ulang memperbarui baris yang sama.
     */
    protected function findExisting(string $uniqueValue)
    {
        return ScheduleModel::query()
            ->whereRaw('LOWER(TRIM(code)) = ?', [mb_strtolower(trim($uniqueValue))])
            ->first();
    }

    /**
     * Deklarasi kolom gambar wajib ada agar reader memuat drawing, bukan mode
     * read-only yang membuang semua gambar tersemat.
     */
    public function columns(): array
    {
        return [
            'image' => ImageColumn::make('image'),
        ];
    }

    public function setWorkbookPath(string $workbookPath): void
    {
        $this->workbookPath = $workbookPath;
        $this->images->setWorkbookPath($workbookPath);
    }

    public function registerEvents(): array
    {
        return [
            BeforeImport::class => function (BeforeImport $event): void {
                $import = $event->getConcernable();
                if (! $import instanceof self) {
                    return;
                }

                $import->spreadsheet = $event->getReader()->getDelegate();

                if (! $import->spreadsheet) {
                    return;
                }

                $import->indexImages();
            },
        ];
    }

    private function indexImages(): void
    {
        if ($this->imagesIndexed || ! $this->spreadsheet) {
            return;
        }

        $this->images->indexColumn($this->spreadsheet->getSheet(0), $this->imageColumnIndex);
        $this->imagesIndexed = true;
    }

    /**
     * Fallback bila event BeforeImport tidak memberi spreadsheet (mis. dipanggil
     * langsung dari test): muat workbook dari path yang diberikan controller.
     */
    private function ensureImagesIndexed(): void
    {
        if ($this->imagesIndexed) {
            return;
        }

        if (! $this->spreadsheet && $this->workbookPath && is_file($this->workbookPath)) {
            $this->spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($this->workbookPath);
        }

        $this->indexImages();
    }

    public function rules(): array
    {
        return [
            'kode_jadwal' => 'required|string|max:60',
            'image' => 'nullable|string',
            'judul' => 'required|string|max:200',
            'deskripsi' => 'nullable|string',
            'tipe' => 'nullable|string|max:50',
            'prioritas' => 'nullable|in:low,normal,high',
            'status' => 'nullable|in:todo,in_progress,done',
            'warna' => 'nullable|string|max:20',
            'tanggal' => 'required',
            'mulai' => 'nullable',
            'selesai' => 'nullable',
            'seharian' => 'nullable|in:ya,tidak,true,false,1,0',
            'kapasitas' => 'nullable|integer|min:1',
            'penanggung_jawab' => 'nullable|string|max:255',
            'pengulangan' => 'nullable|in:none,daily,weekly,monthly,yearly',
            'interval_pengulangan' => 'nullable|integer|min:1|max:52',
            'ulangi_sampai' => 'nullable',
            'aktif' => 'nullable|in:ya,tidak,true,false,1,0',
        ];
    }

    public function customValidation(array $row): array
    {
        return [];
    }

    public function collection(Collection $rows): void
    {
        DB::transaction(function () use ($rows): void {
            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2;

                try {
                    $data = $this->normalizeData($row->toArray());
                    $code = trim((string) ($data['kode_jadwal'] ?? ''));
                    $title = trim((string) ($data['judul'] ?? ''));

                    if ($code === '') {
                        throw new \InvalidArgumentException('Kode jadwal wajib diisi. Baris: '.$rowNumber);
                    }

                    if ($title === '') {
                        throw new \InvalidArgumentException("Jadwal '{$code}': judul wajib diisi.");
                    }

                    $date = $this->parseDateValue($data['tanggal'] ?? null);
                    if ($date === null) {
                        throw new \InvalidArgumentException("Jadwal '{$code}': tanggal wajib diisi dengan format YYYY-MM-DD.");
                    }

                    $existing = $this->findExisting($code);

                    if ($this->importMode === 'create' && $existing) {
                        throw new \InvalidArgumentException("Jadwal '{$code}' sudah terdaftar.");
                    }

                    if ($this->importMode === 'update' && ! $existing) {
                        throw new \InvalidArgumentException("Jadwal '{$code}' tidak ditemukan untuk diperbarui.");
                    }

                    if ($this->importMode === 'skip' && $existing) {
                        $this->skippedCount++;

                        continue;
                    }

                    $payload = $this->buildPayload($data, $date, $existing);

                    $imagePath = $this->resolveImage($rowNumber, $data, 'image', $this->images);
                    if ($imagePath !== null) {
                        $payload['image_url'] = $imagePath;
                    }

                    if ($existing) {
                        if (($payload['image_url'] ?? null) === '') {
                            unset($payload['image_url']);
                        }

                        $existing->update($payload);
                        $schedule = $existing->refresh();
                    } else {
                        $schedule = ScheduleModel::create($payload);
                    }

                    $this->recurrences->syncOccurrences(
                        (int) $schedule->id,
                        $this->occurrenceAttributes($schedule, $payload),
                    );

                    $this->importedCount++;
                } catch (\Throwable $e) {
                    $this->failedCount++;
                    $this->errors[] = [
                        'row' => $rowNumber,
                        'data' => $row->toArray(),
                        'error' => $e->getMessage(),
                    ];
                    Log::error("Schedule import error at row {$rowNumber}: ".$e->getMessage());
                }
            }
        });
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function buildPayload(array $data, string $date, ?ScheduleModel $existing = null): array
    {
        $recurrence = $this->recurrences->normalizeRecurrence($data['pengulangan'] ?? 'none');
        $interval = $this->recurrences->normalizeInterval($data['interval_pengulangan'] ?? 1);
        $until = $this->parseDateValue($data['ulangi_sampai'] ?? null);

        if ($recurrence !== 'none' && $until === null) {
            throw new \InvalidArgumentException('Tanggal ulangi_sampai wajib diisi jika pengulangan bukan none.');
        }

        if ($recurrence !== 'none' && Carbon::parse($until)->lt(Carbon::parse($date))) {
            throw new \InvalidArgumentException('Tanggal ulangi_sampai tidak boleh sebelum tanggal jadwal.');
        }

        $status = strtolower(trim((string) ($data['status'] ?? 'todo')));
        $status = in_array($status, ['todo', 'in_progress', 'done'], true) ? $status : 'todo';

        $payload = [
            'code' => trim((string) ($data['kode_jadwal'] ?? '')),
            'title' => trim((string) ($data['judul'] ?? '')),
            'description' => trim((string) ($data['deskripsi'] ?? '')) ?: null,
            'type' => trim((string) ($data['tipe'] ?? '')) ?: 'umum',
            'status' => $status,
            'priority' => strtolower(trim((string) ($data['prioritas'] ?? 'normal'))) ?: 'normal',
            'color' => trim((string) ($data['warna'] ?? '')) ?: '#10B981',
            'date' => $date,
            'start_time' => $this->parseTimeValue($data['mulai'] ?? null),
            'end_time' => $this->parseTimeValue($data['selesai'] ?? null),
            'is_all_day' => $this->parseBoolean($data['seharian'] ?? false),
            'capacity' => max(1, (int) ($data['kapasitas'] ?? 1)),
            'recurrence' => $recurrence,
            'recurrence_interval' => $interval,
            'recurrence_until' => $until,
            'is_completed' => $status === 'done',
            'is_active' => $this->parseBoolean($data['aktif'] ?? true),
            'assigned_to' => $this->resolveAssignee($data['penanggung_jawab'] ?? null),
            'updated_by' => auth()->id(),
        ];

        if ($payload['is_all_day']) {
            $payload['start_time'] = null;
            $payload['end_time'] = null;
        }

        if (! $existing) {
            $payload['user_id'] = (string) auth()->id();
            $payload['created_by'] = auth()->id();
            $payload['position'] = 0;
        }

        if ($payload['is_completed'] && ! $existing?->completed_at) {
            $payload['completed_at'] = now();
        }

        if (! $payload['is_completed']) {
            $payload['completed_at'] = null;
        }

        return $payload;
    }

    /**
     * Kolom turunan memakai nilai gabungan lama + baru, tanpa id/timestamp/kode
     * agar baris kemunculan tidak menyalin primary key induk.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function occurrenceAttributes(ScheduleModel $schedule, array $payload): array
    {
        $attributes = $schedule->getAttributes();

        foreach (['id', 'code', 'created_at', 'updated_at', 'deleted_at', 'recurrence_until', 'recurrence_parent_id'] as $key) {
            unset($attributes[$key]);
        }

        $attributes = array_merge($attributes, $payload);

        return $attributes;
    }

    private function resolveAssignee(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $user = User::query()
            ->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower($value)])
            ->first();

        if (! $user) {
            $matches = User::query()
                ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($value)])
                ->limit(2)
                ->get();

            if ($matches->count() !== 1) {
                throw new \InvalidArgumentException("Pengguna '{$value}' tidak ditemukan atau tidak unik. Gunakan email.");
            }

            $user = $matches->first();
        }

        return (string) $user->id;
    }

    private function parseDateValue(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->toDateString();
        }

        if (is_numeric($value)) {
            return Carbon::instance(\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $value))->toDateString();
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseTimeValue(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('H:i:s');
        }

        if (is_numeric($value) && (float) $value > 0 && (float) $value < 1) {
            return Carbon::instance(\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $value))->format('H:i:s');
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->format('H:i:s');
        } catch (\Throwable) {
            throw new \InvalidArgumentException("Format jam '{$value}' tidak valid. Gunakan HH:MM.");
        }
    }

    private function parseBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['ya', 'true', '1', 'yes'], true);
    }

    /**
     * Ambil gambar dari drawing tersemat atau nilai sel. Nilai sel yang sudah
     * berupa URL/path dipertahankan agar export → import ulang tidak mengunduh
     * ulang gambar yang sama.
     */
    private function resolveImage(int $rowNumber, array $data, string $field, SheetImageExtractor $images): ?string
    {
        if (! $this->extractImages) {
            return null;
        }

        $this->ensureImagesIndexed();
        $source = $images->embeddedSourceAt($rowNumber, true);

        if ($source !== null) {
            try {
                $contents = $images->contentsFromEmbedded($source, $rowNumber, is_string($source));

                return $images->store($contents, $this->imageStoragePath, $rowNumber);
            } catch (\Throwable $exception) {
                Log::warning("Schedule {$field} image row {$rowNumber}: ".$exception->getMessage());

                return null;
            }
        }

        $cellValue = trim((string) ($data[$field] ?? ''));
        if ($cellValue === '') {
            return null;
        }

        if ($images->isWpsCellImageFormula($cellValue)) {
            return null;
        }

        return (string) (StoredImagePath::toStoragePath($cellValue) ?? $cellValue);
    }
}
