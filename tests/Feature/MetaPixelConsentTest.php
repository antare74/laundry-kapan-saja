<?php

namespace Tests\Feature;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MetaPixelConsentTest extends TestCase
{
    use RefreshDatabase;

    public function test_pixel_and_banner_are_absent_without_a_pixel_id(): void
    {
        config(['services.meta_pixel.id' => null]);

        $this->get(route('landing'))->assertOk()
            ->assertDontSee('fbevents.js', false)
            ->assertDontSee('ks-consent', false);
    }

    public function test_pixel_id_must_be_numeric_to_be_rendered(): void
    {
        config(['services.meta_pixel.id' => '123"; alert(1);//']);

        $this->get(route('landing'))->assertOk()->assertDontSee('fbevents.js', false);
    }

    public function test_pixel_is_gated_behind_the_consent_banner_on_public_pages(): void
    {
        config(['services.meta_pixel.id' => '1234567890123456']);

        foreach ([route('landing'), route('login'), route('register'), route('legal.privacy')] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('id="ks-consent"', false)
                ->assertSee('1234567890123456', false)
                ->assertSee('localStorage.getItem(KEY)', false)
                ->assertSee('connect.facebook.net/en_US/fbevents.js', false);
        }
    }

    public function test_workspace_only_emits_complete_registration_after_signup(): void
    {
        config(['services.meta_pixel.id' => '1234567890123456']);
        $this->withoutMiddleware(PreventRequestForgery::class);

        $this->post('/register', [
            'laundry_name' => 'Pixel Laundry',
            'phone_wa' => '081234500888',
            'email' => 'pixel@example.test',
            'password' => 'rahasia-pixel-1',
        ]);

        $this->get('/app')->assertOk()
            ->assertDontSee('id="ks-consent"', false)
            ->assertSee("metaTrack('CompleteRegistration')", false);

        $this->get('/app')->assertOk()->assertDontSee("metaTrack('CompleteRegistration')", false);
    }

    public function test_privacy_policy_discloses_meta_pixel_and_cookie_choice(): void
    {
        $this->get(route('legal.privacy'))->assertOk()
            ->assertSee('Meta Pixel')
            ->assertSee('Cookie dan pengukuran iklan');
    }
}
