#!/usr/bin/env bash
# Contrôle et complète le fichier d'environnement d'une pile de Duel Bénin, sur le VPS.
# N'affiche jamais une valeur secrète : seulement le nom des lignes et leur état.
#
#   bash env-serveur.sh <fichier>             contrôle, ne modifie rien
#   bash env-serveur.sh <fichier> --generer   crée les secrets encore vides (jamais ceux déjà remplis), puis contrôle
#   bash env-serveur.sh <fichier> --saisir NOM   demande une valeur sans l'afficher et l'écrit
set -euo pipefail
umask 077

FILE=${1:?fichier d\'environnement manquant}
MODE=${2:-}
[ -f "$FILE" ] || { echo "Fichier introuvable : $FILE" >&2; exit 1; }
DIR=$(cd "$(dirname "$FILE")" && pwd)

# Valeur de la dernière ligne NOM=…, sans guillemets.
get() {
    { grep "^$1=" "$FILE" || true; } | tail -n 1 | cut -d= -f2- |
        sed -e 's/\r$//' -e 's/^"\(.*\)"$/\1/' -e "s/^'\(.*\)'\$/\1/"
}

SAVED=
save_once() {
    [ -z "$SAVED" ] || return 0
    SAVED="$FILE.avant-$(date +%Y%m%d-%H%M%S)"
    cp -p "$FILE" "$SAVED" && chmod 600 "$SAVED"
}

# Remplace la ligne NOM=… sur place (propriétaire et droits gardés), ou l'ajoute à la fin.
put() {
    local tmp
    save_once
    tmp=$(mktemp)
    KEY=$1 VALUE=$2 awk '
        index($0, ENVIRON["KEY"] "=") == 1 { if (!done) print ENVIRON["KEY"] "=" ENVIRON["VALUE"]; done = 1; next }
        { print }
        END { if (!done) print ENVIRON["KEY"] "=" ENVIRON["VALUE"] }' "$FILE" >"$tmp"
    cat "$tmp" >"$FILE"
    rm -f "$tmp"
}

fill() {
    [ -z "$(get "$1")" ] || return 0
    put "$1" "$2"
    echo "  créé    $1"
}

if [ "$MODE" = "--generer" ]; then
    echo "Secrets créés :"
    fill APP_KEY "base64:$(openssl rand -base64 32)"
    fill DB_PASSWORD "$(openssl rand -hex 32)"
    fill REVERB_APP_KEY "$(openssl rand -hex 16)"
    fill REVERB_APP_SECRET "$(openssl rand -hex 16)"
    fill TEXTBEE_WEBHOOK_SECRET "$(openssl rand -hex 32)"
    if [ -z "$(get VAPID_PUBLIC_KEY)$(get VAPID_PRIVATE_KEY)" ]; then
        # L'image en service, sinon celle du fichier d'environnement.
        image=
        [ ! -f "$DIR/images.env" ] || image=$(sed -n 's/^APP_IMAGE=//p' "$DIR/images.env")
        image=${image:-$(get APP_IMAGE)}
        if pair=$(docker run --rm --entrypoint php "$image" -r \
            'require "vendor/autoload.php"; $k = Minishlink\WebPush\VAPID::createVapidKeys(); echo $k["publicKey"], " ", $k["privateKey"];'); then
            fill VAPID_PUBLIC_KEY "${pair% *}"
            fill VAPID_PRIVATE_KEY "${pair#* }"
        else
            echo "  ÉCHEC   VAPID_* : l'image $image n'a pas pu être lancée (docker login ghcr.io ?)"
        fi
    fi
    echo
elif [ "$MODE" = "--saisir" ]; then
    NAME=${3:?nom de la ligne manquant}
    [[ "$NAME" =~ ^[A-Z][A-Z0-9_]*$ ]] || { echo "Nom refusé : $NAME" >&2; exit 1; }
    read -rsp "Valeur de $NAME (rien ne s'affiche) : " value; echo
    value=${value%$'\r'}
    [ -n "$value" ] || { echo "Valeur vide : rien n'est changé." >&2; exit 1; }
    case $value in *"'"*) echo "Apostrophe non prise en charge : éditer le fichier à la main." >&2; exit 1 ;; esac
    # Entre apostrophes si besoin : docker compose interprète sinon « $ », « # » et les espaces.
    [[ "$value" =~ ^[A-Za-z0-9_.:/+=@,-]+$ ]] || value="'$value'"
    put "$NAME" "$value"
    echo "$NAME est écrit."
    echo
elif [ -n "$MODE" ]; then
    echo "Option inconnue : $MODE" >&2; exit 1
fi

ERRORS=0
bad() { echo "  À CORRIGER  $1"; ERRORS=$((ERRORS + 1)); }
warn() { echo "  à prévoir   $1"; }
need() { local k; for k in "$@"; do [ -n "$(get "$k")" ] || bad "$k est vide"; done; }
want() { [ "$(get "$1")" = "$2" ] || bad "$1 doit valoir $2"; }

STACK=$(get STACK); DOMAIN=$(get DOMAIN)
echo "Contrôle de $FILE (pile : ${STACK:-inconnue})"

need STACK DOMAIN ACME_EMAIL ENV_FILE APP_IMAGE PWA_IMAGE APP_KEY APP_URL DUEL_FRONTEND_URL \
    DB_DATABASE DB_USERNAME DB_PASSWORD REVERB_APP_ID REVERB_APP_KEY REVERB_APP_SECRET
for k in DOMAIN ACME_EMAIL APP_URL DUEL_FRONTEND_URL; do
    case $(get "$k") in *exemple.bj*) bad "$k porte encore la valeur du modèle" ;; esac
done
for k in APP_IMAGE PWA_IMAGE; do
    case $(get "$k") in *ghcr.io/compte/*) bad "$k porte encore la valeur du modèle" ;; esac
done
[ "$(get ENV_FILE)" = "$DIR/$(basename "$FILE")" ] || bad "ENV_FILE ne désigne pas ce fichier"
want APP_URL "https://$DOMAIN"
want DUEL_FRONTEND_URL "https://$DOMAIN"
want APP_DEBUG false
want SESSION_SECURE_COOKIE true
want SESSION_ENCRYPT true
want TRUSTED_PROXIES 172.29.0.0/16
want DB_CONNECTION pgsql
want DB_HOST postgres
want DB_PORT 5432
want REDIS_CLIENT phpredis
want REDIS_HOST redis
want REDIS_PORT 6379
want CACHE_STORE redis
want QUEUE_CONNECTION redis
want BROADCAST_CONNECTION reverb
want BACKUP_PATH /sauvegardes

case $(get SMS_DRIVER) in
    textbee) need TEXTBEE_API_KEY TEXTBEE_WEBHOOK_SECRET ;;
    twilio) need TWILIO_ACCOUNT_SID TWILIO_AUTH_TOKEN TWILIO_FROM ;;
    infobip) need INFOBIP_BASE_URL INFOBIP_API_KEY INFOBIP_FROM ;;
    log | "") [ "$STACK" != production ] && warn "SMS_DRIVER=log : les codes se lisent dans les journaux, aucun SMS ne part" ;;
    *) bad "SMS_DRIVER : valeur inconnue" ;;
esac

if [ "$(get BACKUP_OFFSITE_DISK)" = s3 ]; then
    need AWS_ACCESS_KEY_ID AWS_SECRET_ACCESS_KEY AWS_DEFAULT_REGION AWS_BUCKET AWS_ENDPOINT
else
    warn "BACKUP_OFFSITE_DISK et AWS_* : pas de copie des sauvegardes hors du serveur"
fi

[ "$(get PAYMENT_DRIVER)" = fedapay ] || bad "PAYMENT_DRIVER doit valoir fedapay"
MODE=$(get FEDAPAY_ENVIRONMENT)
case $MODE in
    sandbox)
        { [ -n "$(get FEDAPAY_SECRET_KEY)" ] && [ -n "$(get FEDAPAY_WEBHOOK_SECRET)" ]; } ||
            warn "FEDAPAY_* : paiements indisponibles (sans effet au lancement, les achats sont fermés)" ;;
    live)
        [ "$STACK" = production ] || bad "FEDAPAY_ENVIRONMENT=live encaisse de l'argent réel : réservé à la production"
        need FEDAPAY_SECRET_KEY FEDAPAY_WEBHOOK_SECRET ;;
    *) bad "FEDAPAY_ENVIRONMENT doit valoir sandbox ou live" ;;
esac
case $MODE:$(get FEDAPAY_SECRET_KEY) in
    sandbox: | sandbox:sk_sandbox_* | live: | live:sk_live_*) ;;
    sandbox:* | live:*) bad "FEDAPAY_SECRET_KEY n'est pas une clé du mode $MODE (elle doit commencer par sk_${MODE}_)" ;;
esac
case $MODE:$(get FEDAPAY_WEBHOOK_SECRET) in
    live:wh_sandbox*) bad "FEDAPAY_WEBHOOK_SECRET est celui du bac à sable" ;;
esac

{ [ -n "$(get VAPID_SUBJECT)" ] && [ -n "$(get VAPID_PUBLIC_KEY)" ] && [ -n "$(get VAPID_PRIVATE_KEY)" ]; } ||
    warn "VAPID_* : pas de notification du navigateur"
[ -n "$(get POSTHOG_KEY)" ] || warn "POSTHOG_KEY : aucune mesure d'audience"
case ",$(get LOG_STACK)," in
    *,team,*)
        { [ -n "$(get TEAM_ALERT_TELEGRAM_TOKEN)" ] && [ -n "$(get TEAM_ALERT_TELEGRAM_CHAT_ID)" ]; } ||
            [ -n "$(get TEAM_ALERT_DISCORD_WEBHOOK_URL)" ] ||
            warn "TEAM_ALERT_* : aucune alerte d'erreur vers Telegram ou Discord" ;;
    *) warn "LOG_STACK devrait valoir stderr,team pour recevoir les alertes d'erreur" ;;
esac

if [ "$STACK" = production ]; then
    want APP_ENV production
    want REVERB_APP_ID duel-benin-production
    case $(get SMS_DRIVER) in log | "") bad "SMS_DRIVER=log est refusé en production" ;; esac
    # Aucun secret ne doit être commun aux deux piles.
    other="$DIR/../recette/recette.env"
    if [ -f "$other" ]; then
        for k in APP_KEY DB_PASSWORD REVERB_APP_KEY REVERB_APP_SECRET VAPID_PRIVATE_KEY TEXTBEE_WEBHOOK_SECRET AWS_BUCKET; do
            mine=$(get "$k"); theirs=$(FILE=$other get "$k")
            [ -z "$mine" ] || [ "$mine" != "$theirs" ] || bad "$k est le même qu'en recette"
        done
        [ "$(get ACME_EMAIL)" = "$(FILE=$other get ACME_EMAIL)" ] || bad "ACME_EMAIL doit être le même qu'en recette"
    fi
fi

case $(stat -c %a "$FILE") in 600 | 400) ;; *) bad "droits du fichier : lancer chmod 600 $FILE" ;; esac

echo
if [ "$ERRORS" -gt 0 ]; then echo "$ERRORS ligne(s) à corriger."; exit 1; fi
echo "Rien de bloquant."
