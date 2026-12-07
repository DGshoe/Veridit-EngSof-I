<?php

namespace App\Services;

use App\Enums\EventType;
use App\Jobs\SendEmail;
use App\Models\InboxEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Consumer of the other services' domain events (ADR-010/011): records the
 * event in the inbox, creates the e-mail delivery and queues it.
 */
class EventInbox
{
    /**
     * Idempotent by event_id: an event delivered again returns the existing
     * record and sends no second e-mail.
     *
     * @param  array<string, mixed>  $data  whitelisted by ReceiveEventRequest
     * @return array{0: InboxEvent, 1: bool} [event, received now?]
     */
    public function receive(EventType $type, string $eventId, int $version, string $source, Carbon $occurredAt, array $data): array
    {
        $existing = InboxEvent::query()->find($eventId);
        if ($existing !== null) {
            return [$existing, false];
        }

        try {
            // The queue uses this same database (QUEUE_CONNECTION=database), so the
            // inbox row, the delivery and the queued job are committed atomically.
            $event = DB::transaction(function () use ($type, $eventId, $version, $source, $occurredAt, $data) {
                $recipient = $type->recipientKeys();

                $event = InboxEvent::query()->create([
                    'id' => $eventId,
                    'type' => $type,
                    'version' => $version,
                    'source' => $source,
                    'occurred_at' => $occurredAt,
                    'data' => array_diff_key($data, array_flip($recipient)),
                    'received_at' => now(),
                ]);

                $delivery = $event->deliveries()->create([
                    'template' => $type->template(),
                    'recipient_email' => mb_strtolower($data[$recipient['email']]),
                    'recipient_name' => $data[$recipient['name']],
                ]);

                SendEmail::dispatch($delivery->id);

                return $event;
            });
        } catch (UniqueConstraintViolationException) {
            // Same event delivered concurrently: the other request won.
            return [InboxEvent::query()->findOrFail($eventId), false];
        }

        return [$event, true];
    }
}
