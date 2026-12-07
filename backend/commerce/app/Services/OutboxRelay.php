<?php

namespace App\Services;

use App\Models\OutboxMessage;
use App\Models\Package;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Publishes outbox events to the Notification Service (ADR-010/011), which
 * decides which e-mail each event produces (REQ07: purchase e-mails).
 * Delivery is at-least-once; Notification's inbox deduplicates by event_id
 * (= outbox message id), so retries never send a second e-mail.
 */
class OutboxRelay
{
    /** Event contract version (ADR-011: versioned contracts). */
    public const CONTRACT_VERSION = 1;

    public function __construct(private readonly NotificationClient $notification) {}

    public function enabled(): bool
    {
        return $this->notification->enabled();
    }

    /**
     * @throws RuntimeException on a temporary failure (the queue retries later)
     */
    public function deliver(OutboxMessage $message): void
    {
        if ($message->published_at !== null || ! $this->enabled()) {
            return; // already delivered, or relay not configured yet (stays pending)
        }

        $message->increment('attempts');

        try {
            $response = $this->notification->publish($this->envelope($message));
        } catch (Throwable $e) {
            $message->update(['last_error' => mb_strimwidth('Notification indisponível: '.$e::class, 0, 255)]);

            throw new RuntimeException('Notification indisponível.', previous: $e);
        }

        if ($response->successful()) {
            $message->update(['published_at' => now(), 'last_error' => null]);

            return;
        }

        $status = $response->status();
        if ($status >= 400 && $status < 500 && ! in_array($status, [401, 408, 429], true)) {
            // Permanent (event type or contract version not supported): retrying would never succeed.
            Log::warning('Evento do outbox recusado pelo Notification.', [
                'outbox_id' => $message->id, 'type' => $message->type, 'status' => $status,
            ]);
            $message->update(['published_at' => now(), 'last_error' => "descartado: HTTP {$status}"]);

            return;
        }

        $message->update(['last_error' => "Notification respondeu HTTP {$status}"]);

        throw new RuntimeException("Notification respondeu HTTP {$status}.");
    }

    /**
     * Envelope v1 of a Commerce domain event. "data" is the outbox payload
     * (order data + billing name/e-mail of the buyer, or transfer data + name/
     * e-mail of the recipient; never the CPF).
     *
     * @return array<string, mixed>
     */
    private function envelope(OutboxMessage $message): array
    {
        $data = array_diff_key($message->payload, array_flip(['event_id', 'type']));

        // Order events recorded before package_name existed in the payload
        if (str_starts_with($message->type, 'commerce.order.')) {
            $data['package_name'] ??= Package::query()->where('code', $data['package_code'] ?? null)->value('name')
                ?? ($data['package_code'] ?? null);
        }

        return [
            'event_id' => $message->id,
            'type' => $message->type,
            'version' => self::CONTRACT_VERSION,
            'source' => 'commerce',
            'occurred_at' => $message->occurred_at->toIso8601String(),
            'data' => $data,
        ];
    }
}
