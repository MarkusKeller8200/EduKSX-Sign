<?php

namespace App\Enums;

/** Zustand eines Dokuments (Konzept Abschnitt 2). */
enum DocumentStatus: string
{
    use EnumValues;

    case Editable = 'editable';
    case InSigning = 'in_signing';
    case Signed = 'signed';
    case Sealed = 'sealed';

    public function label(): string
    {
        return match ($this) {
            self::Editable => 'bearbeitbar',
            self::InSigning => 'in Signatur',
            self::Signed => 'signiert',
            self::Sealed => 'versiegelt',
        };
    }
}
