<?php

namespace App\Enums;

/**
 * Role of a user inside an organization (ADR-013). Combined with the global
 * profile (UserType) for authorization.
 */
enum OrganizationRole: string
{
    case Owner = 'proprietario';
    case Admin = 'administrador';
    case Member = 'membro';

    /** Roles that can be granted by invitation or role change (owner only by transfer). */
    public const ASSIGNABLE = ['administrador', 'membro'];

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Edit the organization, see and manage invitations and plain members. */
    public function isManager(): bool
    {
        return $this === self::Owner || $this === self::Admin;
    }

    /**
     * Owner manages everyone (except themself); an administrator manages only
     * plain members.
     */
    public function canManage(self $target): bool
    {
        return match ($this) {
            self::Owner => $target !== self::Owner,
            self::Admin => $target === self::Member,
            self::Member => false,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Proprietário',
            self::Admin => 'Administrador',
            self::Member => 'Membro',
        };
    }
}
