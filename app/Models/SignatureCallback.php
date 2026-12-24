<?php

namespace App\Models;

use App\Enums;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rückmeldung an ein Modul, zugestellt mit Wiederholung (SGN-NF-06).
 *
 * @property string $signature_process_id
 * @property string $event_type
 * @property string $body
 * @property Enums\CallbackStatus $status
 * @property int $attempts
 * @property CarbonImmutable|null $next_attempt_at
 * @property int|null $last_status_code
 * @property CarbonImmutable|null $delivered_at
 * @property-read SignatureProcess $process
 */
class SignatureCallback extends SignModel
{
    protected $table = 'signature_callbacks';

    protected function casts(): array
    {
        return [
            'status' => Enums\CallbackStatus::class,
            'attempts' => 'integer',
            'next_attempt_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'last_status_code' => 'integer',
        ];
    }

    /** @return BelongsTo<SignatureProcess, $this> */
    public function process(): BelongsTo
    {
        return $this->belongsTo(SignatureProcess::class, 'signature_process_id');
    }
}
