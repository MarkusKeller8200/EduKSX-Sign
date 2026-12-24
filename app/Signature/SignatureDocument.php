<?php

namespace App\Signature;

use App\Enums\Jurisdiction;
use App\Enums\SignatureLevel;

/** Auftrag an den Signaturdienst: neutraler Titel und zufällige Referenz, ohne Dateinamen und Personennamen. */
final readonly class SignatureDocument
{
    /** @param  list<SigneeInput>  $signees */
    public function __construct(
        public string $title,
        public string $reference,
        public string $pdf,
        public SignatureLevel $level,
        public Jurisdiction $jurisdiction,
        public array $signees,
        public ?string $webhookUrl = null,
    ) {}
}
