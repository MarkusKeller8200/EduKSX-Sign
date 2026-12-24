<?php

namespace App\Enums;

/** Regel, wenn beide Seiten geändert sind. */
enum ConflictRule: string
{
    use EnumValues;

    case KeepBoth = 'keep_both';
    case Local = 'local';
    case Cloud = 'cloud';
    case Newer = 'newer';

    public function label(): string
    {
        return match ($this) {
            self::KeepBoth => 'beide behalten',
            self::Local => 'EduKSX-Sign gewinnt',
            self::Cloud => 'Cloud-Ablage gewinnt',
            self::Newer => 'neuere Fassung gewinnt',
        };
    }
}
