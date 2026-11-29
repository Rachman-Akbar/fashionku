<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Domains\Catalog\Product\Application\Query\Product\ListSellerProductsQuery;
use App\Domains\Catalog\Product\Presentation\Http\Resources\ProductResource;
use Illuminate\Http\Request;

$user = App\Domains\Identity\User\Domain\Entities\User::query()->first();
echo 'user: '.$user->id.' '.$user->email."\n";

$query = app(ListSellerProductsQuery::class);
$rows = $query->execute((string) $user->id, ['per_page' => 3, 'include_inactive' => true]);

$request = Request::create('/api/v1/catalog/seller/products', 'GET');
$request->setUserResolver(fn () => $user);
$json = ProductResource::collection($rows)->toArray($request);
echo json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
