<?php

namespace App\Enums;

/**
 * Domain events that produce an e-mail (ADR-010). Each event of another service
 * is mapped here to one template; a new e-mail means adding a case, its
 * validation rules and its notification class.
 */
enum EventType: string
{
    // Commerce — purchases (REQ07)
    case OrderPaid = 'commerce.order.paid';
    case OrderFailed = 'commerce.order.failed';

    // Commerce — credits received from another member of the organization (ADR-014)
    case TransferReceived = 'commerce.transfer.received';

    // Identity — organization memberships (ADR-013)
    case InvitationCreated = 'identity.organization.invitation_created';
    case MemberAdded = 'identity.organization.member_added';
    case MemberRoleChanged = 'identity.organization.member_role_changed';
    case MemberRemoved = 'identity.organization.member_removed';

    // Evidence — capture/recording finished (REQ10/REQ11) or failed with refund
    case CaptureCompleted = 'evidence.capture.completed';
    case CaptureFailed = 'evidence.capture.failed';

    /** Event contract versions this service understands (ADR-011: versioned contracts). */
    public const SUPPORTED_VERSIONS = [1];

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Producer service allowed to publish this event (its token identifies it). */
    public function source(): string
    {
        return strtok($this->value, '.');
    }

    /** E-mail template sent for this event. */
    public function template(): string
    {
        return match ($this) {
            self::OrderPaid => 'compra_aprovada',
            self::OrderFailed => 'compra_recusada',
            self::TransferReceived => 'creditos_recebidos',
            self::InvitationCreated => 'convite_organizacao',
            self::MemberAdded => 'membro_adicionado',
            self::MemberRoleChanged => 'cargo_alterado',
            self::MemberRemoved => 'membro_removido',
            self::CaptureCompleted => 'captura_concluida',
            self::CaptureFailed => 'captura_falhou',
        };
    }

    /**
     * Keys of "data" holding the recipient. They go to the delivery only, never
     * to the inbox copy of the event.
     *
     * @return array{name: string, email: string}
     */
    public function recipientKeys(): array
    {
        return match ($this) {
            self::OrderPaid, self::OrderFailed => ['name' => 'billing_name', 'email' => 'billing_email'],
            default => ['name' => 'recipient_name', 'email' => 'recipient_email'],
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

        $membership = [
            'data.organization_id' => ['required', 'uuid'],
            'data.organization_name' => ['required', 'string', 'max:150'],
            'data.user_id' => ['required', 'uuid'],
            'data.recipient_name' => ['required', 'string', 'max:150'],
            'data.recipient_email' => ['required', 'email', 'max:150'],
            'data.role' => ['required', 'string', 'in:proprietario,administrador,membro'],
        ];

        $capture = [
            'data.capture_id' => ['required', 'uuid'],
            'data.user_id' => ['required', 'uuid'],
            'data.recipient_name' => ['required', 'string', 'max:150'],
            'data.recipient_email' => ['required', 'email', 'max:150'],
            'data.title' => ['required', 'string', 'max:255'],
            'data.url' => ['required', 'string', 'max:2048'],
            'data.capture_type' => ['required', 'string', 'in:imagem,video'],
        ];

        return match ($this) {
            self::CaptureCompleted => $capture + [
                'data.sha256' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
                'data.completed_at' => ['required', 'date'],
            ],
            self::CaptureFailed => $capture + [
                'data.credits_refunded' => ['required', 'boolean'],
                'data.failed_at' => ['required', 'date'],
            ],
            self::OrderPaid => $order + [
                'data.balance' => ['required', 'integer', 'min:0'],
                'data.paid_at' => ['required', 'date'],
            ],
            self::OrderFailed => $order + [
                'data.failed_at' => ['required', 'date'],
            ],
            self::TransferReceived => [
                'data.transfer_id' => ['required', 'uuid'],
                'data.organization_id' => ['required', 'uuid'],
                'data.organization_name' => ['required', 'string', 'max:150'],
                'data.user_id' => ['required', 'uuid'],
                'data.recipient_name' => ['required', 'string', 'max:150'],
                'data.recipient_email' => ['required', 'email', 'max:150'],
                'data.sender_name' => ['required', 'string', 'max:150'],
                'data.amount' => ['required', 'integer', 'min:1'],
                'data.balance' => ['required', 'integer', 'min:0'],
                'data.transferred_at' => ['required', 'date'],
            ],
            self::InvitationCreated => $membership + [
                'data.invitation_id' => ['required', 'uuid'],
                'data.invited_by_name' => ['required', 'string', 'max:150'],
                'data.expires_at' => ['required', 'date'],
            ],
            self::MemberAdded => $membership,
            self::MemberRoleChanged => $membership + [
                'data.previous_role' => ['required', 'string', 'in:proprietario,administrador,membro'],
            ],
            self::MemberRemoved => $membership + [
                'data.reason' => ['required', 'string', 'in:removido,saiu,organizacao_desativada'],
            ],
        };
    }
}
