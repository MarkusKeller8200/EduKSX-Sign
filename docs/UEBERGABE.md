# Übergabe an einen neuen Chat – EduKSX-Sign

Stand: **2026-12-24** – erste Fassung des Moduls, kein Release. [PROJEKTSTAND.md](PROJEKTSTAND.md) (aktuell),
[PROJEKTSTAND-ARCHIV.md](PROJEKTSTAND-ARCHIV.md) (Verlauf), Konzept in [KONZEPT-SIGN.md](KONZEPT-SIGN.md). Bei jeder Übergabe nachführen.

## Start nächster Chat (Übergabe 2026-12-24)

**Zuerst lesen:** CLAUDE.md → AGENTS.md → dieser Abschnitt → PROJEKTSTAND.md → KONZEPT-SIGN.md.

**Stand Code und CI**

- Das Modul liegt auf `main` (PR 3 vom 24.12.2026). Nachträge aus der Fünf-Punkte-Prüfung kommen als eigener PR.
- Die Einstellungen auf GitHub sind angewendet: `main` ist geschützt (PR, Prüfungen `ci` und `postgres`, nur Squash oder Rebase).
- Letztes Release: keines. `VERSION` bleibt unverändert bis zur Freigabe.
- Prüfen: `composer ci:check` (98 Tests, parallel rund 7 Sekunden).

**Offene Punkte**

| Punkt | Wer | Issue | Status |
| --- | --- | --- | --- |
| Modul lokal testen (`scripts/deploy-lokal.cmd`) und abnehmen, Meilenstein 0.1.0 | Projektverantwortliche:r | [#9](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/9) | Offen |
| PDF-Editor testen: Kästchen, Unterschrift, Herunterladen mit Einträgen, Meilenstein 0.1.0 | Projektverantwortliche:r | [#23](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/23) | Im Test |
| DSFA bzw. Vorabkontrolle, Meilenstein 0.1.0 | Projektverantwortliche:r | [#2](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/2) | Offen |
| Fremdkomponenten bestätigen | Projektverantwortliche:r | [#4](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/4) | Offen |
| Konformität: nach dem Merge «Konformität prüfen» nochmals laufen lassen | Agent | [#5](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/5) | In Arbeit |
| Signaturdienst: Zugang zu DeepSign beschaffen, Vertrag und Probelauf nach [SIGNATURDIENST.md](SIGNATURDIENST.md) | Projektverantwortliche:r | [#10](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/10) | Offen |
| Siegel: Profil und Zertifikat | EduKSX-Connectors, Projektverantwortliche:r | [#11](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/11) | Offen |
| Abgleich mit OneDrive: Profil | EduKSX-Connectors | [#12](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/12) | Offen |
| Entscheid SG8, Bild der Unterschrift | Projektverantwortliche:r | [#13](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/13) | Offen |
| Entscheid SG9, externe Personen | Projektverantwortliche:r | [#14](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/14) | Offen |
| Signaturstufen für die Dokumente der Schule | Projektverantwortliche:r | [#15](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/15) | Offen |
| Austritt und Fristen | Projektverantwortliche:r | [#16](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/16) | Offen |
| Anmeldung über OIDC, Notfallkonten | Agent nach Freigabe | [#17](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/17) | Offen |
| Test mit EduKSX-Time und Staffing | Agent nach Freigabe | [#18](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/18) | Offen |
| Grosse Dateien messen | Agent nach Freigabe | [#19](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/19) | Offen |
| Rechteübersicht im Konto, fertige Version von `@eduksx/ui` | wartet auf EduKSX-UI und EduKSX-Core | [#20](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/20) | Offen |
| Betrieb: Speicher, Virenprüfung, Mandantentrennung | Projektverantwortliche:r | [#21](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/21) | Offen |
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

## Entscheide

- Entscheid 2026-12-24 (Projektverantwortliche:r, Chat): PDF-Editor mit Text, Kästchen, Haken, Datum und Unterschrift; Unterschrift mit
  Finger, Stift oder als Text. SG8 (gespeichertes Bild) bleibt offen.
- Entscheid 2026-12-24 (Projektverantwortliche:r, Chat): Umsetzung des Moduls freigegeben; der Container heisst `eduksx-signr`.
