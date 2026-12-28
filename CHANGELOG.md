# Changelog – EduKSX-Sign

Format angelehnt an [Keep a Changelog](https://keepachangelog.com/de/), Versionen nach
[Semantic Versioning](https://semver.org/lang/de/) (MAJOR.MINOR.PATCH). Neue Einträge kommen laufend unter
**Unveröffentlicht**; `python3 .github/blueprint/release.py set X.Y.Z --commit` macht daraus eine Version.

## [Unveröffentlicht]

### Neu

- **Siegel der Schule:** lässt sich über DeepSign anbringen, ab Werk ausgeschaltet. `php artisan sign:signaturdienst` prüft auch das Siegel (#11).

### Geändert

- **Hilfe:** nennt je Dokument einen Vorschlag für die Signaturstufe, mit dem Hinweis, dass er rechtlich nicht bestätigt ist (#15).
- **Für die Entwicklung:** gemeinsame Skills aus EduKSX-Registry, geprüfte Stände der Fremdkomponenten (#4).
- **Technik:** PHP 8.6 in Bau und Betrieb, Vite+ 1.11 und die übrigen Bibliotheken der Oberfläche auf dem Stand vom 28.12.2026.

## [0.1.0] – 2026-12-28

### Neu

- **Meine Ablage:** Ordner, Hochladen, Versionen mit Prüfsumme, Anzeige von PDF, Word, Excel, Bild und Text.
- **Bearbeiten:** PDF-Formulare ausfüllen, Text, Kommentar, Haken und Datum setzen; einfache Word-Dokumente ändern; Umwandlung in PDF/A.
- **PDF ergänzen:** beschriftete Werkzeuge, Kästchen zum Ankreuzen, Unterschrift mit Finger, Stift, Maus oder als Text; «Herunterladen» liefert das PDF mit den Einträgen, das Original bleibt erhalten (#23).
- **Unterschriften einholen:** Assistent in vier Schritten mit Personen, Reihenfolge, Feldern, Platzhaltern `#sign#1#`, Frist und Erinnerung. Das Ergebnis liegt als `_sign.pdf` mit Signaturprotokoll neben dem Original.
- **Zu unterschreiben:** Anfragen von Personen und Modulen direkt im Dokument unterschreiben, genehmigen oder mit Begründung ablehnen.
- **Siegel, Prüfung, Abgleich:** Organisationssiegel, Prüfbericht für beliebige PDF und Abgleich mit einer Cloud-Ablage. Siegel und Abgleich laufen vorerst nur als Test.
- **Für andere Module:** Prozess in einem Aufruf starten, Siegel, Prüfung und signierte Rückmeldung (`openapi/sign-v1.json`).
- **Administration:** Konten, Zugänge für Module, Einsicht in eine fremde Ablage nur mit Begründung und Protokoll.
- **Betrieb:** Docker-Image und `scripts/deploy-lokal.sh` für Checkout, Merge und Start im eigenen Docker.
- **Sitemap und Pflichtseiten:** Sitemap aus den Menüdaten nach Rechten, «Das ist neu» in Einfacher Sprache, Hilfe nach Rolle mit Bildern, Hinweise zu KI.
- **Angaben der Schule:** Name, Anschrift und Kontakte pflegt die Administration; sie stehen im Impressum und unter «Datenschutz».
- **Startpasswörter:** `scripts/deploy-lokal.sh` schreibt sie in eine Datei auf dem eigenen Computer, `--neue-passwoerter` setzt die Testkonten zurück.
- **DeepSign:** Anbindung über EduKSX-Connectors an deren heutigen Vertrag (2.0) angepasst. Erinnerungen verschickt DeepSign mit dem Link, abgeholte und zurückgezogene Dokumente werden dort gelöscht, zu grosse Dokumente vor dem Senden abgelehnt. `php artisan sign:signaturdienst` prüft die Einrichtung; Anleitung in `docs/SIGNATURDIENST.md`.
- **Unterschrift speichern:** Die sichtbare Unterschrift lässt sich freiwillig im Konto speichern, verschlüsselt und jederzeit löschbar (#13).
- **Austritt:** Gesperrte Konten verschwinden mit ihrer Ablage nach 90 Tagen, die Administration erhält 14 Tage vorher eine Nachricht. Nachweise bleiben 10 Jahre (#16).
- **Schulkonto:** Anmeldung über den Microsoft-Mandanten der Schule mit zwei Notfallkonten, ab Werk ausgeschaltet (#17).
- **Sicherung:** tägliche verschlüsselte Sicherung der Datenbank und Löschregister, damit Gelöschtes nach dem Zurückspielen gelöscht bleibt; `php artisan sign:dateien-pruefen` findet fehlende Dateien (#21).
- **Objektspeicher:** Dateien wahlweise in einem Speicher mit S3-Schnittstelle, weiterhin vor dem Ablegen verschlüsselt (#21).
- **Unterlagen:** Betriebshandbuch, Sicherheitskonzept und Vorschlag zu den Signaturstufen (#15, #21).

### Geändert

- **EduKSX-UI 0.18.0:** Stile Klassisch, Campus, Bühne und Clay mit passenden Modul-Symbolen unter «Erscheinungsbild». Das Modul-Icon steht in Kopfzeile und Seitenleiste, offene Anfragen als Zahl im Menü, eingeklappt zeigt das Menü Symbol und Kurzwort. Die Ansicht «Mobil» entfällt, die Fusszeile nennt die Pflichtlinks in der gemeinsamen Reihenfolge. Titelschrift Space Grotesk selbst ausgeliefert, Bilder der Hilfe neu aufgenommen (#20).
- **Blueprint 0.17.0:** Workflow für die Projektseite in zwei Schritten, Korrekturen an Meilensteinen und Konformitätsprüfung.
