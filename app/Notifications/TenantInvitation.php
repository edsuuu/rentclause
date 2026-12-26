<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Invitation;
use App\Services\Invitations\InviteTenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

final class TenantInvitation extends Notification
{
    public function __construct(private readonly Invitation $invitation, #[SensitiveParameter] private readonly string $token) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $landlord = $this->invitation->landlord()->firstOrFail()->name;
        $property = $this->invitation->property()->firstOrFail();

        return (new MailMessage)
            ->subject("{$landlord} convidou você para um contrato de aluguel")
            ->greeting('Olá!')
            ->line("{$landlord} quer alugar este imóvel para você: {$property->address()}.")
            ->line('Abra o link com a conta deste e-mail, ou crie uma. Aceitar o convite não assina nada: o contrato chega depois, para você ler antes.')
            ->action('Abrir o convite', route('invitations.show', $this->token))
            ->line('O link vale por '.InviteTenant::VALID_DAYS.' dias, uma vez só, e é só seu. Não passe adiante, nem para o locador.')
            ->line('Se você não esperava este convite, ignore esta mensagem.');
    }
}
