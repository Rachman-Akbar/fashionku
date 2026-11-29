<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$rows = DB::table('product_images')->limit(10)->get(['id', 'product_id', 'url', 'is_primary']);
foreach ($rows as $r) {
    echo "IMG {$r->id} p{$r->product_id} primary={$r->is_primary} url={$r->url}\n";
}

echo "--- thumbnails ---\n";
foreach (DB::table('products')->whereNotNull('thumbnail')->pluck('thumbnail')->unique() as $t) {
    $host = parse_url($t, PHP_URL_HOST);
    echo ($host === null ? '[local] ' : '['.$host.'] ').substr($t, 0, 90)."\n";
}

echo "--- counts ---\n";
echo 'products: '.DB::table('products')->count()."\n";
echo 'product_images: '.DB::table('product_images')->count()."\n";

echo "--- local storage check ---\n";
foreach (DB::table('product_images')->pluck('url') as $u) {
    $p = str_starts_with($u, 'http') ? null : storage_path('app/public/'.ltrim($u, '/'));
    echo ($p === null ? 'remote' : (file_exists($p) ? 'exists' : 'MISSING')).' '.$u."\n";
}
