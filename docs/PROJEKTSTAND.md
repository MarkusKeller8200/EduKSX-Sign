# EduKSX-Sign – Projektstand

> Stand 2026-12-24: Erste Fassung des Moduls umgesetzt, bereit zum Testen mit erfundenen Daten. Echter Signaturdienst, Siegel und
> OneDrive warten auf Vertrag bzw. Profile in EduKSX-Connectors.

## Umgesetzt

| Bereich | Konzept | Seit Version | Status |
| --- | --- | --- | --- |
| Ablage mit Ordnern, Versionen, Verschlüsselung | F-01 bis F-03, NF-02, NF-03 | unveröffentlicht | Im Test |
| PDF ausfüllen und ergänzen (Text, Kästchen, Haken, Datum, sichtbare Unterschrift), Word bearbeiten, PDF/A | F-04 bis F-06, F-16 | unveröffentlicht | Im Test |
| Signaturprozess, Eingang, Ergebnis mit Protokoll | F-07 bis F-11, F-13, F-18 | unveröffentlicht | Im Test |
| Schnittstelle für Module mit Rückmeldung | F-14, NF-06 | unveröffentlicht | Im Test |
| Prüfbericht | F-17 | unveröffentlicht | Im Test |
| Anbindung an DeepSign über EduKSX-Connectors, Vertrag 2.0 ([Anleitung](SIGNATURDIENST.md)) | NF-01, SG4 | unveröffentlicht | Im Test |
| Siegel über DeepSign (gegen nachgestellten Dienst geprüft, Probelauf offen) | F-12 | unveröffentlicht | In Arbeit |
| Abgleich (nur Test) | F-15 | unveröffentlicht | In Arbeit |
| Konten, zweiter Faktor, Passkey, Module, fremde Ablage | G-05, P-06 | unveröffentlicht | Im Test |
| Sitemap, Pflichtseiten, Angaben der Schule | KONZEPT-MODULVORLAGE §4.5, §4.7 | unveröffentlicht | Im Test |
| Schulkonto über OIDC, Notfallkonten (nur mit nachgebautem Mandanten geprüft) | G-05 | unveröffentlicht | Im Test |
| Gespeicherte Unterschrift, Löschfristen | SG8, SG10, P-07, G-04 | unveröffentlicht | Im Test |
| Sicherung mit Löschregister, Objektspeicher S3, [Betriebshandbuch](BETRIEB.md) | NF-02, G-14, G-15 | unveröffentlicht | Im Test |
| Docker-Image, lokales Deployment, CI | – | unveröffentlicht | Im Test |

## Offen bzw. geplant

Siehe [KONZEPT-SIGN](KONZEPT-SIGN.md), «Stand der Umsetzung» und Abschnitt 8. Jeder offene Punkt ist ein Issue, die Liste steht in [UEBERGABE](UEBERGABE.md).

## Technik

- Laravel 13 mit `eduksx/core`, Inertia und React mit `@eduksx/ui` 0.18.0. Blueprint 0.17.0. SQLite oder PostgreSQL 18.
- `app/Documents` Ablage, Versionen, verschlüsselte Dateien (`FileVault`), Virenprüfung. `app/Pdf` Umwandlung, Anmerkungen, Prüfbericht.
- `app/Processes` Ablauf: `ProcessService` (Entwurf, Senden, Zurückziehen), `RequestService` (Eingang), `ProcessFinisher` (Auftrag an den
  Dienst, Abschluss, läuft in der Warteschlange), `Maintenance` (Zeitplan).
- `app/Signature`, `app/Seals`, `app/Sync` Treiber `connectors`, `fake`, `off`; `fake` ist in Produktion gesperrt.
- `app/Auth` zweiter Faktor, Schulkonto (`FederatedAccounts`). `app/Accounts` Konten, Export, Löschen nach Austritt. `app/Support/Erasures`
  hält Löschungen für das Zurückspielen fest.
- `app/Modules` Anfragen anderer Module und Rückmeldungen. API unter `/api/v1`, beschrieben in `openapi/sign-v1.json`.
- Prüfen: `composer ci:check` (123 Tests), dazu in der CI PostgreSQL 18 und Bau des Images.
