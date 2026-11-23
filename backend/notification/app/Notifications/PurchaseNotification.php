<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Base of the purchase e-mails (REQ07, ADR-010). No attachments and no public
 * links: only a button to enter the system.
 */
abstract class PurchaseNotification extends Notification
{
    /** @param array<string, mixed> $data event data (whitelisted by ReceiveEventRequest) */
    public function __construct(public readonly array $data, public readonly string $recipientName) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    protected function amount(): string
    {
        return 'R$ '.number_format(((int) $this->data['amount_cents']) / 100, 2, ',', '.');
    }

    protected function paymentMethod(): string
    {
        return match ($this->data['payment_method']) {
            'pix' => 'PIX',
            'mercadopago' => 'Mercado Pago',
            'simulador' => 'Simulador (teste)',
            default => (string) $this->data['payment_method'],
        };
    }

    protected function credits(int $credits): string
    {
        return $credits === 1 ? '1 crédito' : "{$credits} créditos";
    }

    protected function dateTime(string $key): string
    {
        return Carbon::parse($this->data[$key])->setTimezone('America/Sao_Paulo')->format('d/m/Y \à\s H:i');
    }

    /** Short order code shown to the user (first block of the UUID). */
    protected function orderCode(): string
    {
        return strtoupper(strtok((string) $this->data['order_id'], '-'));
    }

    protected function frontendUrl(string $path = ''): string
    {
        return config('notification.frontend_url').$path;
    }
}
