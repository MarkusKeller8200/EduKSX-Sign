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
| Ist jede Datenkategorie nötig? | Name, E-Mail und Zeitpunkte belegen, wer was wann unterschrieb. Weggelassen: Mobilnummer, IP-Adresse im Signaturprotokoll. Die sichtbare Unterschrift speichert nur, wer das will | Im Test |
| Gibt es eine mildere Lösung? | Der Signaturdienst erhält weder Titel noch Dateiname. Andere Beteiligte sehen keine E-Mail-Adressen | Im Test |
| Wie lange werden Daten aufbewahrt? | Dateien aus Modulen 90 Tage. Ablage 90 Tage nach Sperrung des Kontos, Nachweise 10 Jahre nach Abschluss, beides automatisch (Entscheid 24.12.2026) | Im Test |
| Daten Minderjähriger? | Kein Konto für Lernende. In Dokumenten können sie vorkommen, darum Schutzbedarf «vertraulich» | Offen |

## 3. Risiken für die Betroffenen

Einschätzung des Projekts, durch Fachperson zu prüfen.

| Risiko | Wahrscheinlichkeit | Schwere | Massnahmen | Restrisiko | Status |
| --- | --- | --- | --- | --- | --- |
| Unbefugte Einsicht in eine Ablage | gering | hoch | Zugriff nur für die besitzende Person, Tests; Einsicht der Administration mit Begründung und Protokoll | mittel | Im Test |
| Gestohlenes Konto | mittel | hoch | zweiter Faktor, Passkey, erneute Bestätigung bei heiklen Schritten | gering | Im Test |
| Verlust des Dateischlüssels | gering | hoch | Schlüssel getrennt sichern, Anleitung und Probe im [Betriebshandbuch](BETRIEB.md) | mittel | In Arbeit |
| Falsche Person unterschreibt | gering | hoch | Code an die hinterlegte Adresse, Identifikation durch den Anbieter bei FES und QES | mittel | In Arbeit |
| Dokument nach dem Senden verändert | gering | hoch | Prüfsumme bei jedem Schritt, Sperre von Original und Ergebnis | gering | Im Test |
| Schadsoftware in Dateien | mittel | mittel | Endungen gesperrt, Virenprüfung in Produktion Pflicht | gering | In Arbeit |
| Bekanntgabe an Dritte ohne Vertrag | gering | hoch | Dienste ab Werk aus | gering | Im Test |
| Gespeicherte Unterschrift wird missbraucht | gering | mittel | freiwillig, verschlüsselt, nur für die Person selbst, jederzeit löschbar; ohne Rechtswirkung | gering | Im Test |
| Gelöschte Personen tauchen nach einer Wiederherstellung auf | gering | mittel | Löschregister wird beim Zurückspielen angewendet | gering | Im Test |
| Testsignatur wird für echt gehalten | mittel | mittel | Aufdruck «TEST – ohne Rechtswirkung», in Produktion gesperrt | gering | Im Test |

## 4. Massnahmen und Nachweise

| Nachweis | Status |
| --- | --- |
| Automatische Tests für Rechte, Sperren und Rückmeldungen | Im Test |
| Selbstprüfung nach ASVS Stufe 2 ([Sicherheitskonzept](SICHERHEITSKONZEPT.md)) | Im Test |
| Penetrationstest | Offen |
| Wiederherstellung geprobt mit erfundenen Daten, im Betrieb zu wiederholen | Im Test |
| Ablauf bei Datenschutzverletzungen, Vorschlag im Sicherheitskonzept | In Arbeit |

## 5. Ergebnis

- Restrisiko: OFFEN, Beurteilung durch die verantwortliche Stelle.
- Vorabkontrolle: wegen besonderer Personendaten voraussichtlich zu klären, siehe #2. **OFFEN**
- Freigabe durch die verantwortliche Stelle: **OFFEN**. Bis dahin nur erfundene Daten.

## 6. Verlauf

- 2026-12-24: angelegt; Fristen, gespeicherte Unterschrift, Sicherung und Sicherheitskonzept nachgeführt.
