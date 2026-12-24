<?php

namespace App\Sync;

use Carbon\CarbonImmutable;

/** Objekt in der Cloud: Kennung bleibt beim Umbenennen gleich, etag wechselt mit dem Inhalt. Pfad ab dem Zielordner. */
final readonly class CloudItem
{
    public function __construct(
        public string $id,
        public string $path,
        public bool $isFolder,
        public string $etag,
        public CarbonImmutable $modifiedAt,
    ) {}
}
