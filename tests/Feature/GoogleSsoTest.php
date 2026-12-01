<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Tests\TestCase;

class GoogleSsoTest extends TestCase
{
    use RefreshDatabase;

    public function test_google_callback_creates_user_and_asks_for_missing_store_data(): void
    {
        $this->mockGoogleUser('google-123', 'sinta@example.com', 'Sinta Wijaya');

        $this->get('/auth/google/callback')->assertRedirect(route('onboarding'));

        $user = User::where('email', 'sinta@example.com')->firstOrFail();
        $this->assertSame('google-123', $user->google_id);
        $this->assertNull($user->tenant_id);
        $this->assertAuthenticatedAs($user);

        $this->get('/onboarding')->assertOk()->assertSee('Lengkapi data toko Anda.');

        $this->post('/onboarding', [
            'laundry_name' => 'Bersih Kilat Laundry',
            'owner_name' => 'Sinta Wijaya',
            'phone_wa' => '081298765432',
            'owner_pin' => '4321',
        ])->assertRedirect('/app');

        $user->refresh();
        $this->assertNotNull($user->tenant_id);
        $this->assertSame('umkm_100k', $user->tenant->plan);
        $this->assertSame('081298765432', $user->phone);
    }

    public function test_existing_owner_can_sign_in_with_google(): void
    {
        $this->post('/register', [
            'laundry_name' => 'Kilau UMKM Laundry',
            'owner_name' => 'Pak Joko',
            'phone_wa' => '081234567890',
            'email' => 'joko@kilaulaundry.id',
            'password' => 'rahasia123',
            'owner_pin' => '5566',
        ])->assertRedirect('/app');

        $this->post('/logout');
        $this->mockGoogleUser('google-456', 'joko@kilaulaundry.id', 'Pak Joko');

        $this->get('/auth/google/callback')->assertRedirect('/app');

        $user = User::where('email', 'joko@kilaulaundry.id')->firstOrFail();
        $this->assertSame('google-456', $user->google_id);
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_page_offers_google_sign_in(): void
    {
        config(['services.google.client_id' => 'test-client-id', 'services.google.client_secret' => 'test-secret']);

        $this->get('/login')->assertOk()->assertSee('Lanjut dengan Google');
    }

    public function test_google_sign_in_is_hidden_and_blocked_when_not_configured(): void
    {
        config(['services.google.client_id' => null, 'services.google.client_secret' => null]);

        $this->get('/login')->assertOk()->assertDontSee('Lanjut dengan Google');
        $this->get('/register')->assertOk()->assertDontSee('Daftar dengan Google');
        $this->get('/auth/google')->assertRedirect(route('login'))->assertSessionHasErrors('email');
    }

    private function mockGoogleUser(string $id, string $email, string $name): void
    {
        $googleUser = (new GoogleUser)->setRaw([
            'id' => $id,
            'email' => $email,
            'name' => $name,
        ])->map([
            'id' => $id,
            'nickname' => null,
            'name' => $name,
            'email' => $email,
            'avatar' => null,
        ]);

        $provider = Mockery::mock();
        $provider->shouldReceive('user')->andReturn($googleUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }
}
