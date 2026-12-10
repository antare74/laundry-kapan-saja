<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\DepositTransaction;
use App\Models\Expense;
use App\Models\Order;
use App\Models\OrderComplaint;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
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

    public function test_pieces_must_be_counted_unless_cashier_explicitly_skips_it(): void
    {
        $packageId = $this->actingAs($this->cashier)->getJson('/api/workspace/bootstrap')->json('packages.0.id');
        $payload = [
            'branch_id' => $this->branchId,
            'new_customer_name' => 'Pak Buru-buru',
            'new_customer_phone' => '081277778888',
            'order_type' => 'walkin',
            'parfum_choice' => 'Sakura Fresh',
            'payment_status' => 'unpaid',
            'items' => [['service_package_id' => $packageId, 'qty' => 5]],
        ];

        $this->actingAs($this->cashier)->postJson('/api/workspace/orders', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('total_pieces');

        $id = $this->actingAs($this->cashier)->postJson('/api/workspace/orders', $payload + ['pieces_not_counted' => true, 'total_pieces' => 7])
            ->assertCreated()
            ->json('order.id');

        $this->assertNull(Order::findOrFail($id)->total_pieces);
        $this->get(route('public.receipt', Order::findOrFail($id)->public_tracking_token))
            ->assertOk()
            ->assertSee('Tidak dihitung saat diterima');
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

    public function test_deposit_history_records_topup_and_payment_and_matches_balance(): void
    {
        $order = $this->createOrder();
        $customer = $order->customer;

        $this->actingAs($this->cashier)->postJson("/api/workspace/customers/{$customer->id}/topup", [
            'amount_rp' => 1000000,
            'payment_method' => 'transfer',
            'branch_id' => $this->branchId,
        ])->assertOk();

        $this->actingAs($this->cashier)->postJson("/api/workspace/orders/{$order->id}/pay", [
            'payment_method' => 'deposit_rp',
        ])->assertOk();

        $history = DepositTransaction::where('customer_id', $customer->id)->orderBy('id')->get();

        $this->assertSame(['topup', 'payment'], $history->pluck('type')->all());
        $this->assertSame('transfer', $history[0]->payment_method);
        $this->assertSame($this->cashier->id, $history[0]->actor_user_id);
        $this->assertSame(-(int) $order->total_amount, $history[1]->amount_rp);
        $this->assertSame($order->id, $history[1]->order_id);
        $this->assertSame((int) $customer->fresh()->deposit_balance_rp, $history[1]->balance_after_rp);
        $this->assertSame((int) $customer->fresh()->deposit_balance_rp, (int) $history->sum('amount_rp'));
    }

    public function test_voiding_deposit_paid_order_refunds_once_and_shows_in_history(): void
    {
        $order = $this->createOrder();
        $customer = $order->customer;
        $customer->adjustDeposit(1000000, 'topup');

        $this->actingAs($this->cashier)->postJson("/api/workspace/orders/{$order->id}/pay", ['payment_method' => 'deposit_rp'])->assertOk();

        foreach ([200, 422] as $expectedStatus) {
            $this->actingAs($this->cashier)->postJson("/api/workspace/orders/{$order->id}/void", [
                'owner_pin' => '1234',
                'reason' => 'Salah input nota',
            ])->assertStatus($expectedStatus);
        }

        $this->assertSame(1000000, (int) $customer->fresh()->deposit_balance_rp);

        $history = $this->actingAs($this->cashier)->getJson("/api/workspace/customers/{$customer->id}/deposit-history")
            ->assertOk()
            ->json('transactions');

        $this->assertSame(['refund', 'payment', 'topup'], array_column($history, 'type'));
        $this->assertSame($order->invoice_code, $history[0]['order']['invoice_code']);
        $this->assertSame($this->cashier->name, $history[0]['actor']['name']);
    }

    public function test_ledger_counts_deposit_cash_at_topup_not_again_at_payment(): void
    {
        $order = $this->createOrder();
        $before = $this->actingAs($this->owner)->getJson('/api/workspace/reports/ledger')->assertOk()->json();

        $this->actingAs($this->cashier)->postJson("/api/workspace/customers/{$order->customer_id}/topup", [
            'amount_rp' => 1000000,
            'payment_method' => 'cash',
            'branch_id' => $this->branchId,
        ])->assertOk();
        $this->actingAs($this->cashier)->postJson("/api/workspace/orders/{$order->id}/pay", ['payment_method' => 'deposit_rp'])->assertOk();

        $after = $this->actingAs($this->owner)->getJson('/api/workspace/reports/ledger')->assertOk()->json();
        $total = (int) $order->total_amount;

        // Omzet tetap mengakui nota, kolom Deposit terisi (bukan "lainnya").
        $this->assertSame($total, $after['summary']['paid_revenue'] - $before['summary']['paid_revenue']);
        $this->assertSame($total, $after['by_payment_method']['deposit'] - $before['by_payment_method']['deposit']);
        $this->assertSame($before['by_payment_method']['other'], $after['by_payment_method']['other']);

        // Arus kas hanya bertambah sebesar uang top-up, pembayaran pakai deposit tidak dihitung dua kali.
        $this->assertSame(1000000, $after['summary']['net_cashflow'] - $before['summary']['net_cashflow']);
        $mutationIds = array_column($after['mutations'], 'id');
        $this->assertNotContains("ord-{$order->id}", $mutationIds);
        $this->assertContains('deposit_topup', array_column($after['mutations'], 'source'));
    }

    public function test_customer_search_reaches_beyond_bootstrap_list_within_own_tenant_only(): void
    {
        Customer::insert(collect(range(1, 205))->map(fn (int $i) => [
            'tenant_id' => $this->cashier->tenant_id,
            'name' => sprintf('Aa Pelanggan %03d', $i),
            'phone_wa' => '0812'.str_pad((string) $i, 8, '0', STR_PAD_LEFT),
            'created_at' => now(),
            'updated_at' => now(),
        ])->all());
        $hidden = Customer::create(['tenant_id' => $this->cashier->tenant_id, 'name' => 'Zulaikha Terakhir', 'phone_wa' => '081299990000']);

        $bootstrapIds = array_column($this->actingAs($this->cashier)->getJson('/api/workspace/bootstrap')->json('customers'), 'id');
        $this->assertNotContains($hidden->id, $bootstrapIds);

        $found = $this->actingAs($this->cashier)->getJson('/api/workspace/customers/search?q=zulaikha')->assertOk()->json('customers');
        $this->assertSame([$hidden->id], array_column($found, 'id'));

        $this->post('/register', [
            'laundry_name' => 'Laundry Tetangga',
            'owner_name' => 'Pak Tetangga',
            'phone_wa' => '081900001111',
            'email' => 'tetangga@laundry.id',
            'password' => 'password123',
            'owner_pin' => '4321',
        ]);
        $otherOwner = User::where('email', 'tetangga@laundry.id')->firstOrFail();
        $this->actingAs($otherOwner)->getJson('/api/workspace/customers/search?q=zulaikha')->assertOk()->assertJsonCount(0, 'customers');
    }

    public function test_deposit_history_is_hidden_from_courier(): void
    {
        $courier = User::where('email', 'kurir@berkahlaundry.id')->firstOrFail();
        $customer = Customer::where('tenant_id', $courier->tenant_id)->firstOrFail();

        $this->actingAs($courier)->getJson("/api/workspace/customers/{$customer->id}/deposit-history")->assertForbidden();
    }

    public function test_paying_new_order_with_insufficient_deposit_rolls_back_everything(): void
    {
        $customer = Customer::create(['name' => 'Saldo Tipis', 'phone_wa' => '081200003333', 'tenant_id' => $this->cashier->tenant_id]);
        $packageId = $this->actingAs($this->cashier)->getJson('/api/workspace/bootstrap')->json('packages.0.id');
        $ordersBefore = Order::count();

        $this->actingAs($this->cashier)->postJson('/api/workspace/orders', [
            'branch_id' => $this->branchId,
            'customer_id' => $customer->id,
            'order_type' => 'walkin',
            'total_pieces' => 5,
            'parfum_choice' => 'Sakura Fresh',
            'payment_status' => 'paid',
            'payment_method' => 'deposit_rp',
            'items' => [['service_package_id' => $packageId, 'qty' => 5]],
        ])->assertStatus(422);

        $this->assertSame($ordersBefore, Order::count());
        $this->assertSame(0, (int) $customer->fresh()->deposit_balance_rp);
        $this->assertFalse(DepositTransaction::where('customer_id', $customer->id)->exists());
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
        ])->assertUnprocessable();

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

    public function test_checkin_photo_is_stored_with_the_order_and_shown_on_the_public_receipt(): void
    {
        Storage::fake('public');
        $packageId = $this->actingAs($this->cashier)->getJson('/api/workspace/bootstrap')->json('packages.0.id');
        $payload = [
            'branch_id' => $this->branchId,
            'new_customer_name' => 'Bu Foto',
            'new_customer_phone' => '081233334444',
            'order_type' => 'walkin',
            'total_pieces' => 3,
            'parfum_choice' => 'Sakura Fresh',
            'payment_status' => 'unpaid',
            'items' => [['service_package_id' => $packageId, 'qty' => 3]],
        ];

        $this->actingAs($this->cashier)->postJson('/api/workspace/orders', $payload + ['checkin_photo' => 'data:image/webp;base64,'.base64_encode('<?php echo 1;')])
            ->assertStatus(422);

        $onePixelPng = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';
        $order = $this->actingAs($this->cashier)->postJson('/api/workspace/orders', $payload + ['checkin_photo' => 'data:image/png;base64,'.$onePixelPng])
            ->assertCreated()
            ->json('order');

        $this->assertCount(1, $order['photos']);
        Storage::disk('public')->assertExists($order['photos'][0]['file_path']);
        $this->assertStringEndsWith('.png', $order['photos'][0]['file_path']);
        $this->get(route('public.receipt', Order::findOrFail($order['id'])->public_tracking_token))
            ->assertOk()
            ->assertSee($order['photos'][0]['url'], false);
    }

    public function test_editing_or_deleting_a_drawer_expense_corrects_the_open_shift_cash(): void
    {
        $shift = CashierShift::where('branch_id', $this->branchId)->where('status', 'open')->latest()->firstOrFail();
        $startCash = (int) $shift->system_expected_cash;

        $this->actingAs($this->cashier)->postJson('/api/workspace/expenses', [
            'branch_id' => $this->branchId,
            'category' => 'operasional',
            'title' => 'Beli galon',
            'amount' => 10000,
            'paid_from_drawer' => true,
        ])->assertOk();
        $this->assertSame($startCash - 10000, (int) $shift->fresh()->system_expected_cash);

        $expense = Expense::latest('id')->firstOrFail();
        $this->actingAs($this->owner)->postJson("/api/workspace/expenses/{$expense->id}/update", [
            'category' => 'operasional',
            'title' => 'Beli galon',
            'amount' => 15000,
        ])->assertOk();
        $this->assertSame($startCash - 15000, (int) $shift->fresh()->system_expected_cash);

        $this->actingAs($this->owner)->postJson("/api/workspace/expenses/{$expense->id}/delete")->assertOk();
        $this->assertSame($startCash, (int) $shift->fresh()->system_expected_cash);
    }

    public function test_expense_from_a_closed_shift_does_not_change_the_new_shift_cash(): void
    {
        $this->actingAs($this->cashier)->postJson('/api/workspace/expenses', [
            'branch_id' => $this->branchId,
            'category' => 'operasional',
            'title' => 'Beli plastik',
            'amount' => 5000,
            'paid_from_drawer' => true,
        ])->assertOk();
        $expense = Expense::latest('id')->firstOrFail();

        $this->actingAs($this->cashier)->postJson('/api/workspace/shifts/close-blind', [
            'branch_id' => $this->branchId,
            'actual_counted_cash' => 100000,
            'next_opening_cash' => 200000,
        ])->assertOk();

        $this->actingAs($this->owner)->postJson("/api/workspace/expenses/{$expense->id}/delete")->assertOk();

        $newShift = CashierShift::where('branch_id', $this->branchId)->where('status', 'open')->latest()->firstOrFail();
        $this->assertSame(200000, (int) $newShift->system_expected_cash);
    }

    public function test_courier_cannot_close_the_cashier_shift(): void
    {
        $courier = User::where('email', 'kurir@berkahlaundry.id')->firstOrFail();

        $this->actingAs($courier)->postJson('/api/workspace/shifts/close-blind', [
            'branch_id' => $this->branchId,
            'actual_counted_cash' => 0,
            'next_opening_cash' => 0,
        ])->assertForbidden();
    }

    public function test_courier_delivery_with_cod_hands_over_and_pays_the_order_once(): void
    {
        $packageId = $this->actingAs($this->cashier)->getJson('/api/workspace/bootstrap')->json('packages.0.id');
        $courier = User::where('email', 'kurir@berkahlaundry.id')->firstOrFail();
        $orderId = $this->actingAs($this->cashier)->postJson('/api/workspace/orders', [
            'branch_id' => $this->branchId,
            'new_customer_name' => 'Bu Antar',
            'new_customer_phone' => '081255556666',
            'new_customer_address' => 'Jl. Melati 5',
            'order_type' => 'pickup_delivery',
            'total_pieces' => 4,
            'parfum_choice' => 'Sakura Fresh',
            'payment_status' => 'unpaid',
            'items' => [['service_package_id' => $packageId, 'qty' => 6]],
        ])->assertCreated()->json('order.id');
        $order = Order::findOrFail($orderId);
        $delivery = Delivery::where('order_id', $orderId)->firstOrFail();

        $this->actingAs($courier)->postJson("/api/workspace/deliveries/{$delivery->id}/update", ['status' => 'completed'])
            ->assertStatus(422);

        $order->update(['process_status' => 'ready']);
        $this->actingAs($courier)->postJson("/api/workspace/deliveries/{$delivery->id}/update", ['status' => 'completed'])
            ->assertOk();

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('cod', $order->payment_method);
        $this->assertSame('completed', $order->process_status);

        $shift = CashierShift::where('branch_id', $this->branchId)->where('status', 'open')->latest()->firstOrFail();
        $cashBefore = (int) $shift->system_expected_cash;
        $this->actingAs($this->cashier)->postJson("/api/workspace/orders/{$orderId}/pay", ['payment_method' => 'cash'])->assertOk();
        $this->assertSame($cashBefore, (int) $shift->fresh()->system_expected_cash);
    }

    public function test_process_board_cannot_hand_over_unpaid_or_revive_voided_orders(): void
    {
        $order = $this->createOrder();
        $order->update(['process_status' => 'ready']);

        $this->actingAs($this->cashier)->postJson("/api/workspace/orders/{$order->id}/stage", ['next_status' => 'completed'])
            ->assertStatus(422);
        $this->assertSame('ready', $order->fresh()->process_status);

        $order->update(['payment_status' => 'paid', 'payment_method' => 'cash']);
        $this->actingAs($this->cashier)->postJson("/api/workspace/orders/{$order->id}/stage", ['next_status' => 'completed'])
            ->assertOk();

        $voided = $this->createOrder();
        $voided->update(['process_status' => 'voided']);
        $this->actingAs($this->cashier)->postJson("/api/workspace/orders/{$voided->id}/stage", ['next_status' => 'washing'])
            ->assertStatus(422);
        $this->assertSame('voided', $voided->fresh()->process_status);
    }

    public function test_unpaid_order_can_be_corrected_with_audit_trail_but_paid_order_cannot(): void
    {
        $order = $this->createOrder();
        $item = $order->items()->firstOrFail();
        $payload = [
            'total_pieces' => 9,
            'parfum_choice' => 'Sakura Fresh',
            'items' => [['service_package_id' => $item->service_package_id, 'qty' => 8]],
        ];

        $courier = User::where('email', 'kurir@berkahlaundry.id')->firstOrFail();
        $this->actingAs($courier)->postJson("/api/workspace/orders/{$order->id}/update", $payload)->assertForbidden();

        $this->actingAs($this->cashier)->postJson("/api/workspace/orders/{$order->id}/update", $payload)
            ->assertOk()
            ->assertJsonPath('order.total_pieces', 9);

        $order->refresh();
        $this->assertSame(8 * (int) $item->unit_price, (int) $order->total_amount);
        $this->assertCount(1, $order->items);
        $this->assertTrue(AuditLog::where('action', 'ORDER_EDITED')->where('target_ref', $order->invoice_code)->exists());

        $paid = $this->createOrder('paid');
        $this->actingAs($this->cashier)->postJson("/api/workspace/orders/{$paid->id}/update", $payload)->assertStatus(422);
    }

    public function test_superuser_bootstrap_tenant_stats_match_each_tenant_data(): void
    {
        $superuser = User::where('role', 'superuser')->firstOrFail();
        $tenants = collect($this->actingAs($superuser)->getJson('/api/workspace/bootstrap')->assertOk()->json('superuser_data.tenants'));

        $this->assertGreaterThanOrEqual(2, $tenants->count());
        foreach ($tenants as $row) {
            $orders = Order::withoutGlobalScopes()->where('tenant_id', $row['id']);
            $this->assertSame((clone $orders)->where('process_status', '!=', 'voided')->count(), $row['orders_count']);
            $this->assertSame((int) (clone $orders)->where('payment_status', 'paid')->where('process_status', '!=', 'voided')->sum('total_amount'), $row['paid_revenue']);
            $this->assertSame((clone $orders)->whereNotIn('process_status', ['ready', 'completed', 'voided'])->whereNotNull('due_at')->where('due_at', '<', now())->count(), $row['overdue_orders_count']);
            $this->assertSame(OrderComplaint::withoutGlobalScopes()->where('tenant_id', $row['id'])->whereIn('status', ['open', 'investigating'])->count(), $row['open_complaints_count']);
        }
        $this->assertGreaterThan(0, $tenants->sum('orders_count'));
    }

    public function test_ledger_totals_are_not_truncated_on_busy_months(): void
    {
        $template = $this->createOrder('paid');
        for ($i = 0; $i < 520; $i++) {
            $template->replicate()->fill([
                'invoice_code' => "BULK-{$i}",
                'public_tracking_token' => "bulk-token-{$i}",
            ])->saveQuietly();
        }

        $expected = (int) Order::withoutGlobalScopes()
            ->where('tenant_id', $this->owner->tenant_id)
            ->where('payment_status', 'paid')
            ->where('process_status', '!=', 'voided')
            ->whereBetween('paid_at', [now()->startOfMonth(), now()->endOfDay()])
            ->sum('total_amount');

        $summary = $this->actingAs($this->owner)->getJson('/api/workspace/reports/ledger')->assertOk()->json('summary');

        $this->assertSame($expected, $summary['paid_revenue']);
    }

    public function test_staff_and_customer_cannot_be_attached_to_another_tenants_branch(): void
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

        $foreignBranch = Branch::withoutGlobalScopes()
            ->where('tenant_id', User::where('email', 'tetangga@laundry.id')->value('tenant_id'))
            ->firstOrFail();
        $owner = User::where('email', 'owner@berkahlaundry.id')->firstOrFail();

        $this->actingAs($owner)->postJson('/api/workspace/staff', [
            'branch_id' => $foreignBranch->id,
            'name' => 'Penyusup',
            'email' => 'penyusup@example.test',
            'role' => 'cashier',
            'password' => 'secret12',
            'base_salary' => 0,
            'daily_meal_allowance' => 0,
        ])->assertUnprocessable()->assertJsonValidationErrors('branch_id');

        $this->actingAs($owner)->postJson('/api/workspace/customers', [
            'branch_id' => $foreignBranch->id,
            'name' => 'Pelanggan Asing',
            'phone_wa' => '081299990000',
        ])->assertUnprocessable()->assertJsonValidationErrors('branch_id');

        $this->assertDatabaseMissing('users', ['email' => 'penyusup@example.test']);
    }
}
