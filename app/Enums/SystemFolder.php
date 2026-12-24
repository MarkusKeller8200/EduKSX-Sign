<?php

namespace App\Enums;

/** Ordner, die das Modul selbst braucht. */
enum SystemFolder: string
{
    use EnumValues;

    case ReceivedSignatures = 'received_signatures';

    public function label(): string
    {
        return match ($this) {
            self::ReceivedSignatures => 'Unterzeichnet erhalten',
        };
    }
}
