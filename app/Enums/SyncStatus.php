<?php

namespace App\Enums;

/** Stand eines Objekts im Abgleich mit der Cloud-Ablage. */
enum SyncStatus: string
{
    use EnumValues;

    case Ok = 'ok';
    case Pending = 'pending';
    case Conflict = 'conflict';
    case Failed = 'failed';
    case Excluded = 'excluded';

    public function label(): string
    {
        return match ($this) {
            self::Ok => 'abgeglichen',
            self::Pending => 'ausstehend',
            self::Conflict => 'Konflikt',
            self::Failed => 'Fehler',
            self::Excluded => 'ausgeschlossen',
        };
    }
}
