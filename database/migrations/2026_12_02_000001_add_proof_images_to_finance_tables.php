<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bukti transparansi keuangan: setiap transaksi (pemasukan, pengeluaran,
 * surat hutang, surat piutang) dan setiap pembayaran/cicilan hutang-piutang
 * dapat menyimpan beberapa gambar bukti (nota, transfer, tanda terima).
 *
 * Disimpan sebagai JSON berisi daftar path relatif disk `public` agar export
 * Excel tetap bisa menyematkan gambarnya dan URL lama tidak terbawa host.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_transactions', function (Blueprint $table): void {
            if (! Schema::hasColumn('financial_transactions', 'proof_images')) {
                $table->json('proof_images')->nullable()->after('metadata');
            }
        });

        Schema::table('financial_payment_histories', function (Blueprint $table): void {
            if (! Schema::hasColumn('financial_payment_histories', 'proof_images')) {
                $table->json('proof_images')->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('financial_payment_histories', function (Blueprint $table): void {
            if (Schema::hasColumn('financial_payment_histories', 'proof_images')) {
                $table->dropColumn('proof_images');
            }
        });

        Schema::table('financial_transactions', function (Blueprint $table): void {
            if (Schema::hasColumn('financial_transactions', 'proof_images')) {
                $table->dropColumn('proof_images');
            }
        });
    }
};
