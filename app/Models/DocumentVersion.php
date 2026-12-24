<?php

namespace App\Models;

use App\Enums;

/**
 * Version des Dateiinhalts; unveränderlich.
 *
 * @property string $user_id
 * @property string $document_id
 * @property int $version_number
 * @property string $storage_key
 * @property string $sha256
 * @property int $size_bytes
 * @property string $mime_type
 * @property int|null $page_count
 * @property string|null $pdfa_level
 * @property Enums\VersionOrigin $origin
 */
class DocumentVersion extends ImmutableSignModel
{
    protected $table = 'document_versions';

    protected function casts(): array
    {
        return [
            'origin' => Enums\VersionOrigin::class,
            'version_number' => 'integer',
            'size_bytes' => 'integer',
            'page_count' => 'integer',
        ];
    }
}
