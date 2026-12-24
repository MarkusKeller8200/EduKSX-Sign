#!/usr/bin/env bash
# EduKSX-Sign im eigenen Docker ausrollen: auschecken, Branch in main mergen, Image bauen, Container starten.
# Nur zum Testen mit erfundenen Daten. Windows: scripts\deploy-lokal.cmd doppelklicken.
#
#   bash deploy-lokal.sh                        main und den Arbeits-Branch (BRANCH unten) zusammenführen und ausrollen
#   bash deploy-lokal.sh --branch <name>        anderer Branch
#   bash deploy-lokal.sh --nur-main             nur den Stand von main
#   bash deploy-lokal.sh --pr-mergen            danach den Pull Request auf GitHub mergen (fragt nach, braucht «gh»)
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
# -----------------------
REPO="${SIGN_REPO:-https://github.com/MarkusKeller8200/EduKSX-Sign.git}"
GITHUB="MarkusKeller8200/EduKSX-Sign"
KENNZEICHEN="ch.eduksx.deploy=sign-lokal"

schritt() { printf '\n==> %s\n' "$*"; }
abbruch() { printf '\nAbbruch: %s\n' "$*" >&2; exit 1; }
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
    [ "$(git remote get-url origin)" = "$REPO" ] || abbruch "$KOPIE gehört zu einem anderen Repository."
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
    docker run --detach --name "$CONTAINER" --label "$KENNZEICHEN" --init --restart unless-stopped \
        --security-opt no-new-privileges:true \
        --publish "127.0.0.1:$PORT:80" --volume "$CONTAINER-daten:/var/www/html/storage" \
        --env APP_ENV=local --env APP_DEBUG=false --env "APP_URL=http://localhost:$PORT" \
        --env SESSION_SECURE_COOKIE=false --env EDUKSX_AUTH_LOCAL=true \
        --env MAIL_MAILER=log --env MAIL_LOG_CHANNEL=stderr --env MAIL_FROM_ADDRESS=sign@schule.example \
        --env SIGN_SIGNATURE_DRIVER=fake --env SIGN_SEAL_DRIVER=fake --env SIGN_SYNC_DRIVER=fake \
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

testkonten() {
    schritt "Umwandlung in PDF/A prüfen"
    docker exec --user www-data "$CONTAINER" php artisan sign:werkzeuge --no-ansi \
        || echo "Achtung: Der Container läuft, aber die Umwandlung geht nicht. Protokoll: docker logs $CONTAINER"
    schritt "Testkonten (Startpasswörter erscheinen nur beim ersten Mal)"
    docker exec --user www-data "$CONTAINER" php artisan sign:testdaten --no-ansi 2>&1 | grep -v '^{'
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
    local stand commit mergen=""
    while [ $# -gt 0 ]; do
        case "$1" in
            --branch) BRANCH="${2:?--branch braucht einen Namen}"; shift 2 ;;
            --nur-main) BRANCH=""; shift ;;
            --pr-mergen) mergen=ja; shift ;;
            --codes) docker logs --since 15m "$CONTAINER" 2>&1 | grep -oE 'Code: [0-9]{6}' || echo "Kein Code in den letzten 15 Minuten."; return 0 ;;
            *) abbruch "Unbekannte Angabe: $1 (erlaubt: --branch <name>, --nur-main, --pr-mergen, --codes)" ;;
        esac
    done
    voraussetzungen
    auschecken_und_mergen
    bauen
    ausrollen
    testkonten
    schritt "Fertig: $stand ($commit) läuft als «$CONTAINER»"
    echo "Adresse:            http://localhost:$PORT"
    echo "Bestätigungscodes:  deploy-lokal --codes"
    echo "Anhalten, starten:  docker stop $CONTAINER, docker start $CONTAINER"
    if [ -n "$mergen" ]; then pr_mergen; fi
}

main "$@"; exit
