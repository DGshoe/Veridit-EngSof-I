<?php

namespace App\Enums;

/** An organization is never deleted: it is deactivated (history kept for audit). */
enum OrganizationStatus: string
{
    case Active = 'ativa';
    case Deactivated = 'desativada';
}
