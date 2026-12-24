<?php

namespace App\Data;

use App\Enums;
use EduKSX\Core\Data\DataClass as C;
use EduKSX\Core\Data\DataClasses;
use EduKSX\Core\Data\Descriptions;
use EduKSX\Core\Database\TableKind;
use EduKSX\Core\Database\TableKinds;

/**
 * Datenkatalog des Moduls an einer Stelle: Tabellenart (DB-Standard A3a), deutsche Beschreibung (A8) und Datenklasse (B2)
 * je Spalte. Der Konformitätstest prüft, dass keine Spalte fehlt.
 *
 * Aufbau je Tabelle: [Art, [Kurzbeschreibung, Geltungsbereich, Verwendung], Spalten]; je Spalte
 * [Begriff, Herkunft bzw. Verwendung, Datenklasse, Enum]. Standardspalten ergänzt {@see standard()}.
 */
final class Catalog
{
    public static function register(): void
    {
        foreach (self::tables() as $table => [$kind, $description, $columns]) {
            TableKinds::define([$table => $kind]);
            $texts = [];
            $classes = self::standard($kind);
            foreach ($columns as $column => $definition) {
                $texts[$column] = isset($definition[3]) ? [$definition[0], $definition[1], $definition[3]] : [$definition[0], $definition[1]];
                $classes[$column] = $definition[2];
            }
            Descriptions::define([$table => ['table' => $description, 'columns' => $texts]]);
            DataClasses::define([$table => $classes]);
        }
    }

    /**
     * @param  TableKind|array{kind: TableKind, immutable: bool}  $kind
     * @return array<string, C>
     */
    private static function standard(TableKind|array $kind): array
    {
        $kind = is_array($kind) ? $kind['kind'] : $kind;
        if ($kind === TableKind::Log) {
            return ['id' => C::Internal, 'event_id' => C::Internal, 'organization_id' => C::Internal];
        }

        return [
            'id' => C::Internal, 'organization_id' => C::Internal, 'created_at' => C::Internal, 'created_by_id' => C::Internal,
            'updated_at' => C::Internal, 'updated_by_id' => C::Internal, 'lock_version' => C::Internal,
        ];
    }

    /** @return array<string, array{TableKind|array{kind: TableKind, immutable: bool}, array{string, string, string}, array<string, array{0: string, 1: string, 2: C, 3?: class-string}>}> */
    public static function tables(): array
    {
        $owner = ['Besitzende Person', 'nur sie sieht den Eintrag', C::Internal];
        $process = ['Signaturprozess', 'Verweis auf den Prozess', C::Internal];
        $level = ['Signaturstufe', 'gewählt im Assistenten bzw. verlangt vom Modul', C::Internal, Enums\SignatureLevel::class];
        $law = ['Rechtsraum', 'Signaturrecht', C::Internal, Enums\Jurisdiction::class];
        $page = ['Seite', 'gezählt ab 0', C::Internal];
        $position = fn (string $term): array => [$term, 'in Prozent der Seite, Ursprung oben links', C::Internal];

        return [
            'users' => [TableKind::Organization, ['Konto einer Person', 'Organisation', 'lokale Anmeldung und Empfang von Signaturanfragen'], [
                'platform_id' => ['Plattform-ID', 'Person in EduKSX-Ident', C::Internal],
                'issuer' => ['Aussteller', 'Anmeldung über OIDC', C::Internal],
                'subject' => ['Subjekt', 'Konto beim Aussteller', C::Internal],
                'name' => ['Name', 'Anzeige und Signaturprotokoll', C::Personal],
                'email' => ['E-Mail', 'Anmeldung und Benachrichtigung', C::Personal],
                'mobile_number' => ['Mobilnummer', 'Code für die fortgeschrittene Signatur, freiwillig erfasst', C::Personal],
                'role' => ['Rolle', 'vergeben in der Administration', C::Internal, Enums\Role::class],
                'password' => ['Passwort', 'nur als Hash', C::Secret],
                'two_factor_secret' => ['Schlüssel der Authenticator-App', 'verschlüsselt gespeichert', C::Secret],
                'two_factor_recovery_codes' => ['Wiederherstellungscodes', 'nur als Hash', C::Secret],
                'two_factor_confirmed_at' => ['Zweiter Faktor bestätigt am', 'Einrichtung', C::Internal],
                'two_factor_last_step' => ['Letzter Code-Zeitschritt', 'verhindert doppelte Nutzung eines Codes', C::Internal],
                'password_changed_at' => ['Passwort geändert am', 'leer = Startpasswort, Wechsel bei der ersten Anmeldung', C::Internal],
                'disabled_at' => ['Gesperrt am', 'Austritt oder Sperre', C::Internal],
                'is_emergency' => ['Notfallkonto', 'für den Ausfall des Schulkontos, nur auf dem Server angelegt', C::Internal],
                'deletion_announced_at' => ['Löschung angekündigt am', 'Mail an die Administration vor dem automatischen Löschen', C::Internal],
            ]],
            'folders' => [TableKind::Personal, ['Ordner der persönlichen Ablage', 'persönlich', 'angelegt in «Meine Ablage» oder vom Abgleich'], [
                'user_id' => $owner,
                'parent_id' => ['Übergeordneter Ordner', 'leer = oberste Ebene', C::Internal],
                'name' => ['Name', 'Anzeige im Ordnerbaum', C::Personal],
                'system_folder' => ['Systemordner', 'vom Modul gebraucht, nicht löschbar', C::Internal, Enums\SystemFolder::class],
            ]],
            'documents' => [TableKind::Personal, ['Dokument der persönlichen Ablage', 'persönlich', 'hochgeladen, aus der Cloud-Ablage, aus einem Modul oder Ergebnis einer Signatur'], [
                'user_id' => $owner,
                'folder_id' => ['Ordner', 'leer = oberste Ebene', C::Internal],
                'name' => ['Dateiname', 'Suffix «_sign» bzw. «_seal» bei Ergebnissen', C::Personal],
                'document_type' => ['Typ', 'bestimmt Anzeige und Werkzeuge', C::Internal, Enums\DocumentType::class],
                'mime_type' => ['MIME-Typ', 'aus dem Inhalt bestimmt', C::Internal],
                'size_bytes' => ['Grösse', 'Bytes der aktuellen Version', C::Internal],
                'status' => ['Zustand', 'in Signatur, signiert und versiegelt sind gesperrt', C::Internal, Enums\DocumentStatus::class],
                'derived_from_id' => ['Abgeleitet von', 'Ausgangsdokument', C::Internal],
                'derivation' => ['Ableitung', 'Art der Ableitung', C::Internal, Enums\Derivation::class],
                'sync_status' => ['Abgleich', 'Stand mit der Cloud-Ablage', C::Internal, Enums\SyncStatus::class],
                'current_version' => ['Aktuelle Version', 'Nummer der gültigen Version', C::Internal],
                'content_changed_at' => ['Inhalt geändert am', 'Anzeige «geändert»', C::Internal],
            ]],
            'document_versions' => [['kind' => TableKind::Personal, 'immutable' => true], ['Version des Dateiinhalts', 'persönlich', 'geschrieben bei jeder Speicherung, Umwandlung und Änderung aus der Cloud'], [
                'user_id' => $owner,
                'document_id' => ['Dokument', 'Verweis', C::Internal],
                'version_number' => ['Version', 'laufende Nummer je Dokument', C::Internal],
                'storage_key' => ['Speicherort', 'zufälliger Name im Objektspeicher', C::Internal],
                'sha256' => ['Prüfsumme', 'SHA-256 des Inhalts', C::Internal],
                'size_bytes' => ['Grösse', 'Bytes', C::Internal],
                'mime_type' => ['MIME-Typ', 'aus dem Inhalt bestimmt', C::Internal],
                'page_count' => ['Seiten', 'bei PDF', C::Internal],
                'pdfa_level' => ['PDF/A', 'Stufe nach der Umwandlung', C::Internal],
                'origin' => ['Herkunft', 'Art der Version', C::Internal, Enums\VersionOrigin::class],
            ]],
            'document_annotations' => [TableKind::Personal, ['Anmerkung auf einem PDF', 'persönlich', 'Werkzeugleiste im Dokument; wird beim Umwandeln eingebrannt'], [
                'user_id' => $owner,
                'document_id' => ['Dokument', 'Verweis', C::Internal],
                'annotation_type' => ['Art', 'Werkzeug', C::Internal, Enums\AnnotationType::class],
                'page_index' => $page,
                'x_percent' => $position('Position links'),
                'y_percent' => $position('Position oben'),
                'width_percent' => $position('Breite'),
                'height_percent' => $position('Höhe'),
                'content' => ['Inhalt', 'Text, Kommentar, Datum, Kreuz im Kästchen oder sichtbare Unterschrift (Linien oder Name)', C::Personal],
            ]],
            'storage_access_grants' => [TableKind::Organization, ['Zugriff auf eine fremde Ablage', 'Organisation', 'nur mit Begründung, befristet und nur lesend; die besitzende Person sieht den Eintrag'], [
                'owner_id' => ['Besitzende Person', 'ihre Ablage wird gelesen', C::Internal],
                'grantee_id' => ['Zugreifende Person', 'Administration', C::Internal],
                'grantee_name' => ['Name der zugreifenden Person', 'Anzeige für die besitzende Person, Stand beim Zugriff', C::Personal],
                'reason' => ['Begründung', 'z. B. Austritt', C::Personal],
                'expires_at' => ['Gültig bis', 'danach kein Zugriff', C::Internal],
                'ended_at' => ['Beendet am', 'vorzeitig beendet', C::Internal],
            ]],
            'signature_processes' => [TableKind::Organization, ['Signaturprozess', 'Organisation', 'aus dem Assistenten «Signieren» oder als Anfrage eines Moduls'], [
                'number' => ['Nummer', 'Anzeige, je Organisation eindeutig', C::Internal],
                'initiator_id' => ['Gestartet von', 'leer bei Anfragen von Modulen', C::Internal],
                'document_id' => ['Ausgangsdokument', 'in der Ablage der startenden Person', C::Internal],
                'source_name' => ['Quelldatei', 'Dateiname beim Start', C::Personal],
                'title' => ['Titel', 'Betreff für die Unterzeichnenden', C::Personal],
                'status' => ['Stand', 'Ablauf des Prozesses', C::Internal, Enums\ProcessStatus::class],
                'has_placeholders' => ['Platzhalter übernommen', '«#sign#n#» im Dokument erkannt', C::Internal],
                'signing_order' => ['Reihenfolge', 'Ablauf der Unterschriften', C::Internal, Enums\SigningOrder::class],
                'signature_level' => $level,
                'jurisdiction' => $law,
                'message' => ['Nachricht', 'an die Beteiligten', C::Personal],
                'due_on' => ['Frist', 'letzter Tag für die Unterschrift', C::Internal],
                'reminder_days' => ['Erinnerung', 'Abstand in Tagen', C::Internal],
                'reminded_at' => ['Zuletzt erinnert am', 'Erinnerung an offene Beteiligte', C::Internal],
                'seal_after' => ['Danach versiegeln', 'mit dem Siegel der Organisation', C::Internal],
                'work_storage_key' => ['Arbeitsfassung', 'PDF/A im Objektspeicher, 90 Tage nach dem Abschluss gelöscht', C::Internal],
                'work_sha256' => ['Prüfsumme der Arbeitsfassung', 'das unterschreiben alle', C::Internal],
                'work_page_count' => ['Seiten', 'Seitenzahl der Arbeitsfassung', C::Internal],
                'source_lock_version' => ['Bearbeitungsstand des Originals', 'zeigt, ob die Arbeitsfassung noch zum Dokument passt', C::Internal],
                'result_storage_key' => ['Ergebnis', 'signiertes PDF für das anfragende Modul', C::Internal],
                'result_sha256' => ['Prüfsumme des Ergebnisses', 'Nachweis', C::Internal],
                'result_document_id' => ['Ergebnis in der Ablage', '«<Name>_sign.pdf»', C::Internal],
                'provider' => ['Signaturdienst', 'Treiber beim Senden', C::Internal],
                'provider_reference' => ['Kennung beim Dienst', 'Dokument beim Signaturdienst', C::Internal],
                'provider_checked_at' => ['Stand geholt am', 'höchstens alle 15 Minuten', C::Internal],
                'webhook_token_hash' => ['Token der Rückmeldung', 'nur als Hash', C::Secret],
                'failure_code' => ['Fehler', 'fester Code ohne Inhalte', C::Internal],
                'source_module' => ['Anfragendes Modul', 'Modulschlüssel, z. B. «time»', C::Internal],
                'source_reference' => ['Bezug im Modul', 'Rückverweis', C::Internal],
                'sender_label' => ['Absender', 'Angabe des Moduls', C::Personal],
                'idempotency_key' => ['Idempotenzschlüssel', 'verhindert doppelte Anfragen', C::Internal],
                'request_fingerprint' => ['Prüfsumme der Anfrage', 'gleicher Schlüssel mit anderem Inhalt wird abgewiesen', C::Internal],
                'callback_url' => ['Rückmeldung an', 'Adresse im Modul', C::Internal],
                'sent_at' => ['Gesendet am', 'Start des Prozesses', C::Internal],
                'completed_at' => ['Abgeschlossen am', 'letzte Unterschrift, Ablehnung oder Rückzug', C::Internal],
            ]],
            'signature_process_participants' => [TableKind::Organization, ['Beteiligte Person', 'Organisation', 'Assistent Schritt 2; Name und E-Mail Stand beim Senden, damit das Protokoll lesbar bleibt'], [
                'signature_process_id' => $process,
                'position' => ['Reihenfolge', 'bei «nacheinander»', C::Internal],
                'user_id' => ['Person', 'Konto der Organisation, leer bei Externen', C::Internal],
                'display_name' => ['Name', 'Anzeige und Signaturprotokoll', C::Personal],
                'email' => ['E-Mail', 'Einladung', C::Personal],
                'participant_role' => ['Aufgabe', 'im Prozess', C::Internal, Enums\ParticipantRole::class],
                'status' => ['Stand', 'der Person', C::Internal, Enums\ParticipantStatus::class],
                'provider_reference' => ['Kennung beim Dienst', 'Person beim Signaturdienst', C::Internal],
                'acted_at' => ['Zeitpunkt', 'Unterschrift bzw. Entscheid', C::Internal],
                'decline_reason' => ['Begründung', 'bei Ablehnung', C::Personal],
            ]],
            'signature_process_fields' => [TableKind::Organization, ['Unterschriftsfeld', 'Organisation', 'Assistent Schritt 3; von Hand oder aus Platzhaltern'], [
                'signature_process_id' => $process,
                'participant_id' => ['Person', 'unterschreibt hier', C::Internal],
                'page_index' => $page,
                'x_percent' => $position('Position links'),
                'y_percent' => $position('Position oben'),
                'width_percent' => $position('Breite'),
                'height_percent' => $position('Höhe'),
                'placeholder' => ['Platzhalter', 'z. B. «#sign#1#»', C::Internal],
            ]],
            'signature_process_events' => [TableKind::Log, ['Signaturprotokoll', 'Organisation', 'geschrieben bei jedem Schritt; Teil des Ergebnisses'], [
                'signature_process_id' => $process,
                'occurred_at' => ['Zeitpunkt', 'wann', C::Internal],
                'event_type' => ['Art', 'Schritt im Ablauf', C::Internal],
                'text' => ['Eintrag', 'z. B. «Anna Beispiel hat unterschrieben»', C::Personal],
                'actor_id' => ['Auslöser', 'Person, leer beim Modul oder Dienst', C::Internal],
            ]],
            'signatures' => [['kind' => TableKind::Organization, 'immutable' => true], ['Nachweis einer Unterschrift', 'Organisation', 'Prüfbericht und Signaturprotokoll'], [
                'signature_process_id' => $process,
                'participant_id' => ['Person im Prozess', 'Verweis', C::Internal],
                'signer_name' => ['Name', 'Stand bei der Unterschrift', C::Personal],
                'signature_level' => $level,
                'jurisdiction' => $law,
                'provider' => ['Signaturdienst', 'Treiber', C::Internal],
                'is_test' => ['Test', 'Testdienst ohne Rechtswirkung', C::Internal],
                'signed_at' => ['Unterschrieben am', 'Zeitpunkt', C::Internal],
                'content_sha256' => ['Prüfsumme', 'Fassung, die unterschrieben wurde', C::Internal],
            ]],
            'seals' => [['kind' => TableKind::Organization, 'immutable' => true], ['Siegel der Organisation', 'Organisation', '«Versiegeln» bzw. Schnittstelle für Module; Ergebnis «<Name>_seal.pdf»'], [
                'document_id' => ['Dokument', 'versiegeltes Dokument in der Ablage', C::Internal],
                'document_name' => ['Dateiname', 'Stand beim Versiegeln', C::Personal],
                'seal_holder' => ['Organisation', 'Inhaberin des Siegels', C::Internal],
                'seal_level' => ['Stufe', 'des Siegels', C::Internal, Enums\SealLevel::class],
                'jurisdiction' => $law,
                'is_visible' => ['Sichtbar', 'Siegelbild auf der letzten Seite', C::Internal],
                'provider' => ['Siegeldienst', 'Treiber', C::Internal],
                'is_test' => ['Test', 'Testdienst ohne Rechtswirkung', C::Internal],
                'source_module' => ['Anfragendes Modul', 'leer beim Versiegeln von Hand', C::Internal],
                'content_sha256' => ['Prüfsumme vorher', 'versiegelte Fassung', C::Internal],
                'result_sha256' => ['Prüfsumme nachher', 'Ergebnis', C::Internal],
                'sealed_at' => ['Versiegelt am', 'Zeitpunkt', C::Internal],
                'sealed_by_id' => ['Ausgelöst von', 'Person, leer bei Modulen', C::Internal],
            ]],
            'signing_preferences' => [TableKind::Personal, ['Persönliche Vorgaben', 'persönlich', 'Vorgabe im Assistenten'], [
                'user_id' => $owner, 'signature_level' => $level, 'jurisdiction' => $law,
            ]],
            'saved_signatures' => [TableKind::Personal, ['Gespeicherte sichtbare Unterschrift', 'persönlich', 'freiwillig im Dialog «Unterschrift einfügen» gespeichert, unter «Mein Konto» löschbar'], [
                'user_id' => $owner,
                'content' => ['Unterschrift', 'Linien oder Name, verschlüsselt gespeichert', C::Secret],
            ]],
            'signature_requests' => [TableKind::Personal, ['Anfrage im Eingang', 'persönlich', 'Liste «Zu unterschreiben»'], [
                'user_id' => ['Empfangende Person', 'soll unterschreiben oder genehmigen', C::Internal],
                'signature_process_id' => $process,
                'participant_id' => ['Person im Prozess', 'Verweis', C::Internal],
                'status' => ['Stand', 'der Anfrage', C::Internal, Enums\RequestStatus::class],
                'received_at' => ['Erhalten am', 'Eingang', C::Internal],
                'viewed_at' => ['Geöffnet am', 'Dokument angezeigt; Voraussetzung für die Unterschrift', C::Internal],
                'code_hash' => ['Bestätigungscode', 'nur als Hash', C::Secret],
                'code_expires_at' => ['Code gültig bis', 'höchstens 10 Minuten', C::Internal],
                'code_attempts' => ['Fehlversuche', 'Sperre nach 5 Versuchen', C::Internal],
            ]],
            'signature_callbacks' => [TableKind::Organization, ['Rückmeldung an ein Modul', 'Organisation', 'Ereignis signiert zustellen, mit Wiederholung'], [
                'signature_process_id' => $process,
                'event_type' => ['Ereignis', 'z. B. «sign.process.completed»', C::Internal],
                'body' => ['Inhalt', 'CloudEvent nur mit IDs', C::Internal],
                'status' => ['Stand', 'der Zustellung', C::Internal, Enums\CallbackStatus::class],
                'attempts' => ['Versuche', 'Anzahl', C::Internal],
                'next_attempt_at' => ['Nächster Versuch', 'Wiederholung', C::Internal],
                'last_status_code' => ['Letzte Antwort', 'HTTP-Status, leer ohne Verbindung', C::Internal],
                'delivered_at' => ['Zugestellt am', 'Zeitpunkt', C::Internal],
            ]],
            'sync_settings' => [TableKind::Personal, ['Einstellungen des Abgleichs', 'persönlich', '«Synchronisation»; Verbindung über EduKSX-Connectors'], [
                'user_id' => $owner,
                'is_active' => ['Aktiv', 'Abgleich eingeschaltet', C::Internal],
                'target_path' => ['Zielordner', 'Ordner in der Cloud-Ablage', C::Personal],
                'direction' => ['Richtung', 'des Abgleichs', C::Internal, Enums\SyncDirection::class],
                'interval_minutes' => ['Intervall', 'Minuten', C::Internal],
                'conflict_rule' => ['Konfliktregel', 'bei Änderungen auf beiden Seiten', C::Internal, Enums\ConflictRule::class],
                'last_synced_at' => ['Letzter Abgleich', 'Zeitpunkt', C::Internal],
            ]],
            'sync_items' => [TableKind::Personal, ['Zuordnung zur Cloud-Ablage', 'persönlich', 'lokales Objekt und Objekt in der Cloud'], [
                'user_id' => $owner,
                'folder_id' => ['Ordner', 'lokal', C::Internal],
                'document_id' => ['Dokument', 'lokal', C::Internal],
                'cloud_item_id' => ['Cloud-ID', 'Objekt in der Cloud', C::Internal],
                'cloud_etag' => ['Cloud-Stand', 'Änderungskennung', C::Internal],
                'cloud_path' => ['Cloud-Pfad', 'unter dem Zielordner', C::Personal],
                'local_version' => ['Lokale Version', 'zuletzt abgeglichen', C::Internal],
                'status' => ['Stand', 'des Abgleichs', C::Internal, Enums\SyncStatus::class],
                'synced_at' => ['Abgeglichen am', 'Zeitpunkt', C::Internal],
            ]],
            'sync_events' => [TableKind::Log, ['Protokoll des Abgleichs', 'persönlich', 'Anzeige in «Synchronisation»'], [
                'user_id' => $owner,
                'occurred_at' => ['Zeitpunkt', 'wann', C::Internal],
                'text' => ['Eintrag', 'z. B. «Ordner Verträge angelegt»', C::Personal],
            ]],
        ];
    }
}
