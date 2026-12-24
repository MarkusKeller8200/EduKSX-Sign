<?php

namespace App\Enums;

/** Rechtsraum. */
enum Jurisdiction: string
{
    use EnumValues;

    case Zertes = 'zertes';
    case Eidas = 'eidas';

    public function label(): string
    {
        return match ($this) {
            self::Zertes => 'Schweiz (ZertES)',
            self::Eidas => 'EU (eIDAS)',
        };
    }
}
