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
        Schema::create('deposit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('type', 30);
            $table->bigInteger('amount_rp');
            $table->bigInteger('balance_after_rp');
            $table->string('payment_method', 30)->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'customer_id', 'created_at']);
        });

        // Saldo yang sudah ada sebelum tabel ini dibuat dicatat sebagai saldo awal, agar total riwayat = saldo.
        DB::table('deposit_transactions')->insertUsing(
            ['tenant_id', 'customer_id', 'branch_id', 'type', 'amount_rp', 'balance_after_rp', 'notes', 'created_at', 'updated_at'],
            DB::table('customers')
                ->where('deposit_balance_rp', '!=', 0)
                ->selectRaw("tenant_id, id, branch_id, 'opening_balance', deposit_balance_rp, deposit_balance_rp, 'Saldo awal sebelum riwayat deposit dicatat', ?, ?", [now(), now()]),
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('deposit_transactions');
    }
};
