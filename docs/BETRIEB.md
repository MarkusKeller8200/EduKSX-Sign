# Betriebshandbuch – EduKSX-Sign

Stand: 2026-12-24 · Status: Im Test · Für alle, die EduKSX-Sign auf einem Server betreiben. Alle Einstellungen stehen mit Erklärung in
[`.env.example`](../.env.example). Geheimnisse trägt nur der Betrieb auf dem Server ein, nie in Chat, Issue oder Repository.

## 1. Vor dem ersten Start

| Schritt | Wie | Status |
| --- | --- | --- |
| Schlüssel erzeugen | `php artisan key:generate --show`, je einmal für `APP_KEY` und `SIGN_FILES_KEY`. In Produktion startet der Container ohne sie nicht | Im Test |
| Datenbank | SQLite für eine einzelne Instanz oder PostgreSQL 18 (`DB_CONNECTION=pgsql`) | Im Test |
| Speicher für Dateien | Ordner im Volume oder Objektspeicher (Abschnitt 2) | Im Test |
| Virenprüfung | `SIGN_VIRUS_SCAN=clamav` (Abschnitt 3). Ohne sie ist das Hochladen in Produktion gesperrt | Im Test |
| E-Mail | `MAIL_*`; Benachrichtigungen, Codes und Hinweise zu Löschungen brauchen sie | Im Test |
| Zeitplan und Warteschlange | laufen im Container (`SIGN_ROLE=alles`) oder getrennt (`web`, `worker`, `scheduler`) | Im Test |
| Erstes Konto | `php artisan sign:konto-anlegen <E-Mail> "<Name>" --rolle=admin` | Im Test |
| Prüfen | `php artisan sign:werkzeuge` und `php artisan sign:dateien-pruefen` | Im Test |

TLS endet am vorgelagerten Proxy. `SIGN_TRUSTED_PROXIES` nennt dessen Adresse, `APP_URL` beginnt mit `https://`. Der Proxy muss
Dateien bis 100 MB durchlassen.

## 2. Objektspeicher

`SIGN_FILES_DISK=documents-s3` und die Werte `SIGN_S3_*` schalten von einem Ordner auf einen Speicher mit S3-Schnittstelle um. Der Anbieter
muss die Daten in der Schweiz halten (Vertrag nötig, G-03). EduKSX-Sign verschlüsselt jede Datei vor dem Ablegen; der Anbieter sieht weder
Inhalt noch Dateinamen. Der Zugang braucht nur Lesen, Schreiben, Auflisten und Löschen in diesem einen Bucket. Versionierung im Bucket
einschalten und alte Fassungen nach 30 Tagen löschen lassen.

**Anbieter:** Infomaniak, Entscheid vom 28.12.2026 ([#21](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/21)). Angaben aus der
[Doku](https://docs.infomaniak.cloud/s3aas/), Stand Dezember 2026, noch nicht erprobt.

| Punkt | Angabe | Status |
| --- | --- | --- |
| Konto, Public-Cloud-Projekt und [Vertrag zur Datenverarbeitung](https://www.infomaniak.com/documents/privacy/DPA/Vereinbarung_zur_Datenverarbeitung_(DPA).pdf) | durch die Schule; Vertrag von der Fachperson prüfen lassen (#2) | Offen |
| Adresse | `SIGN_S3_ENDPOINT=https://s3.gva1.infomaniak.cloud` oder `https://s3.gva2.infomaniak.cloud`, beide in Genf; `SIGN_S3_PATH_STYLE=true` | Offen |
| Region und Schlüssel | `SIGN_S3_REGION` nach Angabe im Konto; Schlüssel nur in die Umgebung des Servers | Offen |
| Alte Fassungen löschen | Die Doku nennt nur das Löschen aktueller Dateien. Mit einem Test-Bucket prüfen, ob `NoncurrentVersionExpiration` wirkt. Sonst löscht nur ein eigener Lauf alte Fassungen, und gelöschte Dateien blieben bis dahin erhalten | Offen |
| Object Lock | nicht einschalten: Es verhindert das Löschen und lässt sich nicht mehr ausschalten | Offen |
| Kopie im zweiten Rechenzentrum | möglich, kostet nochmals den Speicherpreis; Löschungen müssen auch dort ankommen | Offen |

Ein Wechsel mit bestehenden Dateien: Anwendung anhalten, alle Dateien unter `v1/` mit gleichem Namen kopieren, umschalten, dann
`php artisan sign:dateien-pruefen`.

## 3. Virenprüfung

`SIGN_CLAMAV_HOST` zeigt auf einen `clamd` im internen Netz. In dessen Einstellungen `StreamMaxLength`, `MaxScanSize` und `MaxFileSize`
auf mindestens `100M` setzen, sonst werden grosse Dateien abgewiesen. `freshclam` holt die Signaturen; bleiben sie älter als einen Tag,
gehört das in die Überwachung. Ist `clamd` nicht erreichbar, wird nichts angenommen.

## 4. Anmeldung mit dem Schulkonto

1. In Microsoft Entra eine App registrieren: nur dieser Mandant, Plattform «Web», Umleitungsadresse
   `https://<Adresse>/anmelden/extern/schule/rueck`. Es braucht keine Rechte auf Daten.
2. `EDUKSX_ENTRA_TENANT`, `EDUKSX_ENTRA_CLIENT` und das Geheimnis `EDUKSX_FEDERATION_SCHULE_SECRET` setzen. Ablauf des Geheimnisses notieren.
3. `php artisan eduksx:anmeldung-pruefen schule`.
4. Verlangt Entra schon einen zweiten Faktor, die optionalen Angaben `amr` und `auth_time` im ID-Token einschalten und
   `EDUKSX_ENTRA_SECOND_FACTOR=true` setzen. Sonst fragt EduKSX-Sign weiterhin seinen eigenen Code ab.
5. Zwei Notfallkonten anlegen: `php artisan sign:notfallkonto notfall1@schule.example`, danach das zweite. Startpasswörter getrennt und
   versiegelt aufbewahren, je Konto einmal anmelden und den zweiten Faktor einrichten.
6. Jede Person verknüpft ihr Schulkonto unter «Mein Konto». Unter «Administration, Anmeldung» wird danach die Art der Anmeldung gewählt.

Fällt das Schulkonto aus, melden sich die Notfallkonten mit Passwort und Code an. Jede Anmeldung eines Notfallkontos steht im
Sicherheitsprotokoll. Notfallkonten halbjährlich probieren.

## 5. Sicherung

Drei Dinge gehören gesichert, und zwar getrennt:

| Was | Wie | Status |
| --- | --- | --- |
| Datenbank | täglich um 02:00 Uhr verschlüsselt durch die Anwendung, sobald `EDUKSX_BACKUP_PUBLIC_KEY` gesetzt ist; 30 Tage aufbewahrt. Für PostgreSQL zusätzlich WAL-Archivierung im Betrieb | Im Test |
| Dateien | Ordner `storage/app/documents` bzw. Bucket durch den Betrieb, nach der Datenbank. Sie sind schon verschlüsselt | Offen |
| Schlüssel | `APP_KEY`, `SIGN_FILES_KEY`, privater Schlüssel der Sicherung und `EDUKSX_ERASURE_KEY` im Geheimnisspeicher, dazu eine Kopie offline | Offen |
| Löschregister | Ordner `EDUKSX_ERASURE_PATH`, auf einem anderen Speicher als die Datenbank | Offen |

**Ohne `SIGN_FILES_KEY` ist kein Dokument mehr lesbar.** Einrichten:

```bash
php artisan eduksx:sicherung --schluesselpaar        # öffentlichen Teil eintragen, privaten nie auf dem Server lassen
php artisan eduksx:loeschregister --schluessel       # EDUKSX_ERASURE_KEY eintragen
php artisan eduksx:loeschregister --einrichten
php artisan eduksx:sicherung                         # erste Sicherung
php artisan eduksx:sicherungen                       # Liste
```

Das Löschregister hält die Kennung gelöschter Konten, Dokumente und Nachweise fest, ohne Namen. Nach dem Zurückspielen löscht es sie
nochmals, damit niemand wieder auftaucht.

### Zurückspielen

```bash
php artisan eduksx:wiederherstellen <id> --probelauf
php artisan eduksx:wiederherstellen <id> --bestaetigen=<id>   # fragt nach dem privaten Schlüssel, ohne Anzeige
php artisan sign:dateien-pruefen                              # fehlen Dateien, diese aus der Sicherung holen
php artisan sign:dateien-pruefen --aufraeumen                 # einen Tag später: Dateien ohne Eintrag löschen
```

Die Fassung der Anwendung muss zur Sicherung passen. Vorher legt der Befehl selbst eine Sicherung an, danach sind alle Sitzungen beendet.
Sperren, Rollen und zurückgesetzte Zugänge seit der Sicherung gelten weiter; wessen Zugang zurückgesetzt wurde, braucht ein neues
Startpasswort. **Selbst geänderte Passwörter** kommen dagegen aus der Sicherung: Personen mit bekannt gewordenem Passwort nochmals zurücksetzen.

### Ziele

| Ziel (isolierter Dienst, DB-Standard C2) | Vorgabe | Heute | Status |
| --- | --- | --- | --- |
| RPO, höchster Datenverlust | 15 Minuten | 24 Stunden mit der täglichen Sicherung; 15 Minuten erst mit WAL-Archivierung und laufender Sicherung der Dateien | Offen |
| RTO, höchste Ausfallzeit | 1 Arbeitstag | Zurückspielen der Datenbank unter einer Minute; dazu kommen Server und Dateien | Im Test |

Probe vom 24.12.2026 mit erfundenen Daten, SQLite und PostgreSQL 18: Konto gelöscht, Dokument verloren, zurückgespielt. Das Dokument war
wieder da, das gelöschte Konto nicht, alle Dateien passten. Die Datenmenge war klein; vor dem Echtbetrieb mit der Umgebung des Betriebs
wiederholen, danach monatlich.

## 6. Fristen

| Was | Frist | Einstellung | Status |
| --- | --- | --- | --- |
| Gesperrtes Konto mit Ablage | 90 Tage nach der Sperrung; 14 Tage vorher Nachricht an die Administration. Wartet, solange noch Prozesse laufen | `SIGN_DEPARTED_ACCOUNT_DAYS` | Erledigt |
| Nachweise abgeschlossener Prozesse und Siegel | 10 Jahre nach Abschluss | `SIGN_EVIDENCE_YEARS` | Erledigt |
| Arbeitsfassung jedes Prozesses und Ergebnis für andere Module | 90 Tage nach Abschluss | `config/sign.php` | Im Test |
| Protokoll des Abgleichs | 90 Tage | `config/sign.php` | Im Test |
| Sicherungen | 30 Tage | `config/eduksx.php` | Im Test |

Beschlossen am 24.12.2026. Wer die Fristen ändert, passt auch das [Verzeichnis der Bearbeitungen](DATENSCHUTZ-VERZEICHNIS.md) an.

## 7. Überwachung

| Was | Woran erkennbar | Status |
| --- | --- | --- |
| Verfügbarkeit | `GET /up` antwortet mit 200; der Container meldet «healthy» | Im Test |
| Fehler | Protokoll des Containers, Einträge `sign.*` ab Stufe `warning`. Sie enthalten Kennungen, keine Namen, Dateinamen oder Inhalte | Im Test |
| Rückmeldungen an Module | `sign.callbacks: endgültig nicht zugestellt` | Im Test |
| Virenprüfung | `sign.virus_scan: clamd nicht erreichbar` | Im Test |
| Sicherung | `eduksx:sicherungen` zeigt eine Sicherung, die jünger als 26 Stunden ist | Im Test |
| Dateien | monatlich `sign:dateien-pruefen`; `sign.erasure` im Protokoll heisst, eine Löschung fehlt im Löschregister | Im Test |
| Speicherplatz | freier Platz unter 20 Prozent | Offen |
| Laufzeiten | Vergleichswerte unten | Im Test |

Gemessen am 24.12.2026 mit vier Kernen: 100 MB hochladen und ablegen rund 1 Sekunde, erste Seite 0,5 Sekunden, Umwandlung in PDF/A
9 Sekunden, Virenprüfung 2 Sekunden. Der Speicherbedarf der Anwendung blieb dabei unter 40 MB.

## 8. Störungen

| Störung | Vorgehen |
| --- | --- |
| Prozess «fehlgeschlagen» beim Senden | zuerst beim Signaturdienst nachsehen, ob Einladungen hinausgingen; erst dann neu starten |
| Umwandlung geht nicht | `php artisan sign:werkzeuge` |
| Verdacht auf fremden Zugriff | Konto sperren (beendet alle Sitzungen), Sicherheitsprotokoll sichern, Vorgehen nach [Sicherheitskonzept](SICHERHEITSKONZEPT.md), Abschnitt 5 |
| `SIGN_FILES_KEY` bekannt geworden | neuen Schlüssel setzen, den alten in `SIGN_FILES_PREVIOUS_KEYS`. Alte Dateien bleiben mit dem alten Schlüssel verschlüsselt, bis sie neu gespeichert werden |

## 9. Aktualisieren

Sicherung prüfen, neues Image starten; Migrationen laufen beim Start. Bei SQLite legt der Container vorher eine Kopie an und behält zehn.
Zurück geht es mit dem alten Image und der Sicherung davor.
