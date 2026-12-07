<?php

namespace Tests\Feature;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMembership;
use App\Models\OutboxMessage;
use App\Models\User;
use App\Services\OrganizationService;
use App\Support\Cnpj;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ADR-013 — organization profile, memberships by role and invitations. */
class OrganizationTest extends TestCase
{
    use RefreshDatabase;

    private function organization(User $owner, string $name = 'Souza & Lima Advogados'): Organization
    {
        return app(OrganizationService::class)->create($owner, $name, self::newCnpj());
    }

    /** A valid, random numeric CNPJ (14 digits, normalized). */
    public static function newCnpj(): string
    {
        $base = str_pad((string) random_int(1, 99_999_999), 8, '0', STR_PAD_LEFT).'0001';

        return $base.Cnpj::checkDigits($base);
    }

    private function addMember(Organization $organization, User $user, OrganizationRole $role): OrganizationMembership
    {
        return $organization->memberships()->create(['user_id' => $user->id, 'role' => $role]);
    }

    /** @return array<string, mixed> */
    private function claims(string $token): array
    {
        return json_decode(base64_decode(strtr(explode('.', $token)[1], '-_', '+/')), true);
    }

    /** @return list<string> */
    private function outboxTypes(): array
    {
        return OutboxMessage::query()->orderBy('occurred_at')->pluck('type')->all();
    }

    // ---- organization ----------------------------------------------------

    public function test_user_creates_organization_and_becomes_owner(): void
    {
        $user = User::factory()->advogado()->create();

        $id = $this->postJson('/api/v1/organizations', ['name' => '  Souza   & Lima  ', 'cnpj' => '11.222.333/0001-81'], $this->bearer($this->loginAs($user)))
            ->assertCreated()
            ->assertJsonPath('data.name', 'Souza & Lima')
            ->assertJsonPath('data.cnpj', '11.222.333/0001-81')
            ->assertJsonPath('data.status', 'ativa')
            ->assertJsonPath('data.my_role', 'proprietario')
            ->assertJsonPath('data.members_count', 1)
            ->json('data.id');

        $this->assertSame(OrganizationRole::Owner, Organization::find($id)->roleOf($user));
        $this->assertSame('11222333000181', Organization::find($id)->cnpj); // stored without mask
    }

    public function test_organization_name_and_cnpj_are_validated(): void
    {
        $user = User::factory()->create();
        $auth = $this->bearer($this->loginAs($user));

        $this->postJson('/api/v1/organizations', ['name' => 'ab', 'cnpj' => '11.222.333/0001-81'], $auth)
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'O nome da organização deve ter pelo menos 3 caracteres.');

        $this->postJson('/api/v1/organizations', ['name' => 'Souza & Lima'], $auth)
            ->assertUnprocessable()->assertJsonPath('errors.cnpj.0', 'Informe o CNPJ da organização.');

        foreach (['11.222.333/0001-82', '00.000.000/0000-00', '123', '11.222.333/0001-8A'] as $invalid) {
            $this->postJson('/api/v1/organizations', ['name' => 'Souza & Lima', 'cnpj' => $invalid], $auth)
                ->assertUnprocessable()->assertJsonPath('errors.cnpj.0', 'CNPJ inválido.');
        }
        $this->assertSame(0, Organization::query()->count());
    }

    public function test_cnpj_is_unique_even_among_deactivated_organizations(): void
    {
        $user = User::factory()->create();
        $auth = $this->bearer($this->loginAs($user));
        $this->postJson('/api/v1/organizations', ['name' => 'Primeira', 'cnpj' => '11222333000181'], $auth)->assertCreated();

        $this->postJson('/api/v1/organizations', ['name' => 'Segunda', 'cnpj' => '11.222.333/0001-81'], $auth)
            ->assertUnprocessable()->assertJsonPath('errors.cnpj.0', 'Já existe uma organização com este CNPJ.');

        app(OrganizationService::class)->deactivate(Organization::query()->sole());
        $this->postJson('/api/v1/organizations', ['name' => 'Segunda', 'cnpj' => '11.222.333/0001-81'], $auth)->assertUnprocessable();
    }

    public function test_accepts_the_alphanumeric_cnpj(): void
    {
        // Receita Federal's alphanumeric CNPJ (since July 2026), lower case and masked
        $this->postJson('/api/v1/organizations', ['name' => 'Escritório Novo', 'cnpj' => '12.abc.345/01de-35'], $this->bearer($this->loginAs(User::factory()->create())))
            ->assertCreated()->assertJsonPath('data.cnpj', '12.ABC.345/01DE-35');
    }

    public function test_managers_update_the_cnpj(): void
    {
        $owner = User::factory()->create();
        $org = $this->organization($owner);
        $other = $this->organization(User::factory()->create(), 'Outra');
        $auth = $this->bearer($this->loginAs($owner));

        $this->patchJson("/api/v1/organizations/{$org->id}", ['cnpj' => '11.222.333/0001-81'], $auth)
            ->assertOk()->assertJsonPath('data.cnpj', '11.222.333/0001-81')->assertJsonPath('data.name', 'Souza & Lima Advogados');
        // its own CNPJ again is fine; another organization's is not
        $this->patchJson("/api/v1/organizations/{$org->id}", ['name' => 'Novo nome', 'cnpj' => '11222333000181'], $auth)->assertOk();
        $this->patchJson("/api/v1/organizations/{$org->id}", ['cnpj' => Cnpj::format($other->cnpj)], $auth)
            ->assertUnprocessable()->assertJsonValidationErrors('cnpj');
        $this->patchJson("/api/v1/organizations/{$org->id}", ['cnpj' => ''], $auth)
            ->assertUnprocessable()->assertJsonValidationErrors('cnpj');
    }

    public function test_cnpj_check_digits(): void
    {
        $this->assertTrue(Cnpj::isValid('11.222.333/0001-81'));
        $this->assertTrue(Cnpj::isValid('12ABC34501DE35'));
        $this->assertFalse(Cnpj::isValid('12ABC34501DE36'));
        $this->assertFalse(Cnpj::isValid('11111111111111'));
        $this->assertSame('11.222.333/0001-81', Cnpj::format('11222333000181'));
    }

    public function test_token_carries_organizations_and_roles(): void
    {
        $owner = User::factory()->create();
        $org = $this->organization($owner);

        $this->assertSame([['id' => $org->id, 'role' => 'proprietario']], $this->claims($this->loginAs($owner))['orgs']);
    }

    public function test_refresh_brings_the_current_roles(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $org = $this->organization($owner);
        $token = $this->loginAs($member);
        $this->assertSame([], $this->claims($token)['orgs']);

        $this->addMember($org, $member, OrganizationRole::Member);

        $refreshed = $this->postJson('/api/v1/auth/refresh', [], $this->bearer($token))->assertOk()->json('data.access_token');

        $this->assertSame([['id' => $org->id, 'role' => 'membro']], $this->claims($refreshed)['orgs']);
    }

    public function test_lists_only_my_organizations(): void
    {
        $user = User::factory()->create();
        $mine = $this->organization($user, 'Minha organização');
        $this->organization(User::factory()->create(), 'Outra organização');

        $this->getJson('/api/v1/organizations', $this->bearer($this->loginAs($user)))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id);
    }

    public function test_only_members_or_admin_see_an_organization(): void
    {
        $org = $this->organization(User::factory()->create());

        $this->getJson("/api/v1/organizations/{$org->id}", $this->bearer($this->loginAs(User::factory()->create())))->assertForbidden();
        $this->getJson("/api/v1/organizations/{$org->id}", $this->bearer($this->loginAs(User::factory()->admin()->create())))
            ->assertOk()->assertJsonPath('data.my_role', null);
        $this->getJson('/api/v1/organizations/not-a-uuid', $this->bearer($this->loginAs(User::factory()->create())))->assertNotFound();
    }

    public function test_managers_rename_and_members_cannot(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $org = $this->organization($owner);
        $this->addMember($org, $admin, OrganizationRole::Admin);
        $this->addMember($org, $member, OrganizationRole::Member);

        $this->patchJson("/api/v1/organizations/{$org->id}", ['name' => 'Novo nome'], $this->bearer($this->loginAs($admin)))
            ->assertOk()->assertJsonPath('data.name', 'Novo nome');
        $this->patchJson("/api/v1/organizations/{$org->id}", ['name' => 'Outro nome'], $this->bearer($this->loginAs($member)))
            ->assertForbidden();
    }

    public function test_members_list_masks_other_emails(): void
    {
        $owner = User::factory()->create(['email' => 'maria@exemplo.com']);
        $member = User::factory()->create(['email' => 'joao@exemplo.com', 'cpf' => '52998224725']);
        $org = $this->organization($owner);
        $this->addMember($org, $member, OrganizationRole::Member);

        $response = $this->getJson("/api/v1/organizations/{$org->id}/members", $this->bearer($this->loginAs($member)))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.role', 'proprietario')
            ->assertJsonPath('data.1.user.email', 'joao@exemplo.com');

        $this->assertNotSame('maria@exemplo.com', $response->json('data.0.user.email'));
        $this->assertStringNotContainsString('52998224725', $response->getContent());
    }

    // ---- invitations -----------------------------------------------------

    public function test_owner_invites_and_invitee_accepts(): void
    {
        $owner = User::factory()->create();
        $invitee = User::factory()->create(['email' => 'joao@exemplo.com']);
        $org = $this->organization($owner);

        $invitationId = $this->postJson("/api/v1/organizations/{$org->id}/invitations", ['email' => ' JOAO@exemplo.com ', 'role' => 'administrador'], $this->bearer($this->loginAs($owner)))
            ->assertCreated()
            ->assertJsonPath('data.status', 'pendente')
            ->assertJsonPath('data.role', 'administrador')
            ->assertJsonPath('data.invited_user.id', $invitee->id)
            ->json('data.id');

        $this->assertNull($org->membershipOf($invitee), 'o vínculo só existe depois do aceite');

        $inviteeToken = $this->loginAs($invitee);
        $this->getJson('/api/v1/me/invitations', $this->bearer($inviteeToken))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.organization.name', $org->name);

        $this->postJson("/api/v1/invitations/{$invitationId}/accept", [], $this->bearer($inviteeToken))
            ->assertOk()
            ->assertJsonPath('data.organization.my_role', 'administrador')
            ->assertJsonPath('data.membership.role', 'administrador');

        $this->assertSame(OrganizationRole::Admin, $org->roleOf($invitee));
        $this->assertSame([OrganizationService::EVENT_INVITATION_CREATED, OrganizationService::EVENT_MEMBER_ADDED], $this->outboxTypes());

        $this->postJson("/api/v1/invitations/{$invitationId}/accept", [], $this->bearer($inviteeToken))
            ->assertUnprocessable()->assertJsonPath('errors.invitation.0', 'Este convite não está mais pendente.');
    }

    public function test_invitation_event_carries_recipient_without_personal_documents(): void
    {
        $owner = User::factory()->create(['name' => 'Maria Souza']);
        $invitee = User::factory()->advogado()->create(['name' => 'João Lima', 'email' => 'joao@exemplo.com']);
        $org = $this->organization($owner);

        $this->postJson("/api/v1/organizations/{$org->id}/invitations", ['email' => 'joao@exemplo.com'], $this->bearer($this->loginAs($owner)))
            ->assertCreated()->assertJsonPath('data.role', 'membro');

        $payload = OutboxMessage::query()->sole()->payload;
        $this->assertSame('joao@exemplo.com', $payload['recipient_email']);
        $this->assertSame('João Lima', $payload['recipient_name']);
        $this->assertSame('Maria Souza', $payload['invited_by_name']);
        $this->assertSame($org->name, $payload['organization_name']);
        $this->assertArrayNotHasKey('cpf', $payload);
        $this->assertStringNotContainsString($invitee->cpf, json_encode($payload));
    }

    public function test_administrator_invites_only_plain_members(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        User::factory()->create(['email' => 'novo@exemplo.com']);
        $org = $this->organization($owner);
        $this->addMember($org, $admin, OrganizationRole::Admin);
        $this->addMember($org, $member, OrganizationRole::Member);

        $this->postJson("/api/v1/organizations/{$org->id}/invitations", ['email' => 'novo@exemplo.com', 'role' => 'administrador'], $this->bearer($this->loginAs($admin)))
            ->assertForbidden();
        $this->postJson("/api/v1/organizations/{$org->id}/invitations", ['email' => 'novo@exemplo.com', 'role' => 'membro'], $this->bearer($this->loginAs($member)))
            ->assertForbidden();
        $this->postJson("/api/v1/organizations/{$org->id}/invitations", ['email' => 'novo@exemplo.com', 'role' => 'membro'], $this->bearer($this->loginAs($admin)))
            ->assertCreated();
    }

    public function test_invite_rules(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create(['email' => 'membro@exemplo.com']);
        User::factory()->create(['email' => 'convidado@exemplo.com']);
        User::factory()->bloqueado()->create(['email' => 'bloqueado@exemplo.com']);
        $org = $this->organization($owner);
        $this->addMember($org, $member, OrganizationRole::Member);
        $auth = $this->bearer($this->loginAs($owner));
        $url = "/api/v1/organizations/{$org->id}/invitations";

        $this->postJson($url, ['email' => 'ninguem@exemplo.com'], $auth)
            ->assertUnprocessable()->assertJsonPath('errors.email.0', 'Nenhum usuário ativo cadastrado com este e-mail.');
        $this->postJson($url, ['email' => 'bloqueado@exemplo.com'], $auth)->assertUnprocessable();
        $this->postJson($url, ['email' => 'membro@exemplo.com'], $auth)
            ->assertUnprocessable()->assertJsonPath('errors.email.0', 'Este usuário já faz parte da organização.');
        $this->postJson($url, ['email' => 'convidado@exemplo.com', 'role' => 'proprietario'], $auth)
            ->assertUnprocessable()->assertJsonPath('errors.role.0', 'Cargo inválido. Use: administrador ou membro.');

        $this->postJson($url, ['email' => 'convidado@exemplo.com'], $auth)->assertCreated();
        $this->postJson($url, ['email' => 'convidado@exemplo.com'], $auth)
            ->assertUnprocessable()->assertJsonPath('errors.email.0', 'Já existe um convite pendente para este usuário.');
    }

    public function test_only_the_invitee_responds_and_expired_invitation_is_refused(): void
    {
        $owner = User::factory()->create();
        $invitee = User::factory()->create();
        $org = $this->organization($owner);
        $invitation = app(OrganizationService::class)->invite($org, $owner, $invitee->email, OrganizationRole::Member);

        $this->postJson("/api/v1/invitations/{$invitation->id}/accept", [], $this->bearer($this->loginAs(User::factory()->create())))
            ->assertForbidden();

        $this->travel(8)->days();

        $this->postJson("/api/v1/invitations/{$invitation->id}/accept", [], $this->bearer($this->loginAs($invitee)))
            ->assertUnprocessable()->assertJsonPath('errors.invitation.0', 'Este convite expirou. Peça um novo convite.');
        $this->assertNull($org->membershipOf($invitee));

        // An expired invitation no longer blocks a new one
        app(OrganizationService::class)->invite($org, $owner, $invitee->email, OrganizationRole::Member);
        $this->assertSame(1, OrganizationInvitation::query()->where('status', 'pendente')->count());
    }

    public function test_invitee_declines_and_manager_cancels(): void
    {
        $owner = User::factory()->create();
        $first = User::factory()->create();
        $second = User::factory()->create();
        $org = $this->organization($owner);
        $service = app(OrganizationService::class);
        $declined = $service->invite($org, $owner, $first->email, OrganizationRole::Member);
        $canceled = $service->invite($org, $owner, $second->email, OrganizationRole::Member);

        $this->postJson("/api/v1/invitations/{$declined->id}/decline", [], $this->bearer($this->loginAs($first)))->assertNoContent();
        $ownerAuth = $this->bearer($this->loginAs($owner));
        $this->deleteJson("/api/v1/organizations/{$org->id}/invitations/{$canceled->id}", [], $ownerAuth)->assertNoContent();

        $this->getJson("/api/v1/organizations/{$org->id}/invitations", $ownerAuth)
            ->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/api/v1/organizations/{$org->id}/invitations?status=recusado", $ownerAuth)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $declined->id);
        $this->postJson("/api/v1/invitations/{$canceled->id}/accept", [], $this->bearer($this->loginAs($second)))->assertUnprocessable();
    }

    public function test_invitation_of_another_organization_is_404(): void
    {
        $owner = User::factory()->create();
        $org = $this->organization($owner);
        $other = $this->organization(User::factory()->create(), 'Outra');
        $invitation = app(OrganizationService::class)->invite($other, $other->creator, User::factory()->create()->email, OrganizationRole::Member);

        $this->deleteJson("/api/v1/organizations/{$org->id}/invitations/{$invitation->id}", [], $this->bearer($this->loginAs($owner)))
            ->assertNotFound();
    }

    // ---- roles and removal -------------------------------------------------

    public function test_only_owner_changes_roles(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $org = $this->organization($owner);
        $this->addMember($org, $admin, OrganizationRole::Admin);
        $this->addMember($org, $member, OrganizationRole::Member);

        $this->patchJson("/api/v1/organizations/{$org->id}/members/{$member->id}", ['role' => 'administrador'], $this->bearer($this->loginAs($admin)))
            ->assertForbidden();
        $this->patchJson("/api/v1/organizations/{$org->id}/members/{$member->id}", ['role' => 'administrador'], $this->bearer($this->loginAs($owner)))
            ->assertOk()->assertJsonPath('data.role', 'administrador');
        $this->patchJson("/api/v1/organizations/{$org->id}/members/{$owner->id}", ['role' => 'membro'], $this->bearer($this->loginAs($owner)))
            ->assertForbidden();

        $event = OutboxMessage::query()->sole();
        $this->assertSame(OrganizationService::EVENT_MEMBER_ROLE_CHANGED, $event->type);
        $this->assertSame(['administrador', 'membro'], [$event->payload['role'], $event->payload['previous_role']]);
    }

    public function test_removal_rules(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $otherAdmin = User::factory()->create();
        $member = User::factory()->create();
        $org = $this->organization($owner);
        $this->addMember($org, $admin, OrganizationRole::Admin);
        $this->addMember($org, $otherAdmin, OrganizationRole::Admin);
        $this->addMember($org, $member, OrganizationRole::Member);
        $adminAuth = $this->bearer($this->loginAs($admin));

        $this->deleteJson("/api/v1/organizations/{$org->id}/members/{$otherAdmin->id}", [], $adminAuth)->assertForbidden();
        $this->deleteJson("/api/v1/organizations/{$org->id}/members/{$owner->id}", [], $adminAuth)->assertForbidden();
        $this->deleteJson("/api/v1/organizations/{$org->id}/members/{$member->id}", [], $adminAuth)->assertNoContent();
        $this->deleteJson("/api/v1/organizations/{$org->id}/members/{$member->id}", [], $adminAuth)->assertNotFound();

        // History is kept for audit
        $ended = OrganizationMembership::query()->where('user_id', $member->id)->sole();
        $this->assertNotNull($ended->ended_at);
        $this->assertSame('removido', $ended->end_reason->value);
        $this->assertSame('removido', OutboxMessage::query()->sole()->payload['reason']);

        // Removed member loses access
        $this->getJson("/api/v1/organizations/{$org->id}", $this->bearer($this->loginAs($member)))->assertForbidden();
    }

    public function test_member_leaves_but_owner_must_transfer_first(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $org = $this->organization($owner);
        $this->addMember($org, $member, OrganizationRole::Member);

        $this->deleteJson("/api/v1/organizations/{$org->id}/members/{$member->id}", [], $this->bearer($this->loginAs($member)))->assertNoContent();
        $this->assertSame('saiu', OutboxMessage::query()->sole()->payload['reason']);

        $this->deleteJson("/api/v1/organizations/{$org->id}/members/{$owner->id}", [], $this->bearer($this->loginAs($owner)))
            ->assertUnprocessable()
            ->assertJsonPath('errors.user.0', 'O proprietário não pode sair: transfira a propriedade para outro membro antes.');
    }

    public function test_owner_transfers_ownership(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $org = $this->organization($owner);
        $this->addMember($org, $member, OrganizationRole::Member);
        $auth = $this->bearer($this->loginAs($owner));

        $this->postJson("/api/v1/organizations/{$org->id}/transfer-ownership", ['user_id' => User::factory()->create()->id], $auth)
            ->assertUnprocessable()->assertJsonPath('errors.user_id.0', 'Este usuário não faz parte da organização.');

        $this->postJson("/api/v1/organizations/{$org->id}/transfer-ownership", ['user_id' => $member->id], $auth)
            ->assertOk()->assertJsonPath('data.my_role', 'administrador');

        $this->assertSame(OrganizationRole::Owner, $org->roleOf($member));
        $this->assertSame(OrganizationRole::Admin, $org->roleOf($owner));
        $this->assertSame(2, OutboxMessage::query()->where('type', OrganizationService::EVENT_MEMBER_ROLE_CHANGED)->count());

        // The old owner can no longer transfer
        $this->postJson("/api/v1/organizations/{$org->id}/transfer-ownership", ['user_id' => $owner->id], $auth)->assertForbidden();
    }

    // ---- deactivation --------------------------------------------------------

    public function test_only_owner_deactivates_and_everything_ends(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $org = $this->organization($owner);
        $this->addMember($org, $admin, OrganizationRole::Admin);
        $pending = app(OrganizationService::class)->invite($org, $owner, User::factory()->create()->email, OrganizationRole::Member);
        OutboxMessage::query()->delete();

        $this->deleteJson("/api/v1/organizations/{$org->id}", [], $this->bearer($this->loginAs($admin)))->assertForbidden();
        $this->deleteJson("/api/v1/organizations/{$org->id}", [], $this->bearer($this->loginAs($owner)))->assertNoContent();

        $org->refresh();
        $this->assertSame('desativada', $org->status->value);
        $this->assertSame(0, $org->activeMemberships()->count());
        $this->assertSame(2, $org->memberships()->count(), 'histórico preservado');
        $this->assertSame('cancelado', $pending->refresh()->status->value);

        $events = OutboxMessage::query()->get();
        $this->assertCount(2, $events);
        $this->assertSame(['organizacao_desativada'], $events->pluck('payload.reason')->unique()->values()->all());

        $this->assertSame([], $this->claims($this->loginAs($owner))['orgs']);
        $this->getJson('/api/v1/organizations', $this->bearer($this->loginAs($owner)))->assertOk()->assertJsonCount(0, 'data');
    }

    // ---- internal contract (Commerce / Evidence) -----------------------------

    public function test_internal_membership_contract(): void
    {
        config(['identity.service_token' => 'token-de-servico-de-teste']);
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $outsider = User::factory()->create();
        $org = $this->organization($owner);
        $this->addMember($org, $admin, OrganizationRole::Admin);
        $url = fn (User $u) => "/api/v1/internal/organizations/{$org->id}/members/{$u->id}";
        $service = ['X-Service-Token' => 'token-de-servico-de-teste'];

        $this->getJson($url($admin))->assertUnauthorized();
        $this->getJson($url($admin), ['X-Service-Token' => 'errado'])->assertUnauthorized();
        $this->getJson($url($admin), $this->bearer($this->loginAs($admin)))->assertUnauthorized();

        $this->getJson($url($admin), $service)
            ->assertOk()
            ->assertExactJson(['data' => [
                'organization' => ['id' => $org->id, 'name' => $org->name, 'status' => 'ativa'],
                'user_id' => $admin->id,
                'role' => 'administrador',
                'user' => ['name' => $admin->name, 'email' => $admin->email],
            ]]);
        $this->getJson($url($outsider), $service)->assertNotFound()->assertJsonPath('message', 'Vínculo não encontrado.');

        $admin->forceFill(['status' => 'bloqueado'])->save();
        $this->getJson($url($admin), $service)->assertNotFound();

        app(OrganizationService::class)->deactivate($org);
        $this->getJson($url($owner), $service)->assertNotFound();
    }

    public function test_internal_api_is_off_without_token(): void
    {
        $owner = User::factory()->create();
        $org = $this->organization($owner);

        $this->getJson("/api/v1/internal/organizations/{$org->id}/members/{$owner->id}", ['X-Service-Token' => ''])
            ->assertUnauthorized();
    }
}
