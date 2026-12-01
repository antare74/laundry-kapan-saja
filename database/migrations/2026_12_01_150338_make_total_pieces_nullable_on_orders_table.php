<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * NULL = kasir sengaja memilih "tidak dihitung" saat menerima cucian.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('total_pieces')->nullable()->default(null)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('orders')->whereNull('total_pieces')->update(['total_pieces' => 1]);

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('total_pieces')->default(1)->change();
        });
    }
};
