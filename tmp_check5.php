<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Domains\Catalog\Product\Application\Excel\ProductExport;
use Maatwebsite\Excel\Facades\Excel;

$binary = Excel::raw(new ProductExport, \Maatwebsite\Excel\Excel::XLSX);
$path = storage_path('app/tmp-export-check.xlsx');
file_put_contents($path, $binary);

$reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($path);
$ss = $reader->load($path);
$sheet = $ss->getSheetByName('produk');
$rows = $sheet->toArray(null, true, true, false);
$headers = array_map(fn ($v) => (string) $v, array_shift($rows));
$empty = array_fill_keys($headers, 0);
$total = 0;
foreach ($rows as $row) {
    $allEmpty = true;
    foreach ($headers as $i => $h) {
        $v = $row[$i] ?? null;
        if ($v !== null && trim((string) $v) !== '') {
            $allEmpty = false;
        } else {
            $empty[$h]++;
        }
    }
    if (! $allEmpty) {
        $total++;
    }
}
echo "rows: {$total}\n";
foreach ($empty as $h => $count) {
    echo "  empty {$h}: {$count}/{$total}\n";
}
@unlink($path);
