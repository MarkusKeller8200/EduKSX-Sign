<?php

namespace App\Models;

use App\Enums;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Dokument der persönlichen Ablage; der Inhalt steht in den Versionen.
 *
 * @property string $user_id
 * @property string|null $folder_id
 * @property string $name
 * @property Enums\DocumentType $document_type
 * @property string $mime_type
 * @property int $size_bytes
 * @property Enums\DocumentStatus $status
 * @property string|null $derived_from_id
 * @property Enums\Derivation|null $derivation
 * @property Enums\SyncStatus $sync_status
 * @property int $current_version
 * @property CarbonImmutable $content_changed_at
 * @property-read Collection<int, DocumentVersion> $versions
 * @property-read Collection<int, DocumentAnnotation> $annotations
 * @property-read Folder|null $folder
 * @property-read User $user
 */
class Document extends SignModel
{
    protected $table = 'documents';

    protected function casts(): array
    {
        return [
            'document_type' => Enums\DocumentType::class,
            'status' => Enums\DocumentStatus::class,
            'derivation' => Enums\Derivation::class,
            'sync_status' => Enums\SyncStatus::class,
            'content_changed_at' => 'immutable_datetime',
            'size_bytes' => 'integer',
            'current_version' => 'integer',
        ];
    }

    /** @return HasMany<DocumentVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class);
    }

    /** @return HasMany<DocumentAnnotation, $this> */
    public function annotations(): HasMany
    {
        return $this->hasMany(DocumentAnnotation::class);
    }

    /** @return BelongsTo<Folder, $this> */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function currentVersion(): DocumentVersion
    {
        return $this->versions()->where('version_number', $this->current_version)->firstOrFail();
    }

    /** Gesperrt: in Signatur, signiert oder versiegelt (SGN-F-11, SGN-F-16). */
    public function isLocked(): bool
    {
        return $this->status !== Enums\DocumentStatus::Editable;
    }
}
