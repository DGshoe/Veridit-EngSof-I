<?php

namespace App\Models;

use App\Jobs\RelayOutboxMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Transactional outbox (ADR-011). Call record() inside the same DB transaction
 * as the membership change, so the event exists if and only if the change does.
 *
 * @property string $id
 * @property string $type
 * @property array<string, mixed> $payload
 * @property Carbon $occurred_at
 * @property ?Carbon $published_at
 * @property int $attempts
 * @property ?string $last_error
 */
class OutboxMessage extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['type', 'payload', 'occurred_at', 'published_at', 'attempts', 'last_error'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'occurred_at' => 'datetime',
            'published_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    /** @param array<string, mixed> $payload event data (never CPF, password or tokens) */
    public static function record(string $type, array $payload): self
    {
        $message = new self(['type' => $type, 'occurred_at' => now()]);
        $message->id = $message->newUniqueId();
        $message->payload = $payload;
        $message->save();

        // Relay only after the transaction commits (never for a rolled-back change).
        RelayOutboxMessage::dispatch($message->id)->afterCommit();

        return $message;
    }

    /** @param Builder<self> $query */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('published_at')->orderBy('occurred_at');
    }
}
