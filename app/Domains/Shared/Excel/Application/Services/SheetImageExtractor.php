<?php

declare(strict_types=1);

namespace App\Domains\Shared\Excel\Application\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Pembaca gambar dari workbook Excel untuk modul import (produk & kategori).
 *
 * Mendukung tiga sumber gambar yang umum dipakai pengguna:
 *  - gambar tersemat biasa (drawing) yang menempel pada sel,
 *  - gambar "dalam sel" WPS (DISPIMG / xl/cellimages.xml),
 *  - nilai sel berisi URL http(s), URL /storage/..., path storage, atau data URI.
 */
final class SheetImageExtractor
{
    private ?string $workbookPath = null;

    /** @var array<string, Drawing> koordinat sel => drawing */
    private array $drawingsByCoordinate = [];

    /** @var array<int, array<int, Drawing>> baris => drawing (fallback gambar yang bergeser) */
    private array $drawingsByRow = [];

    /** @var array<string, string> koordinat sel => isi file biner (WPS cell image) */
    private array $cellImagesByCoordinate = [];

    private int $imageColumnIndex = 0;

    public function setWorkbookPath(?string $path): void
    {
        $this->workbookPath = $path;
    }

    public function imageColumnIndex(): int
    {
        return $this->imageColumnIndex;
    }

    /**
     * Daftar koordinat sel yang memiliki gambar tersemat.
     *
     * @return array<int, string>
     */
    public function drawingCoordinates(): array
    {
        return array_keys($this->drawingsByCoordinate);
    }

    /**
     * Baca semua gambar pada sheet yang diimport dan tentukan kolom gambar
     * dari heading 'gambar'/'image_url' agar urutan kolom bebas.
     */
    public function index(Worksheet $sheet, int $fallbackColumnIndex = 0): int
    {
        return $this->indexColumn($sheet, $this->resolveImageColumnIndex($sheet, $fallbackColumnIndex));
    }

    /**
     * Baca gambar untuk kolom tertentu tanpa menebak dari heading. Dipakai
     * modul dengan lebih dari satu kolom gambar (mis. promosi desktop & mobile).
     */
    public function indexColumn(Worksheet $sheet, int $columnIndex): int
    {
        $this->imageColumnIndex = max(0, $columnIndex);

        $byCoordinate = [];
        $byRow = [];
        foreach ($sheet->getDrawingCollection() as $drawing) {
            $coordinate = (string) $drawing->getCoordinates();
            $byCoordinate[$coordinate] = $drawing;
            $row = (int) preg_replace('/\D+/', '', $coordinate);
            if ($row > 0) {
                $byRow[$row][] = $drawing;
            }
        }

        $this->drawingsByCoordinate = $byCoordinate;
        $this->drawingsByRow = $byRow;
        $this->indexCellImages($sheet->getTitle());

        return $this->imageColumnIndex;
    }

    /**
     * Sumber gambar tersemat untuk satu baris (drawing atau isi gambar WPS).
     * Mengembalikan null bila baris tersebut tidak punya gambar tersemat.
     */
    public function embeddedSourceAt(int $rowNumber, bool $allowRowFallback = true): mixed
    {
        $coordinate = $this->addressFor($rowNumber);

        if (isset($this->cellImagesByCoordinate[$coordinate])) {
            return $this->cellImagesByCoordinate[$coordinate];
        }
        if (isset($this->drawingsByCoordinate[$coordinate])) {
            return $this->drawingsByCoordinate[$coordinate];
        }

        // Gambar yang digeser sedikit dari selnya tetap dipakai bila hanya ada
        // satu gambar di baris tersebut. Untuk kolom kedua (mis. gambar mobile)
        // fallback ini dimatikan agar gambar desktop tidak terpakai dua kali.
        if (! $allowRowFallback) {
            return null;
        }

        $rowDrawings = $this->drawingsByRow[$rowNumber] ?? [];
        if (count($rowDrawings) === 1) {
            return $rowDrawings[0];
        }

        return null;
    }

    public function hasEmbeddedSourceAt(int $rowNumber, bool $allowRowFallback = true): bool
    {
        return $this->embeddedSourceAt($rowNumber, $allowRowFallback) !== null;
    }

    public function isWpsCellImageFormula(mixed $value): bool
    {
        return is_string($value) && preg_match('/^=?DISPIMG\s*\(/i', trim($value)) === 1;
    }

    public function addressFor(int $rowNumber): string
    {
        return Coordinate::stringFromColumnIndex($this->imageColumnIndex + 1).$rowNumber;
    }

    /**
     * Apakah nilai sel gambar sudah menunjuk gambar yang tersimpan di disk
     * public (mis. hasil export lalu diimport ulang)? Bila ya, tidak perlu
     * mengunduh/menyalin ulang.
     */
    public function isStoredImageValue(string $value): bool
    {
        return $this->readStoredImage($value) !== null;
    }

    public function storedContents(string $value): ?string
    {
        return $this->readStoredImage($value);
    }

    /**
     * Ambil isi biner gambar dari nilai sel (URL, path storage, atau data URI).
     */
    public function contentsFromCellValue(string $value, int $rowNumber = 0): string
    {
        $value = trim($value);

        if (str_starts_with($value, 'data:image/')) {
            $decoded = base64_decode(substr($value, strpos($value, ',') + 1), true);
            if ($decoded === false || $decoded === '') {
                throw new RuntimeException($this->rowMessage($rowNumber, 'Data gambar tidak valid.'));
            }

            return $decoded;
        }

        if (preg_match('#^https?://#i', $value) === 1) {
            return $this->downloadImage($value, $rowNumber);
        }

        $contents = $this->readStoredImage($value);
        if ($contents !== null) {
            return $contents;
        }

        throw new RuntimeException($this->rowMessage($rowNumber, 'Gambar tidak ditemukan. Periksa URL atau path gambarnya.'));
    }

    /**
     * Ambil isi biner dari sumber gambar tersemat (Drawing / MemoryDrawing)
     * atau dari string yang sudah berupa isi file (WPS cell image).
     */
    public function contentsFromEmbedded(mixed $source, int $rowNumber = 0, bool $rawContents = false): string
    {
        if (is_string($source) && $rawContents) {
            return $source;
        }

        if ($source instanceof MemoryDrawing) {
            $resource = $source->getImageResource();
            if (! $resource || ! function_exists('imagepng')) {
                throw new RuntimeException($this->rowMessage($rowNumber, 'Gambar tidak dapat dibaca.'));
            }
            ob_start();
            imagepng($resource);

            return (string) ob_get_clean();
        }

        $path = $source instanceof Drawing ? $source->getPath() : (is_string($source) ? $source : null);
        if (! $path) {
            throw new RuntimeException($this->rowMessage($rowNumber, 'Gambar tidak dapat dibaca.'));
        }

        $contents = @file_get_contents($path);
        if (! is_string($contents) || $contents === '') {
            throw new RuntimeException($this->rowMessage($rowNumber, 'Gambar tidak dapat dibaca.'));
        }

        return $contents;
    }

    /**
     * Simpan isi gambar ke disk public dengan nama unik berbasis hash.
     * Mengembalikan path relatif terhadap disk public.
     */
    public function store(string $contents, string $directory, int $rowNumber = 0): string
    {
        $info = @getimagesizefromstring($contents);
        $extension = match ($info[2] ?? null) {
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_GIF => 'gif',
            IMAGETYPE_BMP => 'bmp',
            IMAGETYPE_WEBP => 'webp',
            default => throw new RuntimeException(
                $this->rowMessage($rowNumber, 'Format gambar tidak didukung. Gunakan PNG, JPG, GIF, BMP, atau WEBP.')
            ),
        };

        $path = trim($directory, '/').'/'.hash('sha256', $contents).'.'.$extension;
        if (! Storage::disk('public')->put($path, $contents)) {
            throw new RuntimeException($this->rowMessage($rowNumber, 'Gambar tidak dapat ditulis ke penyimpanan.'));
        }

        return $path;
    }

    /**
     * URL publik yang bisa dibaca ulang saat import (dipakai export).
     */
    public function publicUrl(?string $storedPath): string
    {
        $storedPath = trim((string) $storedPath);
        if ($storedPath === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $storedPath) === 1) {
            return $storedPath;
        }

        return url('storage/'.ltrim($storedPath, '/'));
    }

    private function rowMessage(int $rowNumber, string $message): string
    {
        return $rowNumber > 0 ? "Gambar pada baris {$rowNumber}: {$message}" : $message;
    }

    private function resolveImageColumnIndex(Worksheet $sheet, int $fallbackColumnIndex): int
    {
        $headings = ['gambar', 'bukti_gambar', 'image_url', 'image'];
        $highest = Coordinate::columnIndexFromString($sheet->getHighestColumn());

        for ($index = 0; $index < $highest; $index++) {
            $value = $sheet->getCell(Coordinate::stringFromColumnIndex($index + 1).'1')->getValue();
            if (! is_string($value)) {
                continue;
            }
            $heading = Str::lower(trim($value));
            if (in_array($heading, $headings, true)) {
                return $index;
            }
        }

        return $fallbackColumnIndex;
    }

    private function downloadImage(string $url, int $rowNumber): string
    {
        try {
            $response = Http::timeout(15)->withOptions(['allow_redirects' => true])->get($url);
        } catch (Throwable) {
            throw new RuntimeException($this->rowMessage($rowNumber, "gagal diunduh dari {$url}."));
        }

        if (! $response->successful()) {
            throw new RuntimeException($this->rowMessage($rowNumber, "gagal diunduh dari {$url} (HTTP {$response->status()})."));
        }

        $contents = $response->body();
        if ($contents === '' || strlen($contents) > 15 * 1024 * 1024) {
            throw new RuntimeException($this->rowMessage($rowNumber, 'kosong atau lebih dari 15 MB.'));
        }

        return $contents;
    }

    /**
     * Baca gambar yang sudah ada di disk public dari path storage atau URL
     * aplikasi (mis. hasil export lalu diimport ulang).
     */
    private function readStoredImage(string $value): ?string
    {
        $path = $value;
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        $valueHost = parse_url($value, PHP_URL_HOST);
        $valuePath = (string) parse_url($value, PHP_URL_PATH);

        if ($valueHost !== null && $valueHost !== false) {
            if ($appHost !== null && $valueHost === $appHost) {
                $path = $valuePath;
            } elseif (preg_match('#/storage/(.+)$#', $valuePath, $matches) === 1) {
                // URL dari host lain (mis. hasil export di staging) tetap dicoba
                // dibaca dari disk lokal.
                $path = $matches[1];
            }
        }

        $path = preg_replace('#^/?(storage/)?#', '', ltrim((string) $path, '/'));
        $path = rawurldecode((string) $path);
        if ($path === '' || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        $contents = Storage::disk('public')->get($path);

        return is_string($contents) && $contents !== '' ? $contents : null;
    }

    /**
     * Gambar "dalam sel" WPS disimpan di xl/cellimages.xml dan dirujuk oleh
     * formula DISPIMG pada sel.
     */
    private function indexCellImages(string $worksheetName): void
    {
        $this->cellImagesByCoordinate = [];

        if (! $this->workbookPath || ! is_file($this->workbookPath)) {
            return;
        }

        $zip = new ZipArchive;
        if ($zip->open($this->workbookPath) !== true) {
            throw new RuntimeException('Workbook tidak dapat dibaca untuk mengambil gambar di dalam sel.');
        }

        try {
            $cellImagesXml = $zip->getFromName('xl/cellimages.xml');
            if (! is_string($cellImagesXml)) {
                return;
            }

            $cellImages = simplexml_load_string(ltrim($cellImagesXml), \SimpleXMLElement::class, LIBXML_NONET);
            // SimpleXMLElement tanpa child namespace default bernilai false saat
            // di-cast; bandingkan dengan false agar dokumen valid tetap diterima.
            if ($cellImages === false) {
                throw new RuntimeException('Struktur gambar di dalam workbook tidak valid.'.self::xmlErrorDetail());
            }

            $cellImages->registerXPathNamespace('etc', 'http://www.wps.cn/officeDocument/2017/etCustomData');
            $cellImages->registerXPathNamespace('xdr', 'http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing');
            $cellImages->registerXPathNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');

            $relationshipsXml = $zip->getFromName('xl/_rels/cellimages.xml.rels');
            if (! is_string($relationshipsXml)) {
                throw new RuntimeException('Referensi gambar di dalam workbook tidak ditemukan.');
            }
            $relationships = simplexml_load_string(ltrim($relationshipsXml), \SimpleXMLElement::class, LIBXML_NONET);
            if ($relationships === false) {
                throw new RuntimeException('Referensi gambar di dalam workbook tidak valid.'.self::xmlErrorDetail());
            }
            $relationships->registerXPathNamespace('rel', 'http://schemas.openxmlformats.org/package/2006/relationships');

            $imageTargets = [];
            foreach ($relationships->xpath('/rel:Relationships/rel:Relationship') ?: [] as $relationship) {
                $imageTargets[(string) $relationship['Id']] = (string) $relationship['Target'];
            }

            $imagesById = [];
            foreach ($cellImages->xpath('//etc:cellImage') ?: [] as $cellImage) {
                $pictureProperties = $cellImage->xpath('.//xdr:cNvPr') ?: [];
                $blips = $cellImage->xpath('.//a:blip') ?: [];
                if ($pictureProperties === [] || $blips === []) {
                    continue;
                }

                $imageId = (string) $pictureProperties[0]['name'];
                $blipRelationships = $blips[0]->attributes('r', true);
                $relationshipId = (string) ($blipRelationships['embed'] ?? '');
                $imageTarget = $imageTargets[$relationshipId] ?? null;
                if ($imageId === '' || ! is_string($imageTarget) || $imageTarget === '') {
                    continue;
                }

                $imageContents = $zip->getFromName($this->resolveArchivePath('xl', $imageTarget));
                if (! is_string($imageContents) || $imageContents === '') {
                    throw new RuntimeException('File gambar yang direferensikan workbook tidak ditemukan.');
                }
                $imagesById[$imageId] = $imageContents;
            }

            $worksheetPath = $this->findWorksheetArchivePath($zip, $worksheetName);
            $worksheetXml = $zip->getFromName($worksheetPath);
            if (! is_string($worksheetXml)) {
                throw new RuntimeException('Sheet yang berisi gambar tidak dapat dibaca.');
            }
            $worksheet = simplexml_load_string(ltrim($worksheetXml), \SimpleXMLElement::class, LIBXML_NONET);
            if ($worksheet === false) {
                throw new RuntimeException('Struktur sheet yang berisi gambar tidak valid.');
            }
            $worksheet->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

            $imageColumn = Coordinate::stringFromColumnIndex($this->imageColumnIndex + 1);
            foreach ($worksheet->xpath('//s:c') ?: [] as $cell) {
                $coordinate = (string) $cell['r'];
                if (preg_match('/^'.preg_quote($imageColumn, '/').'\d+$/i', $coordinate) !== 1) {
                    continue;
                }

                $formula = isset($cell->f) ? (string) $cell->f : '';
                $value = isset($cell->v) ? (string) $cell->v : '';
                if (preg_match('/DISPIMG\s*\(\s*["\']([^"\']+)["\']/i', $formula.' '.$value, $matches) !== 1) {
                    continue;
                }

                $imageId = $matches[1];
                if (! isset($imagesById[$imageId])) {
                    continue;
                }
                $this->cellImagesByCoordinate[strtoupper($coordinate)] = $imagesById[$imageId];
            }
        } finally {
            $zip->close();
        }
    }

    private function findWorksheetArchivePath(ZipArchive $zip, string $worksheetName): string
    {
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $relationshipsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if (! is_string($workbookXml) || ! is_string($relationshipsXml)) {
            throw new RuntimeException('Daftar sheet di dalam workbook tidak dapat dibaca.');
        }

        $workbook = simplexml_load_string(ltrim($workbookXml), \SimpleXMLElement::class, LIBXML_NONET);
        $relationships = simplexml_load_string(ltrim($relationshipsXml), \SimpleXMLElement::class, LIBXML_NONET);
        if ($workbook === false || $relationships === false) {
            throw new RuntimeException('Daftar sheet di dalam workbook tidak valid.');
        }
        $workbook->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $workbook->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $relationships->registerXPathNamespace('rel', 'http://schemas.openxmlformats.org/package/2006/relationships');

        $targets = [];
        foreach ($relationships->xpath('/rel:Relationships/rel:Relationship') ?: [] as $relationship) {
            $targets[(string) $relationship['Id']] = (string) $relationship['Target'];
        }

        foreach ($workbook->xpath('/s:workbook/s:sheets/s:sheet') ?: [] as $sheet) {
            if ((string) $sheet['name'] !== $worksheetName) {
                continue;
            }

            $sheetRelationships = $sheet->attributes('r', true);
            $target = $targets[(string) ($sheetRelationships['id'] ?? '')] ?? null;
            if (! is_string($target) || $target === '') {
                break;
            }

            return $this->resolveArchivePath('xl', $target);
        }

        throw new RuntimeException("Sheet '{$worksheetName}' tidak ditemukan di dalam workbook.");
    }

    private function resolveArchivePath(string $baseDirectory, string $target): string
    {
        $parts = [];
        $path = str_starts_with($target, '/') ? ltrim($target, '/') : $baseDirectory.'/'.$target;
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                if ($parts === []) {
                    throw new RuntimeException('Referensi file di dalam workbook tidak valid.');
                }
                array_pop($parts);

                continue;
            }
            $parts[] = $part;
        }

        return implode('/', $parts);
    }

    private static function xmlErrorDetail(): string
    {
        $first = libxml_get_last_error();
        libxml_clear_errors();

        return $first ? " ({$first->message} pada baris {$first->line})" : '';
    }
}
