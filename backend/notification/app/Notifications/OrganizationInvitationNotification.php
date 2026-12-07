<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** ADR-013 — a registered user was invited to an organization. */
class OrganizationInvitationNotification extends OrganizationNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return $this->mail('Convite para uma organização')
            ->line("**{$this->data['invited_by_name']}** convidou você para fazer parte da organização **{$this->organization()}** como **{$this->role()}**.")
            ->line("O convite vale até {$this->dateTime('expires_at')}.")
            ->action('Ver convite', $this->frontendUrl('/convites'))
            ->line('Se você não conhece esta organização, basta ignorar ou recusar o convite.')
            ->salutation('Equipe Veridit');
    }
}
