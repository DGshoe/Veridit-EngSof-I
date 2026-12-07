<?php

namespace App\Enums;

/** Stored status of an invitation. "expirado" is computed (pending past expires_at). */
enum InvitationStatus: string
{
    case Pending = 'pendente';
    case Accepted = 'aceito';
    case Declined = 'recusado';
    case Canceled = 'cancelado';
    case Expired = 'expirado';
}
