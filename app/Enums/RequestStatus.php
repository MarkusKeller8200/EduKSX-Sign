<?php

namespace App\Enums;

/** Stand einer Signaturanfrage im Eingang. */
enum RequestStatus: string
{
    use EnumValues;

    case Open = 'open';
    case Signed = 'signed';
    case Approved = 'approved';
    case Declined = 'declined';
    case Expired = 'expired';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'offen',
            self::Signed => 'unterschrieben',
            self::Approved => 'genehmigt',
            self::Declined => 'abgelehnt',
            self::Expired => 'abgelaufen',
            self::Withdrawn => 'zurückgezogen',
        };
    }
}
