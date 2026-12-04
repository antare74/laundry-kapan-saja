<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ResetPassword::toMailUsing(function (object $notifiable, string $token): MailMessage {
            return (new MailMessage)
                ->subject('Reset Kata Sandi KapanSaja Laundry')
                ->greeting('Halo '.$notifiable->name.',')
                ->line('Kami menerima permintaan reset kata sandi untuk akun Anda.')
                // Link dari APP_URL, bukan header Host request, agar token reset tidak bisa dibelokkan ke domain penyerang.
                ->action('Atur Kata Sandi Baru', rtrim((string) config('app.url'), '/').route('password.reset', ['token' => $token, 'email' => $notifiable->getEmailForPasswordReset()], false))
                ->line('Link ini berlaku 60 menit. Abaikan email ini jika Anda tidak memintanya.');
        });
    }
}
