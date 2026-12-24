<?php

namespace App\Enums;

/** Herkunft einer Version. */
enum VersionOrigin: string
{
    use EnumValues;

    case Upload = 'upload';
    case Edit = 'edit';
    case Conversion = 'conversion';
    case Signature = 'signature';
    case Seal = 'seal';
    case Cloud = 'cloud';
    case Module = 'module';
    case Copy = 'copy';
    case Restore = 'restore';

    public function label(): string
    {
        return match ($this) {
            self::Upload => 'hochgeladen',
            self::Edit => 'bearbeitet',
            self::Conversion => 'umgewandelt',
            self::Signature => 'signiert',
            self::Seal => 'versiegelt',
            self::Cloud => 'aus der Cloud-Ablage',
            self::Module => 'aus einem Modul',
            self::Copy => 'kopiert',
            self::Restore => 'wiederhergestellt',
        };
    }
}
