<?php

namespace App\Documents;

use App\Support\Refused;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use ZipArchive;

/**
 * Einfaches Bearbeiten von Word-Dateien (SGN-F-05): Absätze mit fett, kursiv, unterstrichen, Überschrift oder Text, dazu
 * neue Absätze am Schluss. Geändert wird nur, was die Person ändert; alles andere (Kopfzeile, Tabellen, Bilder, Felder)
 * bleibt unverändert in der Datei. Absätze mit Inhalten, die der Editor nicht kennt, sind nur lesbar.
 *
 * @phpstan-type Run array{text: string, bold: bool, italic: bool, underline: bool}
 * @phpstan-type Paragraph array{index: int|null, style: string, editable: bool, runs: list<Run>}
 */
final class DocxEditor
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    /** entpackte Grösse des Texts (Schutz vor «Zip-Bomben») */
    private const MAX_XML = 30_000_000;

    public const STYLES = ['text', 'heading1', 'heading2', 'heading3'];

    /** @return list<Paragraph> */
    public function read(string $path): array
    {
        [$document, $headings] = $this->open($path);
        $paragraphs = [];
        foreach ($this->paragraphs($document) as $index => $node) {
            $paragraphs[] = ['index' => $index, 'style' => $this->style($node, $headings), 'editable' => $this->isSimple($node), 'runs' => $this->runs($node)];
        }

        return $paragraphs;
    }

    /**
     * Änderungen in die Datei schreiben.
     *
     * @param  list<Paragraph>  $changes  nur geänderte und neue Absätze (index null = neu, am Schluss)
     */
    public function write(string $path, array $changes): void
    {
        [$document, $headings] = $this->open($path);
        $nodes = $this->paragraphs($document);
        foreach ($changes as $change) {
            $index = $change['index'];
            if ($index === null) {
                $node = $this->append($document);
            } else {
                $node = $nodes[$index] ?? throw new Refused('paragraph_missing', 'Der Text wurde inzwischen geändert. Bitte neu laden.');
                if (! $this->isSimple($node)) {
                    throw new Refused('paragraph_locked', 'Ein Absatz enthält Elemente, die sich hier nicht bearbeiten lassen.', 422);
                }
            }
            $this->fill($document, $node, $change, $headings);
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true || ! $zip->addFromString('word/document.xml', (string) $document->saveXML()) || ! $zip->close()) {
            throw new Refused('not_writable', 'Das Dokument lässt sich nicht speichern.', 422);
        }
    }

    /** @return array{0: DOMDocument, 1: array<string, string>} Dokument und Überschriften (Stil → Kennung in der Datei) */
    private function open(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new Refused('not_word', 'Die Datei ist kein lesbares Word-Dokument (.docx).', 422);
        }
        try {
            $document = $this->xml($zip, 'word/document.xml') ?? throw new Refused('not_word', 'Die Datei ist kein lesbares Word-Dokument (.docx).', 422);
            $headings = [];
            $styles = $this->xml($zip, 'word/styles.xml');
            foreach ($styles?->getElementsByTagNameNS(self::W, 'style') ?? [] as $style) {
                $name = $this->child($style, 'name')?->getAttributeNS(self::W, 'val') ?? '';
                if (preg_match('/^heading ([123])$/i', $name, $m) === 1) {
                    $headings['heading'.$m[1]] = $style->getAttributeNS(self::W, 'styleId');
                }
            }

            return [$document, $headings];
        } finally {
            $zip->close();
        }
    }

    private function xml(ZipArchive $zip, string $name): ?DOMDocument
    {
        $stat = $zip->statName($name);
        if ($stat === false || $stat['size'] > self::MAX_XML) {
            return null;
        }
        $xml = (string) $zip->getFromName($name);
        if (stripos($xml, '<!DOCTYPE') !== false) {
            return null;   // Word schreibt nie eine DTD; Schutz vor externen Entitäten
        }
        $document = new DOMDocument;
        $document->preserveWhiteSpace = true;

        return @$document->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT) ? $document : null;
    }

    /** @return list<DOMElement> */
    private function paragraphs(DOMDocument $document): array
    {
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('w', self::W);
        $found = [];
        // Absätze im Text und in Tabellen, ohne Textfelder und Grafiken
        foreach ($xpath->query('/w:document/w:body//w:p[not(ancestor::w:p)]') ?: [] as $node) {
            if ($node instanceof DOMElement) {
                $found[] = $node;
            }
        }

        return $found;
    }

    private function isSimple(DOMElement $paragraph): bool
    {
        foreach ($paragraph->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }
            if (in_array($child->localName, ['pPr', 'proofErr', 'bookmarkStart', 'bookmarkEnd'], true)) {
                continue;
            }
            if ($child->localName !== 'r') {
                return false;
            }
            foreach ($child->childNodes as $part) {
                if ($part instanceof DOMElement && ! in_array($part->localName, ['rPr', 't', 'tab', 'br', 'lastRenderedPageBreak'], true)) {
                    return false;
                }
                if ($part instanceof DOMElement && $part->localName === 'br' && $part->hasAttributeNS(self::W, 'type')) {
                    return false;   // Seitenumbruch nicht verlieren
                }
            }
        }

        return true;
    }

    /** @return list<Run> */
    private function runs(DOMElement $paragraph): array
    {
        $runs = [];
        foreach ($paragraph->getElementsByTagNameNS(self::W, 'r') as $run) {
            $text = '';
            foreach ($run->childNodes as $part) {
                $text .= match ($part->localName) {
                    't' => $part->textContent, 'tab' => "\t", 'br' => "\n", default => '',
                };
            }
            if ($text === '') {
                continue;
            }
            $properties = $this->child($run, 'rPr');
            $next = ['text' => $text, 'bold' => $this->isOn($properties, 'b'), 'italic' => $this->isOn($properties, 'i'), 'underline' => $this->isOn($properties, 'u')];
            $last = array_key_last($runs);
            if ($last !== null && [$runs[$last]['bold'], $runs[$last]['italic'], $runs[$last]['underline']] === [$next['bold'], $next['italic'], $next['underline']]) {
                $runs[$last]['text'] .= $text;
            } else {
                $runs[] = $next;
            }
        }

        return $runs;
    }

    private function isOn(?DOMElement $properties, string $name): bool
    {
        $node = $properties !== null ? $this->child($properties, $name) : null;

        return $node !== null && ! in_array($node->getAttributeNS(self::W, 'val'), ['0', 'false', 'none', 'off'], true);
    }

    /** @param  array<string, string>  $headings */
    private function style(DOMElement $paragraph, array $headings): string
    {
        $properties = $this->child($paragraph, 'pPr');
        $id = $properties !== null ? $this->child($properties, 'pStyle')?->getAttributeNS(self::W, 'val') : null;
        $style = $id !== null ? array_search($id, $headings, true) : false;

        return $style === false ? 'text' : $style;
    }

    private function append(DOMDocument $document): DOMElement
    {
        $body = $document->getElementsByTagNameNS(self::W, 'body')->item(0) ?? throw new Refused('not_word', 'Das Dokument hat keinen Text.', 422);
        $paragraph = $document->createElementNS(self::W, 'w:p');
        // die Angaben zum Abschnitt (sectPr) bleiben das letzte Element
        $last = $body->lastChild;
        while ($last !== null && ! $last instanceof DOMElement) {
            $last = $last->previousSibling;
        }
        $body->insertBefore($paragraph, $last instanceof DOMElement && $last->localName === 'sectPr' ? $last : null);

        return $paragraph;
    }

    /**
     * @param  Paragraph  $change
     * @param  array<string, string>  $headings
     */
    private function fill(DOMDocument $document, DOMElement $paragraph, array $change, array $headings): void
    {
        if ($this->style($paragraph, $headings) !== $change['style']) {
            $this->setStyle($document, $paragraph, $change['style'], $headings);
        }
        // Schrift und Grösse des ersten Textteils behalten
        $base = null;
        foreach (iterator_to_array($paragraph->childNodes) as $child) {
            if ($child instanceof DOMElement && $child->localName === 'r') {
                $base ??= $this->child($child, 'rPr')?->cloneNode(true);
                $paragraph->removeChild($child);
            }
        }
        foreach ($change['runs'] as $run) {
            if ($run['text'] === '') {
                continue;
            }
            $node = $document->createElementNS(self::W, 'w:r');
            $properties = $base instanceof DOMElement ? $base->cloneNode(true) : $document->createElementNS(self::W, 'w:rPr');
            if ($properties instanceof DOMElement) {
                $this->toggle($document, $properties, $run);
                if ($properties->hasChildNodes()) {
                    $node->appendChild($properties);
                }
            }
            foreach (preg_split('/([\t\n])/', $run['text'], -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                if ($part === "\t" || $part === "\n") {
                    $node->appendChild($document->createElementNS(self::W, $part === "\t" ? 'w:tab' : 'w:br'));

                    continue;
                }
                $text = $document->createElementNS(self::W, 'w:t');
                $text->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
                // Zeichen, die XML nicht kennt, würden die Datei unlesbar machen
                $text->appendChild($document->createTextNode((string) preg_replace('/[^\x{9}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $part)));
                $node->appendChild($text);
            }
            $paragraph->appendChild($node);
        }
    }

    /** @param  Run  $run */
    private function toggle(DOMDocument $document, DOMElement $properties, array $run): void
    {
        foreach (['b' => $run['bold'], 'bCs' => $run['bold'], 'i' => $run['italic'], 'iCs' => $run['italic'], 'u' => $run['underline']] as $name => $on) {
            $old = $this->child($properties, $name);
            if ($old !== null) {
                $properties->removeChild($old);
            }
            if ($on) {
                $node = $document->createElementNS(self::W, 'w:'.$name);
                if ($name === 'u') {
                    $node->setAttributeNS(self::W, 'w:val', 'single');
                }
                $properties->insertBefore($node, $this->position($properties, $name));
            }
        }
    }

    /** Reihenfolge in w:rPr ist vorgeschrieben: rStyle, rFonts, b, bCs, i, iCs, …, u, … */
    private function position(DOMElement $properties, string $name): ?DOMNode
    {
        $order = ['rStyle', 'rFonts', 'b', 'bCs', 'i', 'iCs', 'caps', 'smallCaps', 'strike', 'dstrike', 'outline', 'shadow', 'emboss', 'imprint', 'noProof',
            'snapToGrid', 'vanish', 'webHidden', 'color', 'spacing', 'w', 'kern', 'position', 'sz', 'szCs', 'highlight', 'u'];
        $rank = array_search($name, $order, true);
        foreach ($properties->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $other = array_search($child->localName, $order, true);
                if ($other === false || $other > $rank) {
                    return $child;
                }
            }
        }

        return null;
    }

    /** @param  array<string, string>  $headings */
    private function setStyle(DOMDocument $document, DOMElement $paragraph, string $style, array $headings): void
    {
        $properties = $this->child($paragraph, 'pPr');
        if ($properties === null) {
            $properties = $document->createElementNS(self::W, 'w:pPr');
            $paragraph->insertBefore($properties, $paragraph->firstChild);
        }
        $old = $this->child($properties, 'pStyle');
        if ($old !== null) {
            $properties->removeChild($old);
        }
        if ($style !== 'text') {
            $id = $headings[$style] ?? throw new Refused('style_missing', 'Diese Überschrift gibt es in der Vorlage des Dokuments nicht.', 422);
            $node = $document->createElementNS(self::W, 'w:pStyle');
            $node->setAttributeNS(self::W, 'w:val', $id);
            $properties->insertBefore($node, $properties->firstChild);
        }
    }

    private function child(DOMElement $parent, string $name): ?DOMElement
    {
        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === $name && $child->namespaceURI === self::W) {
                return $child;
            }
        }

        return null;
    }

    /** @return list<string> Überschriften, die die Vorlage des Dokuments kennt */
    public function availableStyles(string $path): array
    {
        return ['text', ...array_values(array_intersect(self::STYLES, array_keys($this->open($path)[1])))];
    }
}
