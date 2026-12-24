<?php

namespace App\Enums;

/** Stand einer beteiligten Person. */
enum ParticipantStatus: string
{
    use EnumValues;

    case Open = 'open';
    case Notified = 'notified';
    case Signed = 'signed';
    case Approved = 'approved';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'offen',
            self::Notified => 'benachrichtigt',
            self::Signed => 'unterschrieben',
            self::Approved => 'genehmigt',
            self::Declined => 'abgelehnt',
        };
    }
}
