<?php

namespace App\Services;

use App\Models\OutboxMessage;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Publishes membership events (ADR-013) to the Notification Service.
 * At-least-once: Notification's inbox deduplicates by event_id (= outbox id).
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
            // Permanent (type or version not supported): retrying would never succeed.
            Log::warning('Evento do outbox recusado pelo Notification.', [
                'outbox_id' => $message->id, 'type' => $message->type, 'status' => $status,
            ]);
            $message->update(['published_at' => now(), 'last_error' => "descartado: HTTP {$status}"]);

            return;
        }

        $message->update(['last_error' => "Notification respondeu HTTP {$status}"]);

        throw new RuntimeException("Notification respondeu HTTP {$status}.");
    }

    /** @return array<string, mixed> envelope v1 */
    private function envelope(OutboxMessage $message): array
    {
        return [
            'event_id' => $message->id,
            'type' => $message->type,
            'version' => self::CONTRACT_VERSION,
            'source' => 'identity',
            'occurred_at' => $message->occurred_at->toIso8601String(),
            'data' => $message->payload,
        ];
    }
}
