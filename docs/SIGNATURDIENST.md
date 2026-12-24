# Signaturdienst DeepSign einrichten

EduKSX-Sign spricht DeepSign (DeepCloud AG) nie direkt an, sondern über die Deepsign-API in EduKSX-Connectors (Entscheid SG4).
Die Zugangsdaten zu DeepSign liegen nur dort. EduKSX-Sign kennt nur die Adresse und den Schlüssel von EduKSX-Connectors.

## Beschaffen

| Was | Wo | Wohin | Status |
| --- | --- | --- | --- |
| DeepCloud-Konto der Schule; im Gratisplan wird je Signatur bezahlt | [Preise von DeepSign](https://www.deepsign.swiss/en/pricing/) | – | Offen |
| API-Zugang (`client_id`, `client_secret`), möglichst zuerst für die Testumgebung | Formular für API-Zugang auf derselben Seite | EduKSX-Connectors: `DEEPSIGN_CLIENT_ID`, `DEEPSIGN_CLIENT_SECRET` | Offen |
| Service-User; das Passwort erscheint nur einmal | DeepAdmin, den Link liefert `GET /api/v1/service-user/link` in EduKSX-Connectors | EduKSX-Connectors: `DEEPSIGN_BENUTZER`, `DEEPSIGN_PASSWORT` | Offen |
| Vertrag samt Auftragsbearbeitung, DSFA bzw. Vorabkontrolle | DeepCloud, [#2](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/2), [#10](https://github.com/MarkusKeller8200/EduKSX-Sign/issues/10) | vor echten Personendaten | Offen |

Zugangsdaten gehören nie in Chat, Issue oder Repository.

## Einrichten

1. **EduKSX-Connectors**, `.env` der Deepsign-API bzw. `connectors.env`: die vier Werte oben, dazu ein zufälliger `DEEPSIGN_API_KEY`
   (`openssl rand -base64 24`), `DEEPSIGN_SCHREIBEN=1` und, damit abgeholte Dokumente dort gelöscht werden, `DEEPSIGN_LOESCHEN=1`.
   Für die Testumgebung zusätzlich `DEEPSIGN_BASE_URL` und `DEEPSIGN_TOKEN_URL` nach Angabe von DeepCloud.
2. **EduKSX-Sign**:

   | Variable | Wert |
   | --- | --- |
   | `SIGN_SIGNATURE_DRIVER` | `connectors` |
   | `SIGN_SIGNATURE_CONNECTOR_URL` | Adresse ohne `/api/v1`, auf dem Connector-Server `http://connectors:8080/deepsign` |
   | `SIGN_SIGNATURE_CONNECTOR_API_KEY` | derselbe Wert wie `DEEPSIGN_API_KEY` |
   | `SIGN_SIGNATURE_LEVELS` | bestellte Stufen: `simple`, `advanced`, `qualified`, mit Komma; Vorgabe `advanced` |
   | `DEEPSIGN_WEBHOOK_SECRET` | optional, derselbe Wert wie in EduKSX-Connectors; braucht eine öffentliche `https`-Adresse |

3. `php artisan sign:signaturdienst` prüft Adresse, Schlüssel, Anmeldung und Schalter. Es sendet kein Dokument.

**Lokale Testanwendung:** Die Werte ausser `SIGN_SIGNATURE_DRIVER` in die Datei `eduksx-signr-signaturdienst.env` im Benutzerordner
schreiben, je Zeile `NAME=Wert`. `deploy-lokal` nimmt sie beim nächsten Ausrollen und prüft den Dienst; ohne Datei gilt der Testdienst.
Läuft die Deepsign-API auf demselben Rechner (Port 8083), lautet die Adresse `http://host.docker.internal:8083`. Ohne öffentliche
Adresse gibt es keine Meldungen; der Stand kommt dann alle 15 Minuten.

## Probelauf mit dem echten Dienst

Nur erfundene Dokumente. Konten mit eigenen Test-Postfächern verwenden, denn DeepSign verschickt die Einladungen an die Adresse des Kontos;
die mitgelieferten Testkonten (`…@schule.example`) erhalten nichts. Jede Signatur kostet.

| Schritt | Zu prüfen | Status |
| --- | --- | --- |
| Prozess mit einer Person senden | Einladung kommt an, Unterschrift sitzt genau im gesetzten Feld | Offen |
| Zwei Personen nacheinander | zweite Einladung erst nach der ersten Unterschrift | Offen |
| Erinnern | DeepSign schickt den Link nochmals | Offen |
| Abschliessen | `_sign.pdf` liegt in der Ablage, unabhängiger Validator meldet «gültig» | Offen |
| Zurückziehen | Dokument ist bei DeepSign weg | Offen |
| Löschen nach der Abholung | erlaubt DeepSign das bei signierten Dokumenten? Sonst löscht es nach 14 Tagen selbst | Offen |

## Was an DeepSign geht

Das Dokument, die E-Mail-Adressen der Unterzeichnenden und der neutrale Titel «Dokument S-…». Titel, Dateiname, Namen und Nachricht aus
EduKSX-Sign gehen nicht mit. Höchstens 40 MB je Dokument und ein Feld je Person.
