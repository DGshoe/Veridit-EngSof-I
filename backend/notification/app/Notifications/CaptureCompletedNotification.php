<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** REQ10 (capture) / REQ11 (recording) — the record is ready: files, hash, report and .zip. */
class CaptureCompletedNotification extends CaptureNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        $sha256 = (string) $this->data['sha256'];
        $what = $this->isVideo() ? 'A gravação' : 'A captura';

        return (new MailMessage)
            ->subject("Registro Nº {$this->recordCode()} concluído: {$this->address()}")
            ->greeting("Olá, {$this->firstName()}!")
            ->line("{$what} que você pediu terminou e os arquivos já têm hash SHA-256 e data de registro.")
            ->line("**Registro:** Nº {$this->recordCode()} — {$this->data['title']}")
            ->line("**Endereço:** {$this->data['url']}")
            ->line("**Formato:** {$this->format()}")
            ->line("**Registrado em:** {$this->dateTime('completed_at')}")
            ->line('**Hash SHA-256:** '.substr($sha256, 0, 4).'…'.substr($sha256, -4))
            ->action('Ver registro', $this->recordUrl())
            ->line('Na página do registro você abre o relatório (PDF) e baixa o pacote .zip com todos os arquivos.')
            ->line('Por segurança, os arquivos só podem ser baixados depois de entrar na sua conta.')
            ->salutation('Equipe Veridit');
    }
}
