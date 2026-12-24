<?php

namespace App\Enums;

/** Stand der Rückmeldung an ein Modul. */
enum CallbackStatus: string
{
    use EnumValues;

    case Pending = 'pending';
    case Delivered = 'delivered';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'ausstehend',
            self::Delivered => 'zugestellt',
            self::Failed => 'fehlgeschlagen',
        };
    }
}
