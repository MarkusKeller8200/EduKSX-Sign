<?php

namespace App\Models;

use App\Enums;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Einstellungen des Abgleichs einer Person.
 *
 * @property string $user_id
 * @property bool $is_active
 * @property string $target_path
 * @property Enums\SyncDirection $direction
 * @property int $interval_minutes
 * @property Enums\ConflictRule $conflict_rule
 * @property CarbonImmutable|null $last_synced_at
 * @property-read User $user
 */
class SyncSetting extends SignModel
{
    protected $table = 'sync_settings';

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'direction' => Enums\SyncDirection::class,
            'conflict_rule' => Enums\ConflictRule::class,
            'interval_minutes' => 'integer',
            'last_synced_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
