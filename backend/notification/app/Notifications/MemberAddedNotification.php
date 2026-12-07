<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** ADR-013 — the user accepted an invitation and is now a member. */
class MemberAddedNotification extends OrganizationNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return $this->mail('Você entrou em uma organização')
            ->line("Agora você faz parte da organização **{$this->organization()}** como **{$this->role()}**.")
            ->action('Acessar o Veridit', $this->frontendUrl())
            ->salutation('Equipe Veridit');
    }
}
