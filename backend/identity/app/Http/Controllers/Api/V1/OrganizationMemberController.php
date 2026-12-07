<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangeMemberRoleRequest;
use App\Http\Resources\MemberResource;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Services\OrganizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** ADR-013 — memberships of an organization. */
class OrganizationMemberController extends Controller
{
    public function __construct(private readonly OrganizationService $organizations) {}

    #[OA\Get(
        path: '/api/v1/organizations/{id}/members',
        operationId: 'listMembers',
        summary: 'Membros da organização (membros ou admin)',
        description: 'Os e-mails dos outros membros vêm mascarados.',
        security: [['bearerAuth' => []]],
        tags: ['Organizações'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid'))],
        responses: [
            new OA\Response(response: 200, description: 'Membros ativos', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Member')),
            ])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        ],
    )]
    public function index(Organization $organization): AnonymousResourceCollection
    {
        Gate::authorize('view', $organization);

        $members = $organization->activeMemberships()->with('user')->get()
            ->sortBy(fn (OrganizationMembership $m) => [array_search($m->role->value, ['proprietario', 'administrador', 'membro'], true), $m->user->name])
            ->values();

        return MemberResource::collection($members);
    }

    #[OA\Patch(
        path: '/api/v1/organizations/{id}/members/{userId}',
        operationId: 'changeMemberRole',
        summary: 'Alterar o cargo de um membro (só o proprietário)',
        description: 'Cargos: `administrador` ou `membro`. Para tornar alguém proprietário, use a transferência de propriedade.',
        security: [['bearerAuth' => []]],
        tags: ['Organizações'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
            new OA\Parameter(name: 'userId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['role'],
            properties: [new OA\Property(property: 'role', type: 'string', enum: ['administrador', 'membro'], example: 'administrador')],
        )),
        responses: [
            new OA\Response(response: 200, description: 'Cargo alterado', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Member'),
            ])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationFailed'),
        ],
    )]
    public function update(ChangeMemberRoleRequest $request, Organization $organization, string $user): JsonResponse
    {
        Gate::authorize('view', $organization);
        $membership = $this->membership($organization, $user);
        Gate::authorize('changeRole', [$organization, $membership]);

        $membership = $this->organizations->changeRole($organization, $membership, $request->role());

        return response()->json(['data' => new MemberResource($membership)]);
    }

    #[OA\Delete(
        path: '/api/v1/organizations/{id}/members/{userId}',
        operationId: 'removeMember',
        summary: 'Remover um membro, ou sair da organização (userId = você)',
        description: 'Proprietário remove qualquer membro; administrador remove só membros comuns. '
            .'Qualquer membro pode sair, exceto o proprietário (transfira a propriedade antes). O removido recebe um e-mail.',
        security: [['bearerAuth' => []]],
        tags: ['Organizações'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
            new OA\Parameter(name: 'userId', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Vínculo encerrado'),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationFailed'),
        ],
    )]
    public function destroy(Request $request, Organization $organization, string $user): Response
    {
        Gate::authorize('view', $organization);
        $membership = $this->membership($organization, $user);
        Gate::authorize('removeMember', [$organization, $membership]);

        $this->organizations->removeMember($organization, $membership, $request->user());

        return response()->noContent();
    }

    private function membership(Organization $organization, string $userId): OrganizationMembership
    {
        return $organization->activeMemberships()->with('user')->where('user_id', $userId)->first()
            ?? throw new NotFoundHttpException;
    }
}
