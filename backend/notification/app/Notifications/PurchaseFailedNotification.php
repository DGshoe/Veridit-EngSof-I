<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Payment refused or expired: nothing was charged and no credits were added. */
class PurchaseFailedNotification extends PurchaseNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Pagamento não aprovado — Veridit')
            ->greeting("Olá, {$this->recipientName}!")
            ->line('O pagamento do seu pedido não foi aprovado ou o prazo para pagar terminou.')
            ->line("**Pedido:** {$this->orderCode()}")
            ->line("**Pacote:** {$this->data['package_name']} ({$this->credits((int) $this->data['credits'])})")
            ->line("**Valor:** {$this->amount()}")
            ->line("**Forma de pagamento:** {$this->paymentMethod()}")
            ->line('Nenhum crédito foi adicionado. Se algum valor foi debitado, ele será devolvido pelo meio de pagamento.')
            ->action('Escolher um pacote', $this->frontendUrl('/packages'))
            ->salutation('Equipe Veridit');
    }
}
