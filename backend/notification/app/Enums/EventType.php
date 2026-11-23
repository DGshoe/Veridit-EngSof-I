<?php

namespace App\Enums;

/**
 * Domain events that produce an e-mail (ADR-010). Each event of another service
 * is mapped here to one template; adding Evidence events (REQ10/REQ11b) means
 * adding a case, its validation rules and its notification class.
 */
enum EventType: string
{
    case OrderPaid = 'commerce.order.paid';
    case OrderFailed = 'commerce.order.failed';

    /** Event contract versions this service understands (ADR-011: versioned contracts). */
    public const SUPPORTED_VERSIONS = [1];

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** E-mail template sent for this event. */
    public function template(): string
    {
        return match ($this) {
            self::OrderPaid => 'compra_aprovada',
            self::OrderFailed => 'compra_recusada',
        };
    }

    /**
     * Validation of "data" for this event, and the only keys that are stored.
     *
     * @return array<string, mixed>
     */
    public function dataRules(): array
    {
        $order = [
            'data.order_id' => ['required', 'uuid'],
            'data.user_id' => ['required', 'uuid'],
            'data.billing_name' => ['required', 'string', 'max:150'],
            'data.billing_email' => ['required', 'email', 'max:150'],
            'data.package_name' => ['required', 'string', 'max:50'],
            'data.credits' => ['required', 'integer', 'min:1'],
            'data.amount_cents' => ['required', 'integer', 'min:1'],
            'data.payment_method' => ['required', 'string', 'max:30'],
        ];

        return match ($this) {
            self::OrderPaid => $order + [
                'data.balance' => ['required', 'integer', 'min:0'],
                'data.paid_at' => ['required', 'date'],
            ],
            self::OrderFailed => $order + [
                'data.failed_at' => ['required', 'date'],
            ],
        };
    }
}
