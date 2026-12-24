<?php

namespace App\Signature;

/**
 * Austauschbare Anbindung an einen Signaturdienst (SGN-NF-01). Heute Deepsign über EduKSX-Connectors (Vertrag
 * `apis/deepsign`, SG4). Der Testdienst unterschreibt direkt in EduKSX-Sign und braucht diese Schnittstelle nicht.
 *
 * Regeln für alle Treiber: keine E-Mail-Adressen, Inhalte, Schlüssel oder Rohantworten in Meldungen oder Ausnahmen;
 * Fehler nur als feste Codes (SignatureException).
 */
interface SignatureService
{
    /** Grösste Datei, die der Dienst annimmt. */
    public const MAX_BYTES = 40 * 1024 * 1024;

    /** Schlüssel des Treibers für signature_processes.provider. */
    public function provider(): string;

    /**
     * Dokument hochladen, Unterzeichnende mit je einem Feld anlegen und den Ablauf starten (Einladungen gehen hinaus).
     *
     * @throws SignatureException
     */
    public function create(SignatureDocument $document): CreatedDocument;

    /** @throws SignatureException */
    public function status(string $documentId): RemoteStatus;

    /**
     * Signiertes PDF; die Prüfsumme des Dienstes ist geprüft (sonst SignatureException «hash_mismatch»).
     *
     * @throws SignatureException
     */
    public function download(string $documentId): string;

    /** @throws SignatureException */
    public function withdraw(string $documentId): void;

    /**
     * Offene Unterzeichnende erinnern; die E-Mail mit dem Link verschickt der Dienst.
     *
     * @throws SignatureException
     */
    public function remind(string $documentId): void;

    /**
     * Geprüfte Meldung des Anbieters weiterreichen, damit die nächste Abfrage den neuen Stand liefert.
     *
     * @throws SignatureException
     */
    public function relayNotification(string $body, string $signature): void;

    /**
     * Ist der Dienst erreichbar und eingerichtet? Meldet sich beim Anbieter an, sendet aber kein Dokument.
     *
     * @throws SignatureException
     */
    public function check(): ServiceState;

    /**
     * Dokument beim Dienst löschen; ein bereits gelöschtes Dokument gilt als gelöscht.
     *
     * @throws SignatureException
     */
    public function delete(string $documentId): void;
}
