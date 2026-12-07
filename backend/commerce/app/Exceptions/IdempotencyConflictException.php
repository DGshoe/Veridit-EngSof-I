<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** The same Idempotency-Key was reused with a different request body. */
class IdempotencyConflictException extends RuntimeException
{
    public const ORDER = 'Esta Idempotency-Key já foi usada em outro pedido com dados diferentes.';

    public const TRANSFER = 'Esta Idempotency-Key já foi usada em outra transferência com dados diferentes.';

    public function __construct(string $message = self::ORDER)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 409);
    }

    public function report(): bool
    {
        return false;
    }
}
