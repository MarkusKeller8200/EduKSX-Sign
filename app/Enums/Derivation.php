<?php

namespace App\Enums;

/** Woraus ein Dokument entstanden ist. */
enum Derivation: string
{
    use EnumValues;

    case Pdfa = 'pdfa';
    case Signed = 'signed';
    case Sealed = 'sealed';
    case Copy = 'copy';
    case Received = 'received';

    public function label(): string
    {
        return match ($this) {
            self::Pdfa => 'PDF/A-Umwandlung',
            self::Signed => 'signiert',
            self::Sealed => 'versiegelt',
            self::Copy => 'Kopie',
            self::Received => 'erhaltene Unterschrift',
        };
    }
}
