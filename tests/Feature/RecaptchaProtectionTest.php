<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RecaptchaProtectionTest extends TestCase
{
    use RefreshDatabase;

    private const VERIFY_URL = 'www.google.com/recaptcha/api/siteverify';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    private function enableRecaptcha(): void
    {
        config([
            'services.recaptcha.site_key' => 'site-key',
            'services.recaptcha.secret' => 'secret-key',
            'services.recaptcha.min_score' => 0.5,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function registrationPayload(array $overrides = []): array
    {
        return array_merge([
            'laundry_name' => 'Laundry Captcha',
            'owner_name' => 'Pemilik Captcha',
            'phone_wa' => '081234500001',
            'email' => 'captcha@example.test',
            'password' => 'rahasia-captcha-1',
            'owner_pin' => '4321',
        ], $overrides);
    }

    public function test_requests_pass_without_a_token_when_recaptcha_is_not_configured(): void
    {
        Http::fake();

        $this->post('/register', $this->registrationPayload())->assertSessionDoesntHaveErrors('recaptcha');

        Http::assertNothingSent();
        $this->assertDatabaseHas('users', ['email' => 'captcha@example.test']);
    }

    public function test_missing_token_is_rejected_without_calling_google(): void
    {
        $this->enableRecaptcha();
        Http::fake();

        $this->post('/register', $this->registrationPayload())->assertSessionHasErrors('recaptcha');

        Http::assertNothingSent();
        $this->assertDatabaseMissing('users', ['email' => 'captcha@example.test']);
    }

    public function test_low_score_is_rejected(): void
    {
        $this->enableRecaptcha();
        Http::fake([self::VERIFY_URL => Http::response(['success' => true, 'score' => 0.1, 'action' => 'register'])]);

        $this->post('/register', $this->registrationPayload(['recaptcha_token' => 'tok']))->assertSessionHasErrors('recaptcha');

        $this->assertDatabaseMissing('users', ['email' => 'captcha@example.test']);
    }

    public function test_token_issued_for_another_action_is_rejected(): void
    {
        $this->enableRecaptcha();
        Http::fake([self::VERIFY_URL => Http::response(['success' => true, 'score' => 0.9, 'action' => 'login'])]);

        $this->post('/register', $this->registrationPayload(['recaptcha_token' => 'tok']))->assertSessionHasErrors('recaptcha');

        $this->assertDatabaseMissing('users', ['email' => 'captcha@example.test']);
    }

    public function test_google_outage_fails_closed(): void
    {
        $this->enableRecaptcha();
        Http::fake([self::VERIFY_URL => Http::response('', 500)]);

        $this->post('/register', $this->registrationPayload(['recaptcha_token' => 'tok']))->assertSessionHasErrors('recaptcha');

        $this->assertDatabaseMissing('users', ['email' => 'captcha@example.test']);
    }

    public function test_valid_token_lets_registration_through_and_sends_the_secret_to_google(): void
    {
        $this->enableRecaptcha();
        Http::fake([self::VERIFY_URL => Http::response(['success' => true, 'score' => 0.9, 'action' => 'register'])]);

        $this->post('/register', $this->registrationPayload(['recaptcha_token' => 'tok']))->assertSessionDoesntHaveErrors('recaptcha');

        Http::assertSent(fn ($request) => $request['secret'] === 'secret-key' && $request['response'] === 'tok');
        $this->assertDatabaseHas('users', ['email' => 'captcha@example.test']);
    }

    public function test_login_and_forgot_password_are_protected_too(): void
    {
        $this->enableRecaptcha();
        Http::fake();
        User::factory()->create(['email' => 'user@example.test']);

        $this->post('/login', ['email' => 'user@example.test', 'password' => 'password'])->assertSessionHasErrors('recaptcha');
        $this->assertGuest();

        $this->post('/forgot-password', ['email' => 'user@example.test'])->assertSessionHasErrors('recaptcha');

        Http::assertNothingSent();
    }

    public function test_forms_render_the_widget_only_when_configured(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('recaptcha_token', false);

        $this->enableRecaptcha();

        $this->get('/login')->assertOk()->assertSee('recaptcha_token', false)->assertSee('render=site-key', false);
        $this->get('/register')->assertOk()->assertSee('recaptcha_token', false);
        $this->get('/forgot-password')->assertOk()->assertSee('recaptcha_token', false);
    }
}
