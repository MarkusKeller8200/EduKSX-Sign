<?php

namespace App\Documents;

use App\Enums\DocumentType;
use finfo;
use ZipArchive;

/** Typ einer Datei aus dem Inhalt, nicht aus der Endung oder der Angabe des Browsers. */
final readonly class FileInfo
{
    private const WORD = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    private const EXCEL = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function __construct(public DocumentType $type, public string $mime) {}

    public static function detect(string $path, string $name): self
    {
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (file_get_contents($path, false, null, 0, 5) === '%PDF-') {
            return new self(DocumentType::Pdf, 'application/pdf');
        }
        if (in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true)) {
            return new self(DocumentType::Image, $mime);
        }
        if (in_array($mime, ['application/zip', 'application/octet-stream', self::WORD, self::EXCEL], true) && in_array($extension, ['docx', 'xlsx'], true)) {
            $office = self::office($path);
            if ($office !== null) {
                return $office;
            }
        }
        // ältere Formate (OLE) und OpenDocument: Anzeige über die Umwandlung
        if (in_array($extension, ['doc', 'odt', 'rtf'], true) && in_array($mime, ['application/msword', 'application/CDFV2', 'application/x-ole-storage', 'application/vnd.oasis.opendocument.text', 'text/rtf', 'application/rtf'], true)) {
            return new self(DocumentType::Word, $mime);
        }
        if (in_array($extension, ['xls', 'ods'], true) && in_array($mime, ['application/vnd.ms-excel', 'application/CDFV2', 'application/x-ole-storage', 'application/vnd.oasis.opendocument.spreadsheet'], true)) {
            return new self(DocumentType::Excel, $mime);
        }
        if (in_array($extension, ['txt', 'md', 'csv', 'log'], true) && (str_starts_with($mime, 'text/') || $mime === 'application/x-empty')) {
            return new self(DocumentType::Text, 'text/plain');
        }

        return new self(DocumentType::Other, preg_match('#^[a-z0-9.+-]+/[a-z0-9.+-]+$#i', $mime) === 1 ? $mime : 'application/octet-stream');
    }

    private static function office(string $path): ?self
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return null;
        }
        try {
            return match (true) {
                $zip->locateName('word/document.xml') !== false => new self(DocumentType::Word, self::WORD),
                $zip->locateName('xl/workbook.xml') !== false => new self(DocumentType::Excel, self::EXCEL),
                default => null,
            };
        } finally {
            $zip->close();
        }
    }
}
