<?php

namespace App\Jobs;

use App\Models\OutboxMessage;
use App\Services\OutboxRelay;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Delivers one outbox event outside the user's request. Retries with growing
 * intervals; the scheduled "outbox:relay" sweep picks up whatever is pending.
 */
class RelayOutboxMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public function __construct(public readonly string $messageId) {}

    /** @return list<int> seconds between attempts */
    public function backoff(): array
    {
        return [30, 120, 600, 1800, 3600];
    }

    public function handle(OutboxRelay $relay): void
    {
        $message = OutboxMessage::query()->find($this->messageId);

        if ($message !== null) {
            $relay->deliver($message);
        }
    }
}
