<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShortRegistrationAndAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private function minimalPayload(array $overrides = []): array
    {
        return array_merge([
            'laundry_name' => 'Prima Laundry',
            'phone_wa' => '081234500777',
            'email' => 'prima@example.test',
            'password' => 'rahasia-prima-1',
        ], $overrides);
    }

    public function test_registration_works_with_only_four_fields_and_uses_safe_defaults(): void
    {
        $this->withoutMiddleware(PreventRequestForgery::class);

        $this->post('/register', $this->minimalPayload())
            ->assertRedirect('/app')
            ->assertSessionHas('just_registered', true);

        $user = User::where('email', 'prima@example.test')->firstOrFail();
        $tenant = Tenant::findOrFail($user->tenant_id);

        $this->assertSame('Pemilik Prima Laundry', $user->name);
        $this->assertSame('Pemilik Prima Laundry', $tenant->owner_name);
        $this->assertNotEmpty($tenant->owner_pin_hash);
    }

    public function test_optional_pin_is_still_honoured_when_given(): void
    {
        $this->withoutMiddleware(PreventRequestForgery::class);

        $this->post('/register', $this->minimalPayload(['owner_pin' => '4321', 'owner_name' => 'Budi']))->assertRedirect('/app');

        $tenant = Tenant::findOrFail(User::where('email', 'prima@example.test')->value('tenant_id'));
        $this->assertTrue(password_verify('4321', $tenant->owner_pin_hash));
        $this->assertSame('Budi', $tenant->owner_name);
    }

    public function test_pin_left_blank_at_signup_is_not_guessable(): void
    {
        $this->withoutMiddleware(PreventRequestForgery::class);
        $this->post('/register', $this->minimalPayload());

        $hash = Tenant::findOrFail(User::where('email', 'prima@example.test')->value('tenant_id'))->owner_pin_hash;

        foreach (['0000', '1111', '1234', '4321', '123456', '000000'] as $guess) {
            $this->assertFalse(password_verify($guess, $hash), "PIN {$guess} tidak boleh cocok");
        }
    }

    public function test_registration_form_hides_name_and_pin_behind_optional_fields(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertDontSee('name="owner_name"', false)
            ->assertSee('name="owner_pin"', false)
            ->assertSee('opsional', false);
    }

    public function test_hero_headline_states_the_pain_it_removes(): void
    {
        $this->get(route('landing'))->assertOk()->assertSee('Cegah cucian tertukar, dari nota sampai rak.');
    }

    public function test_analytics_script_loads_only_when_configured(): void
    {
        config(['services.analytics.provider' => null, 'services.analytics.site_id' => null]);
        $this->get(route('landing'))->assertOk()->assertDontSee('trackEvent', false);

        config(['services.analytics.provider' => 'plausible', 'services.analytics.site_id' => 'laundry.kapansaja.com']);
        $this->get(route('landing'))->assertOk()
            ->assertSee('data-domain="laundry.kapansaja.com"', false)
            ->assertSee('https://plausible.io/js/script.js', false)
            ->assertSee("trackEvent('Klik Daftar')", false);

        config(['services.analytics.provider' => 'umami', 'services.analytics.site_id' => 'site-uuid']);
        $this->get(route('register'))->assertOk()->assertSee('data-website-id="site-uuid"', false);
    }

    public function test_signup_success_event_is_emitted_once_after_registration(): void
    {
        config(['services.analytics.provider' => 'plausible', 'services.analytics.site_id' => 'laundry.kapansaja.com']);
        $this->withoutMiddleware(PreventRequestForgery::class);

        $this->post('/register', $this->minimalPayload());

        $this->get('/app')->assertOk()->assertSee("trackEvent('Daftar Sukses')", false);
        $this->get('/app')->assertOk()->assertDontSee("trackEvent('Daftar Sukses')", false);
    }
}
