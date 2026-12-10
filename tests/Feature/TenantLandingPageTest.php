<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ServicePackage;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TenantLandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_laundry_has_its_own_landing_page_with_isolated_data(): void
    {
        $tenantA = Tenant::create([
            'name' => 'Berkah Bersih Laundry',
            'slug' => 'berkah-bersih',
            'owner_name' => 'Budi Santoso',
            'phone_wa' => '081234567890',
            'tagline' => 'Wangi Tahan 7 Hari',
            'about_text' => 'Laundry keluarga terpercaya di Jakarta Selatan.',
            'operating_hours' => '07.00 - 21.00 WIB',
            'instagram_handle' => '@berkahbersih',
            'accent_color' => 'emerald',
            'landing_enabled' => true,
            'parfum_options_json' => ['Sakura Fresh', 'Lavender Soft'],
        ]);

        Branch::withoutGlobalScopes()->create([
            'tenant_id' => $tenantA->id,
            'code' => 'BB-01',
            'name' => 'Cabang Kemang',
            'address' => 'Jl. Kemang Raya No. 12',
            'phone_wa' => '081234567890',
            'latitude' => -6.261493,
            'longitude' => 106.810600,
            'free_delivery_min_kg' => 5,
            'is_main' => true,
            'is_active' => true,
        ]);

        ServicePackage::withoutGlobalScopes()->create([
            'tenant_id' => $tenantA->id,
            'name' => 'Cuci Komplit Kiloan',
            'category' => 'kiloan',
            'unit_type' => 'kg',
            'price' => 8000,
            'min_qty' => 2,
            'estimated_hours' => 48,
            'is_active' => true,
        ]);

        $tenantB = Tenant::create([
            'name' => 'Cemerlang Express',
            'slug' => 'cemerlang-express',
            'owner_name' => 'Siti Aminah',
            'phone_wa' => '089876543210',
            'tagline' => 'Kilat 3 Jam Jadi',
            'landing_enabled' => true,
        ]);

        Branch::withoutGlobalScopes()->create([
            'tenant_id' => $tenantB->id,
            'code' => 'CE-01',
            'name' => 'Cabang Bandung',
            'address' => 'Jl. Dago No. 99',
            'is_main' => true,
            'is_active' => true,
        ]);

        ServicePackage::withoutGlobalScopes()->create([
            'tenant_id' => $tenantB->id,
            'name' => 'Express 3 Jam',
            'category' => 'express',
            'unit_type' => 'kg',
            'price' => 18000,
            'min_qty' => 1,
            'estimated_hours' => 3,
            'is_active' => true,
        ]);

        $responseA = $this->get('/l/berkah-bersih');
        $responseA->assertOk()
            ->assertSee('Berkah Bersih Laundry')
            ->assertSee('Wangi Tahan 7 Hari')
            ->assertSee('Laundry keluarga terpercaya di Jakarta Selatan.')
            ->assertSee('07.00 - 21.00 WIB')
            ->assertSee('@berkahbersih')
            ->assertSee('Cabang Kemang')
            ->assertSee('Jl. Kemang Raya No. 12')
            ->assertSee('Cuci Komplit Kiloan')
            ->assertSee('8.000')
            ->assertSee('Lavender Soft')
            ->assertDontSee('Cemerlang Express')
            ->assertDontSee('Cabang Bandung')
            ->assertDontSee('Express 3 Jam');

        $responseB = $this->get('/l/cemerlang-express');
        $responseB->assertOk()
            ->assertSee('Cemerlang Express')
            ->assertSee('Kilat 3 Jam Jadi')
            ->assertSee('Cabang Bandung')
            ->assertSee('Express 3 Jam')
            ->assertDontSee('Berkah Bersih Laundry')
            ->assertDontSee('Cabang Kemang');
    }

    public function test_disabled_or_missing_or_suspended_tenant_landing_returns_404(): void
    {
        Tenant::create([
            'name' => 'Hidden Laundry',
            'slug' => 'hidden-laundry',
            'owner_name' => 'Owner',
            'landing_enabled' => false,
        ]);

        Tenant::create([
            'name' => 'Suspended Laundry',
            'slug' => 'suspended-laundry',
            'owner_name' => 'Owner',
            'status' => 'suspended',
            'landing_enabled' => true,
        ]);

        $this->get('/l/tidak-ada')->assertNotFound();
        $this->get('/l/hidden-laundry')->assertNotFound();
        $this->get('/l/suspended-laundry')->assertNotFound();
    }

    public function test_owner_can_customize_landing_page_settings_and_slug_uniqueness_is_enforced(): void
    {
        $tenant = Tenant::create([
            'name' => 'Laundry Maju',
            'slug' => 'laundry-maju',
            'owner_name' => 'Andi',
            'phone_wa' => '081111111111',
        ]);

        Tenant::create([
            'name' => 'Laundry Lain',
            'slug' => 'laundry-lain',
            'owner_name' => 'Budi',
        ]);

        $owner = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Andi',
            'email' => 'andi@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'owner',
            'is_active' => true,
        ]);

        $this->actingAs($owner)
            ->postJson('/api/workspace/tenant/update', [
                'name' => 'Laundry Maju Jaya',
                'owner_name' => 'Andi Wijaya',
                'phone_wa' => '081122334455',
                'slug' => 'maju-jaya-laundry',
                'tagline' => 'Bersih Higienis Setiap Hari',
                'about_text' => 'Spesialis kiloan & bedcover.',
                'operating_hours' => '08.00 - 20.00 WIB',
                'instagram_handle' => '@majujaya.id',
                'accent_color' => 'violet',
                'landing_enabled' => true,
            ])
            ->assertOk()
            ->assertJsonPath('tenant.slug', 'maju-jaya-laundry')
            ->assertJsonPath('tenant.accent_color', 'violet');

        $this->get('/l/maju-jaya-laundry')
            ->assertOk()
            ->assertSee('Laundry Maju Jaya')
            ->assertSee('Bersih Higienis Setiap Hari')
            ->assertSee('Spesialis kiloan &amp; bedcover.', false);

        // Duplicate slug should be rejected
        $this->actingAs($owner)
            ->postJson('/api/workspace/tenant/update', [
                'name' => 'Laundry Maju Jaya',
                'owner_name' => 'Andi Wijaya',
                'slug' => 'laundry-lain',
            ])
            ->assertStatus(422);
    }

    public function test_landing_pages_expose_canonical_and_json_ld(): void
    {
        $tenant = Tenant::create([
            'name' => 'Berkah Bersih Laundry',
            'slug' => 'berkah-bersih',
            'owner_name' => 'Budi Santoso',
            'phone_wa' => '081234567890',
            'landing_enabled' => true,
        ]);

        $this->get(route('landing'))
            ->assertOk()
            ->assertSee('<link rel="canonical" href="'.route('landing').'">', false)
            ->assertSee('"@type":"SoftwareApplication"', false);

        $this->get(route('tenant.landing', $tenant->slug))
            ->assertOk()
            ->assertSee('<link rel="canonical" href="'.route('tenant.landing', $tenant->slug).'">', false)
            ->assertSee('"@type":"LaundryOrDryCleaner"', false)
            ->assertSee('"name":"Berkah Bersih Laundry"', false);
    }

    public function test_json_ld_omits_placeholder_branch_address(): void
    {
        $tenant = Tenant::create(['name' => 'Baru', 'slug' => 'baru', 'owner_name' => 'B', 'landing_enabled' => true]);
        Branch::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'code' => 'BR-01',
            'name' => 'Cabang Utama',
            'address' => 'Alamat Utama Outlet',
            'is_main' => true,
            'is_active' => true,
        ]);

        $this->get(route('tenant.landing', $tenant->slug))
            ->assertOk()
            ->assertDontSee('"streetAddress"', false)
            ->assertDontSee('Alamat Utama Outlet');
    }

    private function fillLandingContent(Tenant $tenant): void
    {
        Branch::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'code' => 'BR-01',
            'name' => 'Cabang Utama',
            'address' => 'Jl. Melati No. 5',
            'is_main' => true,
            'is_active' => true,
        ]);
        ServicePackage::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Cuci Kiloan',
            'category' => 'kiloan',
            'price' => 7000,
            'unit' => 'kg',
            'is_active' => true,
        ]);
    }

    public function test_sitemap_lists_only_enabled_tenant_landings_with_content(): void
    {
        $aktif = Tenant::create(['name' => 'Aktif', 'slug' => 'aktif', 'owner_name' => 'A', 'landing_enabled' => true]);
        $this->fillLandingContent($aktif);
        Tenant::create(['name' => 'Mati', 'slug' => 'mati', 'owner_name' => 'B', 'landing_enabled' => false]);
        Tenant::create(['name' => 'Kosong', 'slug' => 'kosong', 'owner_name' => 'C', 'landing_enabled' => true]);

        $this->get(route('sitemap'))
            ->assertOk()
            ->assertSee(route('tenant.landing', 'aktif'), false)
            ->assertDontSee(route('tenant.landing', 'mati'), false)
            ->assertDontSee(route('tenant.landing', 'kosong'), false);
    }

    public function test_landing_is_noindex_until_packages_and_real_address_are_filled(): void
    {
        $tenant = Tenant::create(['name' => 'Baru', 'slug' => 'baru', 'owner_name' => 'B', 'landing_enabled' => true]);

        $this->get(route('tenant.landing', $tenant->slug))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false);

        $this->fillLandingContent($tenant);

        $this->get(route('tenant.landing', $tenant->slug))
            ->assertOk()
            ->assertDontSee('noindex', false);
    }

    public function test_private_complaint_text_is_never_shown_as_a_public_testimonial(): void
    {
        $tenant = Tenant::create(['name' => 'Ulasan', 'slug' => 'ulasan', 'owner_name' => 'U', 'landing_enabled' => true]);
        $branch = Branch::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'code' => 'UL-01',
            'name' => 'Cabang Utama',
            'is_main' => true,
            'is_active' => true,
        ]);
        $customer = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'name' => 'Pelanggan Rahasia',
            'phone_wa' => '081200001234',
        ]);
        Order::withoutGlobalScopes()->forceCreate([
            'tenant_id' => $tenant->id,
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'invoice_code' => 'INV-UL-1',
            'public_tracking_token' => str_repeat('a', 40),
            'customer_rating' => 5,
            'customer_complaint_text' => 'keluhan-privat-jangan-tampil',
        ]);

        $this->get(route('tenant.landing', $tenant->slug))
            ->assertOk()
            ->assertDontSee('keluhan-privat-jangan-tampil');
    }

    public function test_landing_footer_shows_the_support_email(): void
    {
        $this->get(route('landing'))->assertOk()->assertSee('mailto:cs@kapansaja.com', false);
    }
}
