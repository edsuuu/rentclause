<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\CreateNewUser;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Fortify;

final class FortifyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::loginView(fn (): View => view('auth.login'));
        Fortify::registerView(fn (): View => view('auth.register'));
        Fortify::verifyEmailView(fn (): View => view('auth.verify-email'));
        Fortify::confirmPasswordView(fn (): View => view('auth.confirm-password'));

        VerifyEmail::toMailUsing(fn (object $notifiable, string $url): MailMessage => (new MailMessage)
            ->subject('Confirme o seu e-mail')
            ->greeting('Olá!')
            ->line('Abra o link abaixo para confirmar que este e-mail é seu. Só conta com e-mail confirmado assina contrato.')
            ->action('Confirmar e-mail', $url)
            ->line('Se você não criou esta conta, ignore esta mensagem.'));

        RateLimiter::for('login', function (Request $request): Limit {
            $email = is_string($request->input(Fortify::username())) ? mb_strtolower(mb_trim($request->input(Fortify::username()))) : '';

            return Limit::perMinute(5)->by("{$email}|{$request->ip()}");
        });
    }
}
