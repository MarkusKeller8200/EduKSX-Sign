<?php

namespace App\Enums;

/** Rolle im Modul (Konzept «Rechte»). */
enum Role: string
{
    use EnumValues;

    case Staff = 'staff';
    case SealOfficer = 'seal_officer';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Staff => 'Mitarbeitende',
            self::SealOfficer => 'Siegelberechtigte',
            self::Admin => 'Administration',
        };
    }
}
