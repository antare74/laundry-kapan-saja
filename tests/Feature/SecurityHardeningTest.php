<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Order;
use App\Models\SubscriptionInvoice;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function createPendingInvoiceFor(User $owner): int
    {
        return $this->actingAs($owner)->postJson('/api/workspace/billing/invoices', [
            'package_code' => 'juragan_500k',
        ])->assertCreated()->json('invoice.id');
    }

    private function simulateProduction(): void
    {
        $this->app['env'] = 'production';
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    public function test_owner_cannot_self_confirm_subscription_payment_in_production(): void
    {
        $owner = User::where('email', 'owner@berkahlaundry.id')->firstOrFail();
        $invoiceId = $this->createPendingInvoiceFor($owner);
        $this->simulateProduction();

        $this->actingAs($owner)->postJson("/api/workspace/billing/invoices/{$invoiceId}/confirm")->assertForbidden();

        $this->assertSame('pending', SubscriptionInvoice::withoutGlobalScopes()->findOrFail($invoiceId)->status);
        $this->assertNotSame('juragan_500k', Tenant::findOrFail($owner->tenant_id)->plan);
    }

    public function test_cashier_cannot_confirm_subscription_payment(): void
    {
        $owner = User::where('email', 'owner@berkahlaundry.id')->firstOrFail();
        $cashier = User::where('email', 'kasir@berkahlaundry.id')->firstOrFail();
        $invoiceId = $this->createPendingInvoiceFor($owner);

        $this->actingAs($cashier)->postJson("/api/workspace/billing/invoices/{$invoiceId}/confirm")->assertForbidden();
    }

    public function test_superuser_can_confirm_subscription_payment_in_production(): void
    {
        $owner = User::where('email', 'owner@berkahlaundry.id')->firstOrFail();
        $superuser = User::where('email', 'super@kapansaja.com')->firstOrFail();
        $invoiceId = $this->createPendingInvoiceFor($owner);
        $this->simulateProduction();

        $this->actingAs($superuser)->postJson("/api/workspace/billing/invoices/{$invoiceId}/confirm")->assertOk();

        $this->assertSame('juragan_500k', Tenant::findOrFail($owner->tenant_id)->plan);
    }

    public function test_user_without_tenant_cannot_touch_other_tenants_records(): void
    {
        $tenantless = User::create([
            'name' => 'Google Baru',
            'email' => 'baru@example.com',
            'password' => 'password',
            'role' => 'owner',
            'is_active' => true,
        ]);
        $order = Order::withoutGlobalScopes()->where('payment_status', 'unpaid')->firstOrFail();
        $branch = Branch::withoutGlobalScopes()->firstOrFail();

        $this->actingAs($tenantless)->postJson("/api/workspace/orders/{$order->id}/pay", [
            'payment_method' => 'cash',
        ])->assertNotFound();

        $this->actingAs($tenantless)->postJson("/api/workspace/branches/{$branch->id}/location", [
            'latitude' => 1,
            'longitude' => 1,
            'gps_radius_meters' => 100,
        ])->assertNotFound();

        $this->assertSame('unpaid', $order->fresh()->payment_status);
    }

    public function test_inactive_staff_cannot_log_in_with_password(): void
    {
        User::where('email', 'kasir@berkahlaundry.id')->update(['is_active' => false]);

        $this->post('/login', [
            'email' => 'kasir@berkahlaundry.id',
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_deactivated_staff_session_is_terminated(): void
    {
        $cashier = User::where('email', 'kasir@berkahlaundry.id')->firstOrFail();
        $cashier->update(['is_active' => false]);

        $this->actingAs($cashier)->getJson('/api/workspace/bootstrap')->assertUnauthorized();

        $this->assertGuest();
    }

    public function test_responses_carry_security_headers(): void
    {
        $this->get('/')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_owner_cannot_self_confirm_subscription_from_non_loopback_ip_even_in_local(): void
    {
        $owner = User::where('email', 'owner@berkahlaundry.id')->firstOrFail();
        $invoiceId = $this->createPendingInvoiceFor($owner);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->actingAs($owner)
            ->postJson("/api/workspace/billing/invoices/{$invoiceId}/confirm")
            ->assertForbidden();
    }

    public function test_login_is_locked_per_account_after_repeated_failures(): void
    {
        $this->withoutMiddleware(PreventRequestForgery::class);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.'.($attempt + 1)])
                ->post('/login', ['email' => 'owner@berkahlaundry.id', 'password' => 'salah']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.99'])
            ->from('/login')
            ->post('/login', ['email' => 'owner@berkahlaundry.id', 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_paying_an_already_paid_order_reports_that_nothing_new_was_recorded(): void
    {
        $owner = User::where('email', 'owner@berkahlaundry.id')->firstOrFail();
        $order = Order::withoutGlobalScopes()->where('tenant_id', $owner->tenant_id)->where('payment_status', 'unpaid')->firstOrFail();

        $this->actingAs($owner)->postJson("/api/workspace/orders/{$order->id}/pay", ['payment_method' => 'cash'])->assertOk()->assertJsonPath('message', 'Pembayaran nota berhasil dicatat!');
        $this->actingAs($owner)->postJson("/api/workspace/orders/{$order->id}/pay", ['payment_method' => 'cash'])
            ->assertOk()
            ->assertJsonPath('message', 'Nota ini sudah lunas, tidak ada pembayaran baru yang dicatat.');
    }
}
