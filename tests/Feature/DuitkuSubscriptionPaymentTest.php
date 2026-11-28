<?php

namespace Tests\Feature;

use App\Models\SubscriptionInvoice;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DuitkuSubscriptionPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const MERCHANT_CODE = 'DTEST1';

    private const API_KEY = 'test-api-key';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        config([
            'services.duitku.merchant_code' => self::MERCHANT_CODE,
            'services.duitku.api_key' => self::API_KEY,
            'services.duitku.sandbox' => true,
        ]);

        $this->owner = User::where('email', 'owner@berkahlaundry.id')->firstOrFail();
    }

    private function fakeDuitkuSuccess(): void
    {
        Http::fake([
            'api-sandbox.duitku.com/*' => Http::response([
                'merchantCode' => self::MERCHANT_CODE,
                'reference' => 'DTEST1REF123',
                'paymentUrl' => 'https://app-sandbox.duitku.com/redirect_checkout?reference=DTEST1REF123',
                'statusCode' => '00',
                'statusMessage' => 'SUCCESS',
            ]),
        ]);
    }

    private function createInvoice(): SubscriptionInvoice
    {
        $this->fakeDuitkuSuccess();

        $id = $this->actingAs($this->owner)->postJson('/api/workspace/billing/invoices', [
            'package_code' => 'juragan_500k',
        ])->assertCreated()->json('invoice.id');

        return SubscriptionInvoice::withoutGlobalScopes()->findOrFail($id);
    }

    /**
     * @return array<string, string>
     */
    private function callbackPayload(SubscriptionInvoice $invoice, string $amount, string $resultCode = '00', ?string $signature = null): array
    {
        return [
            'merchantCode' => self::MERCHANT_CODE,
            'amount' => $amount,
            'merchantOrderId' => $invoice->invoice_number,
            'resultCode' => $resultCode,
            'reference' => 'DTEST1REF123',
            'paymentCode' => 'SP',
            'signature' => $signature ?? hash_hmac('sha256', self::MERCHANT_CODE.$amount.$invoice->invoice_number, self::API_KEY),
        ];
    }

    public function test_creating_invoice_requests_duitku_pop_and_stores_payment_url(): void
    {
        $invoice = $this->createInvoice();

        $this->assertSame('DTEST1REF123', $invoice->payment_reference);
        $this->assertStringStartsWith('https://app-sandbox.duitku.com/redirect_checkout', $invoice->payment_url);

        Http::assertSent(function (HttpRequest $request) use ($invoice) {
            $timestamp = $request->header('x-duitku-timestamp')[0];

            return $request->url() === 'https://api-sandbox.duitku.com/api/merchant/createInvoice'
                && $request->header('x-duitku-merchantcode')[0] === self::MERCHANT_CODE
                && $request->header('x-duitku-signature')[0] === hash_hmac('sha256', self::MERCHANT_CODE.$timestamp, self::API_KEY)
                && $request['paymentAmount'] === 500000
                && $request['merchantOrderId'] === $invoice->invoice_number
                && $request['callbackUrl'] === route('payments.duitku.callback');
        });
    }

    public function test_gateway_failure_does_not_leave_unpayable_invoice(): void
    {
        Http::fake(['api-sandbox.duitku.com/*' => Http::response(['Message' => 'Unauthorized'], 401)]);
        $invoiceCountBefore = SubscriptionInvoice::withoutGlobalScopes()->count();

        $this->actingAs($this->owner)->postJson('/api/workspace/billing/invoices', [
            'package_code' => 'juragan_500k',
        ])->assertStatus(502);

        $this->assertSame($invoiceCountBefore, SubscriptionInvoice::withoutGlobalScopes()->count());
    }

    public function test_valid_success_callback_activates_plan_only_once(): void
    {
        $invoice = $this->createInvoice();
        $tokensBefore = Tenant::findOrFail($this->owner->tenant_id)->wa_token_balance;

        $this->post('/payments/duitku/callback', $this->callbackPayload($invoice, '500000'))->assertOk();
        $this->post('/payments/duitku/callback', $this->callbackPayload($invoice, '500000'))->assertOk();

        $tenant = Tenant::findOrFail($this->owner->tenant_id);
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('juragan_500k', $tenant->plan);
        $this->assertSame($tokensBefore + 100, $tenant->wa_token_balance);
    }

    public function test_callback_with_bad_signature_is_rejected(): void
    {
        $invoice = $this->createInvoice();

        $this->post('/payments/duitku/callback', $this->callbackPayload($invoice, '500000', '00', str_repeat('a', 64)))
            ->assertForbidden();

        $this->assertSame('pending', $invoice->fresh()->status);
    }

    public function test_signed_callback_with_wrong_amount_is_rejected(): void
    {
        $invoice = $this->createInvoice();

        $this->post('/payments/duitku/callback', $this->callbackPayload($invoice, '1000'))->assertStatus(422);

        $this->assertSame('pending', $invoice->fresh()->status);
    }

    public function test_failed_callback_marks_invoice_failed_without_activating(): void
    {
        $invoice = $this->createInvoice();

        $this->post('/payments/duitku/callback', $this->callbackPayload($invoice, '500000', '02'))->assertOk();

        $this->assertSame('failed', $invoice->fresh()->status);
        $this->assertNotSame('juragan_500k', Tenant::findOrFail($this->owner->tenant_id)->plan);
    }

    public function test_pending_duitku_invoice_is_reused_then_expires_after_sixty_minutes(): void
    {
        $first = $this->createInvoice();

        $this->actingAs($this->owner)->postJson('/api/workspace/billing/invoices', ['package_code' => 'juragan_500k'])
            ->assertOk()
            ->assertJsonPath('invoice.id', $first->id);
        Http::assertSentCount(1);

        $this->travel(61)->minutes();

        $newId = $this->actingAs($this->owner)->postJson('/api/workspace/billing/invoices', ['package_code' => 'juragan_500k'])
            ->assertCreated()->json('invoice.id');

        $this->assertNotSame($first->id, $newId);
        $this->assertSame('expired', $first->fresh()->status);
    }
}
