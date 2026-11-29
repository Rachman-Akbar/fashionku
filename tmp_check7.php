<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo "products columns:\n";
print_r(Schema::getColumnListing('products'));

echo "\nsample products + default variant sku:\n";
$rows = DB::table('products as p')
    ->leftJoin('product_variants as v', function ($join) {
        $join->on('v.product_id', '=', 'p.id')->where('v.is_default', true);
    })
    ->whereNull('p.deleted_at')
    ->limit(12)
    ->get(['p.id', 'p.code', 'p.name', 'v.sku as variant_sku', 'v.is_default']);
print_r($rows->toArray());

echo "\nvariant sku sample:\n";
print_r(DB::table('product_variants')->limit(12)->get(['id', 'product_id', 'sku', 'is_default'])->toArray());

echo "\nvariant sku pattern check (sku containing product id-based prefix):\n";
$multi = DB::table('product_variants')->where('sku', 'like', '%-%-%')->count();
echo "skus with 2+ dashes: {$multi} / ".DB::table('product_variants')->count()."\n";
