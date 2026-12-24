# EduKSX-Sign

Unterschriften. Teil der EduKSX-Plattform.

Dokumente ablegen, ausfüllen, unterschreiben und versiegeln: für jede Mitarbeiterin und jeden Mitarbeiter, und als Dienst für die anderen EduKSX-Module.

> **Stand 24.12.2026: zum Testen, nicht für den Echtbetrieb.** Nur erfundene Daten verwenden. Unterschriften und Siegel des
> Testdiensts haben keine Rechtswirkung. Was fehlt, steht im [Konzept](docs/KONZEPT-SIGN.md#stand-der-umsetzung-24122026).

## Im eigenen Docker starten

Voraussetzung: Git und Docker (Windows: Git for Windows und Docker Desktop).

- **Windows:** `scripts\deploy-lokal.cmd` doppelklicken.
- **macOS, Linux, Git Bash:** `bash scripts/deploy-lokal.sh`

Das Skript holt den Stand von GitHub in eine eigene Kopie, führt den Arbeits-Branch lokal mit `main` zusammen, baut das Image und
startet den Container `eduksx-signr` auf <http://localhost:8085>. Beim ersten Mal legt es drei
Testkonten an und schreibt ihre Startpasswörter in die Datei `eduksx-signr-startpasswoerter.txt` im eigenen Benutzerordner (Windows:
`C:\Users\<Name>\`). Sie liegt nur dort; nach der ersten Anmeldung löschen. Ein zweiter Aufruf ersetzt den Container; die Daten bleiben. Startet der neue Stand nicht, läuft der vorherige weiter.

| Aufruf | Wirkung |
| --- | --- |
| `--neue-passwoerter` | nur die Testkonten zurücksetzen und die Datei neu schreiben |
| `--codes` | Bestätigungscodes der letzten 15 Minuten zeigen (Mails gehen ins Protokoll) |
| `--nur-main` | nur `main` |
| `--branch <name>` | anderer Branch |
| `--pr-mergen` | nach dem Start den Pull Request auf GitHub mergen, mit Rückfrage; braucht `gh` und grüne Prüfungen |

Name, Port, Branch und Ordner stehen am Anfang des Skripts. Der Name des Containers steht nur dort.

## Entwickeln

PHP 8.5, Composer, Node 26, dazu LibreOffice, Ghostscript, qpdf und Poppler.

```bash
composer setup                      # Abhängigkeiten, .env, Datenbank, Oberfläche
php artisan sign:testdaten          # Testkonten mit Startpasswort (nur local)
php artisan sign:werkzeuge          # Programme für die Umwandlung prüfen
php artisan sign:signaturdienst     # Anbindung an DeepSign prüfen, ohne ein Dokument zu senden (docs/SIGNATURDIENST.md)
composer dev                        # Server, Warteschlange, Oberfläche
composer ci:check                   # alle Prüfungen
bash scripts/tests-parallel.sh      # nur die Tests, parallel
```

## Betrieb

Der Container enthält Webserver, Warteschlange und Zeitplan (`SIGN_ROLE=alles`); getrennt mit `web`, `worker`, `scheduler`. Alle
Einstellungen stehen mit Erklärung in [`.env.example`](.env.example). In Produktion sind `APP_KEY`, `SIGN_FILES_KEY` und eine
Virenprüfung Pflicht, die Testdienste sind gesperrt. **`SIGN_FILES_KEY` getrennt sichern:** Ohne ihn ist kein Dokument mehr lesbar.
Einrichtung, Sicherung, Überwachung und Störungen: [Betriebshandbuch](docs/BETRIEB.md).

## Dokumentation

- [Konzept](docs/KONZEPT-SIGN.md) · [Projektstand](docs/PROJEKTSTAND.md) · [Übergabe](docs/UEBERGABE.md) · [Changelog](CHANGELOG.md)
- [Schnittstelle](openapi/sign-v1.json) · [Rollen und Rechte](docs/ROLLEN-RECHTE.md)
- Datenschutz: [Verzeichnis](docs/DATENSCHUTZ-VERZEICHNIS.md) · [Folgenabschätzung](docs/DATENSCHUTZ-FOLGENABSCHAETZUNG.md) · [Nachweis ISMS](docs/NACHWEIS-ISMS.md)
- [Betriebshandbuch](docs/BETRIEB.md) · [Sicherheitskonzept](docs/SICHERHEITSKONZEPT.md) · [Signaturstufen](docs/SIGNATURSTUFEN.md)
- [Fremde Komponenten und Lizenzen](docs/LIZENZEN.md)

Plattformweite Vorgaben stehen in [EduKSX-Architektur](https://github.com/MarkusKeller8200/EduKSX-Architektur). Den klickbaren
Prototyp gibt es in [EduKSX-Prototyp](https://github.com/MarkusKeller8200/EduKSX-Prototyp).
