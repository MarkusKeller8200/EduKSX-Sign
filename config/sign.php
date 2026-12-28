<?php

// Einstellungen des Moduls EduKSX-Sign. Schlüssel und Tokens stehen nur in der Umgebung, nie im Repository.

return [
    // Adressen vertrauter Reverse Proxys; Vorgabe: der eigene Rechner und private Netze (Docker)
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('SIGN_TRUSTED_PROXIES', '127.0.0.1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16'))))),

    // Organisation (Mandant) dieser Instanz; Plattform-ID
    'organization_id' => env('EDUKSX_ORGANIZATION_ID') ?: '01937a00-0000-7000-8000-000000000001',

    // Name für Siegel und Absenderangaben
    'organization_name' => env('SIGN_ORGANIZATION_NAME', 'Schule Muster'),

    'files' => [
        'disk' => env('SIGN_FILES_DISK', 'documents'),
        // Schlüssel für die Dateien (base64, 32 Bytes). Leer = aus APP_KEY abgeleitet; in Produktion Pflicht
        'key' => env('SIGN_FILES_KEY'),
        // frühere Schlüssel (kommagetrennt), nur zum Lesen
        'previous_keys' => array_values(array_filter(explode(',', (string) env('SIGN_FILES_PREVIOUS_KEYS', '')))),
        'max_bytes' => (int) env('SIGN_MAX_UPLOAD_MB', 100) * 1024 * 1024,
        // Speicherplatz je Person
        'quota_bytes' => (int) env('SIGN_QUOTA_MB', 5120) * 1024 * 1024,
        // Ablehnung nach Endung: ausführbare Dateien gehören nicht in die Ablage
        'blocked_extensions' => ['exe', 'com', 'bat', 'cmd', 'msi', 'scr', 'ps1', 'vbs', 'js', 'jar', 'hta', 'lnk', 'reg', 'dll'],
    ],

    // Virenprüfung beim Hochladen: clamav (clamd über TCP) oder none (nur ausserhalb der Produktion)
    'virus_scan' => [
        'driver' => env('SIGN_VIRUS_SCAN', 'none'),
        'host' => env('SIGN_CLAMAV_HOST', 'clamav'),
        'port' => (int) env('SIGN_CLAMAV_PORT', 3310),
        'timeout' => 60,
    ],

    // Programme auf dem Server für Umwandlung und Prüfung
    'tools' => [
        'soffice' => env('SIGN_SOFFICE', 'soffice'),
        'ghostscript' => env('SIGN_GHOSTSCRIPT', 'gs'),
        'qpdf' => env('SIGN_QPDF', 'qpdf'),
        'pdfinfo' => env('SIGN_PDFINFO', 'pdfinfo'),
        'pdftotext' => env('SIGN_PDFTOTEXT', 'pdftotext'),
        'timeout' => (int) env('SIGN_TOOLS_TIMEOUT', 90),
        // sRGB-Profil aus dem Paket von Ghostscript
        'icc_profiles' => ['/usr/share/color/icc/ghostscript/srgb.icc', '/usr/share/color/icc/ghostscript/default_rgb.icc'],
    ],

    /*
    | Signaturdienst (SG4): «connectors» = EduKSX-Connectors (Profil deepsign-signature); «fake» = Testdienst ohne
    | Rechtswirkung, in Produktion gesperrt; «off» = kein Dienst (Vorgabe in Produktion).
    */
    'signature' => [
        'driver' => env('SIGN_SIGNATURE_DRIVER', 'off'),
        // Adresse der Deepsign-API ohne /api/v1, z. B. http://connectors:8080/deepsign
        'connector_url' => env('SIGN_SIGNATURE_CONNECTOR_URL', ''),
        'connector_api_key' => env('SIGN_SIGNATURE_CONNECTOR_API_KEY', ''),
        'dry_run' => (bool) env('SIGN_SIGNATURE_DRY_RUN', false),
        'timeout_seconds' => 60,
        // derselbe Wert wie DEEPSIGN_WEBHOOK_SECRET in EduKSX-Connectors
        'webhook_secret' => env('DEEPSIGN_WEBHOOK_SECRET', ''),
        // Stufen, die der Dienst laut Vertrag anbietet (SGN-P-01); leer = keine über den Dienst
        'levels' => array_values(array_filter(explode(',', (string) env('SIGN_SIGNATURE_LEVELS', 'advanced')))),
        // Externe Unterzeichnende: offen (SG9), darum ab Werk aus
        'external_signers' => (bool) env('SIGN_EXTERNAL_SIGNERS', false),
        'code_minutes' => 10,
        'code_attempts' => 5,
    ],

    // Organisationssiegel: heute kein Profil in EduKSX-Connectors, darum nur «fake» (Test) oder «off»
    'seal' => [
        // connectors: Siegel bei DeepSign, Adresse und Schlüssel wie unter «signature»
        'driver' => env('SIGN_SEAL_DRIVER', 'off'),
        // Kennung des Siegels bei DeepSign; leer = das einzige des Kontos
        'id' => (string) env('SIGN_SEAL_ID', ''),
        // Stufe des Zertifikats: advanced oder qualified
        'level' => (string) env('SIGN_SEAL_LEVEL', 'advanced'),
        // Versiegeln durch Module (Client Credentials) nur, wenn die Organisation es erlaubt
        'modules_allowed' => (bool) env('SIGN_SEAL_MODULES', false),
    ],

    // Abgleich mit OneDrive (SG7): «fake» = Ordner auf dem Server als Test-Cloud; «off», bis Connectors ein Profil hat
    'sync' => [
        'driver' => env('SIGN_SYNC_DRIVER', 'off'),
        'fake_path' => env('SIGN_SYNC_FAKE_PATH', storage_path('app/test-cloud')),
    ],

    // Rückmeldung an Module (SGN-NF-06): Schlüssel je Modul als «modul=schluessel», kommagetrennt, mindestens 32 Zeichen
    'callbacks' => [
        'keys' => env('SIGN_CALLBACK_KEYS', ''),
        // erlaubte Hosts der Rückmeldeadressen, kommagetrennt
        'hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('SIGN_CALLBACK_HOSTS', ''))))),
        // Wartezeit in Sekunden vor dem 2., 3., … Versuch
        'backoff' => [60, 300, 1800, 7200, 21600, 86400, 86400],
    ],

    'access' => [
        // zweiter Faktor ist Pflicht; ausschaltbar nur in local und testing (App\Auth\SecondFactor)
        'second_factor' => (bool) env('SIGN_SECOND_FACTOR', true),
        // Zugriff auf eine fremde Ablage (SGN-P-06): Gültigkeit in Stunden
        'grant_hours' => 24,
        'session_hours' => 12,  // längste Dauer einer Sitzung, auch bei dauernder Nutzung
    ],

    'retention' => [
        // offene Prozesse verfallen so viele Tage nach ihrer Frist
        'expire_after_due_days' => 30,
        // Dateien und Angaben abgeschlossener Prozesse aus Modulen (Zwischenspeicher, kein Archiv)
        'process_file_days' => 90,
        // gesperrte Konten samt Ablage (Entscheid 24.12.2026, Issue 16); 0 = nur von Hand löschen
        'departed_account_days' => (int) env('SIGN_DEPARTED_ACCOUNT_DAYS', 90),
        // so viele Tage vorher erhält die Administration eine Ankündigung
        'departed_notice_days' => 14,
        // Nachweise (Prozess, Protokoll, Prüfsummen, Siegel) nach dem Abschluss: Höchstdauer nach IDG § 5; 0 = nie löschen
        'evidence_years' => (int) env('SIGN_EVIDENCE_YEARS', 10),
        'sync_event_days' => 90,
        'callback_days' => 90,
    ],

    'version' => [
        'stage' => env('APP_STUFE', 'dev'),
        'dev' => env('APP_VERSION', ''),
    ],

    'footer' => [
        'repository' => 'https://github.com/MarkusKeller8200/EduKSX-Sign',
        'issues' => env('SIGN_ISSUES_URL', 'https://github.com/MarkusKeller8200/EduKSX-Sign/issues/new/choose'),
        'build' => env('SIGN_BUILD', ''),
        'donate' => env('SIGN_DONATE_URL', 'https://ko-fi.com/markussxch'),
        'pages' => env('SIGN_PAGES_URL', 'https://markuskeller8200.github.io/EduKSX-Sign/'),
    ],
];
