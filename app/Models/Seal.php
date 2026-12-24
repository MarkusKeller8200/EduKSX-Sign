<?php

namespace App\Models;

use App\Enums;
use Carbon\CarbonImmutable;

/**
 * Siegel der Organisation; unveränderlich.
 *
 * @property string|null $document_id
 * @property string $document_name
 * @property string $seal_holder
 * @property Enums\SealLevel $seal_level
 * @property Enums\Jurisdiction $jurisdiction
 * @property bool $is_visible
 * @property string $provider
 * @property bool $is_test
 * @property string|null $source_module
 * @property string $content_sha256
 * @property string $result_sha256
 * @property CarbonImmutable $sealed_at
 * @property string|null $sealed_by_id
 */
class Seal extends ImmutableSignModel
{
    protected $table = 'seals';

    protected function casts(): array
    {
        return [
            'seal_level' => Enums\SealLevel::class,
            'jurisdiction' => Enums\Jurisdiction::class,
            'is_visible' => 'boolean',
            'is_test' => 'boolean',
            'sealed_at' => 'immutable_datetime',
        ];
    }
}
