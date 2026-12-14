<?php

namespace App\Services;

use App\Enums\LedgerEntryType;
use App\Exceptions\InsufficientCreditsException;
use App\Exceptions\LedgerConflictException;
use App\Models\CreditTransfer;
use App\Models\LedgerEntry;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Ledger/Wallet module (ADR-002/011).
 *
 * - Balance and ledger entry are written in the same transaction.
 * - The wallet row is locked (SELECT ... FOR UPDATE), so concurrent operations
 *   on the same user are serialized.
 * - Idempotent by reference: booking the same (reference_type, reference_id,
 *   type) twice returns the first entry and does not change the balance.
 */
class WalletService
{
    public function balanceOf(string $userId): int
    {
        return (int) (Wallet::query()->whereKey($userId)->value('balance') ?? 0);
    }

    /** @return array{0: LedgerEntry, 1: bool} [entry, created now?] */
    public function credit(string $userId, int $amount, string $reason, string $referenceType, string $referenceId): array
    {
        return $this->book(LedgerEntryType::Credit, $userId, $amount, $reason, $referenceType, $referenceId);
    }

    /**
     * @return array{0: LedgerEntry, 1: bool} [entry, created now?]
     *
     * @throws InsufficientCreditsException
     */
    public function debit(string $userId, int $amount, string $reason, string $referenceType, string $referenceId): array
    {
        return $this->book(LedgerEntryType::Debit, $userId, $amount, $reason, $referenceType, $referenceId);
    }

    /**
     * ADR-014: moves credits from one personal wallet to another, atomically:
     * one debit (sender) + one credit (recipient), both referencing the
     * transfer. Must run inside the caller's transaction (with the transfer row),
     * so an insufficient balance rolls everything back.
     *
     * @return array{sent: LedgerEntry, received: LedgerEntry}
     *
     * @throws InsufficientCreditsException
     */
    public function transfer(string $senderId, string $recipientId, int $amount, string $transferId): array
    {
        if ($senderId === $recipientId) {
            throw new InvalidArgumentException('Remetente e destinatário devem ser diferentes.');
        }

        return DB::transaction(function () use ($senderId, $recipientId, $amount, $transferId) {
            // Lock both wallets in a fixed order: crossed transfers (A→B and B→A at the
            // same time) cannot deadlock.
            $now = now();
            Wallet::query()->insertOrIgnore([
                ['user_id' => $senderId, 'balance' => 0, 'created_at' => $now, 'updated_at' => $now],
                ['user_id' => $recipientId, 'balance' => 0, 'created_at' => $now, 'updated_at' => $now],
            ]);
            Wallet::query()->whereKey([$senderId, $recipientId])->orderBy('user_id')->lockForUpdate()->get();

            [$sent] = $this->debit($senderId, $amount, CreditTransfer::REASON_SENT, CreditTransfer::REFERENCE_TYPE, $transferId);
            [$received] = $this->credit($recipientId, $amount, CreditTransfer::REASON_RECEIVED, CreditTransfer::REFERENCE_TYPE, $transferId);

            return ['sent' => $sent, 'received' => $received];
        });
    }

    /**
     * Gives back the credits of a capture debit (Evidence: failed capture).
     * Idempotent: the refund credit references the same capture.
     *
     * @return array{0: LedgerEntry, 1: bool}|null null when there is no such debit
     */
    public function refundDebit(string $userId, string $referenceType, string $referenceId): ?array
    {
        $debit = LedgerEntry::query()
            ->where('user_id', $userId)
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->where('type', LedgerEntryType::Debit)
            ->first();

        if (! $debit) {
            return null;
        }

        return $this->credit($userId, $debit->amount, 'estorno_'.$debit->reason, $referenceType, $referenceId);
    }

    /** @return array{0: LedgerEntry, 1: bool} */
    private function book(LedgerEntryType $type, string $userId, int $amount, string $reason, string $referenceType, string $referenceId): array
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('O valor do lançamento deve ser positivo.');
        }

        return DB::transaction(function () use ($type, $userId, $amount, $reason, $referenceType, $referenceId) {
            Wallet::query()->insertOrIgnore([
                'user_id' => $userId, 'balance' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);

            /** @var Wallet $wallet */
            $wallet = Wallet::query()->whereKey($userId)->lockForUpdate()->firstOrFail();

            $existing = LedgerEntry::query()
                ->where('reference_type', $referenceType)
                ->where('reference_id', $referenceId)
                ->where('type', $type)
                ->first();

            if ($existing) {
                if ($existing->user_id !== $userId || $existing->amount !== $amount || $existing->reason !== $reason) {
                    throw new LedgerConflictException;
                }

                return [$existing, false];
            }

            $newBalance = $type === LedgerEntryType::Credit ? $wallet->balance + $amount : $wallet->balance - $amount;

            if ($newBalance < 0) {
                throw new InsufficientCreditsException($amount, $wallet->balance);
            }

            $wallet->update(['balance' => $newBalance]);

            $entry = LedgerEntry::query()->create([
                'user_id' => $userId,
                'type' => $type,
                'amount' => $amount,
                'balance_after' => $newBalance,
                'reason' => $reason,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
            ]);

            return [$entry, true];
        });
    }
}
