<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** ADR-014 — another member of the organization transferred credits to the recipient. */
class CreditsReceivedNotification extends OrganizationNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        $amount = (int) $this->data['amount'];
        $credits = $amount === 1 ? '1 crédito' : "{$amount} créditos";
        $balance = (int) $this->data['balance'];

        return $this->mail('Você recebeu créditos')
            ->line("**{$this->data['sender_name']}** transferiu **{$credits}** para você pela organização **{$this->organization()}**.")
            ->line("Data: {$this->dateTime('transferred_at')}.")
            ->line("Seu saldo agora é de **{$balance} ".($balance === 1 ? 'crédito' : 'créditos').'**.')
            ->action('Ver na organização', $this->frontendUrl('/organizacoes/'.rawurlencode((string) $this->data['organization_id'])))
            ->salutation('Equipe Veridit');
    }
}
