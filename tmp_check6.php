<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Domains\Catalog\Product\Infrastructure\Persistence\Models\ProductModel;

$p = ProductModel::query()->find(107);
echo 'model code: '.var_export($p?->code, true)."\n";
echo 'model name: '.($p?->name ?? 'n/a')."\n";
echo 'attributes keys: '.implode(',', array_keys($p?->getAttributes() ?? []))."\n";

$raw = DB::table('products')->find(107, ['id', 'code', 'name']);
echo 'raw: '.json_encode($raw)."\n";

$withCode = ProductModel::query()->whereNotNull('code')->where('code', '!=', '')->get(['id', 'code', 'name']);
echo 'models with code: '.count($withCode)."\n";
print_r($withCode->toArray());

echo 'total models: '.ProductModel::query()->count()."\n";
echo 'models with empty code: '.ProductModel::query()->where(fn ($q) => $q->whereNull('code')->orWhere('code', ''))->count()."\n";
