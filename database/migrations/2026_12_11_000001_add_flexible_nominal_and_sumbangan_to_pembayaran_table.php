<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('pembayaran', function (Blueprint $table) {
            if (!Schema::hasColumn('pembayaran', 'nominal_tagihan')) {
                $table->decimal('nominal_tagihan', 12, 2)->default(0)->after('nominal');
            }

            if (!Schema::hasColumn('pembayaran', 'kelebihan_bayar')) {
                $table->decimal('kelebihan_bayar', 12, 2)->default(0)->after('nominal_tagihan');
            }

            if (!Schema::hasColumn('pembayaran', 'nominal_sumbangan')) {
                $table->decimal('nominal_sumbangan', 12, 2)->default(0)->after('kelebihan_bayar');
            }

            if (!Schema::hasColumn('pembayaran', 'setuju_sumbangan')) {
                $table->boolean('setuju_sumbangan')->default(false)->after('nominal_sumbangan');
            }

            if (!Schema::hasColumn('pembayaran', 'persetujuan_sumbangan_at')) {
                $table->timestamp('persetujuan_sumbangan_at')->nullable()->after('setuju_sumbangan');
            }
        });

        // Selaraskan snapshot nominal_tagihan untuk data pembayaran lama tanpa mengubah nominal transaksi.
        DB::table('pembayaran')
            ->where('nominal_tagihan', 0)
            ->where('nominal', '>', 0)
            ->update([
                'nominal_tagihan' => DB::raw('nominal'),
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pembayaran', function (Blueprint $table) {
            $columns = array_values(array_filter([
                Schema::hasColumn('pembayaran', 'persetujuan_sumbangan_at') ? 'persetujuan_sumbangan_at' : null,
                Schema::hasColumn('pembayaran', 'setuju_sumbangan') ? 'setuju_sumbangan' : null,
                Schema::hasColumn('pembayaran', 'nominal_sumbangan') ? 'nominal_sumbangan' : null,
                Schema::hasColumn('pembayaran', 'kelebihan_bayar') ? 'kelebihan_bayar' : null,
                Schema::hasColumn('pembayaran', 'nominal_tagihan') ? 'nominal_tagihan' : null,
            ]));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
