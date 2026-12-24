<?php

namespace App\Pdf;

/** Ein Element, das fest ins PDF kommt. Lage in Prozent der angezeigten Seite, Ursprung oben links. */
final readonly class Mark
{
    public const TEXT = 'text';

    public const COMMENT = 'comment';

    public const CHECK = 'check';

    /** Kästchen; angekreuzt, wenn `text` nicht leer ist */
    public const BOX = 'box';

    /** gezeichnete oder geschriebene Unterschrift, Inhalt nach `Handwriting` */
    public const SIGNATURE = 'signature';

    /** weisse Fläche, z. B. über einem Platzhalter */
    public const COVER = 'cover';

    /** Rahmen mit Titel und Zeilen: Unterschrift oder Siegel */
    public const STAMP = 'stamp';

    /** @param  list<string>  $lines */
    public function __construct(
        public string $kind,
        public int $page,
        public float $x,
        public float $y,
        public float $width,
        public float $height,
        public string $text = '',
        public array $lines = [],
    ) {}
}
