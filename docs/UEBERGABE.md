# Übergabe an einen neuen Chat – EduKSX-Sign

Stand: **2026-12-24** – erste Fassung des Moduls, kein Release. [PROJEKTSTAND.md](PROJEKTSTAND.md) (aktuell),
[PROJEKTSTAND-ARCHIV.md](PROJEKTSTAND-ARCHIV.md) (Verlauf), Konzept in [KONZEPT-SIGN.md](KONZEPT-SIGN.md). Bei jeder Übergabe nachführen.

## Start nächster Chat (Übergabe 2026-12-24)

**Zuerst lesen:** CLAUDE.md → AGENTS.md → dieser Abschnitt → PROJEKTSTAND.md → KONZEPT-SIGN.md.

**Stand Code und CI**

- Das ganze Modul liegt im Branch `claude/project-thread-6rfkw1`; Merge nur durch bzw. nach Freigabe von Projektverantwortliche:r.
- Letztes Release: keines. `VERSION` bleibt unverändert bis zur Freigabe.
- Prüfen: `composer ci:check` (84 Tests, parallel rund 7 Sekunden).

**Offene Punkte**

| Punkt | Wer | Status |
| --- | --- | --- |
| Modul lokal testen (`scripts/deploy-lokal.sh`) und abnehmen | Projektverantwortliche:r | Offen |
| Einstellungen auf GitHub anwenden (Regeln für `main`, Beschreibung, Umgebungen, Dependabot): Workflow «Einstellungen anwenden» oder `apply.py --nur-github` | Projektverantwortliche:r | Offen |
| DSFA bzw. Vorabkontrolle (#2) | Projektverantwortliche:r | Offen |
| Profile für Siegel und OneDrive in EduKSX-Connectors | EduKSX-Connectors | Offen |
| Modulkarte `sign` nachführen (SG3: eigene Ablage) | EduKSX-Architektur | Offen |
| SG8, SG9, Austritt und Fristen entscheiden | Projektverantwortliche:r | Offen |

**Hinweise für die Arbeit**

- Neue Rechte in `config/eduksx.php`, danach `php artisan eduksx:rollen-rechte`. Neue Tabellenfelder brauchen einen Eintrag im Datenkatalog.
- `openapi/sign-v1.json` wird von Hand gepflegt; `ConformanceTest` vergleicht sie mit den Routen.
- Bricht ein Auftrag an den Signaturdienst mitten im Aufruf ab, endet der Prozess als fehlgeschlagen und wird nie von selbst nochmals
  gesendet: Es ist offen, ob Einladungen hinausgingen. Vor einem neuen Versuch beim Anbieter nachsehen.
- Umlaute in Dateinamen und Word-Umwandlung brauchen die Schriften aus dem Image; in der Entwicklung `php artisan sign:werkzeuge`.

**Arbeitsregeln** (siehe AGENTS.md): Jedes Thema als Issue mit `triage`, Releases, Tags und `VERSION` nur nach Freigabe, Löschen nur nach Rückfrage.

## Sitzungen

### Sitzung 2026-12-24 – Modul erstellt

- Blueprint angewendet, Modul nach KONZEPT-SIGN umgesetzt, geprüft und dokumentiert.
- Vorlage: EduKSX-Planner enthält nur Konzepte und keinen Code. Als Vorlage diente der klickbare Prototyp «signatur» in EduKSX-Prototyp.

## Entscheide

- Entscheid 2026-12-24 (Projektverantwortliche:r, Chat): Umsetzung des Moduls freigegeben; der Container heisst `eduksx-signr`.
