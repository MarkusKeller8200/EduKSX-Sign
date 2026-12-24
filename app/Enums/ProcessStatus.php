<?php

namespace App\Enums;

/** Stand eines Signaturprozesses. */
enum ProcessStatus: string
{
    use EnumValues;

    case Draft = 'draft';
    case Running = 'running';
    case Completed = 'completed';
    case Declined = 'declined';
    case Withdrawn = 'withdrawn';
    case Expired = 'expired';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Entwurf',
            self::Running => 'laufend',
            self::Completed => 'abgeschlossen',
            self::Declined => 'abgelehnt',
            self::Withdrawn => 'zurückgezogen',
            self::Expired => 'abgelaufen',
            self::Failed => 'fehlgeschlagen',
        };
    }
}
