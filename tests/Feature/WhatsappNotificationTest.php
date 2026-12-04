<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsappNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private int $gatewayStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->cashier = User::where('email', 'kasir@berkahlaundry.id')->firstOrFail();
        config(['services.fonnte.token' => 'fonnte-test-token']);
        Http::fake(['api.fonnte.com/*' => fn () => Http::response(['status' => $this->gatewayStatus === 200], $this->gatewayStatus)]);
    }

    private function createOrder(): Order
    {
        $boot = $this->actingAs($this->cashier)->getJson('/api/workspace/bootstrap')->json();

        $id = $this->actingAs($this->cashier)->postJson('/api/workspace/orders', [
            'branch_id' => $boot['active_branch_id'],
            'new_customer_name' => 'Bu Rina WA',
            'new_customer_phone' => '081299990000',
            'order_type' => 'walkin',
            'total_pieces' => 5,
            'parfum_choice' => 'Sakura Fresh',
            'payment_status' => 'unpaid',
            'items' => [['service_package_id' => $boot['packages'][0]['id'], 'qty' => 5]],
        ])->assertCreated()->json('order.id');

        return Order::findOrFail($id);
    }

    public function test_order_created_ready_and_paid_each_send_one_wa_and_spend_one_token(): void
    {
        $tenant = Tenant::findOrFail($this->cashier->tenant_id);
        $balanceBefore = $tenant->wa_token_balance;

        $order = $this->createOrder();
        $order->update(['process_status' => 'ready']);
        $order->update(['process_status' => 'ready', 'rack_location' => 'A1']);
        $order->update(['payment_status' => 'paid', 'paid_at' => now()]);

        Http::assertSentCount(3);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.fonnte.com/send'
            && $r->header('Authorization') === ['fonnte-test-token']
            && $r['target'] === '081299990000'
            && str_contains($r['message'], $order->invoice_code)
            && str_contains($r['message'], '/nota/'.$order->public_tracking_token));
        Http::assertSent(fn (Request $r) => str_contains($r['message'], 'SIAP DIAMBIL'));
        Http::assertSent(fn (Request $r) => str_contains($r['message'], 'sudah kami terima'));
        $this->assertSame($balanceBefore - 3, $tenant->fresh()->wa_token_balance);
    }

    public function test_nothing_is_sent_without_tokens_or_gateway_config_and_failed_send_refunds_token(): void
    {
        $tenant = Tenant::findOrFail($this->cashier->tenant_id);

        $tenant->update(['wa_token_balance' => 0]);
        $this->createOrder();
        Http::assertNothingSent();

        $tenant->update(['wa_token_balance' => 5]);
        config(['services.fonnte.token' => null]);
        $this->createOrder();
        Http::assertNothingSent();
        $this->assertSame(5, $tenant->fresh()->wa_token_balance);

        config(['services.fonnte.token' => 'fonnte-test-token']);
        $this->gatewayStatus = 500;
        try {
            $this->createOrder();
        } catch (\Throwable) {
            // Sync queue melempar ulang error gateway; di production job dicoba ulang oleh worker.
        }
        Http::assertSentCount(1);
        $this->assertSame(5, $tenant->fresh()->wa_token_balance);
    }

    public function test_owner_can_turn_off_automatic_wa_for_their_store(): void
    {
        $tenant = Tenant::findOrFail($this->cashier->tenant_id);
        $owner = User::where('email', 'owner@berkahlaundry.id')->firstOrFail();
        $balanceBefore = $tenant->wa_token_balance;

        $this->actingAs($owner)->postJson('/api/workspace/tenant/update', [
            'name' => $tenant->name,
            'owner_name' => $tenant->owner_name,
            'wa_auto_notify' => false,
        ])->assertOk()->assertJsonPath('tenant.wa_auto_notify', false);

        $this->createOrder();

        Http::assertNothingSent();
        $this->assertSame($balanceBefore, $tenant->fresh()->wa_token_balance);
    }
}
