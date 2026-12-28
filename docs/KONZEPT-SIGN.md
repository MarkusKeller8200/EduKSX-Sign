# Konzept: EduKSX-Sign – Unterschriften

Stand: 2026-12-24 · Modulschlüssel `sign` · Status: **ENTWURF** · Verantwortlich: Markus Keller

**Verbindlichkeit** (nach [KONZEPT-VORLAGE](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/KONZEPT-VORLAGE.md)): **BESCHLOSSEN** = Vorgabe von Markus Keller mit Datum,
**EMPFOHLEN** = Vorschlag, **OFFEN** = vor der Umsetzung zu entscheiden, **ZU PRÜFEN** = Recht, Technik, Lizenz oder Kosten klären.
Der **Status** nennt den Stand der Arbeit: Offen, In Arbeit, Im Test, Erledigt. Ein Konzept ist keine Freigabe: Umgesetzt wird
erst, was als Issue mit `_1 bereit` freigegeben ist.

## 1. Ziel

EduKSX-Sign hat zwei Aufgaben:

- **Dienst für alle Module:** Staffing, Time, Flow, Codex, Portal und Intranet lassen Dokumente unterschreiben und erhalten das
  Ergebnis zurück.
- **Persönlicher Bereich:** Jede Mitarbeiterin und jeder Mitarbeiter legt Dokumente ab, füllt PDF-Formulare aus, bearbeitet Word
  einfach, startet eigene Signaturprozesse und gleicht die Ablage mit OneDrive ab.

**Nichtziele:** kein eigener Vertrauensdienst und keine eigenen Zertifikate, keine Aktenführung und kein Archiv der Organisation,
keine vollwertige Bürosoftware, keine Abläufe über die Unterschrift hinaus (→ `flow` ruft `sign` als Schritt auf).

## 2. Ablauf

**Ablage:** Ordner anlegen, Dateien hochladen oder hineinziehen, verschieben. PDF, Word, Excel, Bilder und Text werden angezeigt,
andere Formate nur abgelegt und abgeglichen.

**Signaturprozess in vier Schritten:**

1. **Dokument:** Word, Excel, Bilder und PDF werden in PDF/A-2b umgewandelt, Anmerkungen eingebrannt.
2. **Personen:** unterschreiben, genehmigen oder Kopie; nacheinander oder gleichzeitig; Stufe einfach (SES), fortgeschritten (FES)
   oder qualifiziert (QES); Rechtsraum ZertES oder eIDAS.
3. **Felder:** Unterschriftsfelder je Person platzieren; Platzhalter `#sign#n#` im Dokument werden erkannt.
4. **Senden:** Nachricht, Frist, Erinnerung. Senden geht erst, wenn jede unterschreibende Person ein Feld hat.

Nach der letzten Unterschrift liegt `<Name>_sign.pdf` mit Signaturprotokoll im Ordner des Originals. Beide sind gesperrt;
bearbeitet wird nur eine Kopie ohne Signaturen. **Versiegeln** mit dem Siegel der Organisation ergibt `<Name>_seal.pdf`.

**Zu unterschreiben:** Anfragen aus anderen Modulen erscheinen mit Frist im Eingang und werden direkt im Dokument unterschrieben.

Zustand eines Dokuments: `bearbeitbar` → `in_signatur` → `signiert` (gesperrt) bzw. `versiegelt`.

## 3. Entscheide

| Nr. | Frage | Entscheid | Verbindlichkeit | Status |
| --- | --- | --- | --- | --- |
| SG1 | Umfang | Dienst für möglichst alle Anwendungen **und** persönlicher Bereich mit Ordnern, Bearbeiten, Signieren und Versiegeln | BESCHLOSSEN 20.11.2026 | Erledigt 🟢 |
| SG2 | Ergebnis | Suffix `_sign` im Ursprungsordner | BESCHLOSSEN 20.11.2026 | Erledigt 🟢 |
| SG3 | Eigene Ablage? | ja, persönliche Arbeitsablage wie im Prototyp. Sie ist kein Archiv und keine Ablage der Organisation. Ändert die Modulkarte `sign` («keine eigene Dokumentablage»), in EduKSX-Architektur nachzuführen | BESCHLOSSEN 24.12.2026 (Kachel) | Offen |
| SG4 | Anbindung des Anbieters | nur über EduKSX-Connectors (`apis/deepsign`, Profil `deepsign-signature`), nie direkt | BESCHLOSSEN 18.12.2026 (Architektur #134) | Erledigt 🟢 |
| SG5 | Suffix beim Versiegeln | `_seal` | BESCHLOSSEN 28.12.2026 (Kachel) | Im Test |
| SG6 | Unterschriften aus Anfragen anderer Module | Kopie im Ordner «Unterzeichnet erhalten» | BESCHLOSSEN 28.12.2026 (Kachel) | Im Test |
| SG7 | Abgleich mit OneDrive | über EduKSX-Connectors, Rechte je Person und nur auf den gewählten Zielordner | BESCHLOSSEN 28.12.2026 (Kachel) | In Arbeit |
| SG8 | Gespeichertes Bild der Unterschrift | freiwillig: Die Person speichert ihre sichtbare Unterschrift verschlüsselt im Konto und kann sie jederzeit löschen. Rechtlich ohne Wirkung, nur bequem | BESCHLOSSEN 24.12.2026 (Kachel) | Erledigt |
| SG9 | Externe Unterzeichnende (Eltern, Behörden ohne Konto) | später über EduKSX-Portal; 0.1.0 bleibt auf Personen mit Konto beschränkt. Identifikation für FES und QES dann klären | BESCHLOSSEN 24.12.2026 (Kachel) | Erledigt |
| SG10 | Fristen | Ablage 90 Tage nach der Sperrung des Kontos löschen, Nachweise 10 Jahre nach Abschluss | BESCHLOSSEN 24.12.2026 (Kachel) | Erledigt |

## 4. Abgleich mit EduKSX-Architektur

| Stand im Prototyp | Gilt für dieses Konzept | Grundlage | Status |
| --- | --- | --- | --- |
| Anbieter OFFEN, eigener Adapter im Modul | Anbindung über EduKSX-Connectors nach SG4; Vertrag, Kosten und Organisationszertifikat bleiben offen | #134 | Erledigt 🟢 |
| Cloud-Abgleich über EduKSX-Connect | Fremdsysteme mit Personendaten nur über EduKSX-Connectors | [KONZEPT-PLATTFORM 4.2](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/KONZEPT-PLATTFORM.md) | Erledigt 🟢 |
| Persönliche Ablage | bleibt nach SG3 | Kachel 24.12.2026 | Erledigt 🟢 |
| Anmeldung nur über EduKSX-Ident, keine lokalen Konten | Lokales Login ist Standard in jedem Modul, Erwachsene mit Passkey (AN1, AN13); vor dem Echtbetrieb OIDC mit dem Mandanten der Schule (AN12); Ident ist ein weiterer Anbieter | [KONZEPT-ANMELDUNG](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/KONZEPT-ANMELDUNG.md) | Erledigt 🟢 |
| Personen, Organisation und Schuljahre aus EduKSX-Core | `core` ist nur eine Bibliothek ohne Daten. Personen, Klassen und Schuljahr führt `connect`, Konten und Rollen `ident`. Bis `connect` produktiv ist, darf ein eigenständiges Modul Stammdaten befristet selbst führen, mit `platform_id` | [MODULE-UEBERSICHT](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/MODULE-UEBERSICHT.md), #135 | Erledigt 🟢 |
| PostgreSQL 16, DB-Standard 1.3, API-Standard 1.2 | PHP 8.5, Laravel 13, Inertia/React/TypeScript, Node 26, PostgreSQL 18; DB-Standard 1.6 und API-Standard 1.4 (Stand 20.12.2026). SQL und OpenAPI des Prototyps sind vor der Übernahme daran anzugleichen | [KONZEPT-STACK](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/KONZEPT-STACK.md) | Erledigt 🟢 |
| Eigene Oberflächen-Bausteine des Prototyps | Bausteine und Farben aus `@eduksx/ui` (DS32, DS34) | [KONZEPT-DESIGN](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/KONZEPT-DESIGN.md) | Erledigt 🟢 |

## 5. Anforderungen

### 5.1 Fachlich

| ID | Anforderung | Priorität | Herkunft im Prototyp | Status |
| --- | --- | --- | --- | --- |
| SGN-F-01 | Persönliche Ablage mit Ordnerbaum: anlegen, umbenennen, löschen (mit Bestätigung), verschieben per Ziehen oder Menü. | MUSS | Meine Ablage | Im Test |
| SGN-F-02 | Hochladen per Knopf und Drag & Drop (auch auf Ordner); Formate PDF, Word, Excel, Bild, Text anzeigen, übrige ablegen. | MUSS | Hochladen | Im Test |
| SGN-F-03 | Versionen je Dokument (jede Speicherung, Umwandlung, Cloud-Änderung) mit Prüfsumme. | MUSS | Version | Im Test |
| SGN-F-04 | PDF-Formulare inline ausfüllen; Werkzeuge Text, Kästchen, Haken, Datum, Kommentar und sichtbare Unterschrift (Finger, Stift, Maus oder als Text); Elemente verschiebbar; Herunterladen mit oder ohne Einträge ([#23](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/23)). Unterschriftsfelder setzt der Assistent (F-08). | MUSS (Unterschrift: BESCHLOSSEN 24.12.2026, Chat) | Werkzeugleiste | Im Test |
| SGN-F-05 | Word inline bearbeiten (Absätze, Fett/Kursiv/Unterstrichen, Überschrift/Text, Absatz anfügen, Speichern). | SOLL | Word | Im Test |
| SGN-F-06 | Umwandlung in PDF/A-2b vor dem Signieren (Word, Excel, Bild, PDF); Anmerkungen werden eingebrannt. | MUSS | Assistent Schritt 1 | Im Test |
| SGN-F-07 | Signaturprozess: Unterzeichnende/Genehmigende/Kopie, Reihenfolge nacheinander/gleichzeitig, Stufe SES/FES/QES, Rechtsraum ZertES/eIDAS. | MUSS | Assistent Schritt 2 | Im Test |
| SGN-F-08 | Unterschriftsfelder je Person platzieren; Platzhalter `#sign#n#` im Dokument automatisch erkennen. | MUSS | Assistent Schritt 3 | Im Test |
| SGN-F-09 | Nachricht, Frist, Erinnerung; Senden prüft, dass jede unterschreibende Person ein Feld hat. | MUSS | Assistent Schritt 4 | Im Test |
| SGN-F-10 | Prozessübersicht mit Status, Protokoll, Erinnern, Zurückziehen; Ablehnung mit Begründung. | MUSS | Signaturprozesse | Im Test |
| SGN-F-11 | Ergebnis nach der letzten Unterschrift als `<Name>_sign.pdf` mit Signaturprotokoll im Ordner des Originals; Original und Ergebnis gesperrt. | MUSS (BESCHLOSSEN) | Abschluss | Im Test |
| SGN-F-12 | Versiegeln mit dem Organisationssiegel (fortgeschritten/qualifiziert, Rechtsraum, sichtbar); Ergebnis `<Name>_seal.pdf`. | MUSS | Versiegeln (SG5) | In Arbeit |
| SGN-F-13 | Eingang «Zu unterschreiben» für Anfragen aus Staffing, Time, Flow, Codex, Portal und Intranet mit Frist; Unterschrift direkt im Dokument, FES mit Code aufs Mobiltelefon. | MUSS | Zu unterschreiben | In Arbeit |
| SGN-F-14 | Schnittstelle für Module: Prozess mit Dokument und Unterzeichnenden in einem Aufruf, Rückruf bei Abschluss, Siegel, Prüfung. | MUSS | Einbindung | Im Test |
| SGN-F-15 | Abgleich mit der persönlichen Cloud-Ablage (OneDrive) inkl. Unterordner: Zielordner, Richtung, Intervall, Konfliktregel, Ordnerabgleich, Protokoll. | SOLL | Synchronisation | In Arbeit |
| SGN-F-16 | Bearbeiten signierter Dokumente nur als Kopie ohne Signaturen. | MUSS | Entscheide | Im Test |
| SGN-F-17 | Signaturen und Siegel eines beliebigen PDF prüfen (Prüfbericht). | SOLL | `/pruefen` | Im Test |
| SGN-F-18 | Kopie erhaltener Unterschriften im Ordner «Unterzeichnet erhalten». | KANN | Kachel 28.12.2026 (SG6) | Im Test |

### 5.2 Nicht fachlich

| ID | Anforderung | Priorität | Status |
| --- | --- | --- | --- |
| SGN-NF-01 | Signaturen über einen anerkannten Anbieter nach ZertES (QES) bzw. eIDAS, angesprochen nur über EduKSX-Connectors; Anbieter austauschbar. | MUSS | In Arbeit |
| SGN-NF-02 | Dateien verschlüsselt im Objektspeicher in der Schweiz; Prüfsumme je Version; Virenprüfung beim Hochladen. | MUSS | In Arbeit |
| SGN-NF-03 | Persönliche Ablage nur für die besitzende Person sichtbar (auch nicht für Administration ohne Protokoll und Begründung). | MUSS | Im Test |
| SGN-NF-04 | Rendering von PDF/Word/Excel serverseitig oder mit geprüfter Komponente (Fremdkomponente nur mit Issue, Lizenz geprüft). | MUSS | Im Test |
| SGN-NF-05 | Uploads bis 100 MB, Vorschau der ersten Seite < 2 s. | SOLL | Erledigt |
| SGN-NF-06 | Rückrufe an Module signiert (HMAC) und mit Wiederholung. | MUSS | Im Test |

## 6. Umsetzung

- **Dienste:** Umwandlung nach PDF/A, Darstellung von PDF, Word und Excel (Komponenten ZU PRÜFEN), Abgleich, Signatur über
  Connectors.
- **Dateien** liegen verschlüsselt im Objektspeicher in der Schweiz, mit Prüfsumme je Version und Virenprüfung; in der Datenbank
  stehen nur Angaben dazu.
- **Tabellen** (Schema `sign`): `folders`, `documents`, `document_versions`, `document_annotations`, `signature_processes`,
  `signature_process_participants`, `signature_process_fields`, `signature_process_events`, `signatures`, `seals`,
  `signing_preferences`, `saved_signatures`, `signature_requests`, `sync_settings`, `sync_items`, `sync_events`. Ablage und Einstellungen sind
  persönlich (`user_id`).
- **API:** Ablage unter `/api/v1/me/…`, Prozesse unter `/api/v1/org/signature-processes`, Eingang `/api/v1/me/signature-requests`,
  Siegel `/api/v1/org/seals`. Andere Module starten einen Prozess mit `POST …/signature-processes/module-requests`: ein Aufruf mit
  Dokument und Personen, mehrfaches Senden schadet nicht. Ereignis `sign.process.completed`, signiert und mit Wiederholung.
- **Neue Personen** erhalten die Ordner «Formulare», «Verträge» und «Unterzeichnet erhalten».

### Stand der Umsetzung (24.12.2026)

Freigegeben von Projektverantwortliche:r im Chat am 24.12.2026, vorerst zum Testen mit erfundenen Daten. «Im Test» heisst: umgesetzt und
automatisch geprüft, Abnahme durch Projektverantwortliche:r steht aus. Was bei «In Arbeit» noch fehlt:

| Punkt | Umgesetzt | Fehlt | Issue | Status |
| --- | --- | --- | --- | --- |
| Signaturdienst (F-13, NF-01) | Anbindung an DeepSign über EduKSX-Connectors (Vertrag 2.0), geprüft gegen dessen API mit nachgebautem DeepSign; Testdienst ohne Rechtswirkung mit Code per E-Mail | Zugang und Vertrag, Probelauf mit dem echten Dienst samt Lage der Felder ([Anleitung](SIGNATURDIENST.md)), Code auf das Mobiltelefon (Sache des Anbieters) | [#10](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/10) | In Arbeit |
| Siegel (F-12) | Ablauf, Rechte, sichtbares Siegel, `_seal.pdf`, Anbindung an DeepSign | Probelauf mit dem freigeschalteten Siegel bei DeepSign | [#11](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/11) | In Arbeit |
| Abgleich (F-15, SG7, P-08) | Richtung, Intervall, Konflikte, Protokoll mit einer Test-Cloud | Profil für OneDrive in EduKSX-Connectors, Rechte je Person | [#12](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/12) | In Arbeit |
| Dateien (NF-02) | verschlüsselt mit Prüfsumme; Objektspeicher mit S3-Schnittstelle und ClamAV angebunden und erprobt ([Betriebshandbuch](BETRIEB.md)) | Infomaniak gewählt (28.12.2026): Konto, Vertrag und Probe; ClamAV im Betrieb | [#21](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/21) | In Arbeit |
| Grösse und Tempo (NF-05) | Grenze 100 MB; bei 100 MB steht die erste Seite nach 0,5 Sekunden (lokal gemessen) | – | [#19](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/19) | Erledigt |
| Rückmeldung an Module (P-09, G-11) | idempotent, signiert, mit Wiederholung | Test mit EduKSX-Time und Staffing | [#18](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/18) | In Arbeit |
| Anmeldung (G-05) | Passwort mit zweitem Faktor, Passkey, Schulkonto über OIDC (ab Werk aus), Notfallkonten; geprüft mit nachgebautem Mandanten | App-Registrierung beim Mandanten der Schule, Probe damit | [#17](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/17) | In Arbeit |
| Austritt (P-07, G-04) | Konto sperren, Ablage exportieren, Einsicht mit Begründung; automatisches Löschen nach SG10 mit Hinweis 14 Tage vorher | – | [#16](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/16) | Erledigt |
| Oberfläche nach EduKSX-UI und KONZEPT-MODULVORLAGE §4.5 bis §4.7 | Rahmen, Kopfzeile mit Suche, Ansicht, Farbschema und Kontrast, Fusszeile, Sitemap aus den Menüdaten, Pflichtseiten W1 bis W13, Angaben der Schule aus der Administration, Hilfe mit Bildern | Rechteübersicht im Konto (RO29): Baustein und Daten sind in EduKSX-UI und EduKSX-Core noch nicht veröffentlicht | [#20](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/20) | In Arbeit |
| Datenlizenz (W10) | keine Daten zur Weiternutzung, sichtbar in Fusszeile und «Rechtliches» | – | – | Im Test |

Standards: `eduksx/core` setzt DB-Standard 1.5 und API-Standard 1.1.1 um, so steht es im Manifest. Die Versionen 1.6 und 1.4 sind in
EduKSX-Architektur im Test und kommen mit einem Update von Core.

### Rechte

| Recht (Scopes) | Mitarbeitende | Siegelberechtigte (z. B. Schulverwaltung) | Module (technisch) |
|---|---|---|---|
| Ablage – `sign:{folders,documents,annotations,sync,preferences}.read/.write` | eigene Ablage | eigene Ablage | – |
| Signieren – `sign:signature-processes.write`, `sign:signature-requests.write` | ✓ | ✓ | – |
| Siegeln – `sign:seals.admin` | – | ✓ | ✓ (wenn vom Mandanten erlaubt) |
| Modulanfragen – `sign:signature-processes.write` (Client-Credentials) | – | – | ✓ |

### Schnittstellen

| Partner | Richtung | Inhalt |
| --- | --- | --- |
| EduKSX-Connectors (`apis/deepsign`) | ↔ | Prozess anlegen, Stand, unterschriebenes PDF, zurückziehen, löschen, Webhook; Siegel und Prüfung ZU PRÜFEN (nicht im Profil) |
| EduKSX-Connectors (Microsoft 365) | ↔ | Abgleich mit OneDrive je Person |
| `staffing`, `time`, `codex`, `portal`, `intranet` | → | Signaturanfragen, z. B. Pensenvereinbarung, Monatsvisum, Gesprächsprotokoll |
| `flow` | ↔ | Schritt «Unterschrift einholen» mit Rückmeldung |
| `ident` / `connect` | ← | Personen; Mobilnummer für FES nur mit Einwilligung |

### Datenschutz

Die Ablage sieht nur die Person selbst. Zugriff durch andere (z. B. bei Austritt) nur mit Begründung und Protokoll. Abgelegte
Dokumente können besonders schützenswerte Angaben enthalten: Folgenabschätzung bzw. Vorabkontrolle vor dem Echtbetrieb (DZ8).

## 7. Prüfpunkte vor dem Echtbetrieb

| Nr. | Prüfpunkt | Bereich | Status |
| --- | --- | --- | --- |
| SGN-P-01 | Signaturanbieter gewählt (anerkannt nach ZertES, Datenstandort Schweiz), Vertrag, Kosten je Signatur, Organisationszertifikat für das Siegel. | Recht | Offen |
| SGN-P-02 | Rechtliche Einordnung der Stufen für die typischen Dokumente der Schule geklärt (welche brauchen QES/Schriftform?). Vorschlag: [SIGNATURSTUFEN](SIGNATURSTUFEN.md), Bestätigung fehlt. | Recht | In Arbeit |
| SGN-P-03 | PDF/A-Konformität der Umwandlung mit Validator geprüft (PDF/A-2b); Anmerkungen korrekt eingebrannt. veraPDF bestätigt PDF/A-2b für Text, Word, Excel, Bild und PDF (24.12.2026). | Tests | Im Test |
| SGN-P-04 | Signierte Ergebnisse mit unabhängigem Validator geprüft (gültig, unverändert, Zeitstempel). | Tests | Offen |
| SGN-P-05 | Sperre signierter/versiegelter Dokumente nicht umgehbar (API, Abgleich aus der Cloud erzeugt Konflikt statt Überschreiben). | Sicherheit | Im Test |
| SGN-P-06 | Zugriff auf persönliche Ablage durch Dritte ausgeschlossen bzw. nur protokolliert mit Begründung (z. B. Austritt). | Datenschutz | Im Test |
| SGN-P-07 | Vorgehen bei Austritt festgelegt (Ablage übergeben, exportieren, löschen nach Frist). | Datenschutz | Erledigt |
| SGN-P-08 | Cloud-Abgleich: Rechte pro Person, keine organisationsweiten Schreibrechte; Konflikte und Löschungen getestet. | Sicherheit | In Arbeit |
| SGN-P-09 | Modul-Anfragen idempotent, Rückruf signiert; Ende-zu-Ende-Test mit EduKSX-Time (Monatsvisum) und Staffing (Pensenvereinbarung). | Schnittstellen | In Arbeit |
| SGN-P-10 | Fremdkomponenten (Rendering, Konverter) im Verzeichnis `third-party.json` mit Lizenz und Pflege eingetragen. | Betrieb | Im Test |

Gemeinsame Prüfpunkte aller Module:

| Nr. | Prüfpunkt | Bereich | Status |
| --- | --- | --- | --- |
| G-01 | Datenschutz-Folgenabschätzung bzw. Vorabkontrolle nach IDG Kanton Zürich geprüft; Verzeichnis der Bearbeitungstätigkeiten nachgeführt. | Datenschutz | In Arbeit |
| G-02 | ISDS-Konzept (Schutzbedarf, Massnahmen) erstellt ([Entwurf](SICHERHEITSKONZEPT.md), Prüfung durch Fachperson fehlt); Personendaten nur so viele wie nötig (Datenminimierung). | Datenschutz | In Arbeit |
| G-03 | Datenhaltung und Sicherungen in der Schweiz; Auftragsbearbeitungsvertrag mit dem Betreiber. | Datenschutz | Offen |
| G-04 | Aufbewahrungs- und Löschfristen je Tabelle festgelegt (Archivgesetz, Personalrecht), Löschung bzw. Anonymisierung automatisiert. | Datenschutz | Im Test |
| G-05 | Anmeldung nach KONZEPT-ANMELDUNG umgesetzt: Passkey für Erwachsene (AN13), vor dem Echtbetrieb OIDC mit dem Mandanten der Schule (AN12), Ident als weiterer Anbieter; zwei Notfallkonten. | Sicherheit | In Arbeit |
| G-06 | Mandantentrennung technisch durchgesetzt und mit Tests über zwei Mandanten belegt. Eine Instanz je Organisation, dazu ein Filter in jeder Abfrage; Row-Level-Security ist nach DB-Standard B1 für isolierte Module nicht verlangt. | Sicherheit | Im Test |
| G-07 | Rechte-Matrix umgesetzt und je Rolle automatisiert getestet (positiv und negativ). | Sicherheit | Im Test |
| G-08 | Änderungsprotokoll (wer, wann, alt/neu) für alle fachlichen Tabellen; Protokolle manipulationssicher und mit Frist. | Sicherheit | Im Test |
| G-09 | Sicherheitsprüfung (OWASP ASVS Stufe 2, Penetrationstest) ohne offene hohe Befunde ([Selbstprüfung](SICHERHEITSKONZEPT.md) gemacht, unabhängige Prüfung fehlt); CodeQL und Abhängigkeitsprüfung grün. | Sicherheit | In Arbeit |
| G-10 | OpenAPI-Beschreibung vollständig, Konformitätstests gegen die laufende API grün (Fehlerformat, ETag/If-Match, Seiten). | Schnittstellen | Im Test |
| G-11 | Ereignisse an andere Module beschrieben, mit Wiederholung bei Ausfall und Idempotenz. | Schnittstellen | In Arbeit |
| G-12 | Barrierefreiheit WCAG 2.1 AA geprüft (Tastatur, Screenreader, Kontrast, Status nicht nur über Farbe). | Bedienung | In Arbeit |
| G-13 | Auftritt nach CI MarKusSXCH; keine Fremd-/Herstellernamen; Begriffe über EduKSX-Glossary. | Bedienung | Im Test |
| G-14 | Sicherung und Wiederherstellung getestet (Probe 24.12.2026); RTO/RPO dokumentiert und eingehalten (RPO braucht WAL-Archivierung im Betrieb). | Betrieb | In Arbeit |
| G-15 | Überwachung (Verfügbarkeit, Fehler, Laufzeiten) ohne Personendaten in Protokollen; [Betriebshandbuch](BETRIEB.md) vorhanden. | Betrieb | Im Test |
| G-16 | Datenübernahme aus Prototyp bzw. Altsystem getestet; Testdaten des Prototyps nicht in der Produktion. Nicht anwendbar: Prototyp ohne echte Daten, kein Altsystem; Testdaten sind in Produktion gesperrt. | Betrieb | Im Test |
| G-17 | Abnahme durch Projektverantwortliche:r mit Pilotschule; Schulung und Hilfetexte bereit. | Abnahme | Offen |

## 8. Offene Punkte

| Punkt | Verbindlichkeit | Status |
| --- | --- | --- |
| Vertrag und Kosten je Signatur, Organisationszertifikat für das Siegel ([#10](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/10), [#11](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/11)) | OFFEN | Offen |
| Welche Dokumente der Schule brauchen welche Signaturstufe? ([#15](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/15)): Vorschlag in [SIGNATURSTUFEN](SIGNATURSTUFEN.md) | ZU PRÜFEN | In Arbeit |
| Komponenten für PDF-Anzeige (pdf.js), Word-Bearbeitung (eigener Code) und PDF/A-Umwandlung (LibreOffice, Ghostscript, qpdf), Lizenzen in `docs/third-party.json` | ZU PRÜFEN | Im Test |
| Lage der Felder beim Anbieter: EduKSX-Connectors verlangt Punkte ab dem unteren Rand, so umgesetzt; am Testkonto zu bestätigen ([#10](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/10)) | ZU PRÜFEN | Offen |

## 9. Quellen

| Was | Wo |
| --- | --- |
| Klickbarer Prototyp | <https://markuskeller8200.github.io/EduKSX-Prototyp/signatur/> |
| Code und README des Prototyps | [`prototypen/signatur`](https://github.com/MarkusKeller8200/EduKSX-Prototyp/tree/68d93d22215ca56be4c53d2a5ce634650fb8dbab/prototypen/signatur) |
| Pflichtenheft (Ausgangslage dieses Konzepts) | [`docs/umsetzung/sign/PFLICHTENHEFT.md`](https://github.com/MarkusKeller8200/EduKSX-Prototyp/blob/68d93d22215ca56be4c53d2a5ce634650fb8dbab/docs/umsetzung/sign/PFLICHTENHEFT.md) |
| Datenbankstruktur (SQL) | [`docs/umsetzung/sign/datenbank.sql`](https://github.com/MarkusKeller8200/EduKSX-Prototyp/blob/68d93d22215ca56be4c53d2a5ce634650fb8dbab/docs/umsetzung/sign/datenbank.sql) |
| API-Beschreibung (OpenAPI) | [`docs/umsetzung/sign/openapi.yaml`](https://github.com/MarkusKeller8200/EduKSX-Prototyp/blob/68d93d22215ca56be4c53d2a5ce634650fb8dbab/docs/umsetzung/sign/openapi.yaml) |
| Vertrag für die Unterschrift über Connectors | [spec/README.md](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/spec/README.md) |
| Konventionen Datenbank und API | [`docs/umsetzung/README.md`](https://github.com/MarkusKeller8200/EduKSX-Prototyp/blob/68d93d22215ca56be4c53d2a5ce634650fb8dbab/docs/umsetzung/README.md) |

Die Links zeigen auf den Stand 68d93d2 vom 17.12.2026. SQL und OpenAPI sind bewusst nur verlinkt, damit es keine zweite Fassung
gibt; sie kommen erst mit dem Grundgerüst als Migrationen und `openapi/sign-v1.json` in dieses Repository. Dazu ausgewertet:
die Chats des Projekts «EduKSX-Prototyp» bis 15.12.2026.

## 10. Verlauf

- 2026-12-28: SG5, SG6 und SG7 per Kachel beschlossen.
- 2026-12-24: SG8, SG9 und SG10 (Fristen) per Kachel entschieden und umgesetzt; Schulkonto, Notfallkonten, Sicherung, Betriebshandbuch,
  Sicherheitskonzept und Vorschlag zu den Signaturstufen ergänzt.
- 2026-12-24: SGN-F-04 um Kästchen, sichtbare Unterschrift und Herunterladen mit Einträgen ergänzt (Auftrag im Chat, #23).
- 2026-12-24: Konzeptentwurf aus Prototyp 0.2.4, Pflichtenheft und Chats zusammengeführt; SG3 per Kachel entschieden.
