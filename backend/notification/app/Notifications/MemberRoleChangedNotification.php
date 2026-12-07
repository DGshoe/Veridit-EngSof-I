<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** ADR-013 — the user's role changed (also on ownership transfer). */
class MemberRoleChangedNotification extends OrganizationNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return $this->mail('Seu cargo foi alterado')
            ->line("Seu cargo na organização **{$this->organization()}** mudou de **{$this->role('previous_role')}** para **{$this->role()}**.")
            ->line('Se você estiver conectado, saia e entre de novo (ou renove a sessão) para usar as novas permissões.')
            ->action('Acessar o Veridit', $this->frontendUrl())
            ->salutation('Equipe Veridit');
    }
}
