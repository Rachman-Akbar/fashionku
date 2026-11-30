<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pelanggan kini menjadi entitas yang bisa berdiri sendiri.
 *
 * Relasi pelanggan ↔ user buyer memakai EMAIL sebagai kunci acuan (bukan
 * semata `user_id`), sehingga:
 *  - pelanggan tanpa akun user dapat disimpan (user_id NULL),
 *  - pelanggan otomatis tertaut saat ada user buyer dengan email yang sama,
 *  - data tampilan (nama/email/avatar) tetap ada walau belum ada akun user.
 *
 * Kolom kontak ikut disimpan di sini karena tabel `users` hanya menyimpan
 * identitas login (tidak ada kolom telepon/alamat).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_customers', function (Blueprint $table): void {
            if (! Schema::hasColumn('seller_customers', 'email')) {
                $table->string('email', 255)->nullable()->after('user_id');
            }

            if (! Schema::hasColumn('seller_customers', 'name')) {
                $table->string('name', 255)->nullable()->after('email');
            }

            if (! Schema::hasColumn('seller_customers', 'avatar')) {
                $table->string('avatar', 255)->nullable()->after('name');
            }

            if (! Schema::hasColumn('seller_customers', 'phone_number')) {
                $table->string('phone_number', 20)->nullable()->after('avatar');
            }

            if (! Schema::hasColumn('seller_customers', 'address')) {
                $table->text('address')->nullable()->after('phone_number');
            }

            if (! Schema::hasColumn('seller_customers', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('address');
            }
        });

        // Satu email = satu baris pelanggan (pelanggan tanpa akun memakai
        // emailnya sendiri sebagai acuan). Sifat unik ditegakkan oleh
        // validasi/service; index di sini hanya mempercepat pencarian karena
        // data lama mungkin masih mengandung email ganda.
        if (! $this->hasIndex('seller_customers', 'seller_customers_email_index')) {
            Schema::table('seller_customers', function (Blueprint $table): void {
                $table->index('email', 'seller_customers_email_index');
            });
        }

        $this->backfillFromUsers();
    }

    public function down(): void
    {
        if ($this->hasIndex('seller_customers', 'seller_customers_email_index')) {
            Schema::table('seller_customers', function (Blueprint $table): void {
                $table->dropIndex('seller_customers_email_index');
            });
        }

        Schema::table('seller_customers', function (Blueprint $table): void {
            foreach (['email', 'name', 'avatar', 'phone_number', 'address', 'is_active'] as $column) {
                if (Schema::hasColumn('seller_customers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    private function backfillFromUsers(): void
    {
        DB::table('seller_customers')
            ->join('users', 'users.id', '=', 'seller_customers.user_id')
            ->select([
                'seller_customers.id',
                'seller_customers.user_linked_at',
                'users.email',
                'users.name',
                'users.avatar',
                'users.is_active',
            ])
            ->orderBy('seller_customers.id')
            ->chunk(200, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('seller_customers')->where('id', $row->id)->update([
                        'email' => $row->email,
                        'name' => $row->name,
                        'avatar' => $row->avatar,
                        'is_active' => (bool) $row->is_active,
                        'user_linked_at' => $row->user_linked_at ?? now(),
                    ]);
                }
            });
    }

    private function hasIndex(string $table, string $index): bool
    {
        $connection = Schema::getConnection();

        if ($connection->getDriverName() === 'sqlite') {
            $result = DB::select("SELECT name FROM sqlite_master WHERE type = 'index' AND tbl_name = ? AND name = ?", [$table, $index]);

            return $result !== [];
        }

        $result = DB::select('SHOW INDEX FROM '.$table.' WHERE Key_name = ?', [$index]);

        return $result !== [];
    }
};
