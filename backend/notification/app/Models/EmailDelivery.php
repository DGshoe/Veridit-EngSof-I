<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One e-mail and its delivery state (ADR-010).
 *
 * @property string $id
 * @property string $inbox_event_id
 * @property string $template
 * @property string $recipient_email
 * @property string $recipient_name
 * @property DeliveryStatus $status
 * @property int $attempts
 * @property ?string $last_error
 * @property ?Carbon $sent_at
 * @property-read InboxEvent $event
 */
class EmailDelivery extends Model
{
    use HasUuids;

    protected $fillable = ['inbox_event_id', 'template', 'recipient_email', 'recipient_name', 'status', 'attempts', 'last_error', 'sent_at'];

    protected $attributes = ['status' => 'pendente', 'attempts' => 0];

    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class,
            'attempts' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(InboxEvent::class, 'inbox_event_id');
    }
}
