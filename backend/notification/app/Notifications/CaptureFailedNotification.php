<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** The capture could not be collected after all attempts; the credits went back to the balance. */
class CaptureFailedNotification extends CaptureNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        $what = $this->isVideo() ? 'a gravação' : 'a captura';

        $mail = (new MailMessage)
            ->subject("Não foi possível concluir o registro Nº {$this->recordCode()}")
            ->greeting("Olá, {$this->firstName()}!")
            ->line("Tentamos algumas vezes, mas não conseguimos concluir {$what} de **{$this->data['url']}**.")
            ->line("**Registro:** Nº {$this->recordCode()} — {$this->data['title']}")
            ->line("**Formato:** {$this->format()}")
            ->line("**Data:** {$this->dateTime('failed_at')}");

        $mail = $this->data['credits_refunded']
            ? $mail->line('Os créditos usados nesta captura **voltaram para o seu saldo**.')
            : $mail->line('Se algum crédito foi debitado e não voltou ao seu saldo, responda a este e-mail que a equipe corrige.');

        return $mail
            ->line('A página pode estar fora do ar, lenta ou bloqueando acessos automáticos. Você pode tentar de novo.')
            ->action('Nova captura', $this->newCaptureUrl())
            ->salutation('Equipe Veridit');
    }
}
