<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\InvitationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\InviteMemberRequest;
use App\Http\Resources\InvitationResource;
use App\Http\Resources\MemberResource;
use App\Http\Resources\OrganizationResource;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Services\OrganizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use OpenApi\Attributes as OA;

/** ADR-013 — a registered user joins an organization by accepting an invitation. */
class OrganizationInvitationController extends Controller
{
    private const WITH = ['organization', 'user', 'inviter'];

    public function __construct(private readonly OrganizationService $organizations) {}

    #[OA\Get(
        path: '/api/v1/organizations/{id}/invitations',
        operationId: 'listOrganizationInvitations',
        summary: 'Convites da organização (proprietário ou administrador)',
        description: 'Os 100 mais recentes. Filtro opcional `status` (pendente, aceito, recusado, cancelado, expirado).',
        security: [['bearerAuth' => []]],
        tags: ['Convites'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['pendente', 'aceito', 'recusado', 'cancelado', 'expirado'])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Convites', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Invitation')),
            ])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        ],
    )]
    public function index(Request $request, Organization $organization): AnonymousResourceCollection
    {
        Gate::authorize('viewInvitations', $organization);

        $status = InvitationStatus::tryFrom((string) $request->query('status'));

        $invitations = $organization->invitations()->with(self::WITH)->latest()->limit(100)->get()
            ->when($status, fn ($list) => $list->filter(fn (OrganizationInvitation $i) => $i->effectiveStatus() === $status)->values());

        return InvitationResource::collection($invitations);
    }

    #[OA\Post(
        path: '/api/v1/organizations/{id}/invitations',
        operationId: 'inviteMember',
        summary: 'Convidar um usuário já cadastrado (proprietário ou administrador)',
        description: 'Proprietário convida como `administrador` ou `membro`; administrador só como `membro`. '
            .'O convidado recebe um e-mail e aceita em `POST /invitations/{id}/accept`. O convite expira em 7 dias. '
            .'Limite: 10 convites por minuto.',
        security: [['bearerAuth' => []]],
        tags: ['Convites'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['email'],
            properties: [
                new OA\Property(property: 'email', type: 'string', format: 'email', example: 'joao@exemplo.com'),
                new OA\Property(property: 'role', type: 'string', enum: ['administrador', 'membro'], default: 'membro', example: 'membro'),
            ],
        )),
        responses: [
            new OA\Response(response: 201, description: 'Convite criado', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Invitation'),
                new OA\Property(property: 'message', type: 'string', example: 'Convite enviado.'),
            ])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationFailed'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        ],
    )]
    public function store(InviteMemberRequest $request, Organization $organization): JsonResponse
    {
        Gate::authorize('invite', [$organization, $request->role()]);

        $invitation = $this->organizations->invite($organization, $request->user(), $request->validated('email'), $request->role());

        return response()->json([
            'data' => new InvitationResource($invitation->load(self::WITH)),
            'message' => 'Convite enviado.',
        ], 201);
    }

    #[OA\Delete(
        path: '/api/v1/organizations/{id}/invitations/{invitationId}',
        operationId: 'cancelInvitation',
        summary: 'Cancelar um convite pendente',
        security: [['bearerAuth' => []]],
        tags: ['Convites'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
            new OA\Parameter(name: 'invitationId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Convite cancelado'),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationFailed'),
        ],
    )]
    public function destroy(Organization $organization, OrganizationInvitation $invitation): Response
    {
        Gate::authorize('cancelInvitation', [$organization, $invitation]);

        $this->organizations->cancelInvitation($invitation);

        return response()->noContent();
    }

    #[OA\Get(
        path: '/api/v1/me/invitations',
        operationId: 'myInvitations',
        summary: 'Convites pendentes recebidos pelo usuário logado',
        security: [['bearerAuth' => []]],
        tags: ['Convites'],
        responses: [
            new OA\Response(response: 200, description: 'Convites pendentes', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Invitation')),
            ])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        ],
    )]
    public function mine(Request $request): AnonymousResourceCollection
    {
        $invitations = OrganizationInvitation::query()
            ->with(self::WITH)
            ->where('user_id', $request->user()->id)
            ->where('status', InvitationStatus::Pending)
            ->where('expires_at', '>', now())
            ->whereHas('organization', fn ($q) => $q->where('status', 'ativa'))
            ->latest()
            ->get();

        return InvitationResource::collection($invitations);
    }

    #[OA\Post(
        path: '/api/v1/invitations/{invitationId}/accept',
        operationId: 'acceptInvitation',
        summary: 'Aceitar um convite (só o convidado)',
        security: [['bearerAuth' => []]],
        tags: ['Convites'],
        parameters: [new OA\Parameter(name: 'invitationId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [
            new OA\Response(response: 200, description: 'Vínculo criado', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', properties: [
                    new OA\Property(property: 'organization', ref: '#/components/schemas/Organization'),
                    new OA\Property(property: 'membership', ref: '#/components/schemas/Member'),
                ], type: 'object'),
                new OA\Property(property: 'message', type: 'string', example: 'Convite aceito. Renove o token para receber o novo cargo no JWT.'),
            ])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, description: 'Convite expirado, já respondido ou organização desativada', content: new OA\JsonContent(ref: '#/components/schemas/ValidationError',
                example: ['message' => 'Os dados enviados são inválidos.', 'errors' => ['invitation' => ['Este convite expirou. Peça um novo convite.']]])),
        ],
    )]
    public function accept(OrganizationInvitation $invitation): JsonResponse
    {
        Gate::authorize('respondInvitation', $invitation);

        $membership = $this->organizations->accept($invitation);

        return response()->json([
            'data' => [
                'organization' => new OrganizationResource($membership->organization->loadCount('activeMemberships')),
                'membership' => new MemberResource($membership),
            ],
            'message' => 'Convite aceito. Renove o token para receber o novo cargo no JWT.',
        ]);
    }

    #[OA\Post(
        path: '/api/v1/invitations/{invitationId}/decline',
        operationId: 'declineInvitation',
        summary: 'Recusar um convite (só o convidado)',
        security: [['bearerAuth' => []]],
        tags: ['Convites'],
        parameters: [new OA\Parameter(name: 'invitationId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [
            new OA\Response(response: 204, description: 'Convite recusado'),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationFailed'),
        ],
    )]
    public function decline(OrganizationInvitation $invitation): Response
    {
        Gate::authorize('respondInvitation', $invitation);

        $this->organizations->decline($invitation);

        return response()->noContent();
    }
}
