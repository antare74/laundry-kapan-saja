<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class OperationalGuardrailsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private int $branchId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->owner = User::where('email', 'owner@berkahlaundry.id')->firstOrFail();
        $this->cashier = User::where('email', 'kasir@berkahlaundry.id')->firstOrFail();
        $this->branchId = $this->actingAs($this->cashier)->getJson('/api/workspace/bootstrap')->json('active_branch_id');
    }

    private function createOrder(string $paymentStatus = 'unpaid'): Order
    {
        $packageId = $this->actingAs($this->cashier)->getJson('/api/workspace/bootstrap')->json('packages.0.id');

        $id = $this->actingAs($this->cashier)->postJson('/api/workspace/orders', [
            'branch_id' => $this->branchId,
            'new_customer_name' => 'Bu Sari Uji',
            'new_customer_phone' => '081211112222',
            'order_type' => $paymentStatus === 'b2b_billed' ? 'b2b' : 'walkin',
            'total_pieces' => 5,
            'parfum_choice' => 'Sakura Fresh',
            'payment_status' => $paymentStatus === 'b2b_billed' ? 'unpaid' : $paymentStatus,
            'payment_method' => 'cash',
            'items' => [['service_package_id' => $packageId, 'qty' => 5]],
        ])->assertCreated()->json('order.id');

        return Order::findOrFail($id);
    }

    public function test_order_cannot_be_handed_over_before_it_is_ready(): void
    {
        $order = $this->createOrder();

        $this->actingAs($this->cashier)->postJson("/api/workspace/orders/{$order->id}/pay", [
            'payment_method' => 'cash',
            'mark_picked_up' => true,
        ])->assertStatus(422);

        $this->assertNotSame('completed', $order->fresh()->process_status);

        // Lunasi dulu tanpa diserahkan tetap boleh.
        $this->actingAs($this->cashier)->postJson("/api/workspace/orders/{$order->id}/pay", [
            'payment_method' => 'cash',
        ])->assertOk();
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_b2b_order_handover_keeps_monthly_billing_status(): void
    {
        $order = $this->createOrder();
        $order->update(['payment_status' => 'b2b_billed', 'process_status' => 'ready']);

        $this->actingAs($this->cashier)->postJson("/api/workspace/orders/{$order->id}/pay", [
            'payment_method' => 'cash',
            'mark_picked_up' => true,
        ])->assertOk();

        $fresh = $order->fresh();
        $this->assertSame('completed', $fresh->process_status);
        $this->assertSame('b2b_billed', $fresh->payment_status);
    }

    public function test_ready_orders_are_not_counted_as_overdue(): void
    {
        $order = $this->createOrder();
        $order->update(['due_at' => now()->subDay(), 'process_status' => 'washing']);

        $countOverdue = fn () => $this->actingAs($this->cashier)->getJson('/api/workspace/bootstrap')->json('metrics.overdue_orders_count');
        $before = $countOverdue();

        $order->update(['process_status' => 'ready']);

        $this->assertSame($before - 1, $countOverdue());
    }

    public function test_attendance_distance_and_lateness_are_computed_by_server(): void
    {
        $this->travelTo(Carbon::parse('today 08:30', 'Asia/Jakarta'));
        $this->cashier->update(['shift_start' => '08:00']);
        Attendance::where('user_id', $this->cashier->id)->delete();

        // Klien tidak bisa lagi mengaku dekat lewat gps_distance_meters.
        $this->actingAs($this->cashier)->postJson('/api/workspace/attendance/clock', [
            'branch_id' => $this->branchId,
            'gps_distance_meters' => 10,
        ])->assertStatus(422);

        $this->actingAs($this->cashier)->postJson('/api/workspace/attendance/clock', [
            'branch_id' => $this->branchId,
            'latitude' => -6.2305,
            'longitude' => 106.8583,
        ])->assertStatus(422);

        $this->actingAs($this->cashier)->postJson('/api/workspace/attendance/clock', [
            'branch_id' => $this->branchId,
            'latitude' => -6.2265,
            'longitude' => 106.8583,
            'late_minutes' => 0,
            'overtime_hours' => 5,
        ])->assertOk();

        $attendance = Attendance::where('user_id', $this->cashier->id)->firstOrFail();
        $this->assertSame(30, (int) $attendance->late_minutes);
        $this->assertSame('late', $attendance->status);
        $this->assertEqualsWithDelta(44, $attendance->gps_distance_meters, 2);
        $this->assertEquals(0, $attendance->overtime_hours);

        $this->travel(10)->hours();
        $this->actingAs($this->cashier)->postJson('/api/workspace/attendance/clock', [
            'branch_id' => $this->branchId,
            'latitude' => -6.2265,
            'longitude' => 106.8583,
        ])->assertOk();

        $this->assertEquals(2, $attendance->fresh()->overtime_hours);
    }

    public function test_cashier_cannot_edit_or_delete_recorded_expense(): void
    {
        $this->actingAs($this->cashier)->postJson('/api/workspace/expenses', [
            'branch_id' => $this->branchId,
            'category' => 'gas_listrik',
            'title' => 'Gas LPG 3 Kg',
            'amount' => 22000,
        ])->assertSuccessful();

        $expenseId = $this->actingAs($this->owner)->getJson('/api/workspace/bootstrap')->json('expenses.0.id');

        $this->actingAs($this->cashier)->postJson("/api/workspace/expenses/{$expenseId}/update", [
            'category' => 'gas_listrik',
            'title' => 'Gas LPG 3 Kg',
            'amount' => 1000,
        ])->assertForbidden();
        $this->actingAs($this->cashier)->postJson("/api/workspace/expenses/{$expenseId}/delete")->assertForbidden();

        $this->actingAs($this->owner)->postJson("/api/workspace/expenses/{$expenseId}/delete")->assertOk();
    }

    public function test_deposit_topup_is_written_to_audit_log(): void
    {
        $customer = Customer::where('tenant_id', $this->cashier->tenant_id)->firstOrFail();

        $this->actingAs($this->cashier)->postJson("/api/workspace/customers/{$customer->id}/topup", [
            'amount_rp' => 75000,
            'payment_method' => 'qris_toko',
            'branch_id' => $this->branchId,
        ])->assertOk();

        $this->assertSame((int) $customer->deposit_balance_rp + 75000, (int) $customer->fresh()->deposit_balance_rp);
        $this->assertTrue(AuditLog::where('action', 'DEPOSIT_TOPUP')->where('actor_user_id', $this->cashier->id)->exists());
    }

    public function test_owner_pin_locks_after_five_wrong_attempts_even_with_correct_pin(): void
    {
        $order = $this->createOrder();

        foreach (range(1, 5) as $attempt) {
            $this->actingAs($this->cashier)->postJson("/api/workspace/orders/{$order->id}/void", [
                'owner_pin' => '0000',
                'reason' => 'Coba tebak PIN',
            ])->assertForbidden();
        }

        $this->actingAs($this->cashier)->postJson("/api/workspace/orders/{$order->id}/void", [
            'owner_pin' => '1234',
            'reason' => 'PIN benar tapi terkunci',
        ])->assertStatus(429);

        $this->assertNotSame('voided', $order->fresh()->process_status);
    }

    public function test_courier_cannot_top_up_deposit(): void
    {
        $courier = User::where('email', 'kurir@berkahlaundry.id')->firstOrFail();
        $customer = Customer::where('tenant_id', $courier->tenant_id)->firstOrFail();

        $this->actingAs($courier)->postJson("/api/workspace/customers/{$customer->id}/topup", [
            'amount_rp' => 50000,
            'payment_method' => 'cash',
            'branch_id' => $this->branchId,
        ])->assertForbidden();

        $this->assertSame((int) $customer->deposit_balance_rp, (int) $customer->fresh()->deposit_balance_rp);
    }

    public function test_deposit_topup_rejects_branch_of_another_tenant(): void
    {
        $this->post('/register', [
            'laundry_name' => 'Laundry Tetangga',
            'owner_name' => 'Pak Tetangga',
            'phone_wa' => '081900001111',
            'email' => 'tetangga@laundry.id',
            'password' => 'password123',
            'owner_pin' => '4321',
        ]);
        auth()->logout();

        $customer = Customer::where('tenant_id', $this->cashier->tenant_id)->firstOrFail();
        $foreignBranch = Branch::withoutGlobalScopes()
            ->where('tenant_id', User::where('email', 'tetangga@laundry.id')->value('tenant_id'))
            ->firstOrFail();

        $this->actingAs($this->cashier)->postJson("/api/workspace/customers/{$customer->id}/topup", [
            'amount_rp' => 50000,
            'payment_method' => 'cash',
            'branch_id' => $foreignBranch->id,
        ])->assertNotFound();

        $this->assertSame((int) $customer->deposit_balance_rp, (int) $customer->fresh()->deposit_balance_rp);
    }

    public function test_suspended_tenant_cannot_top_up_deposit(): void
    {
        Tenant::whereKey($this->cashier->tenant_id)->update(['status' => 'suspended']);
        $customer = Customer::where('tenant_id', $this->cashier->tenant_id)->firstOrFail();

        $this->actingAs($this->cashier)->postJson("/api/workspace/customers/{$customer->id}/topup", [
            'amount_rp' => 50000,
            'payment_method' => 'cash',
            'branch_id' => $this->branchId,
        ])->assertStatus(402);

        $this->assertSame((int) $customer->deposit_balance_rp, (int) $customer->fresh()->deposit_balance_rp);
    }
}
