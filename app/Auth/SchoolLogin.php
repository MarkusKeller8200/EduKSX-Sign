<?php

namespace App\Auth;

use EduKSX\Core\Federation\Federation;

/** Angaben zum eingerichteten Schulkonto für Anmeldeseite, Konto und Administration. */
final class SchoolLogin
{
    /** Schlüssel des Anbieters in config/eduksx.php */
    public const PROVIDER = 'schule';

    /** @return array{label: string, url: string}|null null = nicht eingerichtet */
    public static function button(): ?array
    {
        $provider = Federation::enabled() ? Federation::provider(self::PROVIDER) : null;

        return $provider === null ? null : ['label' => $provider->label ?? 'Schulkonto', 'url' => route('eduksx.federation.redirect', ['provider' => $provider->key], false)];
    }
}
