<?php

namespace Tests\Feature;

use App\Models\SubscriptionInvoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingDisabledTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_owner_cannot_create_subscription_invoice_when_payments_are_disabled(): void
    {
        config(['services.duitku.enabled' => false]);
        $owner = User::where('email', 'owner@berkahlaundry.id')->firstOrFail();
        $before = SubscriptionInvoice::withoutGlobalScopes()->count();

        $this->actingAs($owner)
            ->postJson('/api/workspace/billing/invoices', ['package_code' => 'umkm_100k'])
            ->assertStatus(503)
            ->assertJsonPath('message', 'Pembayaran online belum tersedia. Bulan pertama gratis, hubungi kami di cs@kapansaja.com untuk perpanjangan.');

        $this->assertSame($before, SubscriptionInvoice::withoutGlobalScopes()->count());
    }

    public function test_duitku_callback_is_refused_when_payments_are_disabled(): void
    {
        config(['services.duitku.enabled' => false]);

        $this->post(route('payments.duitku.callback'), ['merchantCode' => 'X', 'amount' => '1', 'merchantOrderId' => 'A', 'signature' => 'b'])
            ->assertStatus(503);
    }

    public function test_bootstrap_reports_whether_payments_are_enabled(): void
    {
        $owner = User::where('email', 'owner@berkahlaundry.id')->firstOrFail();

        $this->actingAs($owner)->getJson('/api/workspace/bootstrap')->assertJsonPath('payments_enabled', true)->assertJsonPath('support_email', 'cs@kapansaja.com');

        config(['services.duitku.enabled' => false]);

        $this->actingAs($owner)->getJson('/api/workspace/bootstrap')->assertJsonPath('payments_enabled', false);
    }
}
