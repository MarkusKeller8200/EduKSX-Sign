<?php

namespace App\Models;

use App\Enums;

/**
 * Persönliche Vorgaben für den Assistenten.
 *
 * @property string $user_id
 * @property Enums\SignatureLevel $signature_level
 * @property Enums\Jurisdiction $jurisdiction
 */
class SigningPreference extends SignModel
{
    protected $table = 'signing_preferences';

    protected function casts(): array
    {
        return [
            'signature_level' => Enums\SignatureLevel::class,
            'jurisdiction' => Enums\Jurisdiction::class,
        ];
    }
}
