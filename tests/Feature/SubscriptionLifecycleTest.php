<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function registerOwner(): User
    {
        $this->post('/register', [
            'laundry_name' => 'Trial Baru Laundry',
            'owner_name' => 'Pemilik Trial',
            'phone_wa' => '081200002222',
            'email' => 'trial@example.test',
            'password' => 'password123',
            'owner_pin' => '1234',
        ])->assertRedirect('/app');

        return User::where('email', 'trial@example.test')->firstOrFail();
    }

    public function test_bootstrap_exposes_trial_and_grace_state_for_subscription_banner(): void
    {
        $owner = $this->registerOwner();

        $this->actingAs($owner)->getJson('/api/workspace/bootstrap')
            ->assertOk()
            ->assertJsonPath('tenant.is_trial', true)
            ->assertJsonPath('tenant.grace_days_left', 0)
            ->assertJsonPath('tenant.orders_total', 0);

        Tenant::whereKey($owner->tenant_id)->update([
            'status' => 'grace_period',
            'trial_ends_at' => now()->subDay(),
            'subscription_ends_at' => now()->subDay(),
        ]);

        $this->actingAs($owner)->getJson('/api/workspace/bootstrap')
            ->assertJsonPath('tenant.is_trial', false)
            ->assertJsonPath('tenant.days_remaining', 0)
            ->assertJsonPath('tenant.grace_days_left', 2);
    }

    public function test_tenant_with_more_than_three_branches_cannot_renew_with_umkm_price(): void
    {
        $juragan = Tenant::where('slug', 'cemerlang-juragan-laundry')->firstOrFail();
        $owner = User::create([
            'tenant_id' => $juragan->id,
            'name' => 'Owner Cemerlang',
            'email' => 'owner@cemerlang.test',
            'password' => 'password',
            'role' => 'owner',
            'is_active' => true,
        ]);

        foreach (['umkm_100k', 'yearly_1000k'] as $package) {
            $this->actingAs($owner)->postJson('/api/workspace/billing/invoices', ['package_code' => $package])
                ->assertStatus(422);
        }

        $this->actingAs($owner)->postJson('/api/workspace/billing/invoices', ['package_code' => 'juragan_500k'])
            ->assertCreated();
    }

    public function test_paying_umkm_price_sets_umkm_quota_even_after_juragan(): void
    {
        $owner = $this->registerOwner();

        foreach (['juragan_500k', 'yearly_1000k'] as $package) {
            $invoiceId = $this->actingAs($owner)->postJson('/api/workspace/billing/invoices', ['package_code' => $package])
                ->assertCreated()->json('invoice.id');
            $this->actingAs($owner)->postJson("/api/workspace/billing/invoices/{$invoiceId}/confirm")->assertOk();
        }

        $tenant = Tenant::findOrFail($owner->tenant_id);
        $this->assertSame('umkm_100k', $tenant->plan);
        $this->assertSame(3, (int) $tenant->max_branches);
        $this->assertTrue($tenant->subscription_ends_at->isAfter(now()->addMonths(12)));
    }
}
