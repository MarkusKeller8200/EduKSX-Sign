<?php

namespace App\Signature;

/** Selbstauskunft des Diensts ohne Geheimnisse: Zugang zu DeepSign eingetragen und gültig, senden und löschen erlaubt? */
final readonly class ServiceState
{
    public function __construct(
        public string $version,
        public bool $configured,
        public bool $signedIn,
        public bool $canWrite,
        public bool $canDelete,
        public bool $hasWebhookSecret,
    ) {}
}
