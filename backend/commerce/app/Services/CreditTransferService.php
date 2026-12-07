<?php

namespace App\Services;

use App\Exceptions\IdempotencyConflictException;
use App\Models\CreditTransfer;
use App\Models\OutboxMessage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ADR-013/014 — any active member transfers credits from their personal wallet
 * to another active member of the same organization (confirmed with Identity
 * now). Organizations own no credits.
 *
 * - Transfer row + debit + credit in one transaction (ADR-002/011).
 * - With an Idempotency-Key, repeating the request returns the same transfer.
 */
class CreditTransferService
{
    public function __construct(
        private readonly WalletService $wallet,
        private readonly OrganizationAccess $access,
    ) {}

    /** @return array{0: CreditTransfer, 1: bool} [transfer, created now?] */
    public function transfer(string $senderId, string $organizationId, string $recipientId, int $amount, ?string $idempotencyKey): array
    {
        if ($senderId === $recipientId) {
            throw ValidationException::withMessages([
                'recipient_user_id' => 'Não é possível transferir créditos para você mesmo.',
            ]);
        }

        if ($idempotencyKey !== null && ($existing = $this->findReplay($senderId, $idempotencyKey, $organizationId, $recipientId, $amount))) {
            return [$existing, false];
        }

        $members = $this->access->assertSameOrganization($organizationId, $senderId, $recipientId);

        try {
            $transfer = DB::transaction(function () use ($senderId, $organizationId, $members, $recipientId, $amount, $idempotencyKey) {
                $transfer = CreditTransfer::query()->create([
                    'organization_id' => $organizationId,
                    'organization_name' => $members['sender']['organization_name'],
                    'sender_user_id' => $senderId,
                    'recipient_user_id' => $recipientId,
                    'amount' => $amount,
                    'idempotency_key' => $idempotencyKey,
                ]);

                ['received' => $received] = $this->wallet->transfer($senderId, $recipientId, $amount, $transfer->id);

                // E-mail to the recipient (Notification), recorded with the effect (outbox, ADR-011).
                OutboxMessage::record(CreditTransfer::EVENT_RECEIVED, [
                    'transfer_id' => $transfer->id,
                    'organization_id' => $organizationId,
                    'organization_name' => $transfer->organization_name,
                    'user_id' => $recipientId,
                    'recipient_name' => $members['recipient']['name'],
                    'recipient_email' => $members['recipient']['email'],
                    'sender_name' => $members['sender']['name'],
                    'amount' => $amount,
                    'balance' => $received->balance_after,
                    'transferred_at' => $transfer->created_at->toIso8601String(),
                ]);

                return $transfer;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Same key sent concurrently: the other request won the race.
            if ($idempotencyKey !== null && ($existing = $this->findReplay($senderId, $idempotencyKey, $organizationId, $recipientId, $amount))) {
                return [$existing, false];
            }
            throw $e;
        }

        return [$transfer, true];
    }

    private function findReplay(string $senderId, string $key, string $organizationId, string $recipientId, int $amount): ?CreditTransfer
    {
        $existing = CreditTransfer::query()
            ->where('sender_user_id', $senderId)
            ->where('idempotency_key', $key)
            ->first();

        if ($existing && ($existing->organization_id !== $organizationId
            || $existing->recipient_user_id !== $recipientId || $existing->amount !== $amount)) {
            throw new IdempotencyConflictException(IdempotencyConflictException::TRANSFER);
        }

        return $existing;
    }
}
