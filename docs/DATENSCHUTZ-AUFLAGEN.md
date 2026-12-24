# Register der Datenschutz-Auflagen – EduKSX-Sign

Hier stehen die Auflagen aus den Datenschutzprüfungen (anwendbares Recht: IDG (Kanton Zürich)). Das Register gilt ab
Personendaten. Berührt eine Arbeit Personendaten, Anmeldung, Rechte, Protokolle, Exporte, Schnittstellen oder externe Dienste, prüft sie der
Subagent `privacy-reviewer`: zuerst den Plan, dann die Umsetzung. Eine solche Arbeit gilt erst als fertig, wenn ihre
Auflagen hier erfüllt sind. Das Register ist keine Rechtsauskunft und keine Aussage, dass das Projekt
datenschutzkonform ist. Es enthält keine Personendaten.

**Status je Auflage:** Offen, In Arbeit, Im Test, 🟢 Erledigt. Eine Auflage setzt erst die Nachprüfung bzw.
Projektverantwortliche:r auf «Erledigt». Offene Auflagen werden nachgeführt, nie stillschweigend gestrichen.

**Beta-Regel (ab «besonders schützenswert»):** Ein Pull Request darf als Beta gemergt werden, wenn nur Auflagen der Schwere «vor dem Echtbetrieb» offen sind; blockierende Auflagen sind vorher erfüllt. Vor dem Echtbetrieb werden alle Einwände, besonders die des Datenschutzes, in einer abschliessenden Prüfung erneut aufgenommen.

## Prüfungen

Geprüft hat jeweils der `privacy-reviewer` in eigenem Kontext, nicht die Stelle, die geplant oder umgesetzt hat.

| Prüfung | Datum | Gegenstand (Plan, Issue, PR) | Urteil | Auflagen |
| ------- | ----- | ---------------------------- | ------ | -------- |
| P1 | 2026-12-24 | Umsetzung in PR 28 (Fristen, Schulkonto, gespeicherte Unterschrift, Sicherung) | nicht freigeben; nach Behebung von A1 und A2 unbedenklich mit Auflagen | A1 bis A9 |

Urteile: «unbedenklich», «unbedenklich mit Auflagen» oder «nicht freigeben». Ein Urteil über einen Plan gilt nicht für
die Umsetzung.

**Nicht geprüft (P1):** echter Mandant bei Microsoft, Objektspeicher, Abgleich, Signaturdienst, Schnittstelle für Module, Oberfläche,
übriger Core, Verträge und Rechtsgrundlagen. Geprüft hat ein Agent am Code, keine Fachperson.

## Auflagen

| Nr. | Prüfung | Schwere | Kurztext | Fundstelle bzw. Umsetzung | Status |
| --- | ------- | ------- | -------- | ------------------------- | ------ |
| A1 | P1 | blockierend | Verknüpfen mit dem Schulkonto umging den zweiten Faktor | `FederatedAccounts::verifyPassword` verlangt den Code; Zurücksetzen löst die Verknüpfung; `SchoolLoginTest` | Im Test |
| A2 | P1 | blockierend | Administration erhielt die gespeicherte Unterschrift im Export | `PersonExport`, nur im eigenen Export; `RetentionTest` | Im Test |
| A3 | P1 | vor dem Echtbetrieb | Umgewandelte Anzeigen blieben nach dem Löschen liegen | Anzeige liegt neben ihrer Datei (`FileVault::previewKey`); `BackupTest` | Im Test |
| A4 | P1 | vor dem Echtbetrieb | Arbeitsfassung blieb 10 Jahre | `Maintenance`, 90 Tage nach Abschluss; `SignatureProcessTest` | Im Test |
| A5 | P1 | vor dem Echtbetrieb | Zurückspielen hob Sperren auf, Passkeys blieben | `RestoredAccounts`, `Erasures`; `BackupTest` | Im Test |
| A6 | P1 | vor dem Echtbetrieb | Löschregister hielt abgebrochene Löschungen fest, ein Fehler stoppte den Lauf | `Erasures` nach dem Commit, `DepartedAccounts`; `BackupTest` | Im Test |
| A7 | P1 | vor dem Echtbetrieb | Nachweis ohne Namen der startenden Person, Löschen wartender Unterzeichnender | `AccountService::delete`; `SignatureProcessTest`. Beteiligte behalten ihre Kopie mit Signaturprotokoll | Im Test |
| A8 | P1 | vor dem Echtbetrieb | Aussage zum Verknüpfen im Sicherheitskonzept stimmte nicht | Text und Mail bei jeder Änderung angepasst | Im Test |
| A9 | P1 | Hinweis | Ankündigung ging auch an Notfallkonten, Zustellung ungeprüft | Notfallkonten ausgenommen; Zustellung gehört in die Überwachung der Mails | Im Test |

Schwere: blockierend (vor dem Merge), vor dem Echtbetrieb, Hinweis. Nummern werden nicht neu vergeben.
