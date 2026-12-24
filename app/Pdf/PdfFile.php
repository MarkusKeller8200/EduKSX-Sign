<?php

namespace App\Pdf;

/** Eckdaten eines PDF. Seitengrössen in Punkt, so wie die Seite angezeigt wird (nach der Drehung). */
final readonly class PdfFile
{
    /** @param  list<array{width: float, height: float}>  $pages */
    public function __construct(
        public array $pages,
        public bool $encrypted,
        public bool $hasSignatures,
        public ?string $pdfaLevel,
    ) {}

    public function pageCount(): int
    {
        return count($this->pages);
    }
}
