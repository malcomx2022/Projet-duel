#!/usr/bin/env bash
# Déploiement sans coupure (bascule blue-green) et retour arrière. Procédure dans infra/README.md.
#
#   infra/deploy.sh <fichier d'environnement> <étiquette d'image>   déploie cette version
#   infra/deploy.sh <fichier d'environnement> --rollback            revient à la version précédente
#
# La nouvelle version démarre à côté de l'ancienne. Traefik ne lui envoie des joueurs qu'une fois son
# contrôle de santé passé (/api/v1/health) ; l'ancienne est alors retirée. Si le contrôle échoue, c'est
# la nouvelle qui est retirée : l'ancienne n'a jamais cessé de servir.
set -euo pipefail

ENV_FILE=${1:?fichier d\'environnement manquant}
TARGET=${2:?étiquette d\'image ou --rollback manquant}
HEALTH_TIMEOUT=${HEALTH_TIMEOUT:-180}

STATE_DIR=$(dirname "$ENV_FILE")
CURRENT="$STATE_DIR/images.env"
PREVIOUS="$STATE_DIR/images.precedent.env"
# Recette et production ont chacune leur dossier (fichier d'environnement, images.env) : leurs états ne se mêlent pas.
COMPOSE_FILE="$(dirname "$0")/docker-compose.jeu.yml"
TRAEFIK_FILE="$(dirname "$0")/docker-compose.traefik.yml"

# Seules ces deux lignes du fichier d'environnement sont lues : le nom des images, sans leur étiquette.
image_base() { grep "^$1=" "$ENV_FILE" | cut -d= -f2- | sed 's/:[^:/]*$//'; }

if [ "$TARGET" = "--rollback" ]; then
    [ -f "$PREVIOUS" ] || { echo "Aucune version précédente connue ($PREVIOUS)." >&2; exit 1; }
    APP_IMAGE=$(grep '^APP_IMAGE=' "$PREVIOUS" | cut -d= -f2-)
    PWA_IMAGE=$(grep '^PWA_IMAGE=' "$PREVIOUS" | cut -d= -f2-)
else
    APP_IMAGE="$(image_base APP_IMAGE):$TARGET"
    PWA_IMAGE="$(image_base PWA_IMAGE):$TARGET"
fi
# L'environnement du terminal passe avant le fichier d'environnement.
export APP_IMAGE PWA_IMAGE

dc() { docker compose --env-file "$ENV_FILE" -f "$COMPOSE_FILE" "$@"; }

wait_healthy() {
    local id=$1 waited=0 status
    while [ "$waited" -lt "$HEALTH_TIMEOUT" ]; do
        status=$(docker inspect -f '{{if .State.Running}}{{.State.Health.Status}}{{else}}stopped{{end}}' "$id")
        case $status in
            healthy) return 0 ;;
            unhealthy | stopped) return 1 ;;
        esac
        sleep 3
        waited=$((waited + 3))
    done
    return 1
}

NEW_IDS=()
OLD_IDS=()

# Démarre la nouvelle version d'un service à côté de l'ancienne et attend son contrôle de santé.
# En cas d'échec, retire toutes les nouvelles versions déjà démarrées : aucune ancienne n'a encore été touchée.
start_new() {
    local service=$1 old new
    old=$(dc ps -q "$service")
    if [ -z "$old" ]; then
        dc up -d --no-deps --wait "$service"
        return
    fi

    dc up -d --no-deps --no-recreate --scale "$service=$(($(echo "$old" | wc -l) + 1))" "$service"
    new=$(dc ps -q "$service" | grep -vxF "$old")
    # shellcheck disable=SC2206 # un identifiant par mot, voulu
    NEW_IDS+=($new)
    # shellcheck disable=SC2206
    OLD_IDS+=($old)

    if ! wait_healthy "$new"; then
        echo "ÉCHEC : la nouvelle version de « $service » ne passe pas son contrôle de santé." >&2
        docker logs --tail 30 "$new" >&2 || true
        docker rm -f "${NEW_IDS[@]}" >/dev/null
        echo "Retour arrière fait : l'ancienne version sert toujours, pour l'API comme pour la PWA." >&2
        exit 1
    fi
}

echo "Déploiement de $APP_IMAGE et $PWA_IMAGE"
[ -n "${SKIP_PULL:-}" ] || dc pull -q app pwa

# Traefik est commun aux deux piles : démarré s'il ne tourne pas, inchangé sinon.
# Recette et production peuvent se déployer en même temps (un groupe par environnement dans le flux deploy) :
# cette étape commune passe l'une après l'autre, sous un verrou posé dans le dossier parent des deux piles.
(
    flock -w 300 9 || { echo "ÉCHEC : Traefik est occupé par l'autre déploiement depuis 5 minutes." >&2; exit 1; }
    docker compose --env-file "$ENV_FILE" -f "$TRAEFIK_FILE" up -d --wait
) 9>"$(dirname "$STATE_DIR")/traefik.lock"
dc up -d --wait postgres redis
# L'ancienne version tourne encore pendant et après la migration : voir « Migrations » dans infra/README.md.
dc run --rm --no-deps migrate

# L'API et la PWA basculent ensemble : les deux nouvelles versions doivent être saines avant qu'une
# ancienne soit retirée. Sinon un échec de la seconde laisserait une version de l'une avec l'autre de l'autre.
start_new app
start_new pwa
for id in ${OLD_IDS[@]+"${OLD_IDS[@]}"}; do
    docker stop "$id" >/dev/null
    docker rm "$id" >/dev/null
done

# Les joueurs sont sur la nouvelle version : c'est elle que l'état décrit, quoi qu'il arrive ensuite.
# La version remplacée devient la « précédente », sauf si on redéploie la même.
NEW_STATE="APP_IMAGE=$APP_IMAGE"$'\n'"PWA_IMAGE=$PWA_IMAGE"
if [ -f "$CURRENT" ] && [ "$(cat "$CURRENT")" != "$NEW_STATE" ]; then
    cp "$CURRENT" "$PREVIOUS"
fi
echo "$NEW_STATE" >"$CURRENT"

# Sans joueur au bout : un court arrêt ne se voit pas. Les tâches en file attendent dans Redis.
dc up -d --no-deps reverb horizon scheduler
sleep 5
for service in reverb horizon scheduler; do
    if [ -z "$(dc ps -q --status running "$service")" ]; then
        echo "ÉCHEC : « $service » ne tourne pas après son redémarrage. Le jeu est sur la nouvelle version ;" >&2
        echo "voir « dc logs $service », puis corriger ou lancer le retour arrière." >&2
        exit 1
    fi
done

echo "Déployé : $APP_IMAGE"
