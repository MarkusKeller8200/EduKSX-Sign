<?php

namespace App\Models;

use App\Enums;
use Carbon\CarbonImmutable;

/**
 * Nachweis einer Unterschrift; unveränderlich.
 *
 * @property string $signature_process_id
 * @property string $participant_id
 * @property string $signer_name
 * @property Enums\SignatureLevel $signature_level
 * @property Enums\Jurisdiction $jurisdiction
 * @property string $provider
 * @property bool $is_test
 * @property CarbonImmutable $signed_at
 * @property string $content_sha256
 */
class Signature extends ImmutableSignModel
{
    protected $table = 'signatures';

    protected function casts(): array
    {
        return [
            'signature_level' => Enums\SignatureLevel::class,
            'jurisdiction' => Enums\Jurisdiction::class,
            'is_test' => 'boolean',
            'signed_at' => 'immutable_datetime',
        ];
    }
}
