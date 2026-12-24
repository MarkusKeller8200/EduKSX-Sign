# Datenschutz-Folgenabschätzung – Modul `sign`

Entwurf nach der Vorlage aus EduKSX-Architektur. Arbeitshilfe, keine Rechtsberatung. Für den Kanton Zürich gilt zusätzlich die Vorlage des
Kantons.

Stand: 2026-12-24 · Modulversion: unveröffentlicht · Erstellt von: Claude (Entwurf) · Geprüft durch Fachperson: **OFFEN** · Status: In Arbeit

## 1. Vorhaben

Mitarbeitende einer Schule legen Dokumente persönlich ab, lassen sie unterschreiben und versiegeln. Andere Module holen Unterschriften
über eine Schnittstelle ein. Zwecke, Daten und Empfänger stehen im [Verzeichnis der Bearbeitungen](DATENSCHUTZ-VERZEICHNIS.md).

## 2. Notwendigkeit und Verhältnismässigkeit

| Frage | Antwort | Status |
| --- | --- | --- |
| Ist jede Datenkategorie nötig? | Name, E-Mail und Zeitpunkte belegen, wer was wann unterschrieb. Weggelassen: Mobilnummer, Bild der Unterschrift, IP-Adresse im Signaturprotokoll | Im Test |
| Gibt es eine mildere Lösung? | Der Signaturdienst erhält weder Titel noch Dateiname. Andere Beteiligte sehen keine E-Mail-Adressen | Im Test |
| Wie lange werden Daten aufbewahrt? | Dateien aus Modulen 90 Tage. Fristen für Nachweise und Ablagen Ausgetretener sind OFFEN | Offen |
| Daten Minderjähriger? | Kein Konto für Lernende. In Dokumenten können sie vorkommen, darum Schutzbedarf «vertraulich» | Offen |

## 3. Risiken für die Betroffenen

Einschätzung des Projekts, durch Fachperson zu prüfen.

| Risiko | Wahrscheinlichkeit | Schwere | Massnahmen | Restrisiko | Status |
| --- | --- | --- | --- | --- | --- |
| Unbefugte Einsicht in eine Ablage | gering | hoch | Zugriff nur für die besitzende Person, Tests; Einsicht der Administration mit Begründung und Protokoll | mittel | Im Test |
| Gestohlenes Konto | mittel | hoch | zweiter Faktor, Passkey, erneute Bestätigung bei heiklen Schritten | gering | Im Test |
| Verlust des Dateischlüssels | gering | hoch | Schlüssel getrennt sichern, Anleitung im README; Wiederherstellung noch nicht geprobt | mittel | Offen |
| Falsche Person unterschreibt | gering | hoch | Code an die hinterlegte Adresse, Identifikation durch den Anbieter bei FES und QES | mittel | In Arbeit |
| Dokument nach dem Senden verändert | gering | hoch | Prüfsumme bei jedem Schritt, Sperre von Original und Ergebnis | gering | Im Test |
| Schadsoftware in Dateien | mittel | mittel | Endungen gesperrt, Virenprüfung in Produktion Pflicht | gering | In Arbeit |
| Bekanntgabe an Dritte ohne Vertrag | gering | hoch | Dienste ab Werk aus | gering | Im Test |
| Testsignatur wird für echt gehalten | mittel | mittel | Aufdruck «TEST – ohne Rechtswirkung», in Produktion gesperrt | gering | Im Test |

## 4. Massnahmen und Nachweise

| Nachweis | Status |
| --- | --- |
| Automatische Tests für Rechte, Sperren und Rückmeldungen | Im Test |
| Sicherheitsprüfung nach ASVS Stufe 2, Penetrationstest | Offen |
| Wiederherstellung geprobt | Offen |
| Ablauf bei Datenschutzverletzungen | Offen |

## 5. Ergebnis

- Restrisiko: OFFEN, Beurteilung durch die verantwortliche Stelle.
- Vorabkontrolle: wegen besonderer Personendaten voraussichtlich zu klären, siehe #2. **OFFEN**
- Freigabe durch die verantwortliche Stelle: **OFFEN**. Bis dahin nur erfundene Daten.

## 6. Verlauf

- 2026-12-24: angelegt.
