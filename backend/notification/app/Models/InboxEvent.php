<?php

namespace App\Models;

use App\Enums\EventType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Domain event received from another service (inbox, ADR-011).
 *
 * @property string $id producer's event_id
 * @property EventType $type
 * @property int $version
 * @property string $source
 * @property Carbon $occurred_at
 * @property array $data
 * @property Carbon $received_at
 */
class InboxEvent extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'type', 'version', 'source', 'occurred_at', 'data', 'received_at'];

    protected function casts(): array
    {
        return [
            'type' => EventType::class,
            'version' => 'integer',
            'occurred_at' => 'datetime',
            'data' => 'array',
            'received_at' => 'datetime',
        ];
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(EmailDelivery::class);
    }
}
