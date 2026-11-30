<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Enum lama hanya mendukung none/product/category/url. Ubah ke string
        // agar target voucher, promosi lain, dan halaman marketplace bisa
        // ditambahkan tanpa ALTER ENUM yang berbeda-beda per database.
        Schema::table('promotions', function (Blueprint $table): void {
            $table->string('click_action', 20)->default('none')->change();
        });
    }

    public function down(): void
    {
        Schema::table('promotions', function (Blueprint $table): void {
            $table->enum('click_action', ['none', 'product', 'category', 'url'])->default('none')->change();
        });
    }
};
