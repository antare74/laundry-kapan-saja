<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_reset_forgotten_password_via_emailed_link(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'lupa@laundry.id']);

        $this->get('/forgot-password')->assertOk();
        $this->post('/forgot-password', ['email' => 'lupa@laundry.id'])->assertSessionHas('status');

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token, $user) {
            $token = $notification->token;
            $this->assertStringContainsString('/reset-password/'.$token, $notification->toMail($user)->actionUrl);

            return true;
        });

        $this->get("/reset-password/{$token}?email=lupa@laundry.id")->assertOk();
        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'lupa@laundry.id',
            'password' => 'sandiBaru123',
            'password_confirmation' => 'sandiBaru123',
        ])->assertRedirect('/login');

        $this->assertTrue(Hash::check('sandiBaru123', $user->fresh()->password));
    }

    public function test_unknown_email_gets_same_response_and_bad_token_is_rejected(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'ada@laundry.id']);

        $this->post('/forgot-password', ['email' => 'tidak-ada@laundry.id'])->assertSessionHas('status');
        Notification::assertNothingSent();

        $this->post('/reset-password', [
            'token' => 'token-palsu',
            'email' => 'ada@laundry.id',
            'password' => 'sandiBaru123',
            'password_confirmation' => 'sandiBaru123',
        ])->assertSessionHasErrors('email');

        $this->assertFalse(Hash::check('sandiBaru123', $user->fresh()->password));
    }

    public function test_reset_link_ignores_spoofed_host_header(): void
    {
        Notification::fake();
        config(['app.url' => 'https://laundry.kapansaja.com']);
        $user = User::factory()->create(['email' => 'korban@laundry.id']);

        $this->withServerVariables(['HTTP_HOST' => 'situs-penyerang.test'])
            ->post('/forgot-password', ['email' => 'korban@laundry.id']);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $this->assertStringStartsWith('https://laundry.kapansaja.com/reset-password/', $notification->toMail($user)->actionUrl);

            return true;
        });
    }
}
