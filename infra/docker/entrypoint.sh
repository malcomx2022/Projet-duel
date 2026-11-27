#!/bin/sh
# Point d'entrée de l'image de l'application.
set -e

# La configuration, les routes et les vues sont mises en cache au démarrage, avec l'environnement
# du conteneur : elles ne peuvent pas l'être à la construction, qui ne connaît aucun secret.
php artisan optimize

# Puis le point d'entrée d'origine : « frankenphp run » pour le serveur web, ou la commande passée.
exec docker-php-entrypoint "$@"
