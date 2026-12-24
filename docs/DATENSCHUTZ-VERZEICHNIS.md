# Verzeichnis der Bearbeitungen – Modul `sign`

Nach der Vorlage aus EduKSX-Architektur (Modulvorlage 4.3). Arbeitshilfe, keine Rechtsberatung. Nur erfundene Beispiele.

Stand: 2026-12-24 · Modulversion: unveröffentlicht · Geprüft durch Fachperson: **OFFEN** · Status: In Arbeit

## 1. Angaben zum Modul

| Feld | Inhalt | Status |
| --- | --- | --- |
| Modul | `sign`, EduKSX-Sign | Im Test |
| Betriebsart | isoliert: eine Instanz je Organisation | Im Test |
| Verantwortliche | die Schule bzw. Gemeinde als öffentliches Organ | Offen |
| Auftragsbearbeitungsvertrag | OFFEN (Betrieb, Signaturdienst) | Offen |
| Anwendbares Recht | IDG Kanton Zürich | Offen |
| Höchste Datenklasse | besonders schützenswert: Dokumente können alles enthalten | Im Test |
| Folgenabschätzung nötig? | ja, siehe [Folgenabschätzung](DATENSCHUTZ-FOLGENABSCHAETZUNG.md) | In Arbeit |
| Datenort | Schweiz verlangt, Anbieter OFFEN | Offen |

## 2. Bearbeitungen

Rechtsgrundlage je Zeile: OFFEN, zu klären mit Fachperson (#2).

| Zweck | Betroffene | Datenkategorien | Tabellen | Empfänger | Löschfrist | Status |
| --- | --- | --- | --- | --- | --- | --- |
| Persönliche Arbeitsablage | Mitarbeitende; in Dokumenten genannte Personen | Dateien, Dateinamen, Anmerkungen, sichtbare Unterschrift auf einem Dokument (Linien oder Name) | `folders`, `documents`, `document_versions`, `document_annotations` | nur die Person selbst | Person löscht selbst; sonst 90 Tage nach Sperrung des Kontos | Im Test |
| Sichtbare Unterschrift wiederverwenden (freiwillig) | Mitarbeitende | Linien der Unterschrift bzw. Name, verschlüsselt | `saved_signatures` | nur die Person selbst | Person löscht jederzeit; sonst mit dem Konto | Im Test |
| Unterschriften einholen | Startende, Unterzeichnende, Genehmigende | Name, E-Mail, Zeitpunkte, Prüfsummen, Begründung einer Ablehnung | `signature_processes`, `signature_process_*`, `signature_requests`, `signatures` | Beteiligte; anfragendes Modul; Signaturdienst (E-Mail, Dokument) | Arbeitsfassung und Dateien aus Modulen 90 Tage nach Abschluss; Nachweis 10 Jahre nach Abschluss | Im Test |
| Siegel | Mitarbeitende mit Siegelrecht | Zeitpunkt, Prüfsumme, Person | `seals` | Signaturdienst (später) | 10 Jahre | In Arbeit |
| Abgleich mit Cloud-Ablage | Mitarbeitende | Dateien des gewählten Ordners, Protokoll | `sync_settings`, `sync_items`, `sync_events` | Microsoft 365 der Schule über EduKSX-Connectors (später) | Protokoll 90 Tage | In Arbeit |
| Konten und Anmeldung | Mitarbeitende | Name, E-Mail, Rolle, zweiter Faktor, Passkeys; bei Anmeldung mit dem Schulkonto dessen Kennung | `users`, `passkeys`, `identity_links` und Tabellen von `eduksx/core` | Microsoft Entra der Schule, falls eingerichtet (nur Anmeldung) | 90 Tage nach Sperrung des Kontos | Im Test |
| Einsicht in fremde Ablage | Mitarbeitende | Begründung, Zeitraum, Zugriffe | `storage_access_grants`, Sicherheitsprotokoll | Administration; die betroffene Person sieht jeden Zugriff unter «Mein Konto» | nach Sicherheitsprotokoll | Im Test |

## 3. Bekanntgaben und Unterauftragnehmer

| Empfänger | Zweck | Daten | Ort | Vertrag | Status |
| --- | --- | --- | --- | --- | --- |
| Signaturdienst über EduKSX-Connectors | Unterschriften FES und QES | Dokument, E-Mail der Unterzeichnenden; kein Titel, kein Dateiname | Schweiz verlangt | OFFEN | Offen |
| Anfragendes Modul | Rückmeldung | Kennung, Stand, Prüfsumme; Dokument nur auf Abruf | Plattform | – | Im Test |

KI-Dienste erhalten keine Daten.

## 4. Technische und organisatorische Massnahmen

| Massnahme | Status |
| --- | --- |
| Dateien je Datei verschlüsselt, Prüfsumme je Version, Schlüssel getrennt von der Datenbank | Im Test |
| Zugriff immer über das einzelne Recht und die besitzende Person; zweiter Faktor Pflicht | Im Test |
| Einsicht in fremde Ablage nur mit Begründung, 24 Stunden, mit Protokoll | Im Test |
| Dokument nach Ablehnung, Rückzug oder Verfall für Beteiligte nicht mehr lesbar | Im Test |
| Virenprüfung vor dem Ablegen, in Produktion Pflicht | In Arbeit |
| Sicherung verschlüsselt, Wiederherstellung mit Löschregister geprobt ([Betriebshandbuch](BETRIEB.md)); RPO und RTO im Betrieb | In Arbeit |

## 5. Rechte der Betroffenen

| Recht | Umsetzung | Status |
| --- | --- | --- |
| Auskunft, Herausgabe | «Mein Konto»: alle eigenen Daten und Dokumente als ZIP | Im Test |
| Berichtigung | Name durch die Administration; eine andere E-Mail-Adresse braucht heute ein neues Konto | In Arbeit |
| Löschung | Dokumente durch die Person; gesperrte Konten samt Ablage durch die Administration. Abgeschlossene Prozesse bleiben als Nachweis | Im Test |
| Einschränkung | Konto sperren | Im Test |

## 6. Verlauf

- 2026-12-24: angelegt; Fristen, gespeicherte Unterschrift und Schulkonto nach Entscheid ergänzt.
