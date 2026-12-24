<?php

namespace App\Enums;

/** Stufe eines Siegels. */
enum SealLevel: string
{
    use EnumValues;

    case Advanced = 'advanced';
    case Qualified = 'qualified';

    public function label(): string
    {
        return match ($this) {
            self::Advanced => 'fortgeschritten',
            self::Qualified => 'qualifiziert',
        };
    }
}
