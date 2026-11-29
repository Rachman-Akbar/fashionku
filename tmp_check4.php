<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo 'total products: '.DB::table('products')->count()."\n";
echo 'empty code: '.DB::table('products')->whereNull('code')->orWhere('code', '')->count()."\n";
echo 'with code: '.DB::table('products')->whereNotNull('code')->where('code', '!=', '')->count()."\n";
print_r(DB::table('products')->whereNotNull('code')->where('code', '!=', '')->limit(5)->get(['id', 'code', 'name'])->toArray());
echo 'variants: '.DB::table('product_variants')->count()."\n";
