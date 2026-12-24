<?php

namespace App\Enums;

/** Reihenfolge der Unterschriften. */
enum SigningOrder: string
{
    use EnumValues;

    case Sequential = 'sequential';
    case Parallel = 'parallel';

    public function label(): string
    {
        return match ($this) {
            self::Sequential => 'nacheinander',
            self::Parallel => 'gleichzeitig',
        };
    }
}
