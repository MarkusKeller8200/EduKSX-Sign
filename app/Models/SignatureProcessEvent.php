<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Protokoll: nur anfügen, nie ändern (DB-Standard A7).
 *
 * @property int $id
 * @property string $event_id
 * @property string $organization_id
 * @property CarbonImmutable $occurred_at
 * @property string $signature_process_id
 * @property string $event_type
 * @property string|null $actor_id
 * @property string $text
 */
class SignatureProcessEvent extends Model
{
    use BelongsToOrganization;

    protected $table = 'signature_process_events';

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime'];
    }
}
