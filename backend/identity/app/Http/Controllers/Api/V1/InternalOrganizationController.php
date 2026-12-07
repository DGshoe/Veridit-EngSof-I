<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

/**
 * ADR-013/014 — contract for the other services (Commerce, Evidence): "is this
 * user a member of this organization right now, and with which role?". They
 * never read Identity's database (ADR-012) and should not trust a role taken
 * from a token issued minutes ago for sensitive operations.
 */
class InternalOrganizationController extends Controller
{
    #[OA\Get(
        path: '/api/v1/internal/organizations/{id}/members/{userId}',
        operationId: 'internalMembership',
        summary: 'Vínculo atual de um usuário com uma organização (contrato entre serviços)',
        description: 'Uso exclusivo de serviços do backend (Commerce, Evidence). 404 quando não há vínculo ativo, '
            .'a organização não existe ou foi desativada.',
        security: [['serviceToken' => []]],
        tags: ['Interno'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
            new OA\Parameter(name: 'userId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Vínculo ativo', content: new OA\JsonContent(
                example: ['data' => [
                    'organization' => ['id' => '01a1c600-0000-7000-8000-000000000001', 'name' => 'Souza & Lima Advogados', 'status' => 'ativa'],
                    'user_id' => '01a1c567-3767-70b9-8963-b66b74b46d7b',
                    'role' => 'administrador',
                    'user' => ['name' => 'Maria Souza', 'email' => 'maria@exemplo.com'],
                ]],
            )),
            new OA\Response(response: 401, description: 'Token de serviço ausente ou inválido', content: new OA\JsonContent(ref: '#/components/schemas/Error')),
            new OA\Response(response: 404, description: 'Sem vínculo ativo', content: new OA\JsonContent(ref: '#/components/schemas/Error',
                example: ['message' => 'Vínculo não encontrado.'])),
        ],
    )]
    public function membership(string $organization, string $user): JsonResponse
    {
        $org = Organization::query()->find($organization);
        $member = $org?->isActive() ? $org->membershipOf($user) : null;
        $account = $member ? User::query()->whereKey($user)->first() : null;

        // A blocked user keeps no organizational access either.
        if ($member === null || $account === null || $account->isBlocked()) {
            return response()->json(['message' => 'Vínculo não encontrado.'], 404);
        }

        return response()->json(['data' => [
            'organization' => ['id' => $org->id, 'name' => $org->name, 'status' => $org->status->value],
            'user_id' => $member->user_id,
            'role' => $member->role->value,
            // Contact of the member, for e-mails sent by other services (e.g. credits received).
            'user' => ['name' => $account->name, 'email' => $account->email],
        ]]);
    }
}
