<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('late_penalty_per_occurrence')->default(0)->after('overtime_rate_per_hour');
            $table->date('join_date')->nullable()->after('weekly_day_off');
        });

        Schema::table('staff_schedules', function (Blueprint $table) {
            $table->string('approval_status', 20)->default('approved')->index()->after('notes');
            $table->unsignedBigInteger('requested_by_user_id')->nullable()->after('approval_status');
        });

        Schema::table('employee_loans', function (Blueprint $table) {
            $table->unsignedBigInteger('monthly_installment')->default(0)->after('remaining_amount');
        });

        Schema::table('payrolls', function (Blueprint $table) {
            $table->decimal('overtime_hours', 6, 2)->default(0)->after('days_present');
            $table->unsignedBigInteger('overtime_pay_total')->default(0)->after('meal_allowance_total');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['late_penalty_per_occurrence', 'join_date']);
        });

        Schema::table('staff_schedules', function (Blueprint $table) {
            $table->dropColumn(['approval_status', 'requested_by_user_id']);
        });

        Schema::table('employee_loans', function (Blueprint $table) {
            $table->dropColumn(['monthly_installment']);
        });

        Schema::table('payrolls', function (Blueprint $table) {
            $table->dropColumn(['overtime_hours', 'overtime_pay_total']);
        });
    }
};
