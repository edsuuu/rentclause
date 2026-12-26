<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\ManagerPermission;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class ManagerInvitation extends Notification
{
    /**
     * @param  array<int, ManagerPermission>  $permissions
     */
    public function __construct(private readonly string $landlord, private readonly array $permissions) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject("{$this->landlord} convidou você para administrar imóveis")
            ->greeting('Olá!')
            ->line("{$this->landlord} quer a sua ajuda com os imóveis que aluga. Você poderia:");
        foreach ($this->permissions as $permission) {
            $message->line("{$permission->label()}: {$permission->description()}");
        }

        return $message
            ->action('Ver o convite', route('landlord.managers'))
            ->line('Entre com a conta deste e-mail, ou crie uma. O convite aparece na tela Administradores, e nada muda sem você aceitar.')
            ->line('Se você não esperava este convite, ignore esta mensagem.');
    }
}
