<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Shift kasir yang lacinya dipakai membayar pengeluaran ini (NULL = bukan dari laci).
     * Dipakai untuk mengoreksi uang laci saat pengeluaran diedit / dihapus selama shift itu masih buka.
     */
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->unsignedBigInteger('drawer_shift_id')->nullable()->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn('drawer_shift_id');
        });
    }
};
