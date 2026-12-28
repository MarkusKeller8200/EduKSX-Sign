# Übergabe an einen neuen Chat – EduKSX-Sign

Stand: **2026-12-24** – erste Fassung des Moduls, kein Release. [PROJEKTSTAND.md](PROJEKTSTAND.md) (aktuell),
[PROJEKTSTAND-ARCHIV.md](PROJEKTSTAND-ARCHIV.md) (Verlauf), Konzept in [KONZEPT-SIGN.md](KONZEPT-SIGN.md). Bei jeder Übergabe nachführen.

## Start nächster Chat (Übergabe 2026-12-24)

**Zuerst lesen:** CLAUDE.md → AGENTS.md → dieser Abschnitt → PROJEKTSTAND.md → KONZEPT-SIGN.md.

**Stand Code und CI**

- Das Modul liegt auf `main` (PR 3, 22, 24 und 25 vom 24.12.2026). Die übrigen Punkte aus dem Konzept kommen als eigener PR.
- Die Einstellungen auf GitHub sind angewendet: `main` ist geschützt (PR, Prüfungen `ci` und `postgres`, nur Squash oder Rebase).
- Letztes Release: keines. `VERSION` bleibt unverändert bis zur Freigabe.
- Prüfen: `composer ci:check` (123 Tests, parallel rund 7 Sekunden).

**Offene Punkte**

| Punkt | Wer | Issue | Status |
| --- | --- | --- | --- |
| Modul lokal testen (`scripts/deploy-lokal.cmd`) und abnehmen, Meilenstein 0.1.0 | Projektverantwortliche:r | [#9](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/9) | Offen |
| PDF-Editor testen, Meilenstein 0.1.0 | Projektverantwortliche:r | [#23](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/23) | Im Test |
| Gespeicherte Unterschrift testen (SG8) | Projektverantwortliche:r | [#13](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/13) | Im Test |
| Externe Personen: beschlossen, folgt mit EduKSX-Portal (SG9) | Projektverantwortliche:r | [#14](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/14) | Im Test |
| Fristen und Löschen testen | Projektverantwortliche:r | [#16](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/16) | Im Test |
| Grosse Dateien: gemessen, Ziel erreicht | Projektverantwortliche:r | [#19](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/19) | Im Test |
| Schulkonto: App bei Entra registrieren, Probe nach [BETRIEB.md](BETRIEB.md) Abschnitt 4 | Projektverantwortliche:r | [#17](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/17) | In Arbeit |
| Betrieb: Anbieter für den Speicher in der Schweiz, ClamAV, WAL-Archivierung, Sicherung der Dateien und Schlüssel | Projektverantwortliche:r | [#21](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/21) | In Arbeit |
| Signaturstufen: Vorschlag [SIGNATURSTUFEN.md](SIGNATURSTUFEN.md) rechtlich bestätigen | Projektverantwortliche:r | [#15](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/15) | In Arbeit |
| DSFA bzw. Vorabkontrolle mit Fachperson, dazu [SICHERHEITSKONZEPT.md](SICHERHEITSKONZEPT.md), Meilenstein 0.1.0 | Projektverantwortliche:r | [#2](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/2) | Offen |
| Fremdkomponenten bestätigen | Projektverantwortliche:r | [#4](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/4) | Offen |
| Signaturdienst: Zugang zu DeepSign beschaffen, Vertrag und Probelauf nach [SIGNATURDIENST.md](SIGNATURDIENST.md) | Projektverantwortliche:r | [#10](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/10) | Offen |
| Siegel: angebunden, Probelauf mit dem freigeschalteten Siegel nach [SIGNATURDIENST.md](SIGNATURDIENST.md) | Projektverantwortliche:r | [#11](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/11) | In Arbeit |
| Abgleich mit OneDrive: Profil | EduKSX-Connectors | [#12](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/12) | Offen |
| Test mit EduKSX-Time und Staffing | wartet auf diese Module | [#18](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/18) | Offen |
| Rechteübersicht im Konto, fertige Version von `@eduksx/ui` | wartet auf EduKSX-UI und EduKSX-Core | [#20](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/20) | Offen |
| Modulkarte `sign` nachführen (SG3: eigene Ablage) | EduKSX-Architektur | – | Offen |

**Hinweise für die Arbeit**

- Neue Rechte in `config/eduksx.php`, danach `php artisan eduksx:rollen-rechte`. Neue Tabellenfelder brauchen einen Eintrag im Datenkatalog.
- `openapi/sign-v1.json` wird von Hand gepflegt; `ConformanceTest` vergleicht sie mit den Routen.
- Bricht ein Auftrag an den Signaturdienst mitten im Aufruf ab, endet der Prozess als fehlgeschlagen und wird nie von selbst nochmals
  gesendet: Es ist offen, ob Einladungen hinausgingen. Vor einem neuen Versuch beim Anbieter nachsehen.
- Umlaute in Dateinamen und Word-Umwandlung brauchen die Schriften aus dem Image; in der Entwicklung `php artisan sign:werkzeuge`.

- Neue Seiten in `resources/js/lib/nav.tsx` (Menü) oder `sitemap-pages.ts` (ohne Menüpunkt) eintragen, sonst scheitert `SitemapTest`.
- Bei jeder Version «Das ist neu» in `resources/js/pages/info/versionen.tsx` ergänzen. Ändert sich eine Seite sichtbar, die Bilder der
  Hilfe (`public/images/hilfe`) mit erfundenen Daten neu aufnehmen.
- `scripts/deploy-lokal.sh` schreibt die Startpasswörter der Testkonten nach `eduksx-signr-startpasswoerter.txt` im Benutzerordner. Der
  Inhalt gehört nie in Chat, Issue oder Repository.
- Tabellen auf SQLite sind STRICT: neue Spalten nur mit `StrictSchema::addColumns`, Prüfregeln so schreiben, dass sie auch auf PostgreSQL
  gelten (`in (false, true)` statt `in (0, 1)`).
- Neue Tabellen mit Personendaten brauchen einen Platz in `PersonExport`, im Datenkatalog und, falls endgültig gelöscht wird, in
  `app/Support/Erasures.php`.

**Arbeitsregeln** (siehe AGENTS.md): Jedes Thema als Issue mit `triage`, Releases, Tags und `VERSION` nur nach Freigabe, Löschen nur nach Rückfrage.

## Sitzungen

### Sitzung 2026-12-24 – Modul erstellt

- Blueprint angewendet, Modul nach KONZEPT-SIGN umgesetzt, geprüft und dokumentiert.
- Vorlage: EduKSX-Planner enthält nur Konzepte und keinen Code. Als Vorlage diente der klickbare Prototyp «signatur» in EduKSX-Prototyp.

### Sitzung 2026-12-24 (2) – Fünf-Punkte-Prüfung

- Oberfläche mit EduKSX-UI und KONZEPT-MODULVORLAGE verglichen, Lücken geschlossen. Datei mit Startpasswörtern, Issues und Meilensteine
  ergänzt. Fehler «database is locked» bei gleichzeitigen Anmeldungen mit SQLite behoben.

### Sitzung 2026-12-24 (3) – DeepSign

- Treiber `connectors` an den Vertrag 2.0 von EduKSX-Connectors angepasst (neue Pfade unter `/api/v1`, Feldhöhe ab dem unteren Rand,
  Stufe SES als `timestamp`). Mit den alten Pfaden hätte kein Auftrag geklappt. Dazu Erinnern über DeepSign, Löschen nach der Abholung,
  Meldungen ohne Verzögerung, Grenze 40 MB und `sign:signaturdienst`.
- Geprüft gegen die Deepsign-API 0.5.0 aus EduKSX-Connectors mit nachgebautem DeepSign, noch nicht mit dem echten Dienst.

### Sitzung 2026-12-24 (4) – PDF-Editor

- Werkzeuge im Dokument beschriftet, Kästchen und sichtbare Unterschrift ergänzt, Herunterladen mit Einträgen (#23).
- `resources/js/components/annotation-marks.tsx` und `app/Pdf/Overlay.php` zeichnen dasselbe: Masse immer an beiden Stellen ändern.
  Das Format der gezeichneten Unterschrift steht in `app/Pdf/Handwriting.php` und `resources/js/lib/handwriting.ts`.

### Sitzung 2026-12-24 (5) – Rest aus dem Konzept

- Umgesetzt: Löschfristen, gespeicherte Unterschrift, Anmeldung mit dem Schulkonto und Notfallkonten, Sicherung mit Löschregister,
  Objektspeicher mit S3, schneller Aufbau grosser PDF, Höchstdauer einer Sitzung, Tests zu Mandanten und Rechten.
- Zwei Lücken geschlossen: Protokolle von Abgleich und Prozessen hatten keinen Filter nach Organisation.
- Neue Unterlagen: Betriebshandbuch, Sicherheitskonzept mit ASVS-Selbstprüfung, Vorschlag zu den Signaturstufen.
- Unabhängige Datenschutzprüfung mit neun Befunden, alle behoben: [DATENSCHUTZ-AUFLAGEN.md](DATENSCHUTZ-AUFLAGEN.md).
- Das Schulkonto ist nur mit einem nachgebauten Mandanten geprüft, der Objektspeicher nur mit SeaweedFS.

## Entscheide

- Entscheid 2026-12-28 (Projektverantwortliche:r, Kacheln): SG5 bis SG7 beschlossen; Fremdkomponenten bestätigt (#4); gemeinsame Skills
  aus EduKSX-Registry für 0.2.0; Anfrage an die Datenschutzstelle vorbereiten (#2).
- Entscheid 2026-12-28 (Projektverantwortliche:r, Kacheln): DeepSign und das freigeschaltete Siegel mit dem bestehenden Vertrag testen
  (#10, #11), nur mit erfundenen Dokumenten; Signaturstufen als unbestätigter Vorschlag in der Hilfe (#15); Schulkonto direkt im
  Mandanten der Schule (#17); Speicher bei einem Schweizer Anbieter, zuerst drei vergleichen (#21).
- Entscheid 2026-12-24 (Projektverantwortliche:r, Kacheln): Ablage 90 Tage nach Sperrung, Nachweise 10 Jahre (SG10); Unterschrift
  freiwillig im Konto speichern (SG8); externe Personen später über EduKSX-Portal (SG9).
- Entscheid 2026-12-24 (Projektverantwortliche:r, Chat): PDF-Editor mit Text, Kästchen, Haken, Datum und Unterschrift; Unterschrift mit
  Finger, Stift oder als Text. SG8 später am selben Tag entschieden.
- Entscheid 2026-12-24 (Projektverantwortliche:r, Chat): Umsetzung des Moduls freigegeben; der Container heisst `eduksx-signr`.

### Sitzung 2026-12-28 – Blueprint 0.17.0 und EduKSX-UI 0.18.0

- Blueprint von 0.17.0-beta.1 auf 0.17.0, `@eduksx/ui` von 0.14.0-beta.1 auf 0.18.0. Alle Punkte «Übernahme nötig» dazwischen geprüft.
- Bei jedem Update von `@eduksx/ui` den Text von `colorSchemeInitScript()` nach `resources/views/partials/color-scheme.blade.php` übernehmen.
- Kommt später eine Content-Security-Policy dazu, muss sie `img-src data:` erlauben (Modul-Symbole).
- `[lokal] aktiv` steht auf «auto»: `docker/lokal.sh` (Blueprint #246) fehlt noch, «Konformität prüfen» weist darauf hin. Bis dahin gilt
  `scripts/deploy-lokal.sh`.
