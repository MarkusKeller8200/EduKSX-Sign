<?php

namespace App\Models;

use App\Enums;
use Carbon\CarbonImmutable;

/**
 * Zuordnung eines lokalen Objekts zum Objekt in der Cloud-Ablage.
 *
 * @property string $user_id
 * @property string|null $folder_id
 * @property string|null $document_id
 * @property string $cloud_item_id
 * @property string|null $cloud_etag
 * @property string $cloud_path
 * @property int|null $local_version
 * @property Enums\SyncStatus $status
 * @property CarbonImmutable|null $synced_at
 */
class SyncItem extends SignModel
{
    protected $table = 'sync_items';

    protected function casts(): array
    {
        return [
            'status' => Enums\SyncStatus::class,
            'local_version' => 'integer',
            'synced_at' => 'immutable_datetime',
        ];
    }
}
