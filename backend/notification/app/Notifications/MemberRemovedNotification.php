<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** ADR-013 — the membership ended (removed, left, or organization deactivated). */
class MemberRemovedNotification extends OrganizationNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        $line = match ($this->data['reason']) {
            'saiu' => "Você saiu da organização **{$this->organization()}**.",
            'organizacao_desativada' => "A organização **{$this->organization()}** foi desativada pelo proprietário.",
            default => "Você foi removido da organização **{$this->organization()}**.",
        };

        return $this->mail('Vínculo com organização encerrado')
            ->line($line)
            ->line('Você não tem mais acesso aos créditos e registros dessa organização. Sua conta pessoal continua ativa.')
            ->action('Acessar o Veridit', $this->frontendUrl())
            ->salutation('Equipe Veridit');
    }
}
