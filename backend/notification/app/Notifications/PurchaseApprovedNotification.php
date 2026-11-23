<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** REQ07 — payment confirmed: credits are already in the user's balance. */
class PurchaseApprovedNotification extends PurchaseNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        $credits = (int) $this->data['credits'];

        return (new MailMessage)
            ->subject('Pagamento confirmado — Veridit')
            ->greeting("Olá, {$this->recipientName}!")
            ->line("Recebemos o seu pagamento e **{$this->credits($credits)}** já foram adicionados à sua conta.")
            ->line("**Pedido:** {$this->orderCode()}")
            ->line("**Pacote:** {$this->data['package_name']} ({$this->credits($credits)})")
            ->line("**Valor:** {$this->amount()}")
            ->line("**Forma de pagamento:** {$this->paymentMethod()}")
            ->line("**Pago em:** {$this->dateTime('paid_at')}")
            ->line("**Saldo atual:** {$this->credits((int) $this->data['balance'])}")
            ->action('Acessar o Veridit', $this->frontendUrl())
            ->line('Cada captura de imagem usa 1 crédito e cada captura de vídeo usa 2. Os créditos não expiram.')
            ->salutation('Equipe Veridit');
    }
}
