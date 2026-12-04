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
                ->action('Atur Kata Sandi Baru', route('password.reset', ['token' => $token, 'email' => $notifiable->getEmailForPasswordReset()]))
                ->line('Link ini berlaku 60 menit. Abaikan email ini jika Anda tidak memintanya.');
        });
    }
}
