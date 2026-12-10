<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LegalAndSupportTest extends TestCase
{
    use RefreshDatabase;

    public function test_terms_and_privacy_pages_are_public_and_show_support_contact(): void
    {
        $this->get(route('legal.terms'))->assertOk()->assertSee('Syarat Layanan')->assertSee('cs@kapansaja.com');
        $this->get(route('legal.privacy'))->assertOk()->assertSee('Kebijakan Privasi')->assertSee('Hostinger')->assertSee('Crisp');
    }

    public function test_landing_footer_and_register_page_link_to_legal_pages(): void
    {
        $this->get(route('landing'))->assertOk()->assertSee(route('legal.terms'), false)->assertSee(route('legal.privacy'), false);
        $this->get(route('register'))->assertOk()->assertSee(route('legal.terms'), false)->assertSee(route('legal.privacy'), false);
    }

    public function test_sitemap_lists_the_legal_pages(): void
    {
        Tenant::create(['name' => 'Aktif', 'slug' => 'aktif', 'owner_name' => 'A', 'landing_enabled' => true]);

        $this->get(route('sitemap'))
            ->assertOk()
            ->assertSee(route('legal.terms'), false)
            ->assertSee(route('legal.privacy'), false);
    }

    public function test_google_button_is_hidden_when_google_login_is_disabled(): void
    {
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);

        config(['services.google.enabled' => true]);
        $this->get(route('login'))->assertOk()->assertSee(route('auth.google'), false);

        config(['services.google.enabled' => false]);
        $this->get(route('login'))->assertOk()->assertDontSee(route('auth.google'), false);
        $this->get(route('register'))->assertOk()->assertDontSee(route('auth.google'), false);
        $this->get(route('auth.google'))->assertRedirect(route('login'));
    }

    public function test_crisp_widget_loads_only_when_a_website_id_is_configured(): void
    {
        config(['services.crisp.website_id' => null]);
        $this->get(route('landing'))->assertOk()->assertDontSee('client.crisp.chat', false);

        config(['services.crisp.website_id' => 'abc-123']);
        $this->get(route('landing'))->assertOk()->assertSee('client.crisp.chat', false)->assertSee('abc-123', false);
        $this->get(route('login'))->assertOk()->assertSee('client.crisp.chat', false);
        $this->get(route('legal.terms'))->assertOk()->assertSee('client.crisp.chat', false);
    }

    public function test_scheduler_heartbeat_is_recorded_when_the_schedule_runs(): void
    {
        Cache::forget('scheduler:heartbeat');

        $this->artisan('schedule:run')->assertSuccessful();

        $this->assertNotNull(Cache::get('scheduler:heartbeat'));
    }
}
