<?php

namespace App\Signature;

/** Unterzeichnende Person mit ihrem Feld: Seite ab 1, Lage in Punkt (1/72 Zoll) ab der Ecke oben links. Treiber rechnen in das System ihres Diensts um. */
final readonly class SigneeInput
{
    public function __construct(
        public string $email,
        public int $order,
        public int $page,
        public float $x,
        public float $y,
        public float $width,
        public float $height,
        public float $pageHeight,
    ) {}
}
