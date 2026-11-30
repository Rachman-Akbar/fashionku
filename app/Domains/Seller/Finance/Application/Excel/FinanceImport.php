<?php

declare(strict_types=1);

namespace App\Domains\Seller\Finance\Application\Excel;

use App\Domains\Order\Ordering\Infrastructure\Persistence\Models\OrderModel;
use App\Domains\Seller\Finance\Application\Services\FinancialTransactionService;
use App\Domains\Seller\Finance\Infrastructure\Persistence\Models\FinancialPaymentHistoryModel;
use App\Domains\Seller\Finance\Infrastructure\Persistence\Models\FinancialTransactionModel;
use App\Domains\Shared\Excel\Application\Imports\BaseImport;
use App\Domains\Shared\Excel\Application\Services\SheetImageExtractor;
use App\Domains\Shared\Media\Application\Services\StoredImagePath;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Columns\Image as ImageColumn;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\WithColumns;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\BeforeImport;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Import transaksi keuangan (pemasukan, pengeluaran, surat hutang, surat
 * piutang) beserta gambar bukti transparansi.
 *
 * Penyimpanan baris memakai FinancialTransactionService::save() agar aturan
 * bisnis (status hutang/piutang, paid_amount, riwayat pembayaran awal) sama
 * persis dengan input manual di panel admin.
 */
class FinanceImport extends BaseImport implements WithColumns, WithEvents
{
    use Importable;

    /** Batas gambar bukti per transaksi; sama dengan validasi UI & API. */
    private const MAX_PROOF_IMAGES = 5;

    protected string $modelClass = FinancialTransactionModel::class;
    protected string $uniqueKey = 'kode_keuangan';
    protected bool $extractImages = true;
    protected int $imageColumnIndex = 0;
    protected string $imagePathColumn = 'bukti_gambar';
    protected string $imageStoragePath = 'marketplace/finance-proofs/imports';

    /** Workbook aktif, dipakai membaca gambar yang disematkan di sel. */
    public $spreadsheet;

    public string $importMode = 'upsert';

    private SheetImageExtractor $images;

    /** @var array<int, array{row: int, message: string}> */
    private array $warnings = [];

    private int $skippedCount = 0;

    private ?string $workbookPath = null;

    private bool $imagesIndexed = false;

    public function __construct()
    {
        $this->images = new SheetImageExtractor;
    }

    public function model(): string
    {
        return FinancialTransactionModel::class;
    }

    public function uniqueKey(): string
    {
        return 'kode_keuangan';
    }

    protected function getDatabaseKeyColumn(): string
    {
        return 'reference_number';
    }

    /**
     * Kode keuangan dicocokkan tanpa memandang huruf besar/kecil. Tanpa ini,
     * file dengan kode huruf besar (FIN-001) akan dianggap kode baru saat
     * import ulang dan ditolak unique constraint.
     */
    protected function findExisting(string $uniqueValue)
    {
        return FinancialTransactionModel::query()
            ->whereRaw('LOWER(TRIM(reference_number)) = ?', [mb_strtolower(trim($uniqueValue))])
            ->first();
    }

    /**
     * Kolom gambar wajib dideklarasikan agar reader memuat drawing dan tidak
     * membuang gambar tersemat (mode read-only).
     */
    public function columns(): array
    {
        return ['bukti_gambar' => ImageColumn::make('bukti_gambar')];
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
                $import->indexImages();
            },
        ];
    }

    private function indexImages(): void
    {
        if ($this->imagesIndexed || ! $this->spreadsheet instanceof Spreadsheet) {
            return;
        }

        $sheet = $this->spreadsheet->getSheet(0) ?? $this->spreadsheet->getActiveSheet();
        $this->imageColumnIndex = $this->images->index($sheet, $this->imageColumnIndex);
        $this->imagesIndexed = true;
    }

    /** Fallback ketika event BeforeImport tidak tersedia (mis. dipanggil dari test). */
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
            // jenis_data menentukan baris transaksi atau pembayaran; kosong = transaksi.
            'jenis_data' => 'nullable|string|max:30',
            'kode_keuangan' => 'required|string|max:100',
            // Tanggal tidak divalidasi sebagai string/date karena sel tanggal
            // Excel terbaca sebagai angka serial; normalisasinya di parseDate().
            'tanggal' => 'nullable',
            'kategori' => 'nullable|string|max:40',
            'tipe' => 'nullable|in:income,expense,receivable,payable',
            // Judul hanya wajib untuk baris transaksi (diperiksa saat proses baris).
            'judul' => 'nullable|string|max:160',
            'deskripsi' => 'nullable',
            'jumlah' => 'required|numeric|min:0',
            'terbayar' => 'nullable|numeric|min:0',
            'status' => 'nullable|string|max:30',
            'jatuh_tempo' => 'nullable',
            'tanggal_terbayar' => 'nullable',
            'kode_referensi' => 'nullable|string|max:50',
            'pihak_ke' => 'nullable|string|max:255',
            'metode' => 'nullable|string|max:50',
            'no_referensi' => 'nullable|string|max:100',
            'catatan' => 'nullable|string',
            'aktif' => 'nullable|in:ya,tidak,true,false,1,0',
        ];
    }

    public function customValidation(array $row): array
    {
        $errors = [];

        if (empty($row['kode_keuangan'])) {
            $errors['kode_keuangan'] = 'Kode keuangan wajib diisi';
        }

        if (empty($row['judul'])) {
            $errors['judul'] = 'Judul transaksi wajib diisi';
        }

        if (! isset($row['jumlah']) || ! is_numeric($row['jumlah']) || (float) $row['jumlah'] <= 0) {
            $errors['jumlah'] = 'Jumlah harus berupa angka lebih besar dari 0';
        }

        if (isset($row['terbayar']) && is_numeric($row['terbayar']) && (float) $row['terbayar'] > (float) ($row['jumlah'] ?? 0)) {
            $errors['terbayar'] = 'Terbayar tidak boleh melebihi jumlah';
        }

        foreach (['tanggal' => 'Tanggal', 'jatuh_tempo' => 'Jatuh tempo', 'tanggal_terbayar' => 'Tanggal terbayar'] as $field => $label) {
            $value = trim((string) ($row[$field] ?? ''));
            if ($value !== '' && $this->parseDate($value) === null) {
                $errors[$field] = "{$label} tidak valid. Gunakan format YYYY-MM-DD.";
            }
        }

        return $errors;
    }

    protected function preparePayload(array $data, $existing = null): array
    {
        // Kunci relasi dibiarkan di payload: BaseImport::resolveRelations()
        // mengubah kode_referensi → order_id dan pihak_ke → user_id.
        return [
            'reference_number' => strtolower(trim((string) ($data['kode_keuangan'] ?? ''))),
            'type' => strtolower(trim((string) ($data['tipe'] ?? 'expense'))) ?: 'expense',
            'category' => strtolower(trim((string) ($data['kategori'] ?? ''))),
            'title' => trim((string) ($data['judul'] ?? '')),
            'description' => $data['deskripsi'] ?? null,
            'amount' => (float) ($data['jumlah'] ?? 0),
            'paid_amount' => (float) ($data['terbayar'] ?? 0),
            'status' => strtolower(trim((string) ($data['status'] ?? ''))),
            'occurred_at' => $this->parseDateOrFail($data['tanggal'] ?? null, 'Tanggal') ?? now(),
            'due_date' => $this->parseDateOrFail($data['jatuh_tempo'] ?? null, 'Jatuh tempo'),
            'settled_at' => $this->parseDateOrFail($data['tanggal_terbayar'] ?? null, 'Tanggal terbayar'),
            'is_active' => $this->parseBoolean($data['aktif'] ?? true),
            'user_id' => $existing?->user_id,
            'metadata' => $existing?->metadata,
            'kode_referensi' => trim((string) ($data['kode_referensi'] ?? '')),
            'pihak_ke' => trim((string) ($data['pihak_ke'] ?? '')),
        ];
    }

    /**
     * Relasi pihak kedua tidak boleh membuat user baru: tabel users mewajibkan
     * email unik. Nama yang tidak ditemukan disimpan di metadata agar tetap
     * terbaca di daftar transaksi.
     */
    protected function resolveRelations(array &$payload): void
    {
        $partyName = trim((string) ($payload['pihak_ke'] ?? ''));
        $orderCode = trim((string) ($payload['kode_referensi'] ?? ''));

        unset($payload['pihak_ke'], $payload['kode_referensi']);

        if ($orderCode !== '') {
            $orderId = OrderModel::query()
                ->whereRaw('LOWER(TRIM(order_number)) = ?', [mb_strtolower($orderCode)])
                ->value('id');

            if ($orderId !== null) {
                $payload['order_id'] = (int) $orderId;
            }
        }

        if ($partyName === '') {
            return;
        }

        $userId = DB::table('users')
            ->whereNull('deleted_at')
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($partyName)])
            ->value('id');

        if (is_string($userId) && $userId !== '') {
            $payload['user_id'] = $userId;

            return;
        }

        $metadata = is_array($payload['metadata'] ?? null) ? $payload['metadata'] : [];
        $metadata['counterparty_name'] = $partyName;
        $payload['metadata'] = $metadata;
    }

    /**
     * Satu sheet berisi dua jenis baris (dibedakan kolom `jenis_data`):
     *  - transaksi (default)  → FinancialTransactionService::save()
     *  - pembayaran/cicilan   → FinancialTransactionService::recordPayment()
     *
     * Baris transaksi diproses lebih dulu supaya baris pembayaran boleh ditulis
     * di atas transaksi yang baru dibuat pada file yang sama.
     */
    public function collection(Collection $rows): void
    {
        $service = app(FinancialTransactionService::class);
        $transactionRows = [];
        $paymentRows = [];

        foreach ($rows as $index => $row) {
            $data = $this->normalizeData($row->toArray());

            if ($this->isRowEmpty($data)) {
                continue;
            }

            $entry = ['row' => $index + 2, 'data' => $data, 'raw' => $row->toArray()];

            if ($this->isPaymentRow($data)) {
                $paymentRows[] = $entry;
            } else {
                $transactionRows[] = $entry;
            }
        }

        DB::transaction(function () use ($transactionRows, $paymentRows, $service): void {
            foreach ($transactionRows as $entry) {
                try {
                    if ($this->processTransactionRow($entry['row'], $entry['data'], $service)) {
                        $this->importedCount++;
                    }
                } catch (\Throwable $e) {
                    $this->failedCount++;
                    $this->errors[] = [
                        'row' => $entry['row'],
                        'data' => $entry['raw'],
                        'error' => $e->getMessage(),
                    ];
                    Log::error("Finance import error at row {$entry['row']}: ".$e->getMessage());
                }
            }

            foreach ($paymentRows as $entry) {
                try {
                    if ($this->processPaymentRow($entry['row'], $entry['data'], $service)) {
                        $this->importedCount++;
                    }
                } catch (\Throwable $e) {
                    $this->failedCount++;
                    $this->errors[] = [
                        'row' => $entry['row'],
                        'data' => $entry['raw'],
                        'error' => 'Pembayaran: '.$e->getMessage(),
                    ];
                    Log::error("Finance payment import error at row {$entry['row']}: ".$e->getMessage());
                }
            }
        });
    }

    /**
     * Baris pembayaran dikenali dari kolom `jenis_data`; kosong berarti
     * transaksi agar file lama (tanpa kolom ini) tetap terbaca.
     */
    private function isPaymentRow(array $data): bool
    {
        $kind = strtolower(trim((string) ($data['jenis_data'] ?? '')));

        return in_array($kind, FinanceTemplateExport::PAYMENT_ROW_TYPES, true);
    }

    /** @return bool true bila baris tersimpan, false bila dilewati */
    private function processTransactionRow(int $rowNumber, array $data, FinancialTransactionService $service): bool
    {
        $code = trim((string) ($data['kode_keuangan'] ?? ''));
        if ($code === '') {
            throw new \InvalidArgumentException('Kode keuangan wajib diisi.');
        }

        if (trim((string) ($data['judul'] ?? '')) === '') {
            throw new \InvalidArgumentException('Judul transaksi wajib diisi.');
        }

        $existing = $this->findExisting($code);

        if ($this->importMode === 'create' && $existing) {
            throw new \InvalidArgumentException("Kode keuangan '{$code}' sudah terdaftar.");
        }

        if ($this->importMode === 'update' && ! $existing) {
            throw new \InvalidArgumentException("Kode keuangan '{$code}' tidak ditemukan untuk diperbarui.");
        }

        if ($this->importMode === 'skip' && $existing) {
            $this->skippedCount++;

            return false;
        }

        $payload = $this->preparePayload($data, $existing);
        $this->resolveRelations($payload);

        $proofImages = $this->resolveProofImages($rowNumber, $data);
        if ($proofImages !== []) {
            $payload['proof_images'] = $proofImages;
        }

        // Service menangani status hutang/piutang, paid_amount, dan riwayat
        // pembayaran awal agar hasil import identik dengan input manual.
        $service->save($payload, $existing?->id);

        return true;
    }

    /** @return bool true bila pembayaran tercatat, false bila dilewati */
    private function processPaymentRow(int $rowNumber, array $data, FinancialTransactionService $service): bool
    {
        $code = trim((string) ($data['kode_keuangan'] ?? ''));
        if ($code === '') {
            throw new \InvalidArgumentException('Kode keuangan transaksi wajib diisi pada baris pembayaran.');
        }

        $transaction = FinancialTransactionModel::query()
            ->whereRaw('LOWER(TRIM(reference_number)) = ?', [mb_strtolower($code)])
            ->first();

        if (! $transaction) {
            throw new \InvalidArgumentException("Transaksi '{$code}' tidak ditemukan. Import transaksinya terlebih dahulu.");
        }

        if (! in_array((string) $transaction->type, ['payable', 'receivable'], true)) {
            throw new \InvalidArgumentException("Transaksi '{$code}' bukan hutang/piutang sehingga tidak bisa dibayar.");
        }

        $amount = (float) ($data['jumlah'] ?? 0);
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Jumlah pembayaran harus lebih besar dari 0.');
        }

        $reference = trim((string) ($data['no_referensi'] ?? ''));
        // Referensi hasil export ("EXPORT-PAY-<id>") hanya penanda, bukan nomor
        // bukti asli, jadi tidak dipakai sebagai kunci anti-dobel.
        $isExportMarker = str_starts_with(strtoupper($reference), 'EXPORT-PAY-');
        $method = strtolower(trim((string) ($data['metode'] ?? 'manual'))) ?: 'manual';
        $paidAt = $this->parseDateOrFail($data['tanggal'] ?? null, 'Tanggal bayar');

        // Anti-dobel diperiksa lebih dulu: baris yang sama dengan pembayaran
        // yang sudah tercatat (nomor referensi sama, atau nominal+tanggal+metode
        // sama bila nomor referensi kosong) dilewati tanpa error.
        if ($this->importMode !== 'create' && $this->paymentAlreadyRecorded(
            (int) $transaction->id,
            $isExportMarker ? '' : $reference,
            $amount,
            $method,
            $paidAt,
        )) {
            $this->skippedCount++;

            return false;
        }

        $outstanding = max(0, (float) $transaction->amount - (float) $transaction->paid_amount);
        if ($outstanding <= 0) {
            throw new \InvalidArgumentException("Transaksi '{$code}' sudah lunas.");
        }

        if ($amount > $outstanding + 0.001) {
            throw new \InvalidArgumentException('Jumlah pembayaran ('.number_format($amount, 0, ',', '.').') melebihi sisa tagihan ('.number_format($outstanding, 0, ',', '.').').');
        }

        $paymentData = [
            'payment_method' => $method,
            'reference_number' => $reference !== '' ? $reference : null,
            'notes' => trim((string) ($data['catatan'] ?? '')) ?: null,
            'proof_images' => $this->resolveProofImages($rowNumber, $data),
        ];

        if ($paidAt !== null) {
            $paymentData['paid_at'] = $paidAt->endOfDay();
        }

        $service->recordPayment((int) $transaction->id, $amount, $paymentData);

        return true;
    }

    /**
     * Apakah pembayaran yang sama sudah tercatat pada transaksi ini?
     *
     * Referensi yang ada dicocokkan persis; bila referensi kosong (mis. hasil
     * export tanpa nomor bukti) dipakai sidik nominal + tanggal + metode.
     */
    private function paymentAlreadyRecorded(int $transactionId, string $reference, float $amount, string $method, ?\Carbon\Carbon $paidAt): bool
    {
        $query = FinancialPaymentHistoryModel::query()->where('financial_transaction_id', $transactionId);

        if (trim($reference) !== '') {
            return $query
                ->whereRaw('LOWER(TRIM(reference_number)) = ?', [mb_strtolower(trim($reference))])
                ->exists();
        }

        $query->where('amount', round($amount, 2))->where('payment_method', $method);

        if ($paidAt !== null) {
            $query->whereDate('paid_at', $paidAt->toDateString());
        }

        return $query->exists();
    }

    /** @return array<int, array{row: int, message: string}> */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    /**
     * Kumpulkan gambar bukti: gambar tersemat di sel kolom bukti_gambar lebih
     * diutamakan, lalu nilai sel (URL/path, boleh beberapa dipisah titik koma).
     *
     * @return array<int, string>
     */
    private function resolveProofImages(int $rowNumber, array $data): array
    {
        if (! $this->extractImages) {
            return [];
        }

        $this->ensureImagesIndexed();

        $paths = [];

        if ($this->images->hasEmbeddedSourceAt($rowNumber)) {
            try {
                $source = $this->images->embeddedSourceAt($rowNumber);
                $contents = $this->images->contentsFromEmbedded($source, $rowNumber, is_string($source));
                $paths[] = $this->images->store($contents, $this->imageStoragePath, $rowNumber);
            } catch (\Throwable $exception) {
                $this->recordWarning($rowNumber, 'Gambar bukti tidak dapat diimpor: '.$exception->getMessage());
            }
        }

        $cellValue = trim((string) ($data['bukti_gambar'] ?? ''));
        if ($cellValue !== '' && ! $this->images->isWpsCellImageFormula($cellValue)) {
            foreach (preg_split('/[;\n]+/', $cellValue) ?: [] as $segment) {
                $segment = trim($segment);
                if ($segment === '' || in_array($segment, $paths, true)) {
                    continue;
                }

                $stored = StoredImagePath::toStoragePath($segment);
                if ($stored !== null && $this->images->isStoredImageValue($stored)) {
                    $paths[] = $stored;

                    continue;
                }

                try {
                    $contents = $this->images->contentsFromCellValue($segment, $rowNumber);
                    $paths[] = $this->images->store($contents, $this->imageStoragePath, $rowNumber);
                } catch (\Throwable $exception) {
                    $this->recordWarning($rowNumber, 'Gambar bukti tidak dapat diimpor: '.$exception->getMessage());
                }
            }
        }

        return array_slice(array_values(array_unique($paths)), 0, self::MAX_PROOF_IMAGES);
    }

    private function recordWarning(int $rowNumber, string $message): void
    {
        $this->warnings[] = [
            'row' => $rowNumber,
            'message' => "Baris {$rowNumber}: {$message}",
        ];
        Log::warning("Finance import row {$rowNumber}: {$message}");
    }

    private function isRowEmpty(array $data): bool
    {
        foreach ($data as $value) {
            if ($value !== null && trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    private function parseDate(mixed $value): ?\Carbon\Carbon
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        // Sel tanggal Excel bisa terbaca sebagai angka serial (mis. 45601).
        if (is_numeric($value)) {
            try {
                return \Carbon\Carbon::instance(
                    \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $value)
                )->setTime(0, 0);
            } catch (\Throwable) {
                // lanjut ke parser tanggal biasa
            }
        }

        try {
            return \Carbon\Carbon::parse($value);
        } catch (\Throwable) {
            return null;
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
     * Tanggal yang diisi tetapi tidak bisa dibaca harus dilaporkan sebagai baris
     * gagal, bukan diam-diam dikosongkan.
     */
    private function parseDateOrFail(mixed $value, string $label): ?\Carbon\Carbon
    {
        if (trim((string) $value) === '') {
            return null;
        }

        return $this->parseDate($value)
            ?? throw new \InvalidArgumentException("{$label} tidak valid. Gunakan format YYYY-MM-DD.");
    }
}
