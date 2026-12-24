#!/bin/sh
# Startskript des Containers. Läuft bei jedem Start, auch nach jeder Aktualisierung.
#
# SIGN_ROLE  alles (Vorgabe): Web, Warteschlange und Zeitplan in einem Container
#            web | worker | scheduler: je ein eigener Container mit demselben Volume
set -e
cd /var/www/html
melden() { echo "[sign] $*" >&2; }

# storage/ ist ein Docker-Volume und bleibt über Aktualisierungen erhalten
mkdir -p storage/app/database storage/app/private storage/app/backups \
    storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs

# Geheimnisse aus Dateien: NAME_FILE=/pfad setzt NAME auf den Inhalt (Docker Secrets)
for name in $(env | sed -n 's/^\([A-Z0-9_]*\)_FILE=.*/\1/p'); do
    datei="$(printenv "${name}_FILE")"
    [ -r "$datei" ] || { melden "${name}_FILE ist nicht lesbar."; exit 1; }
    export "$name=$(cat "$datei")"
done
[ "${APP_ENV:-}" = "prod" ] && export APP_ENV=production
ROLLE="${SIGN_ROLE:-alles}"
case "$ROLLE" in alles | web | worker | scheduler) ;; *) melden "SIGN_ROLE unbekannt: $ROLLE"; exit 1 ;; esac

# Schlüssel aus der Umgebung oder dem Volume. Ausserhalb von production erzeugt der Web-Container fehlende einmalig;
# in production kommen sie immer von aussen: Ohne SIGN_FILES_KEY ist keine Datei mehr lesbar, er gehört in die Sicherung.
schluessel() {
    eval "wert=\${$1:-}"
    [ -n "$wert" ] && return 0
    if [ "${APP_ENV:-production}" = "production" ]; then
        melden "$1 fehlt. In production muss der Schlüssel aus der Umgebung oder einem Secret kommen."
        exit 1
    fi
    if [ ! -s "$2" ]; then
        case "$ROLLE" in
            alles | web)
                (umask 077; php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$2.neu")
                mv "$2.neu" "$2"
                melden "Neuer Schlüssel $1 erzeugt ($2)."
                ;;
            *)
                i=0
                until [ -s "$2" ] || [ "$i" -ge 60 ]; do i=$((i + 1)); sleep 2; done
                ;;
        esac
    fi
    export "$1=$(cat "$2")"
}
schluessel APP_KEY storage/app/.app_key
schluessel SIGN_FILES_KEY storage/app/.files_key

als_www() { setpriv --reuid=www-data --regid=www-data --init-groups "$@"; }
dauernd() {
    # Endet ein Dienst, startet er nach kurzer Pause neu (auch nach --max-time)
    while true; do
        als_www "$@" || melden "Dienst beendet, Neustart: $*"
        sleep 3
    done
}
warteschlange() { dauernd php artisan queue:work --tries=3 --backoff=60 --timeout=600 --max-time=3600; }
zeitplan() { dauernd php artisan schedule:work; }

if [ "$ROLLE" = "worker" ] || [ "$ROLLE" = "scheduler" ]; then
    php artisan optimize --no-ansi
    [ "$ROLLE" = "worker" ] && set -- php artisan queue:work --tries=3 --backoff=60 --timeout=600 --max-time=3600
    [ "$ROLLE" = "scheduler" ] && set -- php artisan schedule:work
    exec setpriv --reuid=www-data --regid=www-data --init-groups "$@"
fi

if [ "${DB_CONNECTION:-sqlite}" = "pgsql" ]; then
    i=0
    until php -r '
        $dsn = sprintf("pgsql:host=%s;port=%s;dbname=%s", getenv("DB_HOST") ?: "127.0.0.1", getenv("DB_PORT") ?: "5432", getenv("DB_DATABASE") ?: "sign");
        try { new PDO($dsn, getenv("DB_USERNAME") ?: "", getenv("DB_PASSWORD") ?: "", [PDO::ATTR_TIMEOUT => 3]); } catch (Throwable $e) { exit(1); }
    ' 2> /dev/null; do
        i=$((i + 1))
        [ "$i" -lt 60 ] || { melden "PostgreSQL nicht erreichbar (${DB_HOST:-127.0.0.1})."; exit 1; }
        sleep 2
    done
else
    # Vor dem Umbau eine Sicherung der Datenbank; die letzten zehn bleiben. Ohne Sicherung wird nicht umgebaut.
    if [ -s "$DB_DATABASE" ]; then
        sqlite3 "$DB_DATABASE" ".backup 'storage/app/backups/vor-update-$(date -u +%Y%m%dT%H%M%SZ).sqlite'" \
            || { melden "Sicherung der Datenbank fehlgeschlagen, Start abgebrochen."; exit 1; }
        ls -1t storage/app/backups/vor-update-*.sqlite | tail -n +11 | xargs -r rm -f
    else
        touch "$DB_DATABASE"
    fi
fi
php artisan optimize --no-ansi
php artisan migrate --force --no-ansi
chown -R www-data:www-data storage bootstrap/cache

if [ "$ROLLE" = "alles" ]; then
    warteschlange &
    zeitplan &
fi
exec "$@"
