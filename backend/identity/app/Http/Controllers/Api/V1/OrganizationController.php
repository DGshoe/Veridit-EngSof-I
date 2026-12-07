<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrganizationRequest;
use App\Http\Requests\TransferOwnershipRequest;
use App\Http\Resources\OrganizationResource;
use App\Models\Organization;
use App\Services\OrganizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use OpenApi\Attributes as OA;

/** ADR-013 — organization profile. */
class OrganizationController extends Controller
{
    public function __construct(private readonly OrganizationService $organizations) {}

    #[OA\Get(
        path: '/api/v1/organizations',
        operationId: 'listMyOrganizations',
        summary: 'Organizações das quais o usuário logado faz parte',
        security: [['bearerAuth' => []]],
        tags: ['Organizações'],
        responses: [
            new OA\Response(response: 200, description: 'Organizações ativas com o cargo do usuário', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Organization')),
            ])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        ],
    )]
    public function index(Request $request): AnonymousResourceCollection
    {
        $organizations = Organization::query()
            ->whereHas('activeMemberships', fn ($q) => $q->where('user_id', $request->user()->id))
            ->withCount('activeMemberships')
            ->orderBy('name')
            ->get();

        return OrganizationResource::collection($organizations);
    }

    #[OA\Post(
        path: '/api/v1/organizations',
        operationId: 'createOrganization',
        summary: 'Criar organização (o criador vira proprietário)',
        security: [['bearerAuth' => []]],
        tags: ['Organizações'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['name', 'cnpj'],
            properties: [
                new OA\Property(property: 'name', type: 'string', minLength: 3, maxLength: 150, example: 'Souza & Lima Advogados'),
                new OA\Property(property: 'cnpj', type: 'string', description: 'Com ou sem máscara; aceita o CNPJ alfanumérico. Único.', example: '11.222.333/0001-81'),
            ],
        )),
        responses: [
            new OA\Response(response: 201, description: 'Organização criada', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Organization'),
                new OA\Property(property: 'message', type: 'string', example: 'Organização criada.'),
            ])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationFailed'),
        ],
    )]
    public function store(OrganizationRequest $request): JsonResponse
    {
        $organization = $this->organizations->create($request->user(), $request->validated('name'), $request->validated('cnpj'));

        return response()->json([
            'data' => new OrganizationResource($organization->loadCount('activeMemberships')),
            'message' => 'Organização criada.',
        ], 201);
    }

    #[OA\Get(
        path: '/api/v1/organizations/{id}',
        operationId: 'showOrganization',
        summary: 'Detalhe de uma organização (membros ou admin)',
        security: [['bearerAuth' => []]],
        tags: ['Organizações'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [
            new OA\Response(response: 200, description: 'Organização', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Organization'),
            ])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        ],
    )]
    public function show(Organization $organization): JsonResponse
    {
        Gate::authorize('view', $organization);

        return response()->json(['data' => new OrganizationResource($organization->loadCount('activeMemberships'))]);
    }

    #[OA\Patch(
        path: '/api/v1/organizations/{id}',
        operationId: 'renameOrganization',
        summary: 'Alterar nome e/ou CNPJ da organização (proprietário ou administrador)',
        security: [['bearerAuth' => []]],
        tags: ['Organizações'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'name', type: 'string', minLength: 3, maxLength: 150, example: 'Souza, Lima & Associados'),
                new OA\Property(property: 'cnpj', type: 'string', example: '11.222.333/0001-81'),
            ],
        )),
        responses: [
            new OA\Response(response: 200, description: 'Organização atualizada', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Organization'),
            ])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationFailed'),
        ],
    )]
    public function update(OrganizationRequest $request, Organization $organization): JsonResponse
    {
        Gate::authorize('update', $organization);

        $this->organizations->update($organization, $request->organizationData());

        return response()->json(['data' => new OrganizationResource($organization->loadCount('activeMemberships'))]);
    }

    #[OA\Delete(
        path: '/api/v1/organizations/{id}',
        operationId: 'deactivateOrganization',
        summary: 'Desativar organização (só o proprietário)',
        description: 'A organização não é apagada: fica desativada, todos os vínculos são encerrados, convites pendentes são '
            .'cancelados e cada membro recebe um e-mail. Cada ex-membro mantém o próprio saldo; transferências em nome dela deixam de ser aceitas no Commerce.',
        security: [['bearerAuth' => []]],
        tags: ['Organizações'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [
            new OA\Response(response: 204, description: 'Organização desativada'),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        ],
    )]
    public function destroy(Organization $organization): Response
    {
        Gate::authorize('deactivate', $organization);

        $this->organizations->deactivate($organization);

        return response()->noContent();
    }

    #[OA\Post(
        path: '/api/v1/organizations/{id}/transfer-ownership',
        operationId: 'transferOwnership',
        summary: 'Transferir a propriedade para outro membro (só o proprietário)',
        description: 'O membro escolhido vira proprietário e o proprietário atual vira administrador.',
        security: [['bearerAuth' => []]],
        tags: ['Organizações'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['user_id'],
            properties: [new OA\Property(property: 'user_id', type: 'string', format: 'uuid', example: '01a1c567-3767-70b9-8963-b66b74b46d7b')],
        )),
        responses: [
            new OA\Response(response: 200, description: 'Propriedade transferida', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Organization'),
                new OA\Property(property: 'message', type: 'string', example: 'Propriedade transferida.'),
            ])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationFailed'),
        ],
    )]
    public function transferOwnership(TransferOwnershipRequest $request, Organization $organization): JsonResponse
    {
        Gate::authorize('transferOwnership', $organization);

        $owner = $organization->membershipOf($request->user());
        $target = $organization->membershipOf($request->validated('user_id'));

        if ($target === null) {
            return response()->json(['message' => 'Os dados enviados são inválidos.', 'errors' => [
                'user_id' => ['Este usuário não faz parte da organização.'],
            ]], 422);
        }

        $this->organizations->transferOwnership($organization, $owner, $target);

        return response()->json([
            'data' => new OrganizationResource($organization->refresh()->loadCount('activeMemberships')),
            'message' => 'Propriedade transferida.',
        ]);
    }
}
