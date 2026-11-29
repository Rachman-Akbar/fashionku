<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

print_r(DB::table('products')->limit(5)->get(['id', 'code', 'name', 'thumbnail'])->toArray());
echo 'null/empty code: '.DB::table('products')->whereNull('code')->orWhere('code', '')->count()."\n";
echo 'total: '.DB::table('products')->count()."\n";
