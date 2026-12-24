<?php

// Konfiguration von eduksx/core (Vorlage: vendor/eduksx/core/config/eduksx.php). Core führt nur die oberste Ebene
// zusammen: Ein Abschnitt hier ersetzt den ganzen Abschnitt des Core.

return [
    'module' => 'sign',

    'version' => env('EDUKSX_VERSION'),

    'manifest' => [
        'name' => 'EduKSX-Sign',
        'operation_mode' => 'isolated',
        'api_versions' => ['v1'],
        // Stand, den eduksx/core umsetzt; 1.6 und 1.4 sind in EduKSX-Architektur noch im Test
        'standards' => ['db' => '1.5', 'api' => '1.1.1'],
        'scopes_offered' => ['sign:signature_processes.read', 'sign:signature_processes.write', 'sign:seals.write'],
        'scopes_required' => [],
        'roles' => ['reader', 'editor', 'staff', 'seal_officer', 'admin'],
        'events_emitted' => ['sign.process.completed', 'sign.process.declined', 'sign.process.withdrawn', 'sign.process.failed', 'sign.process.expired'],
        'events_consumed' => [],
        // Verträge und Formulare können besonders schützenswerte Personendaten enthalten
        'classification' => 'confidential',
        'data_license' => null,
        'urls' => [
            'openapi' => '/openapi/sign-v1.json',
            'docs' => '/api/docs',
            'security_contact' => 'https://github.com/MarkusKeller8200/EduKSX-Sign/security',
        ],
        'ui' => null,
    ],

    // Rechte und Rollen (EduKSX-Architektur docs/KONZEPT-ROLLEN.md); Übersicht: php artisan eduksx:rollen-rechte
    'access' => [
        'abilities' => [
            'documents.read' => ['scope_action' => 'read', 'label' => 'Eigene Ablage ansehen'],
            'documents.write' => ['scope_action' => 'write', 'label' => 'Eigene Dokumente ablegen, bearbeiten und löschen'],
            'processes.read' => ['scope_action' => 'read', 'label' => 'Eigene Signaturprozesse ansehen'],
            'processes.write' => ['scope_action' => 'write', 'label' => 'Unterschriften einholen'],
            'requests.write' => ['scope_action' => 'write', 'label' => 'Anfragen im eigenen Eingang unterschreiben, genehmigen oder ablehnen'],
            'sync.write' => ['scope_action' => 'write', 'label' => 'Eigenen Abgleich mit OneDrive einrichten'],
            'seals.verify' => ['scope_action' => 'write', 'label' => 'Signaturen und Siegel eines PDF prüfen'],
            'seals.write' => ['scope_action' => 'write', 'label' => 'Siegel der Organisation anbringen'],
            'administration.access' => ['scope_action' => 'admin', 'label' => 'Administration öffnen', 'class' => 'privileged'],
            'users.manage' => ['scope_action' => 'admin', 'label' => 'Konten verwalten', 'class' => 'privileged'],
            'settings.manage' => ['scope_action' => 'admin', 'label' => 'Angaben der Schule pflegen', 'class' => 'privileged'],
            'service_accounts.manage' => ['scope_action' => 'admin', 'label' => 'Zugänge für andere Module verwalten', 'class' => 'privileged'],
            'storage.inspect' => ['scope_action' => 'admin', 'label' => 'Fremde Ablage mit Begründung befristet ansehen', 'class' => 'privileged', 'sensitive' => true],
        ],
        'roles' => [
            'reader' => ['documents.read', 'processes.read'],
            'editor' => ['reader', 'documents.write', 'processes.write', 'requests.write', 'sync.write', 'seals.verify'],
            'staff' => ['editor'],
            'seal_officer' => ['staff', 'seals.write'],
            'admin' => ['seal_officer', 'administration.access', 'users.manage', 'settings.manage', 'service_accounts.manage', 'storage.inspect'],
        ],
    ],

    // Angaben zur Betreiberin für Impressum und Datenschutz (KONZEPT-MODULVORLAGE W8); gepflegt in der Administration
    'settings' => [
        'table' => 'settings',
        'definitions' => [
            'operator.name' => ['type' => 'text', 'label' => 'Name der Schule', 'max' => 120, 'group' => 'operator'],
            'operator.address' => ['type' => 'text', 'label' => 'Anschrift', 'max' => 200, 'group' => 'operator', 'hint' => 'Strasse und Nummer, Postleitzahl und Ort'],
            'operator.contact' => ['type' => 'text', 'label' => 'Kontakt', 'max' => 200, 'group' => 'operator', 'hint' => 'E-Mail-Adresse oder Telefon einer Stelle, nicht einer Person'],
            'operator.privacy_contact' => ['type' => 'text', 'label' => 'Kontakt für den Datenschutz', 'max' => 200, 'group' => 'operator', 'hint' => 'E-Mail-Adresse oder Telefon einer Stelle, nicht einer Person'],
        ],
    ],

    'service_accounts' => [
        'ident' => [
            'enabled' => (bool) env('EDUKSX_IDENT_SERVICE_TOKENS', false),
            'audience' => env('EDUKSX_IDENT_SERVICE_AUDIENCE'),
            'per_minute' => 120,
            'organizations' => env('EDUKSX_IDENT_SERVICE_ORGANIZATIONS', env('EDUKSX_ORGANIZATION_ID')),
            'platform' => false,
        ],
        'technical_scopes' => [],
        'check_responsible' => (bool) env('EDUKSX_SERVICE_ACCOUNTS_CHECK_RESPONSIBLE', false),
        'privileged_scopes' => ['sign:seals.write'],
        'scopes' => [
            'sign:signature_processes.read' => 'Stand und Ergebnis eigener Signaturprozesse lesen',
            'sign:signature_processes.write' => 'Signaturprozesse starten und zurückziehen',
            'sign:seals.write' => 'Siegel der Organisation anbringen',
        ],
        // Dienst-Token handeln nie als Person; vergeben darf sie, wer Zugänge verwaltet, Siegel nur mit eigenem Siegelrecht
        'scope_abilities' => [
            'sign:signature_processes.read' => ['service_accounts.manage'],
            'sign:signature_processes.write' => ['service_accounts.manage'],
            'sign:seals.write' => ['seals.write'],
        ],
        'ability' => 'service_accounts.manage',
        'manage_all_ability' => 'service_accounts.manage',
        'legacy_prefixes' => [],
        'legacy_scopes' => [],
        'stored_aliases' => [],
        'models' => ['account' => null, 'token' => null, 'audit' => null],
        'tables' => ['accounts' => 'service_accounts', 'tokens' => 'service_account_tokens', 'audit' => 'service_account_audit'],
    ],

    'health' => [
        'checks' => ['database', 'migrations', 'queue', 'storage'],
        'critical' => ['database', 'migrations'],
    ],

    'problem_base_url' => env('EDUKSX_PROBLEM_BASE_URL', 'https://docs.eduksx.ch/problems'),

    'api_paths' => ['api/*'],

    // Dateinamen, Texte aus Dokumenten und Angaben zu Personen nie im Klartext in den Meldungen
    'logging' => [
        'mask_keys' => [
            'name', 'email', 'mobile_number', 'display_name', 'signer_name', 'source_name', 'document_name', 'title', 'message', 'content', 'runs', 'text',
            'decline_reason', 'reason', 'code', 'token', 'credential', 'target_path', 'cloud_path', 'callback_url', 'connector_api_key', 'api_key',
        ],
        'package' => [
            'public_key' => env('EDUKSX_SUPPORT_PUBLIC_KEY'), 'sources' => null, 'directory' => null,
            'max_days' => 31, 'max_bytes' => 20 * 1024 * 1024, 'retention_days' => 30,
        ],
    ],

    'security_log' => [
        'table' => 'security_events',
        'retention_days' => 365,
        'retention' => ['roles' => 1825, 'approvals' => 1825, 'sensitive' => 1825, 'emergency' => 1825, 'holds' => 365],
        'categories' => ['account.' => 'roles', 'storage.' => 'sensitive', 'seal.' => 'approvals'],
        'end_actions' => [],
        'max_days' => 3650,
        'denied_window_minutes' => 60,
        'allowed_window_minutes' => 60,
    ],

    'mail_log' => [
        'enabled' => true,
        'table' => 'mail_log',
        'retention_days' => 90,
        'namespaces' => ['App\\Mail\\'],
        'kinds' => [
            'SignatureRequested' => 'Bitte unterschreiben',
            'SignatureReminder' => 'Erinnerung',
            'ProcessFinished' => 'Prozess abgeschlossen',
            'SigningCode' => 'Bestätigungscode',
        ],
    ],

    'mail' => [
        'table' => 'mail_connections',
        'environment' => true,               // Versand nur über MAIL_*
        'routes' => false,
        'path' => 'admin/mail-connections',
        'middleware' => null,
        'middleware_write' => null,
        'default_requires_test' => true,
        'smtp_ca_file' => env('EDUKSX_MAIL_SMTP_CA_FILE'),
        'smtp_private_hosts' => false,
        'smtp_ports' => [25, 465, 587, 2525],
        'endpoints' => [],
    ],

    'schedule' => true,

    'auth' => [
        'local' => (bool) env('EDUKSX_AUTH_LOCAL', true),
        'admin_paths' => ['admin', 'admin/*'],
        'login_path' => '/anmelden',
        'password_blocklist' => env('EDUKSX_PASSWORD_BLOCKLIST'),
        'step_up_minutes' => 10,
        'passkeys' => ['rp_id' => env('EDUKSX_PASSKEYS_RP_ID'), 'rp_name' => 'EduKSX-Sign', 'origins' => []],
    ],

    // Anmeldung mit dem Schulkonto (Microsoft Entra, fester Mandant). Aus, solange Mandant und Client leer sind. Das
    // Client-Geheimnis steht nur in der Umgebung: EDUKSX_FEDERATION_SCHULE_SECRET. Prüfen: eduksx:anmeldung-pruefen schule
    'federation' => [
        'routes' => (string) env('EDUKSX_ENTRA_TENANT', '') !== '' && (string) env('EDUKSX_ENTRA_CLIENT', '') !== '',
        'prefix' => 'anmelden/extern',
        'middleware' => ['web'],
        'discovery_ttl' => 3600,
        'jwks_ttl' => 3600,
        'jwks_refresh_seconds' => 60,
        'leeway' => 60,
        'after_logout' => '/anmelden',
        'guard' => null,
        'mixed_allowed' => false,
        'login_only' => false,
        'profile_claims' => [],
        'link_label' => null,
        'link_requests' => false,
        'backchannel_logout' => false,
        'ident_provider' => null,
        'passkey_setup_url' => null,
        'passkey_alert_after' => 5,
        'providers' => (string) env('EDUKSX_ENTRA_TENANT', '') !== '' && (string) env('EDUKSX_ENTRA_CLIENT', '') !== '' ? [
            'schule' => [
                'kind' => 'entra', 'tenant_id' => env('EDUKSX_ENTRA_TENANT'), 'client_id' => env('EDUKSX_ENTRA_CLIENT'),
                'label' => env('EDUKSX_ENTRA_LABEL', 'Schulkonto (Microsoft)'), 'scopes' => ['openid'],
                // nur wenn der Mandant die Angaben «amr» und «auth_time» im ID-Token liefert (docs/BETRIEB.md)
                'second_factor' => (bool) env('EDUKSX_ENTRA_SECOND_FACTOR', false),
            ],
        ] : [],
    ],

    'step_up' => [
        'routes' => true,
        'path' => 'bestaetigen',
        'middleware' => ['web', 'auth', 'second-factor'],
        'view' => 'eduksx::step-up',
        'home' => '/ablage',
        'own_factor' => false,
    ],

    // Verschlüsselte Sicherung der Datenbank (docs/BETRIEB.md). Täglich, sobald ein öffentlicher Schlüssel gesetzt ist; die
    // Dateien der Ablage sichert der Betrieb getrennt, sie sind schon verschlüsselt
    'backups' => [
        'features' => ['list' => true, 'create' => true, 'download' => false, 'restore_command' => true],
        'sensitive' => true,
        'download_sensitive' => false,
        'self_hosted' => true,
        'public_key' => env('EDUKSX_BACKUP_PUBLIC_KEY'),
        'path' => env('EDUKSX_BACKUP_PATH'),
        'work_path' => env('EDUKSX_BACKUP_WORK_PATH'),
        'operation_path' => env('EDUKSX_BACKUP_OPERATION_PATH'),
        'environments' => ['dev', 'test', 'staging', 'prod'],
        'skip_tables' => ['sessions', 'cache', 'cache_locks'],
        'keep_tables' => [],
        'download_middleware' => null,
        'download_limit' => 2,
        'retention_days' => 30,
        'manifest_retention_days' => 365,
        'max_age_hours' => 26,
        'list_limit' => 50,
        'routes' => false,
        'route_path' => 'admin/sicherungen',
        'middleware' => null,
    ],

    // Löschregister: Nach dem Zurückspielen verschwinden inzwischen Gelöschte wieder (App\Support\Erasures)
    'erasure' => ['key' => env('EDUKSX_ERASURE_KEY'), 'previous_keys' => [], 'path' => env('EDUKSX_ERASURE_PATH'), 'targets' => []],

    'rate_limit' => ['api' => (int) env('EDUKSX_RATE_LIMIT_API', 120)],

    // Persönliche Ablage: Suchmaschinen bleiben ganz draussen
    // Interne Anwendung: robots.txt sperrt alles, jede Antwort trägt «noindex» (AppServiceProvider: SearchIndex::when)
    'search_index' => ['enabled' => true, 'public_paths' => [], 'asset_paths' => ['/build/'], 'setting' => null],

    'security_headers' => ['frame_src' => ["'self'"], 'hsts' => 'max-age=31536000; includeSubDomains'],

    'cors' => [
        'paths' => ['api/*'],
        'allowed_methods' => ['GET', 'HEAD', 'OPTIONS'],
        'allowed_origins' => [],             // nur gleiche Herkunft; Module rufen vom Server aus auf
        'allowed_origins_patterns' => [],
        'allowed_headers' => ['Accept', 'Accept-Language', 'Authorization', 'Content-Type', 'If-None-Match', 'X-Request-Id'],
        'exposed_headers' => ['ETag', 'Retry-After', 'X-Request-Id'],
        'max_age' => 86400,
        'supports_credentials' => false,
    ],
];
