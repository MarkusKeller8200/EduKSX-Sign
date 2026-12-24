<?php

namespace App\Enums;

/** Signaturstufe. */
enum SignatureLevel: string
{
    use EnumValues;

    case Simple = 'simple';
    case Advanced = 'advanced';
    case Qualified = 'qualified';

    public function label(): string
    {
        return match ($this) {
            self::Simple => 'einfach (SES)',
            self::Advanced => 'fortgeschritten (FES)',
            self::Qualified => 'qualifiziert (QES)',
        };
    }
}
