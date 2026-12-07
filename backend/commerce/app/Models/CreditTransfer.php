<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * ADR-014 — immutable record of credits moved between two members of the
 * same organization.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $organization_name
 * @property string $sender_user_id
 * @property string $recipient_user_id
 * @property int $amount
 * @property ?string $idempotency_key
 * @property Carbon $created_at
 */
class CreditTransfer extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const REFERENCE_TYPE = 'transfer';

    public const REASON_SENT = 'transferencia_enviada';

    public const REASON_RECEIVED = 'transferencia_recebida';

    /** Outbox event: Notification e-mails the recipient ("créditos recebidos"). */
    public const EVENT_RECEIVED = 'commerce.transfer.received';

    protected $fillable = ['organization_id', 'organization_name', 'sender_user_id', 'recipient_user_id', 'amount', 'idempotency_key'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Transferências são imutáveis.'));
        static::deleting(fn () => throw new LogicException('Transferências são imutáveis.'));
    }
}
