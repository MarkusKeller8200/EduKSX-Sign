# Sicherheitskonzept (ISDS) – Modul `sign`

Stand: 2026-12-24 · Status: In Arbeit, Entwurf durch Claude · Geprüft durch Fachperson: **OFFEN**. Ergänzt
[Verzeichnis](DATENSCHUTZ-VERZEICHNIS.md), [Folgenabschätzung](DATENSCHUTZ-FOLGENABSCHAETZUNG.md) und [Nachweis ISMS](NACHWEIS-ISMS.md).

## 1. Schutzbedarf

| Gut | Vertraulichkeit | Integrität | Verfügbarkeit | Begründung | Status |
| --- | --- | --- | --- | --- | --- |
| Dokumente der Ablage | hoch | hoch | mittel | können besondere Personendaten enthalten | Im Test |
| Unterschriebene Ergebnisse und Nachweise | hoch | sehr hoch | mittel | Beweis über Jahre | Im Test |
| Gespeicherte Unterschrift | hoch | mittel | gering | könnte missbraucht werden, um eine Unterschrift vorzutäuschen | Im Test |
| Konten und Anmeldung | hoch | hoch | hoch | Zugang zu allem anderen | Im Test |
| Schlüssel | sehr hoch | sehr hoch | hoch | ohne sie sind Dateien offen oder verloren | Offen |

## 2. Aufbau

Eine Instanz je Organisation. Browser, Proxy mit TLS, Anwendung, Datenbank, Objektspeicher und ClamAV liegen im Netz des Betriebs. Nach
aussen gehen nur Mail und, wenn eingeschaltet, EduKSX-Connectors (Signaturdienst, OneDrive), Microsoft Entra und Rückmeldungen an erlaubte
Hosts.

## 3. Massnahmen

| Bedrohung | Massnahme | Beleg | Status |
| --- | --- | --- | --- |
| Fremder Zugriff auf eine Ablage | jede Abfrage an Person und Organisation gebunden; Prüfung des einzelnen Rechts | `RightsTest`, `TenantTest`, `AccessTest` | Im Test |
| Übernommenes Konto | zweiter Faktor Pflicht, Passkey, Bremse bei Fehlversuchen, erneute Bestätigung bei heiklen Schritten | `AccessTest` | Im Test |
| Falsch verknüpftes Schulkonto | Verknüpfen nur mit Passwort und eigenem zweitem Faktor; nie automatisch über die E-Mail-Adresse; Mail bei jeder Änderung | `SchoolLoginTest` | Im Test |
| Missbrauch durch Administration | Einsicht nur lesend, 24 Stunden, mit Begründung; die Person sieht sie | `AccessTest` | Im Test |
| Diebstahl von Datenträger oder Sicherung | Dateien, gespeicherte Unterschrift und Sicherungen verschlüsselt; Schlüssel getrennt | `StorageTest`, `BackupTest` | Im Test |
| Veränderung nach der Unterschrift | Prüfsummen je Schritt, gesperrte Dokumente, Prüfbericht | `SignatureProcessTest` | Im Test |
| Schadcode in Dateien | ClamAV, gesperrte Endungen, Auslieferung mit eigener strenger CSP und `nosniff`, Umwandlung in getrennten Prozessen mit Zeitgrenze | `StorageTest`, `PdfTest` | Im Test |
| Anfragen an interne Adressen | Rückmeldungen nur an erlaubte Hosts und signiert | `ModuleApiTest` | Im Test |
| Datenverlust | Sicherung mit Löschregister, Prüfung der Dateien | [Betriebshandbuch](BETRIEB.md) Abschnitt 5 | Im Test |
| Lücken in Komponenten | Dependabot, CodeQL, `composer audit`, `npm audit` | CI | Im Test |

## 4. Selbstprüfung nach OWASP ASVS 5.0, Stufe 2

Einschätzung am Code, kein Ersatz für die Prüfung durch eine unabhängige Stelle oder einen Penetrationstest.

| Kapitel | Stand | Offen | Status |
| --- | --- | --- | --- |
| V1 Kodierung und Bereinigung | Eloquent mit Parametern, React maskiert Ausgaben, Programme ohne Shell gestartet | – | Im Test |
| V2 Eingaben und Abläufe | Prüfung auf dem Server, Zustände mit Sperren und Versionsnummer | – | Im Test |
| V3 Oberfläche im Browser | CSRF-Schutz, Cookies `HttpOnly` und `SameSite`, HSTS, Rahmen nur eigene Herkunft | CSP erlaubt Skripte noch ohne Liste; der Kopf kommt aus EduKSX-Core | In Arbeit |
| V4 API | OpenAPI, Konformitätstests, Grenze je Konto | – | Im Test |
| V5 Dateien | Grösse, Endung, Virenprüfung, zufälliger Name ausserhalb des Webordners | – | Im Test |
| V6 Anmeldung | lange Passwörter, zweiter Faktor, Passkey, Ersatzcodes, Bremse | – | Im Test |
| V7 Sitzungen | neue Kennung nach Anmeldung, Ende nach 2 Stunden ohne Nutzung und spätestens nach 12 Stunden, Ende aller Sitzungen bei Sperre und neuem Passwort | – | Im Test |
| V8 Berechtigung | Matrix über alle Adressen und Rollen getestet, zwei Organisationen | – | Im Test |
| V9 und V10 Token, OIDC | Ablauf mit PKCE, State und Nonce aus EduKSX-Core, Zugänge für Module mit Ablauf | Probe mit dem echten Mandanten | In Arbeit |
| V11 Kryptografie | XChaCha20-Poly1305 je Datei, Wechsel des Schlüssels möglich | – | Im Test |
| V12 Übertragung | HSTS, Dienste über TLS | TLS am Proxy beim Betrieb prüfen | Offen |
| V13 Konfiguration | Geheimnisse nur aus Umgebung oder Dateien, Testdienste in Produktion gesperrt | Härtung des Servers | Offen |
| V14 Datenschutz | Verzeichnis, Fristen, Export, Löschen | Prüfung durch Fachperson | Offen |
| V15 Architektur | Verzeichnis der Komponenten, statische Prüfung | – | Im Test |
| V16 Protokoll und Fehler | verkettetes Sicherheitsprotokoll, Meldungen ohne Personendaten | Kopie in einem getrennten Speicher | Offen |
| V17 WebRTC | nicht verwendet | – | Im Test |

Penetrationstest: **OFFEN**, vor dem Echtbetrieb.

## 5. Vorgehen bei Verletzung der Datensicherheit

Vorschlag, durch die Schule zu bestätigen. Status: Offen.

1. **Eindämmen:** betroffene Konten sperren, Zugänge von Modulen sperren, nötigenfalls Anwendung anhalten.
2. **Sichern:** Sicherheitsprotokoll und Protokoll des Servers kopieren, nichts löschen, Zeiten notieren.
3. **Melden:** sofort an die verantwortliche Person der Schule und die Datenschutzstelle der Schule. Sie entscheiden über die Meldung an
   die Datenschutzbeauftragte des Kantons Zürich und an die Betroffenen. Fristen und Form nach IDG: ZU PRÜFEN (#2).
4. **Beheben:** Lücke schliessen, Schlüssel und Passwörter wechseln, Dateien und Datenbank prüfen.
5. **Festhalten:** Ablauf, Umfang, Folgen und Massnahmen. Lücken in der Software nach [SECURITY.md](../SECURITY.md) melden.

## 6. Restrisiken

| Restrisiko | Umgang | Status |
| --- | --- | --- |
| Der Betrieb hat Zugang zu Schlüsseln und Daten | Vertrag, getrennte Aufbewahrung, Protokoll | Offen |
| Titel und Namen stehen unverschlüsselt in der Datenbank | Zugang zur Datenbank beschränken, Datenträger verschlüsseln | Offen |
| Eine sichtbare Unterschrift lässt sich aus einem PDF kopieren | Oberfläche sagt klar, dass sie nichts beweist | Im Test |

## 7. Verlauf

- 2026-12-24: angelegt.
