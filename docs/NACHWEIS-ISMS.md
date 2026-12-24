# Nachweis für das ISMS der Schule – Modul `sign`

Nach EduKSX-Architektur, Vorlage AUFTRAGSBEARBEITUNG-ZH Teil D. Stand: 2026-12-24, Entwurf.

| Anforderung | Erfüllt durch das Modul | Erfüllt durch den Betrieb | Aufgabe der Schule | Status |
| --- | --- | --- | --- | --- |
| Zugriffsschutz | [Rollen und Rechte](ROLLEN-RECHTE.md), zweiter Faktor für alle Konten | Härtung, Zugang zum Server | Rollen zuweisen, Austritte melden | In Arbeit |
| Protokollierung | Sicherheitsprotokoll, Einsicht in fremde Ablagen, Verlauf je Prozess | Aufbewahrung, Auswertung | Protokolle kontrollieren | In Arbeit |
| Verschlüsselung | Dateien in der Ablage, Sitzungen, Geheimnisse | TLS, Schlüssel getrennt aufbewahren | – | In Arbeit |
| Datensicherung | Kopie der SQLite-Datenbank vor jeder Migration | tägliche Sicherung von Datenbank, Dateien und Schlüsseln, Probe der Wiederherstellung | – | Offen |
| Schutz vor Schadsoftware | Prüfung beim Hochladen, ohne ClamAV kein Hochladen in Produktion | ClamAV betreiben und aktuell halten | – | In Arbeit |
| Schwachstellen | Dependabot, CodeQL, `composer audit`, `npm audit` | Updates einspielen | – | In Arbeit |
