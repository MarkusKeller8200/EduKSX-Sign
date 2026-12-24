<?php

namespace App\Models;

use App\Enums;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Anfrage im Eingang «Zu unterschreiben».
 *
 * @property string $user_id
 * @property string $signature_process_id
 * @property string $participant_id
 * @property Enums\RequestStatus $status
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable|null $viewed_at
 * @property string|null $code_hash
 * @property CarbonImmutable|null $code_expires_at
 * @property int $code_attempts
 * @property-read SignatureProcess $process
 * @property-read SignatureProcessParticipant $participant
 */
class SignatureRequest extends SignModel
{
    protected $table = 'signature_requests';

    protected function casts(): array
    {
        return [
            'status' => Enums\RequestStatus::class,
            'received_at' => 'immutable_datetime',
            'viewed_at' => 'immutable_datetime',
            'code_expires_at' => 'immutable_datetime',
            'code_attempts' => 'integer',
        ];
    }

    /** @return BelongsTo<SignatureProcess, $this> */
    public function process(): BelongsTo
    {
        return $this->belongsTo(SignatureProcess::class, 'signature_process_id');
    }

    /** @return BelongsTo<SignatureProcessParticipant, $this> */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(SignatureProcessParticipant::class, 'participant_id');
    }
}
