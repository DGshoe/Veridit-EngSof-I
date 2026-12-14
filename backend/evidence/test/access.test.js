
import test from "node:test";
import assert from "node:assert/strict";
import {
    AccessDeniedError,
    assertScopeChange,
    canChangeScope,
    canView,
    isManager
} from "../src/modules/registry/access.js";

const ORG = "11111111-1111-4111-8111-111111111111";
const OTHER_ORG = "22222222-2222-4222-8222-222222222222";
const OWNER = "aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa";
const MEMBER = "bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb";

const personal = { userId: OWNER, organizationId: null };
const shared = { userId: OWNER, organizationId: ORG };
const as = (role, organizationId = ORG) => ({ organizationId, organizationName: "Souza & Lima", role });

test("creator always sees the record", () => {
    assert.equal(canView(personal, OWNER, null), true);
    assert.equal(canView(shared, OWNER, null), true);
});

test("active member sees records shared with the organization", () => {
    assert.equal(canView(shared, MEMBER, as("membro")), true);
});

test("nobody else sees a personal record, even a member of the creator's organization", () => {
    assert.equal(canView(personal, MEMBER, as("administrador")), false);
});

test("former member or member of another organization does not see it", () => {
    assert.equal(canView(shared, MEMBER, null), false);
    assert.equal(canView(shared, MEMBER, as("proprietario", OTHER_ORG)), false);
});

test("manager roles", () => {
    assert.equal(isManager(as("proprietario")), true);
    assert.equal(isManager(as("administrador")), true);
    assert.equal(isManager(as("membro")), false);
    assert.equal(isManager(null), false);
});

test("creator and organization managers change the sharing; plain members do not", () => {
    assert.equal(canChangeScope(personal, OWNER, null), true);
    assert.equal(canChangeScope(shared, MEMBER, as("administrador")), true);
    assert.equal(canChangeScope(shared, MEMBER, as("proprietario")), true);
    assert.equal(canChangeScope(shared, MEMBER, as("membro")), false);
});

test("sharing requires being an active member of the target organization", () => {
    assert.doesNotThrow(() => assertScopeChange(personal, OWNER, null, ORG, as("membro")));
    assert.throws(() => assertScopeChange(personal, OWNER, null, ORG, null), AccessDeniedError);
    assert.throws(() => assertScopeChange(personal, OWNER, null, ORG, as("membro", OTHER_ORG)), /não é membro ativo/);
});

test("making it personal again: creator or manager; a plain member is refused", () => {
    assert.doesNotThrow(() => assertScopeChange(shared, OWNER, null, null, null));
    assert.doesNotThrow(() => assertScopeChange(shared, MEMBER, as("administrador"), null, null));
    assert.throws(() => assertScopeChange(shared, MEMBER, as("membro"), null, null), /Só quem criou o registro/);
});
