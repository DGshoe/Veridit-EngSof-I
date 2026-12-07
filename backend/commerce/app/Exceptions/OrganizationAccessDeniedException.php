<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** ADR-014 — the user is not an active member of the organization (or it was deactivated). */
class OrganizationAccessDeniedException extends RuntimeException
{
    public const NOT_MEMBER = 'Você não faz parte desta organização, ou ela foi desativada.';

    public function __construct(string $message = self::NOT_MEMBER)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 403);
    }

    public function report(): bool
    {
        return false; // expected business outcome
    }
}
