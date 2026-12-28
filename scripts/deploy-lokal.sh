#!/usr/bin/env bash
# EduKSX-Sign im eigenen Docker ausrollen: auschecken, Branch in main mergen, Image bauen, Container starten.
# Nur zum Testen mit erfundenen Daten. Windows: scripts\deploy-lokal.cmd doppelklicken.
#
#   bash deploy-lokal.sh                        main und den Arbeits-Branch (BRANCH unten) zusammenführen und ausrollen
#   bash deploy-lokal.sh --branch <name>        anderer Branch
#   bash deploy-lokal.sh --nur-main             nur den Stand von main
#   bash deploy-lokal.sh --pr-mergen            danach den Pull Request auf GitHub mergen (fragt nach, braucht «gh»)
#   bash deploy-lokal.sh --neue-passwoerter     nur die Testkonten zurücksetzen und die Datei mit den Startpasswörtern neu schreiben
#   bash deploy-lokal.sh --codes                Bestätigungscodes der letzten 15 Minuten zeigen (Mails gehen ins Protokoll)
#
# Gearbeitet wird in einer eigenen Kopie des Repositorys; der eigene Arbeitsordner bleibt unberührt. Der Merge entsteht
# nur in dieser Kopie. Die Daten liegen im Docker-Volume und bleiben bei jedem Aufruf erhalten.
set -euo pipefail

# ---- Hier anpassen ----
CONTAINER="${SIGN_CONTAINER:-eduksx-signr}"     # Name von Container, Image und Volume
PORT="${SIGN_PORT:-8085}"                       # http://localhost:<PORT>, nur auf diesem Rechner erreichbar
BRANCH="claude/project-thread-6rfkw1"           # wird in main gemergt; fehlt er auf GitHub, gilt main allein
KOPIE="${SIGN_KOPIE:-$HOME/eduksx-sign-deploy}" # eigene Kopie des Repositorys
# Startpasswörter der erfundenen Testkonten: nur auf diesem Rechner, ausserhalb der Kopie, nie auf GitHub
PASSWORTDATEI="${SIGN_PASSWORTDATEI:-$HOME/$CONTAINER-startpasswoerter.txt}"
# Optional: Zugang zu EduKSX-Connectors für den echten Signaturdienst (docs/SIGNATURDIENST.md). Fehlt die Datei, gilt der Testdienst
DIENSTDATEI="${SIGN_DIENSTDATEI:-$HOME/$CONTAINER-signaturdienst.env}"
# -----------------------
REPO="${SIGN_REPO:-https://github.com/MarkusKeller8200/EduKSX-Sign.git}"
GITHUB="MarkusKeller8200/EduKSX-Sign"
KENNZEICHEN="ch.eduksx.deploy=sign-lokal"

schritt() { printf '\n==> %s\n' "$*"; }
abbruch() { printf '\nAbbruch: %s\n' "$*" >&2; exit 1; }
# «besitzer/name» einer Adresse: Git kann HTTPS nach eigener Einstellung (insteadOf) auf SSH umschreiben
kennung() { printf '%s\n' "$1" | sed -E 's#/+$##; s#\.git$##; s#:#/#g' | awk -F/ '{ print tolower($(NF - 1) "/" $NF) }'; }
vorhanden() { docker container inspect "$1" > /dev/null 2>&1; }
# Git Bash schreibt Pfade wie «/var/www» sonst in Windows-Pfade um; nur bei Docker abschalten, Git braucht das
docker() { MSYS_NO_PATHCONV=1 command docker "$@"; }

voraussetzungen() {
    command -v git > /dev/null || abbruch "Git fehlt: https://git-scm.com"
    type -P docker > /dev/null || abbruch "Docker fehlt: https://www.docker.com/products/docker-desktop/"
    [ "$(docker version --format '{{.Server.Os}}' 2> /dev/null)" = "linux" ] \
        || abbruch "Docker läuft nicht oder steht auf Windows-Container. Bitte Docker Desktop starten."
    if vorhanden "$CONTAINER" && [ "$(docker container inspect -f '{{index .Config.Labels "ch.eduksx.deploy"}}' "$CONTAINER")" != "sign-lokal" ]; then
        abbruch "Ein anderer Container heisst schon «$CONTAINER». Bitte prüfen und umbenennen oder SIGN_CONTAINER setzen."
    fi
}

auschecken_und_mergen() {
    schritt "Auschecken: main aus GitHub"
    if [ ! -d "$KOPIE/.git" ]; then
        [ ! -e "$KOPIE" ] || abbruch "$KOPIE gibt es schon, es ist aber keine Kopie des Repositorys."
        git clone --quiet --config core.autocrlf=false "$REPO" "$KOPIE"
    fi
    cd "$KOPIE"
    [ "$(kennung "$(git remote get-url origin)")" = "$(kennung "$REPO")" ] || abbruch "$KOPIE gehört zu einem anderen Repository."
    [ -z "$(git status --porcelain)" ] || abbruch "In $KOPIE gibt es eigene Änderungen. Bitte zuerst sichern («git status»)."
    git fetch --quiet --prune origin
    git checkout --quiet -B deploy-lokal origin/main
    stand="main"
    [ -n "$BRANCH" ] || return 0
    if ! git show-ref --verify --quiet "refs/remotes/origin/$BRANCH"; then
        echo "Branch «$BRANCH» gibt es auf GitHub nicht (mehr). Es gilt main allein."
        return 0
    fi
    if git merge-base --is-ancestor "origin/$BRANCH" HEAD; then
        echo "«$BRANCH» ist in main schon enthalten."
        return 0
    fi
    schritt "Mergen: «$BRANCH» in main (nur in dieser Kopie)"
    if ! git -c user.name="Lokales Deployment" -c user.email="deploy@localhost" merge --quiet --no-edit --no-ff "origin/$BRANCH"; then
        git merge --abort
        abbruch "Der Merge hat Konflikte. Der bisherige Container läuft unverändert weiter."
    fi
    stand="main + $BRANCH"
}

bauen() {
    schritt "Image bauen (beim ersten Mal 5 bis 15 Minuten)"
    commit="$(git rev-parse --short=7 HEAD)"
    [ -z "$BRANCH" ] || commit="$(git rev-parse --short=7 "origin/$BRANCH" 2> /dev/null || echo "$commit")"
    docker build --label "$KENNZEICHEN" --build-arg "SIGN_BUILD=$commit" --tag "$CONTAINER:neu" .
}

starten() { # $1 = Image
    local dienst=(--env SIGN_SIGNATURE_DRIVER=fake)
    if [ -f "$DIENSTDATEI" ]; then dienst=(--env SIGN_SIGNATURE_DRIVER=connectors --env-file "$(anzeigepfad "$DIENSTDATEI")"); fi
    # echtes Siegel nur, wenn die Datei es ausdrücklich einschaltet; --env ginge der Datei sonst vor
    grep -qs '^SIGN_SEAL_DRIVER=' "$DIENSTDATEI" || dienst+=(--env SIGN_SEAL_DRIVER=fake)
    docker run --detach --name "$CONTAINER" --label "$KENNZEICHEN" --init --restart unless-stopped \
        --security-opt no-new-privileges:true \
        --publish "127.0.0.1:$PORT:80" --volume "$CONTAINER-daten:/var/www/html/storage" \
        --env APP_ENV=local --env APP_DEBUG=false --env "APP_URL=http://localhost:$PORT" \
        --env SESSION_SECURE_COOKIE=false --env EDUKSX_AUTH_LOCAL=true \
        --env MAIL_MAILER=log --env MAIL_LOG_CHANNEL=stderr --env MAIL_FROM_ADDRESS=sign@schule.example \
        --add-host host.docker.internal:host-gateway "${dienst[@]}" \
        --env SIGN_SYNC_DRIVER=fake \
        "$1" > /dev/null
}

warten() {
    local i zustand
    for i in $(seq 1 90); do
        zustand="$(docker container inspect -f '{{.State.Health.Status}} {{.RestartCount}}' "$CONTAINER" 2> /dev/null || echo weg)"
        case "$zustand" in
            "healthy "*) return 0 ;;
            unhealthy* | weg) return 1 ;;
            *" 0") ;;
            *) return 1 ;; # startet immer wieder neu
        esac
        sleep 2
    done
    return 1
}

ausrollen() {
    local alt="$CONTAINER-vorher"
    schritt "Container «$CONTAINER» ersetzen"
    # Rest eines abgebrochenen Laufs: Der vorherige Container gilt, solange es keinen neuen gibt
    if vorhanden "$alt"; then
        if vorhanden "$CONTAINER"; then docker rm --force "$alt" > /dev/null; else docker rename "$alt" "$CONTAINER"; fi
    fi
    if vorhanden "$CONTAINER"; then
        docker stop "$CONTAINER" > /dev/null
        docker rename "$CONTAINER" "$alt"
    fi
    if starten "$CONTAINER:neu" && warten; then
        docker tag "$CONTAINER:neu" "$CONTAINER:lokal"
        docker rmi "$CONTAINER:neu" > /dev/null
        if vorhanden "$alt"; then docker rm "$alt" > /dev/null; fi
        docker image prune --force --filter "label=$KENNZEICHEN" > /dev/null
        return 0
    fi
    docker logs --tail 60 "$CONTAINER" >&2 || true
    docker rm --force "$CONTAINER" > /dev/null 2>&1 || true
    if vorhanden "$alt"; then
        docker rename "$alt" "$CONTAINER"
        docker start "$CONTAINER" > /dev/null
        abbruch "Der neue Stand startet nicht, der vorherige läuft wieder. Meldungen stehen oben. Vor dem Umbau wurde die Datenbank im Volume gesichert (storage/app/backups)."
    fi
    abbruch "Der Container startet nicht. Meldungen stehen oben. Ist Port $PORT belegt, einen anderen wählen: SIGN_PORT=8086."
}

# Pfad so, wie der Explorer ihn kennt (C:\Users\…); ausserhalb von Windows unverändert
anzeigepfad() { if command -v cygpath > /dev/null; then cygpath -w "$1"; else printf '%s\n' "$1"; fi; }

passwortdatei() { # $1 = Ausgabe von sign:testdaten
    if ! printf '%s\n' "$1" | grep '@' | grep -qv 'besteht schon'; then
        if [ -f "$PASSWORTDATEI" ]; then
            echo "Die Testkonten bestehen schon. Startpasswörter: $(anzeigepfad "$PASSWORTDATEI")"
        else
            echo "Die Testkonten bestehen schon, die Datei mit den Startpasswörtern fehlt. Neu schreiben: deploy-lokal --neue-passwoerter"
        fi
        return 0
    fi
    # Zuerst leeren und nur für die eigene Person lesbar machen, dann schreiben
    (umask 077 && rm -f "$PASSWORTDATEI" && {
        echo "EduKSX-Sign, Testkonten auf diesem Computer (erfundene Personen)"
        echo "Adresse: http://localhost:$PORT"
        echo "Erstellt: $(date '+%d.%m.%Y %H:%M')"
        echo
        printf '%s\n' "$1"
        echo
        echo "Jedes Startpasswort gilt bis zur ersten Anmeldung. Danach wählen Sie ein eigenes und richten den zweiten Faktor ein."
        echo "Diese Datei nicht weitergeben und nach der ersten Anmeldung löschen."
        echo "Neue Startpasswörter: deploy-lokal --neue-passwoerter"
    } > "$PASSWORTDATEI") || abbruch "$PASSWORTDATEI lässt sich nicht schreiben. Danach: deploy-lokal --neue-passwoerter"
    echo "Startpasswörter geschrieben: $(anzeigepfad "$PASSWORTDATEI")"
}

testkonten() { # $1 = leer oder --neue-passwoerter
    local ausgabe
    schritt "Testkonten"
    ausgabe="$(docker exec --user www-data "$CONTAINER" php artisan sign:testdaten --no-ansi ${1:+"$1"} 2>&1 | tr -d '\r' | grep -v '^{')" \
        || { printf '%s\n' "$ausgabe" >&2; abbruch "Die Testkonten liessen sich nicht anlegen. Der Container läuft."; }
    passwortdatei "$ausgabe"
}

werkzeuge() {
    schritt "Umwandlung in PDF/A prüfen"
    docker exec --user www-data "$CONTAINER" php artisan sign:werkzeuge --no-ansi \
        || echo "Achtung: Der Container läuft, aber die Umwandlung geht nicht. Protokoll: docker logs $CONTAINER"
}

signaturdienst() {
    [ -f "$DIENSTDATEI" ] || return 0
    schritt "Signaturdienst prüfen (sendet kein Dokument)"
    docker exec --user www-data "$CONTAINER" php artisan sign:signaturdienst --no-ansi \
        || echo "Achtung: Der Container läuft, aber der Signaturdienst ist noch nicht bereit. Angaben in $(anzeigepfad "$DIENSTDATEI") prüfen."
}

pr_mergen() {
    local nummer antwort
    [ -n "$BRANCH" ] || abbruch "--pr-mergen braucht einen Branch."
    command -v gh > /dev/null || abbruch "Für --pr-mergen fehlt «gh» (https://cli.github.com). Der Container läuft; mergen geht auch auf https://github.com/$GITHUB/pulls."
    nummer="$(gh pr list --repo "$GITHUB" --head "$BRANCH" --state open --json number --jq '.[0].number // empty')"
    if [ -z "$nummer" ]; then echo "Kein offener Pull Request zu «$BRANCH»."; return 0; fi
    schritt "Pull Request https://github.com/$GITHUB/pull/$nummer mergen"
    gh pr checks "$nummer" --repo "$GITHUB" || abbruch "Die Prüfungen sind nicht alle grün. Der Pull Request bleibt offen, der Container läuft."
    printf 'Container geprüft? Pull Request jetzt in main mergen? [j/N] '
    read -r antwort || antwort=""
    case "$antwort" in j | J | ja | Ja) ;; *) echo "Nicht gemergt."; return 0 ;; esac
    if [ "$(gh pr view "$nummer" --repo "$GITHUB" --json isDraft --jq .isDraft)" = "true" ]; then gh pr ready "$nummer" --repo "$GITHUB"; fi
    # nur genau den Stand, der hier läuft
    gh pr merge "$nummer" --repo "$GITHUB" --squash --match-head-commit "$(git -C "$KOPIE" rev-parse "origin/$BRANCH")"
}

main() {
    local stand commit mergen="" neu=""
    while [ $# -gt 0 ]; do
        case "$1" in
            --branch) BRANCH="${2:?--branch braucht einen Namen}"; shift 2 ;;
            --nur-main) BRANCH=""; shift ;;
            --pr-mergen) mergen=ja; shift ;;
            --codes) docker logs --since 15m "$CONTAINER" 2>&1 | grep -oE 'Code: [0-9]{6}' || echo "Kein Code in den letzten 15 Minuten."; return 0 ;;
            --neue-passwoerter) neu=ja; shift ;;
            *) abbruch "Unbekannte Angabe: $1 (erlaubt: --branch <name>, --nur-main, --pr-mergen, --neue-passwoerter, --codes)" ;;
        esac
    done
    voraussetzungen
    if [ -n "$neu" ]; then
        vorhanden "$CONTAINER" || abbruch "Der Container «$CONTAINER» läuft nicht. Bitte zuerst ohne diese Angabe ausrollen."
        testkonten --neue-passwoerter
        return 0
    fi
    auschecken_und_mergen
    bauen
    ausrollen
    werkzeuge
    signaturdienst
    testkonten
    schritt "Fertig: $stand ($commit) läuft als «$CONTAINER»"
    echo "Adresse:            http://localhost:$PORT"
    if [ -f "$PASSWORTDATEI" ]; then echo "Startpasswörter:    $(anzeigepfad "$PASSWORTDATEI")"; fi
    echo "Bestätigungscodes:  deploy-lokal --codes"
    echo "Anhalten, starten:  docker stop $CONTAINER, docker start $CONTAINER"
    if [ -n "$mergen" ]; then pr_mergen; fi
}

main "$@"; exit
