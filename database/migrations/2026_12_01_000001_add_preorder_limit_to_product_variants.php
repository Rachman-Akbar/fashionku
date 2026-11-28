<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            $table->unsignedInteger('preorder_limit')->default(0)->after('stock_preorder');
        });

        DB::table('product_variants')->update([
            'preorder_limit' => DB::raw('stock_preorder'),
        ]);
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropColumn('preorder_limit');
        });
    }
};
