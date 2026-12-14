<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Domains\Catalog\Product\Application\Excel\ProductExport;
use App\Domains\Catalog\Product\Application\Excel\ProductImport;
use Maatwebsite\Excel\Facades\Excel;

$path = storage_path('app/test-product-export.xlsx');
@unlink($path);

$binary = Excel::raw(new ProductExport, \Maatwebsite\Excel\Excel::XLSX);
file_put_contents($path, $binary);
echo "export size: ".strlen($binary)."\n";

$zip = new ZipArchive;
$zip->open($path);
for ($i = 0; $i < $zip->numFiles; $i++) {
    $name = $zip->getNameIndex($i);
    if (str_contains($name, 'drawing') || str_contains($name, 'media') || str_contains($name, 'cellimages')) {
        echo "  entry: {$name}\n";
    }
}
$zip->close();

// Inspect drawing coordinates
$reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
$reader->setReadDataOnly(false);
$ss = $reader->load($path);
foreach ($ss->getSheetByName('produk')->getDrawingCollection() as $d) {
    echo '  drawing at '.$d->getCoordinates().' path='.$d->getPath()."\n";
    break;
}
echo 'drawing count: '.$ss->getSheetByName('produk')->getDrawingCollection()->count()."\n";

// Import inside a transaction that we roll back.
use Illuminate\Support\Facades\DB;
try {
    DB::beginTransaction();
    $import = new ProductImport;
    $names = [];
    $reader2 = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
    $names = $reader2->listWorksheetNames($path);
    $import->selectImportSheets($names);
    $import->setWorkbookPath($path);
    Excel::import($import, $path);
    echo "imported: {$import->getImportedCount()} failed: {$import->getFailedCount()}\n";
    $errors = $import->getErrors();
    echo 'errors: '.json_encode(array_slice($errors, 0, 5))."\n";
    $ref = new ReflectionClass($import);
    $prop = $ref->getProperty('cellImagesByCoordinate');
    $prop->setAccessible(true);
    echo 'cellImages: '.count($prop->getValue($import))."\n";
    $prop2 = $ref->getProperty('drawingsByCoordinate');
    $prop2->setAccessible(true);
    echo 'drawings: '.count($prop2->getValue($import))."\n";
    $newImages = DB::table('product_images')->where('url', 'like', 'products/imports/%')->count();
    echo "new images stored: {$newImages}\n";
} catch (Throwable $e) {
    echo 'IMPORT EXCEPTION: '.$e->getMessage()."\n".$e->getTraceAsString()."\n";
} finally {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
        echo "rolled back\n";
    }
}
