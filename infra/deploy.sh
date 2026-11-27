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
COMPOSE_FILE="$(dirname "$0")/docker-compose.recette.yml"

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

# Remplace les conteneurs d'un service par un conteneur de la nouvelle image, sans coupure.
rollout() {
    local service=$1 old new id
    old=$(dc ps -q "$service")
    if [ -z "$old" ]; then
        dc up -d --no-deps --wait "$service"
        return
    fi

    dc up -d --no-deps --no-recreate --scale "$service=$(($(echo "$old" | wc -l) + 1))" "$service"
    new=$(dc ps -q "$service" | grep -vxF "$old")

    if ! wait_healthy "$new"; then
        echo "ÉCHEC : la nouvelle version de « $service » ne passe pas son contrôle de santé." >&2
        docker logs --tail 30 "$new" >&2 || true
        docker rm -f "$new" >/dev/null
        echo "Retour arrière fait : l'ancienne version sert toujours." >&2
        exit 1
    fi

    for id in $old; do
        docker stop "$id" >/dev/null
        docker rm "$id" >/dev/null
    done
}

echo "Déploiement de $APP_IMAGE et $PWA_IMAGE"
[ -n "${SKIP_PULL:-}" ] || dc pull -q app pwa

dc up -d --wait traefik postgres redis
# L'ancienne version tourne encore pendant et après la migration : voir « Migrations » dans infra/README.md.
dc run --rm --no-deps migrate

rollout app
rollout pwa
# Sans joueur au bout : un court arrêt ne se voit pas. Les tâches en file attendent dans Redis.
dc up -d --no-deps reverb horizon scheduler

# La version remplacée devient la « précédente », sauf si on redéploie la même.
NEW_STATE="APP_IMAGE=$APP_IMAGE"$'\n'"PWA_IMAGE=$PWA_IMAGE"
if [ -f "$CURRENT" ] && [ "$(cat "$CURRENT")" != "$NEW_STATE" ]; then
    cp "$CURRENT" "$PREVIOUS"
fi
echo "$NEW_STATE" >"$CURRENT"

echo "Déployé : $APP_IMAGE"
