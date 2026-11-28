<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('owner_name');
            $table->string('phone_wa', 30)->nullable();
            $table->string('plan', 30)->default('trial')->index();
            $table->string('status', 30)->default('active')->index();
            $table->unsignedInteger('max_branches')->default(3);
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('subscription_ends_at')->nullable();
            $table->integer('wa_token_balance')->default(25);
            $table->string('owner_pin_hash')->nullable();
            $table->string('payment_api_provider', 40)->nullable();
            $table->string('payment_api_key')->nullable();
            $table->timestamps();
        });

        Schema::create('subscription_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('invoice_number', 50)->unique();
            $table->string('type', 30)->index();
            $table->unsignedBigInteger('amount');
            $table->integer('wa_tokens_added')->default(0);
            $table->integer('months_added')->default(0);
            $table->string('payment_method', 30)->default('qris');
            $table->string('payment_reference')->nullable();
            $table->string('payment_url')->nullable();
            $table->string('status', 30)->default('pending')->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('guides', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('title');
            $table->string('category', 30)->index();
            $table->string('window_key', 40)->nullable()->index();
            $table->string('summary');
            $table->json('steps_json');
            $table->integer('sort_order')->default(0);
            $table->boolean('is_published')->default(true);
            $table->timestamps();
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('message');
            $table->string('level', 20)->default('info');
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('phone_wa', 30)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('gps_radius_meters')->default(300);
            $table->decimal('free_delivery_min_kg', 8, 2)->default(5);
            $table->unsignedBigInteger('delivery_fee_flat')->default(10000);
            $table->string('qris_static_path')->nullable();
            $table->text('receipt_footer_terms')->nullable();
            $table->integer('detergent_stock_ml')->default(10000);
            $table->integer('detergent_ml_per_kg')->default(35);
            $table->boolean('is_main')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'is_active']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('tenant_id')->nullable()->after('id')->index();
            $table->unsignedBigInteger('branch_id')->nullable()->after('tenant_id')->index();
            $table->string('phone', 30)->nullable()->after('email');
            $table->string('role', 30)->default('owner')->after('phone')->index();
            $table->unsignedBigInteger('base_salary')->default(0)->after('password');
            $table->unsignedBigInteger('daily_meal_allowance')->default(0)->after('base_salary');
            $table->unsignedBigInteger('overtime_rate_per_hour')->default(10000)->after('daily_meal_allowance');
            $table->unsignedBigInteger('courier_commission_per_trip')->default(3000)->after('overtime_rate_per_hour');
            $table->string('shift_start', 10)->default('08:00')->after('courier_commission_per_trip');
            $table->string('shift_end', 10)->default('17:00')->after('shift_start');
            $table->string('weekly_day_off', 20)->default('Minggu')->after('shift_end');
            $table->boolean('is_active')->default(true)->after('weekly_day_off');
        });

        Schema::create('service_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->string('name');
            $table->string('category', 30)->default('kiloan')->index();
            $table->string('unit_type', 20)->default('kg');
            $table->unsignedBigInteger('price');
            $table->decimal('min_qty', 8, 2)->default(1);
            $table->unsignedInteger('estimated_hours')->default(48);
            $table->unsignedBigInteger('commission_wash_per_unit')->default(400);
            $table->unsignedBigInteger('commission_iron_per_unit')->default(1000);
            $table->unsignedBigInteger('commission_pack_per_unit')->default(200);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'is_active']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->string('name');
            $table->string('phone_wa', 30);
            $table->text('address')->nullable();
            $table->boolean('is_b2b')->default(false);
            $table->text('permanent_notes')->nullable();
            $table->bigInteger('deposit_balance_rp')->default(0);
            $table->decimal('deposit_balance_kg', 8, 2)->default(0);
            $table->unsignedInteger('total_orders_count')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'phone_wa']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->string('invoice_code', 40)->unique();
            $table->string('public_tracking_token', 64)->unique();
            $table->string('order_type', 20)->default('walkin');
            $table->unsignedInteger('total_pieces')->default(1);
            $table->decimal('total_weight_kg', 8, 2)->default(0);
            $table->string('parfum_choice', 60)->default('Sakura Fresh');
            $table->string('rack_location', 30)->nullable();
            $table->string('process_status', 30)->default('queued');
            $table->string('payment_status', 30)->default('unpaid');
            $table->string('payment_method', 30)->nullable();
            $table->unsignedBigInteger('subtotal_amount')->default(0);
            $table->unsignedBigInteger('delivery_fee_amount')->default(0);
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedBigInteger('total_amount')->default(0);
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('picked_up_at')->nullable();
            $table->text('precheck_condition_notes')->nullable();
            $table->text('customer_complaint_text')->nullable();
            $table->unsignedTinyInteger('customer_rating')->nullable();
            $table->string('b2b_batch_code', 40)->nullable()->index();
            $table->string('void_reason')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'branch_id', 'process_status', 'created_at'], 'orders_Composite_idx');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->unsignedBigInteger('service_package_id')->nullable();
            $table->string('package_name');
            $table->string('unit_type', 20);
            $table->decimal('qty', 8, 2);
            $table->decimal('length_m', 8, 2)->nullable();
            $table->decimal('width_m', 8, 2)->nullable();
            $table->unsignedBigInteger('unit_price');
            $table->unsignedBigInteger('subtotal');
            $table->string('item_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('order_photos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('stage', 30)->default('checkin');
            $table->string('storage_disk', 20)->default('public');
            $table->string('file_path');
            $table->unsignedInteger('size_kb')->default(0);
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('order_process_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('branch_id')->index();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('stage', 30);
            $table->unsignedBigInteger('handled_by_user_id')->nullable()->index();
            $table->string('handled_by_name', 100);
            $table->decimal('qty_processed', 8, 2)->default(0);
            $table->unsignedBigInteger('commission_earned_rp')->default(0);
            $table->string('notes')->nullable();
            $table->timestamp('completed_at');
            $table->timestamps();
        });

        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('branch_id')->index();
            $table->foreignId('order_id')->nullable()->constrained('orders')->cascadeOnDelete();
            $table->string('direction', 20)->default('pickup');
            $table->unsignedBigInteger('courier_user_id')->nullable()->index();
            $table->string('customer_name');
            $table->string('customer_phone', 30);
            $table->text('address');
            $table->string('maps_url')->nullable();
            $table->unsignedBigInteger('delivery_fee')->default(0);
            $table->unsignedBigInteger('cod_amount_to_collect')->default(0);
            $table->unsignedBigInteger('cod_collected_amount')->default(0);
            $table->boolean('cod_settled_to_cashier')->default(false);
            $table->unsignedBigInteger('courier_commission_rp')->default(0);
            $table->string('status', 30)->default('pending')->index();
            $table->string('proof_note')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('cashier_shifts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('branch_id')->index();
            $table->unsignedBigInteger('cashier_user_id')->index();
            $table->string('cashier_name', 100);
            $table->unsignedBigInteger('opening_cash')->default(0);
            $table->unsignedBigInteger('system_expected_cash')->default(0);
            $table->unsignedBigInteger('actual_counted_cash')->nullable();
            $table->bigInteger('difference_amount')->nullable();
            $table->string('status', 20)->default('open')->index();
            $table->text('notes')->nullable();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('branch_id')->index();
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->string('category', 40);
            $table->string('title');
            $table->unsignedBigInteger('amount');
            $table->integer('detergent_added_ml')->default(0);
            $table->date('expense_date')->index();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('actor_name', 100);
            $table->string('action', 60)->index();
            $table->string('severity', 20)->default('warning');
            $table->string('target_ref', 60)->nullable();
            $table->text('description');
            $table->timestamps();
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('branch_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->date('work_date');
            $table->timestamp('clock_in_at')->nullable();
            $table->timestamp('clock_out_at')->nullable();
            $table->decimal('worked_hours', 6, 2)->default(8);
            $table->unsignedInteger('late_minutes')->default(0);
            $table->decimal('overtime_hours', 6, 2)->default(0);
            $table->unsignedInteger('gps_distance_meters')->default(0);
            $table->string('selfie_note')->nullable();
            $table->string('status', 20)->default('present');
            $table->timestamps();

            $table->unique(['user_id', 'work_date']);
        });

        Schema::create('staff_schedules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('branch_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->date('schedule_date')->index();
            $table->string('type', 30)->default('work'); // work, day_off, leave, sick, permit
            $table->string('shift_label', 40)->default('08:00 - 17:00');
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'schedule_date']);
        });

        Schema::create('employee_loans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('remaining_amount');
            $table->string('reason');
            $table->date('loan_date');
            $table->boolean('is_settled')->default(false);
            $table->timestamps();
        });

        Schema::create('payrolls', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('period_label', 30)->index();
            $table->unsignedInteger('days_present')->default(0);
            $table->unsignedBigInteger('base_salary_amount')->default(0);
            $table->unsignedBigInteger('meal_allowance_total')->default(0);
            $table->unsignedBigInteger('production_commission_total')->default(0);
            $table->unsignedBigInteger('courier_commission_total')->default(0);
            $table->unsignedBigInteger('loan_deduction')->default(0);
            $table->unsignedBigInteger('penalty_deduction')->default(0);
            $table->unsignedBigInteger('net_take_home_pay')->default(0);
            $table->string('status', 20)->default('draft');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payrolls');
        Schema::dropIfExists('employee_loans');
        Schema::dropIfExists('staff_schedules');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('cashier_shifts');
        Schema::dropIfExists('deliveries');
        Schema::dropIfExists('order_process_logs');
        Schema::dropIfExists('order_photos');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('service_packages');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'tenant_id',
                'branch_id',
                'phone',
                'role',
                'base_salary',
                'daily_meal_allowance',
                'courier_commission_per_trip',
                'is_active',
            ]);
        });
        Schema::dropIfExists('branches');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('guides');
        Schema::dropIfExists('subscription_invoices');
        Schema::dropIfExists('tenants');
    }
};
