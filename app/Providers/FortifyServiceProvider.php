<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\CreateNewUser;
use App\Actions\ResetUserPassword;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse as FailedLinkContract;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Responses\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Http\Responses\SuccessfulPasswordResetLinkRequestResponse;

final class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Pedir senha nova responde igual para e-mail com conta e sem conta, para não contar quem usa o sistema.
     */
    public function boot(): void
    {
        $this->app->bind(FailedLinkContract::class, fn (Application $app, array $parameters): Responsable => $parameters['status'] === Password::INVALID_USER
            ? new SuccessfulPasswordResetLinkRequestResponse(Password::RESET_LINK_SENT)
            : new FailedPasswordResetLinkRequestResponse($parameters['status']));

        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::loginView(fn (): View => view('auth.login'));
        Fortify::registerView(fn (): View => view('auth.register'));
        Fortify::requestPasswordResetLinkView(fn (): View => view('auth.forgot-password'));
        Fortify::resetPasswordView(fn (Request $request): View => view('auth.reset-password', ['token' => $request->route('token'), 'email' => $request->query('email')]));
        Fortify::verifyEmailView(fn (): View => view('auth.verify-email'));
        Fortify::confirmPasswordView(fn (): View => view('auth.confirm-password'));

        VerifyEmail::toMailUsing(fn (object $notifiable, string $url): MailMessage => (new MailMessage)
            ->subject('Confirme o seu e-mail')
            ->greeting('Olá!')
            ->line('Abra o link abaixo para confirmar que este e-mail é seu. Só conta com e-mail confirmado assina contrato.')
            ->action('Confirmar e-mail', $url)
            ->line('Se você não criou esta conta, ignore esta mensagem.'));

        ResetPassword::toMailUsing(fn (User $user, string $token): MailMessage => (new MailMessage)
            ->subject('Escolha uma senha nova')
            ->greeting('Olá!')
            ->line('Alguém pediu para trocar a senha desta conta.')
            ->action('Escolher senha nova', route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->line('O link vale por uma hora. Se não foi você, ignore esta mensagem: a senha continua a mesma.'));

        RateLimiter::for('login', function (Request $request): Limit {
            $email = is_string($request->input(Fortify::username())) ? mb_strtolower(mb_trim($request->input(Fortify::username()))) : '';

            return Limit::perMinute(5)->by("{$email}|{$request->ip()}");
        });
    }
}
