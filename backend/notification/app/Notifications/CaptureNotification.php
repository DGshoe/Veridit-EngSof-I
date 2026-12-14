<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Base of the capture e-mails (REQ10/REQ11, events published by Evidence).
 * No attachments and no public download links (ADR-010): only a button to the
 * record page, where the user signs in to download the files.
 */
abstract class CaptureNotification extends Notification
{
    /** @param array<string, mixed> $data event data (whitelisted by ReceiveEventRequest) */
    public function __construct(public readonly array $data, public readonly string $recipientName) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    abstract public function toMail(object $notifiable): MailMessage;

    protected function isVideo(): bool
    {
        return $this->data['capture_type'] === 'video';
    }

    protected function format(): string
    {
        return $this->isVideo() ? 'Vídeo de navegação' : 'Captura de tela';
    }

    /** Short record code (first block of the UUID), the same the user sees in the system. */
    protected function recordCode(): string
    {
        return strtoupper(strtok((string) $this->data['capture_id'], '-'));
    }

    /** "loja-exemplo.com.br/produto/123": the address without scheme, for subjects. */
    protected function address(): string
    {
        $url = (string) $this->data['url'];
        $short = preg_replace('#^https?://(www\.)?#i', '', $url);

        return mb_strimwidth(rtrim((string) $short, '/'), 0, 80, '…');
    }

    protected function dateTime(string $key): string
    {
        return Carbon::parse($this->data[$key])->setTimezone('America/Sao_Paulo')->format('d/m/Y \à\s H:i');
    }

    protected function firstName(): string
    {
        return strtok($this->recipientName, ' ') ?: $this->recipientName;
    }

    protected function recordUrl(): string
    {
        return config('notification.frontend_url').'/details?id='.rawurlencode((string) $this->data['capture_id']);
    }

    protected function newCaptureUrl(): string
    {
        return config('notification.frontend_url').'/taking';
    }
}
