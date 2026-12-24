<?php

namespace App\Enums;

/** Richtung des Abgleichs. */
enum SyncDirection: string
{
    use EnumValues;

    case Both = 'both';
    case Upload = 'upload';
    case Download = 'download';

    public function label(): string
    {
        return match ($this) {
            self::Both => 'beide Richtungen',
            self::Upload => 'nur hochladen',
            self::Download => 'nur herunterladen',
        };
    }
}
