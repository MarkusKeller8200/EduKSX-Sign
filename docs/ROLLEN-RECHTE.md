# Rollen und Rechte – sign

> Erzeugt mit `php artisan eduksx:rollen-rechte` aus `config/eduksx.php` (`access`) – nicht von Hand ändern.
> Regeln: EduKSX-Architektur KONZEPT-ROLLEN (RO1–RO3). Geprüft wird immer das Recht, nie der Rollenname.

| Recht | Bezeichnung | Scope | Schutzklasse | `reader` | `editor` | `admin` | `staff` | `seal_officer` | Super-Admin |
| --- | --- | --- | --- | :---: | :---: | :---: | :---: | :---: | :---: |
| `administration.access` | Administration öffnen | `sign:administration.admin` | privileged |  |  | ✓ |  |  | ✓ |
| `documents.read` | Eigene Ablage ansehen | `sign:documents.read` | normal | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `documents.write` | Eigene Dokumente ablegen, bearbeiten und löschen | `sign:documents.write` | normal |  | ✓ | ✓ | ✓ | ✓ | ✓ |
| `processes.read` | Eigene Signaturprozesse ansehen | `sign:processes.read` | normal | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `processes.write` | Unterschriften einholen | `sign:processes.write` | normal |  | ✓ | ✓ | ✓ | ✓ | ✓ |
| `requests.write` | Anfragen im eigenen Eingang unterschreiben, genehmigen oder ablehnen | `sign:requests.write` | normal |  | ✓ | ✓ | ✓ | ✓ | ✓ |
| `seals.verify` | Signaturen und Siegel eines PDF prüfen | `sign:seals.write` | normal |  | ✓ | ✓ | ✓ | ✓ | ✓ |
| `seals.write` | Siegel der Organisation anbringen | `sign:seals.write` | normal |  |  | ✓ |  | ✓ | ✓ |
| `service_accounts.manage` | Zugänge für andere Module verwalten | `sign:service_accounts.admin` | privileged |  |  | ✓ |  |  | ✓ |
| `settings.manage` | Angaben der Schule pflegen | `sign:settings.admin` | privileged |  |  | ✓ |  |  | ✓ |
| `storage.inspect` | Fremde Ablage mit Begründung befristet ansehen | `sign:storage.admin` | privileged, besonders schützenswert |  |  | ✓ |  |  | – |
| `sync.write` | Eigenen Abgleich mit OneDrive einrichten | `sign:sync.write` | normal |  | ✓ | ✓ | ✓ | ✓ | ✓ |
| `users.manage` | Konten verwalten | `sign:users.admin` | privileged |  |  | ✓ |  |  | ✓ |

Schutzklassen: `normal`; `privileged` verlangt den zweiten Faktor; `system` nur Super-Admin.
Super-Admin: alle Rechte ausser besonders schützenswerten (–); dafür braucht auch er eine Rolle (RO3) oder den
protokollierten Notfallzugriff: je Organisation höchstens 60 Minuten, mit Step-up und Grund, Meldung an die Admins (#66).
