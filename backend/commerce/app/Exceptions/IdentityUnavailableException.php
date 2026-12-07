<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/** Identity did not answer as expected (down, timeout, revoked token, missing service token...). */
class IdentityUnavailableException extends RuntimeException
{
    public const BILLING = 'Não foi possível obter seus dados de faturamento. Tente novamente em instantes.';

    public const MEMBERSHIP = 'Não foi possível confirmar seu vínculo com a organização. Tente novamente em instantes.';

    public function __construct(
        private readonly string $reason = 'desconhecido',
        private readonly string $userMessage = self::BILLING,
        private readonly string $operation = 'GET /me',
    ) {
        parent::__construct('Identity indisponível: '.$reason);
    }

    public static function forMembership(string $reason): self
    {
        return new self($reason, self::MEMBERSHIP, 'GET /internal/organizations/{id}/members/{userId}');
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->userMessage], 503);
    }

    /** Logs only the technical reason (status code / exception class), never personal data. */
    public function report(): void
    {
        Log::warning("Falha ao consultar o Identity ({$this->operation}).", ['reason' => $this->reason]);
    }
}
