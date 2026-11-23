<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReceiveEventRequest;
use App\Services\EventInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use OpenApi\Attributes as OA;

class EventController extends Controller
{
    public function __construct(private readonly EventInbox $inbox) {}

    /** ADR-010/011 — domain events that produce e-mails (REQ07: Commerce purchases). */
    #[OA\Post(
        path: '/api/v1/internal/events',
        operationId: 'receiveEvent',
        summary: 'Receber um evento de domínio (uso interno entre serviços)',
        description: 'Entrada do Notification Service. O outbox de outro serviço publica aqui seus eventos; '
            .'o evento é gravado no **inbox**, o e-mail correspondente é criado e enviado pela **fila**, com novas tentativas. '
            .'**Idempotente** por `event_id`: o mesmo evento entregue de novo não gera outro e-mail (200). '
            .'Tipos aceitos hoje: `commerce.order.paid` (compra aprovada) e `commerce.order.failed` (compra recusada). '
            .'Exige o header `X-Service-Token`; nunca deve ser chamado pelo front-end.',
        security: [['serviceToken' => []]],
        tags: ['Interno'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/DomainEvent')),
        responses: [
            new OA\Response(response: 202, description: 'Evento recebido; e-mail enfileirado', content: new OA\JsonContent(
                ref: '#/components/schemas/EventAccepted',
            )),
            new OA\Response(response: 200, description: 'Evento já recebido antes (nenhum e-mail novo)', content: new OA\JsonContent(
                ref: '#/components/schemas/EventAccepted',
            )),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationFailed'),
        ],
    )]
    public function store(ReceiveEventRequest $request): JsonResponse
    {
        [$event, $received] = $this->inbox->receive(
            $request->eventType(),
            $request->validated('event_id'),
            (int) $request->validated('version'),
            $request->validated('source'),
            Carbon::parse($request->validated('occurred_at')),
            $request->eventData(),
        );

        return response()->json([
            'data' => [
                'event_id' => $event->id,
                'type' => $event->type->value,
                'deliveries' => $event->deliveries()->get()->map(fn ($delivery) => [
                    'id' => $delivery->id,
                    'template' => $delivery->template,
                    'status' => $delivery->status->value,
                ])->all(),
            ],
            'message' => $received ? 'Evento recebido; e-mail enfileirado para envio.' : 'Evento já recebido; nenhum e-mail novo foi enviado.',
        ], $received ? 202 : 200);
    }
}
