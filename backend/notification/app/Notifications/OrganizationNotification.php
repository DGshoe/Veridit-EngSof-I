<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Base of the organization e-mails (ADR-013, events published by Identity).
 * No attachments and no public links: only a button to enter the system.
 */
abstract class OrganizationNotification extends Notification
{
    /** @param array<string, mixed> $data event data (whitelisted by ReceiveEventRequest) */
    public function __construct(public readonly array $data, public readonly string $recipientName) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    abstract public function toMail(object $notifiable): MailMessage;

    protected function organization(): string
    {
        return (string) $this->data['organization_name'];
    }

    protected function role(string $key = 'role'): string
    {
        return match ($this->data[$key] ?? null) {
            'proprietario' => 'proprietário',
            'administrador' => 'administrador',
            default => 'membro',
        };
    }

    protected function dateTime(string $key): string
    {
        return Carbon::parse($this->data[$key])->setTimezone('America/Sao_Paulo')->format('d/m/Y \à\s H:i');
    }

    protected function mail(string $subject): MailMessage
    {
        return (new MailMessage)
            ->subject("{$subject} — Veridit")
            ->greeting("Olá, {$this->recipientName}!");
    }

    protected function frontendUrl(string $path = ''): string
    {
        return config('notification.frontend_url').$path;
    }
}
