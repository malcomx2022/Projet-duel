# syntax=docker/dockerfile:1
# Image de l'application : API, administration, temps réel, files d'attente et tâches planifiées.
# Une seule image, plusieurs commandes (voir infra/docker-compose.recette.yml).
# À construire depuis la racine du dépôt :
#   docker build -f backend/Dockerfile -t duel-benin-app .

FROM composer:2 AS vendor
WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
# Sans les paquets de développement. Les extensions PHP sont dans l'image finale, pas dans celle de Composer.
# Le cache des téléchargements survit d'une construction à l'autre : sur un réseau instable, une nouvelle
# tentative ne retélécharge que ce qui manque.
RUN --mount=type=cache,target=/tmp/cache composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist --ignore-platform-reqs
# Le SDK AWS ne garde que S3 (copie des sauvegardes hors du serveur) : son script officiel efface les ~440 autres
# services. Ici, avant la copie de vendor/ : effacés plus loin, ils resteraient dans une couche de l'image.
# Ce composer.json modifié ne sert qu'à cette étape ; celui du dépôt ne change pas.
# Puis tests, documentation et exemples livrés à la racine des paquets : rien ne s'en sert à l'exécution.
RUN composer config extra.aws/aws-sdk-php --json '["S3"]' \
    && composer config --unset scripts.post-autoload-dump \
    && composer config scripts.pre-autoload-dump 'Aws\Script\Composer\Composer::removeUnusedServices' \
    && composer dump-autoload --no-dev --no-interaction --ignore-platform-reqs \
    && find vendor -mindepth 3 -maxdepth 3 -type d \( -iname tests -o -name docs -o -name doc -o -name examples -o -name .github \) \
    -exec rm -rf {} +

# Version fixée : depuis 1.14.1 (12 décembre 2026), l'image part d'Alpine 3.25, qui n'a plus postgresql16-client.
# À relever avec le passage du serveur à PostgreSQL 17 ou plus.
FROM dunglas/frankenphp:1.14.0-php8.4-alpine AS base
# pcntl et posix : Horizon. redis : l'extension, plus rapide que predis.
RUN install-php-extensions pdo_pgsql intl zip pcntl opcache bcmath redis \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
# Le code d'une image ne change jamais : OPcache ne revérifie pas les fichiers à chaque requête.
RUN printf 'opcache.validate_timestamps=0\nopcache.memory_consumption=256\nopcache.max_accelerated_files=30000\n' \
    > "$PHP_INI_DIR/conf.d/zz-duel.ini"
# pg_dump et pg_restore, de la même version que le serveur (postgres:16) : sauvegarde et restauration.
RUN apk add --no-cache postgresql16-client

# Étape à part : le code change à chaque construction, les extensions ci-dessus presque jamais.
FROM base AS app

WORKDIR /app
COPY backend/ /app/
COPY --from=vendor /app/vendor/ /app/vendor/
# Banque de démonstration, pour le seeder de recette (base_path('../contenu')).
COPY contenu/questions/ /contenu/questions/
# Dossiers que Laravel attend, vides dans le dépôt ou écartés par .dockerignore : une copie ne les crée pas.
# Plus le lien public/storage (ce que ferait « php artisan storage:link ») : les fichiers envoyés par
# l'administration, comme les logos des sponsors, sont servis sous /storage. Le dossier est un volume en recette.
RUN mkdir -p resources/views bootstrap/cache storage/logs storage/app/public \
    storage/framework/cache/data storage/framework/sessions storage/framework/views \
    && ln -sfn ../storage/app/public public/storage

# Chargement des classes, découverte des paquets et ressources de Filament (scripts de composer.json).
# Cache en mémoire : cette étape ne doit joindre ni base ni Redis.
# Composer est monté le temps de la commande : copié puis effacé, il resterait dans une couche de l'image.
RUN --mount=type=bind,from=composer:2,source=/usr/bin/composer,target=/usr/local/bin/composer \
    CACHE_STORE=array composer dump-autoload --optimize --no-dev --no-interaction

COPY infra/docker/entrypoint.sh /usr/local/bin/duel-entrypoint
RUN chmod +x /usr/local/bin/duel-entrypoint

# HTTP seulement, dans le réseau interne : le TLS est fait par Traefik.
ENV SERVER_NAME=:8000
EXPOSE 8000

ENTRYPOINT ["duel-entrypoint"]
# Par défaut : le serveur web FrankenPHP en mode « worker » (Laravel Octane). L'application reste chargée
# en mémoire au lieu de redémarrer à chaque requête : c'est ce qui saturait au test de charge du lot 4.
# Chaque worker est recyclé après 1 000 requêtes. Les autres services passent leur commande artisan.
CMD ["php", "artisan", "octane:frankenphp", "--host=0.0.0.0", "--port=8000", "--admin-port=2019", "--max-requests=1000"]
