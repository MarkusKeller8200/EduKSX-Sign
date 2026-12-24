<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Befristeter Lesezugriff auf eine fremde Ablage mit Begründung (SGN-NF-03).
 *
 * @property string $owner_id
 * @property string $grantee_id
 * @property string $grantee_name
 * @property string $reason
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $ended_at
 * @property-read User $owner
 */
class StorageAccessGrant extends SignModel
{
    protected $table = 'storage_access_grants';

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function isActive(): bool
    {
        return $this->ended_at === null && $this->expires_at->isFuture();
    }
}
