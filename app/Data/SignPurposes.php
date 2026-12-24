<?php

namespace App\Data;

use EduKSX\Core\Data\Purposes;

/**
 * Zweck, Rechtsgrundlage und Löschfrist je Tabelle (DB-Standard B9). Rechtsgrundlagen und Fristen sind Vorschläge und
 * stehen bis zur Prüfung durch die Schule auf «ZU PRÜFEN» (docs/DATENSCHUTZ-VERZEICHNIS.md).
 */
final class SignPurposes
{
    public static function register(): void
    {
        $staff = 'Mitarbeitende der Schule';
        Purposes::define([
            'accounts' => [
                'purpose' => 'Anmeldung und Zuordnung von Unterschriften zu Personen', 'basis' => 'Personalrecht, IDG § 8 (ZU PRÜFEN)', 'scope' => 'organization',
                'subjects' => $staff, 'recipients' => 'Administration der Schule', 'retention' => 'bis 90 Tage nach der Sperrung des Kontos',
                'tables' => ['users', 'auth_passkeys', 'storage_access_grants'], 'operations' => [],
            ],
            'personal_storage' => [
                'purpose' => 'Persönliche Arbeitsablage für Formulare und Verträge', 'basis' => 'Erfüllung der Aufgaben im Arbeitsverhältnis, IDG § 8 (ZU PRÜFEN)', 'scope' => 'personal',
                'subjects' => $staff.' und in Dokumenten genannte Personen', 'recipients' => 'nur die besitzende Person', 'retention' => 'bis zur Löschung durch die Person, spätestens 90 Tage nach der Sperrung des Kontos',
                'tables' => ['folders', 'documents', 'document_versions', 'document_annotations', 'signing_preferences', 'saved_signatures'],
                'operations' => ['listFolders', 'listDocuments', 'uploadDocument'],
            ],
            'signing' => [
                'purpose' => 'Unterschriften einholen, Siegel anbringen und nachweisen', 'basis' => 'Personalrecht bzw. Fachrecht des anfragenden Moduls, ZertES (ZU PRÜFEN)', 'scope' => 'organization',
                'subjects' => 'Unterzeichnende und Genehmigende', 'recipients' => 'Beteiligte des Prozesses, anfragendes Modul, Signaturdienst über EduKSX-Connectors', 'retention' => 'Dateien von Modulen 90 Tage nach Abschluss; Nachweis 10 Jahre nach Abschluss',
                'tables' => ['signature_processes', 'signature_process_participants', 'signature_process_fields', 'signature_process_events', 'signatures', 'seals', 'signature_requests', 'signature_callbacks'],
                'operations' => ['listSignatureProcesses', 'createModuleSignatureRequest', 'listSignatureRequests', 'createSeal'],
            ],
            'cloud_sync' => [
                'purpose' => 'Abgleich der persönlichen Ablage mit OneDrive auf Wunsch der Person', 'basis' => 'Einwilligung durch Einschalten (ZU PRÜFEN)', 'scope' => 'personal',
                'subjects' => $staff, 'recipients' => 'Microsoft 365 der Schule über EduKSX-Connectors', 'retention' => 'Protokoll 90 Tage',
                'tables' => ['sync_settings', 'sync_items', 'sync_events'], 'operations' => ['getSync', 'runSync'],
            ],
            'operations' => [
                'purpose' => 'Nachvollziehbarkeit, Sicherheit und Betrieb', 'basis' => 'IDG § 7, Informationssicherheit', 'scope' => 'organization',
                'subjects' => $staff, 'recipients' => 'Administration nach dem Vier-Augen-Prinzip', 'retention' => 'nach config/eduksx.php (Sicherheitsprotokoll 365 Tage, Mailprotokoll 90 Tage)',
                'tables' => ['data_changes', 'received_events', 'settings', 'security_events', 'security_holds', 'security_hold_entries', 'security_hold_requests', 'security_target_ends', 'mail_log', 'service_accounts', 'service_account_tokens', 'service_account_audit'],
                'operations' => [],
            ],
        ]);
    }
}
