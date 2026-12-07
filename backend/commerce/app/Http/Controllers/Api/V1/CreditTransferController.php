<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListTransfersRequest;
use App\Http\Requests\TransferCreditsRequest;
use App\Http\Resources\CreditTransferResource;
use App\Http\Resources\PaginatedCollection;
use App\Models\CreditTransfer;
use App\Services\CreditTransferService;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

/** ADR-013/014 — credit sharing between members of the same organization. */
class CreditTransferController extends Controller
{
    public function __construct(
        private readonly CreditTransferService $transfers,
        private readonly WalletService $wallet,
    ) {}

    #[OA\Post(
        path: '/api/v1/wallet/transfers',
        operationId: 'transferCredits',
        summary: 'Transferir créditos para outro membro da organização',
        description: "ADR-014: a organização não tem saldo próprio; cada membro tem a sua carteira e **qualquer membro ativo** pode "
            .'enviar créditos para outro membro ativo da **mesma** organização. O vínculo dos dois é confirmado no Identity na hora. '
            .'O saldo sai da carteira de quem envia e entra na de quem recebe na mesma transação (um débito e um crédito no extrato).'
            ."\n\nEnvie `Idempotency-Key` para evitar transferência duplicada: repetir a mesma requisição devolve a mesma transferência (200).",
        security: [['bearerAuth' => []]],
        tags: ['Carteira'],
        parameters: [
            new OA\Parameter(name: 'Idempotency-Key', in: 'header', required: false, description: '8 a 100 caracteres (letras, números, - _ : .)',
                schema: new OA\Schema(type: 'string', example: 'transf-2026-12-07-0001')),
        ],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['organization_id', 'recipient_user_id', 'amount'],
            properties: [
                new OA\Property(property: 'organization_id', type: 'string', format: 'uuid', description: 'Organização em comum (GET /organizations no Identity)'),
                new OA\Property(property: 'recipient_user_id', type: 'string', format: 'uuid', description: 'Membro que recebe (GET /organizations/{id}/members no Identity)'),
                new OA\Property(property: 'amount', type: 'integer', minimum: 1, maximum: 10000, example: 5),
            ],
        )),
        responses: [
            new OA\Response(response: 201, description: 'Transferência feita', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', properties: [
                    new OA\Property(property: 'transfer', ref: '#/components/schemas/CreditTransfer'),
                    new OA\Property(property: 'balance', type: 'integer', description: 'Seu saldo depois da transferência', example: 15),
                ], type: 'object'),
                new OA\Property(property: 'message', type: 'string', example: 'Créditos transferidos.'),
            ])),
            new OA\Response(response: 200, description: 'Mesma Idempotency-Key: transferência já feita (nada muda)'),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(response: 403, description: 'Você não é membro ativo da organização', content: new OA\JsonContent(ref: '#/components/schemas/Error',
                example: ['message' => 'Você não faz parte desta organização, ou ela foi desativada.'])),
            new OA\Response(response: 409, description: 'Idempotency-Key reutilizada com outros dados', content: new OA\JsonContent(ref: '#/components/schemas/Error',
                example: ['message' => 'Esta Idempotency-Key já foi usada em outra transferência com dados diferentes.'])),
            new OA\Response(response: 422, description: 'Dados inválidos, destinatário fora da organização, para si mesmo ou saldo insuficiente',
                content: new OA\JsonContent(ref: '#/components/schemas/ValidationError',
                    example: ['message' => 'Saldo insuficiente.', 'errors' => ['balance' => ['Saldo insuficiente: são necessários 5 crédito(s) e há 2.']]])),
            new OA\Response(response: 503, description: 'Identity indisponível para confirmar o vínculo (nada é transferido)', content: new OA\JsonContent(ref: '#/components/schemas/Error')),
        ],
    )]
    public function store(TransferCreditsRequest $request): JsonResponse
    {
        $userId = $request->user()->id;

        [$transfer, $created] = $this->transfers->transfer(
            senderId: $userId,
            organizationId: $request->validated('organization_id'),
            recipientId: $request->validated('recipient_user_id'),
            amount: (int) $request->validated('amount'),
            idempotencyKey: $request->idempotencyKey(),
        );

        return response()->json([
            'data' => [
                'transfer' => new CreditTransferResource($transfer),
                'balance' => $this->wallet->balanceOf($userId),
            ],
            'message' => $created ? 'Créditos transferidos.' : 'Transferência já registrada com esta Idempotency-Key.',
        ], $created ? 201 : 200);
    }

    #[OA\Get(
        path: '/api/v1/wallet/transfers',
        operationId: 'listTransfers',
        summary: 'Transferências enviadas e recebidas pelo usuário logado',
        security: [['bearerAuth' => []]],
        tags: ['Carteira'],
        parameters: [
            new OA\Parameter(name: 'direction', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['enviada', 'recebida'])),
            new OA\Parameter(name: 'organization_id', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'uuid')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15, maximum: 50, minimum: 1)),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1, minimum: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Lista paginada, mais recentes primeiro', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/CreditTransfer')),
                new OA\Property(property: 'meta', ref: '#/components/schemas/PaginationMeta'),
            ])),
            new OA\Response(ref: '#/components/responses/Unauthorized', response: 401),
            new OA\Response(ref: '#/components/responses/ValidationFailed', response: 422),
        ],
    )]
    public function index(ListTransfersRequest $request): PaginatedCollection
    {
        $userId = $request->user()->id;
        $direction = $request->validated('direction');

        $transfers = CreditTransfer::query()
            ->where(fn ($q) => match ($direction) {
                'enviada' => $q->where('sender_user_id', $userId),
                'recebida' => $q->where('recipient_user_id', $userId),
                default => $q->where('sender_user_id', $userId)->orWhere('recipient_user_id', $userId),
            })
            ->when($request->validated('organization_id'), fn ($q, $org) => $q->where('organization_id', $org))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($request->perPage())
            ->withQueryString();

        return new PaginatedCollection($transfers, CreditTransferResource::class);
    }
}
