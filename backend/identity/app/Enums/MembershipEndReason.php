<?php

namespace App\Enums;

/** Why a membership ended (kept for audit, sent in the "member_removed" event). */
enum MembershipEndReason: string
{
    case Removed = 'removido';
    case Left = 'saiu';
    case OrganizationDeactivated = 'organizacao_desativada';
}
