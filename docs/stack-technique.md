# Pile technique de Duel Bénin

État au 19 décembre 2026, relevé dans le dépôt : `backend/composer.lock`, `frontend/package-lock.json`, `backend/Dockerfile`, `frontend/Dockerfile`, `infra/` et `.github/workflows/`. Les versions indiquées sont celles verrouillées, pas les contraintes minimales.

Pour la procédure d'installation, de déploiement et de restauration, voir `infra/README.md`. Pour les décisions et le modèle de données, voir `contexte-projet.md`.

## Vue d'ensemble

```
Internet (HTTPS)
  └─ Traefik : certificats Let's Encrypt, en-têtes de sécurité, réessais
       ├─ /api, /admin, /storage…  → app       (Laravel sur Octane + FrankenPHP)
       ├─ /app, /apps (WebSocket)  → reverb    (temps réel)
       └─ tout le reste            → pwa       (Vue 3, servie par Nginx)

Réseau privé de la pile
  app, reverb, horizon (files d'attente), scheduler (tâches planifiées)
       ├─ PostgreSQL 16
       └─ Redis 7
```

Une seule image applicative (`app`) sert quatre rôles : API et administration, temps réel, files d'attente et tâches planifiées. La PWA est une seconde image, purement statique.

## Backend : `backend/`

### Socle

| Composant | Version | Rôle |
| --- | --- | --- |
| PHP | 8.4 dans l'image (8.2 minimum dans `composer.json`, 8.3+ conseillé sur le poste) | Langage |
| Laravel | 12.73 | Framework : API `/api/v1`, Form Requests, Policies, Resources |
| Laravel Octane | 2.26 | Garde l'application en mémoire entre les requêtes |
| FrankenPHP | 1.14 (image `dunglas/frankenphp:1.14.0-php8.4-alpine`) | Serveur HTTP d'Octane, port 8000, redémarrage d'un worker toutes les 1 000 requêtes |
| OPcache | inclus dans l'image | `validate_timestamps=0`, 256 Mo |

Extensions PHP de l'image : `pdo_pgsql`, `intl`, `zip`, `pcntl`, `opcache`, `bcmath`, `redis`. L'image embarque aussi `postgresql16-client` pour les sauvegardes.

### Paquets Laravel

| Paquet | Version | Rôle |
| --- | --- | --- |
| Sanctum | 4.5 | Jetons d'API des joueurs |
| Reverb | 1.14 | Serveur WebSocket : adversaire trouvé, progression, fin de duel |
| Horizon | 5.52 | Supervision des files Redis (SMS, mesure, notifications, webhooks, sauvegardes) |
| Filament | 5.12 | Administration sous `/admin`, double authentification des comptes |
| Livewire | 4.4 | Moteur des écrans Filament |

Horizon exige `pcntl` et `posix`. Il ne tourne donc qu'en conteneur ou sur le serveur, jamais sous Windows : sur le poste, on lit la file avec `php artisan queue:listen`.

### Bibliothèques métier

| Paquet | Version | Usage |
| --- | --- | --- |
| `fedapay/fedapay-php` | 0.4.9 | Paiement mobile money et carte |
| `predis/predis` | 3.7 | Client Redis, sans extension PHP sur le poste |
| `giggsey/libphonenumber-for-php-lite` | 9.0 | Validation et format des numéros de téléphone |
| `chillerlan/php-qrcode` | 5.0 | QR codes des commerçants partenaires |
| `minishlink/web-push` | 11.0 | Notifications Web Push (clés VAPID) |
| `openspout/openspout` | 4.33 | Import et export Excel et CSV (questions, rapports) |
| `league/flysystem-aws-s3-v3` | 3.35 | Copie des sauvegardes vers un stockage compatible S3 |

### Organisation du code

- `app/Services/` : la logique métier (`DuelEngine`, `Matchmaker`, `Scoring`, `AntiCheat`, `QuestionDraw`, `Leaderboards`, `Payments`, `Coupons`, `Tournaments`, `Notifications`, `Webhooks`, etc.). Les contrôleurs ne font que l'appeler.
- `app/Http/` : contrôleurs, Form Requests, Resources, middlewares.
- `app/Policies/` : droits par rôle d'administration.
- `app/Filament/` : ressources (questions, saisons, sponsors, duels, joueurs, paiements, coupons, tournois, parcours, clés d'API, webhooks, journal d'audit…) et pages (tableau de bord, réglages, traductions, état du système, ligues, bilans sponsors).
- `app/Jobs/` : envoi de SMS, événements de mesure, campagnes de notifications, livraison des webhooks, sauvegardes.
- `app/Events/` : événements diffusés par Reverb (`OpponentFound`, `OpponentProgressed`, `DuelFinished`).
- `app/Payments/`, `app/Sms/`, `app/Push/` : un contrat d'interface et ses implémentations, choisies par configuration.
- `database/migrations/` : 30 migrations PostgreSQL.
- `openapi.yaml` : contrat de l'API, partagé avec les tests de la PWA.

### Intégrations externes

Chaque intégration passe par un pilote choisi dans l'environnement du serveur. Les valeurs par défaut n'appellent aucun service réel.

| Domaine | Variable | Pilotes disponibles | Par défaut |
| --- | --- | --- | --- |
| Paiement | `PAYMENT_DRIVER` | `fedapay`, `fake` | `fake` |
| SMS (codes de vérification) | `SMS_DRIVER` | `textbee`, `twilio`, `infobip`, `log` | `log` |
| Notifications | `VAPID_*` | Web Push | — |
| Mesure d'audience | `POSTHOG_KEY`, `POSTHOG_HOST` | PostHog, envoyé côté serveur par la file d'attente | — |
| Alertes de l'équipe | `TEAM_ALERT_*` | Telegram, Discord (canal de journalisation) | — |
| Sauvegarde hors serveur | `BACKUP_OFFSITE_DISK`, `AWS_*` | Tout stockage compatible S3 | désactivée |
| Courriel | `MAIL_*` | Pilotes Laravel | — |

KKiaPay est cité dans le dossier comme autre agrégateur possible ; aucun pilote n'existe à ce jour.

Les clés vivent uniquement dans l'environnement du serveur. Le modèle des variables est dans `backend/.env.example` et `infra/recette.env.example`.

### Données

- **PostgreSQL 16** : base principale. La base de test `duel_benin_test` est distincte de celle du développement.
- **Redis 7** : cache, sessions, files d'attente, limites de débit. En production, la persistance est activée (`--appendonly yes`).

### Qualité

| Outil | Version | Rôle |
| --- | --- | --- |
| Pest | 3.8 (sur PHPUnit 11.5) | 77 fichiers de tests de fonctionnalité : points d'accès, rôles, règles de score et d'anti-triche |
| Pint | 1.32 | Formatage, vérifié en CI (`pint --test`) |

## Frontend : `frontend/` (PWA du jeu)

### Socle

| Composant | Version | Rôle |
| --- | --- | --- |
| Vue | 3.5 | Composants en `<script setup>`, Composition API |
| TypeScript | 6.0 | Typage, vérifié par `vue-tsc` 3.3 au build |
| Vite | 8.3 | Serveur de développement (port 5173, renvoie `/api` vers 8001) et build |
| Tailwind CSS | 4.3 | Styles, alimentés par les jetons de `design/tokens.css` |
| Pinia | 4.1 | État (session du joueur) |
| Vue Router | 5.5 | Navigation entre écrans |
| vue-i18n | 11.4 | Textes externalisés (`src/locales/fr.json`, `en.json` préparé) |
| vite-plugin-pwa | 2.0 (Workbox 7.4) | Installation sur l'écran d'accueil, cache hors ligne |

Polices servies en local, sans appel à un CDN : Schibsted Grotesk (variable) et Bowlby One, par Fontsource. Icônes : uniquement celles de `design/icones.svg`, par le composant `Icone.vue`.

### Organisation du code

- `src/views/` : écrans (accueil, arrivée, téléphone, duel, ligues, carnet, parcours, commerce, paiement, mentions légales).
- `src/components/` : résultat de duel, sponsor de saison, tournoi, réglages des notifications, icône.
- `src/api.ts` : client de l'API `/api/v1`.
- `src/stores/session.ts` : session du joueur.

### Tests

Playwright 1.65, sur Chromium. Les 11 scénarios de `e2e/` simulent l'API d'après `backend/openapi.yaml` (`e2e/mock.ts`) et démarrent eux-mêmes Vite : ni backend ni base n'est nécessaire.

### Service en production

Image `nginx:1.27-alpine` : fichiers statiques compressés en gzip, `/assets/` en cache immuable d'un an, `index.html` sans cache, et renvoi des routes inconnues vers `index.html`.

## Infrastructure : `infra/`

### Conteneurs

| Fichier | Contenu |
| --- | --- |
| `docker-compose.dev.yml` | Poste de développement : PostgreSQL (port 5436) et Redis (port 6381) |
| `docker-compose.traefik.yml` | Traefik 3.6, commun à la recette et à la production |
| `docker-compose.jeu.yml` | Une pile du jeu, instanciée deux fois (`STACK=recette` ou `STACK=production`) |

Services d'une pile :

| Service | Image | Commande |
| --- | --- | --- |
| `migrate` | app | `migrate --force` puis `api:sync-endpoints`, puis s'arrête |
| `app` | app | Octane sur FrankenPHP, port 8000, contrôle de santé `/api/v1/health` |
| `reverb` | app | `reverb:start`, port 8080 |
| `horizon` | app | `horizon` |
| `scheduler` | app | `schedule:work` : activation des saisons (15 min), expiration des paiements (5 min), tournois et notifications (chaque minute), relance des webhooks (15 min), sauvegarde (3 h) et purge (3 h 30) |
| `pwa` | pwa | Nginx, port 80 |
| `postgres` | `postgres:16-alpine` | — |
| `redis` | `redis:7-alpine` | `--appendonly yes` |

### Réseau et sécurité

- Traefik est le seul service ouvert sur Internet (ports 80 et 443). Il redirige HTTP vers HTTPS et obtient les certificats Let's Encrypt par le défi HTTP.
- Il route `/api`, `/admin`, `/livewire*`, `/filament`, `/storage` et `/up` vers `app`, `/app` et `/apps` vers `reverb`, et tout le reste vers la PWA.
- Il ajoute des en-têtes de sécurité (HSTS d'un an, `nosniff`, `frame-deny`, `strict-origin-when-cross-origin`) et réessaie jusqu'à 6 fois pendant une bascule.
- Chaque pile a son réseau `interne` privé : ni la base ni Redis ne publient de port, et la recette ne voit pas la base de la production.
- Horizon n'est pas exposé.

### Hébergement et déploiement

- Un VPS personnel héberge la recette et la production côte à côte (`/srv/duel-benin/<environnement>`).
- Les images sont publiées sur GitHub Container Registry (`ghcr.io`), étiquetées `main` et par identifiant complet de commit.
- `infra/deploy.sh` fait une bascule blue-green : la nouvelle version démarre, passe son contrôle de santé, puis l'ancienne est retirée. En cas d'échec, l'ancienne n'a jamais cessé de servir.

### Sauvegardes

`pg_dump` au format personnalisé chaque nuit, dans le volume `sauvegardes`, copié vers un stockage S3 s'il est configuré. Les sauvegardes de plus de 30 jours sont purgées. Procédure de restauration dans `infra/README.md`.

### Test de charge

`infra/charge/duel.js`, script k6 : des joueurs virtuels s'inscrivent et jouent un duel complet. À lancer en recette ou sur le poste, jamais en production.

## Intégration et déploiement continus : `.github/workflows/`

| Flux | Déclenchement | Étapes |
| --- | --- | --- |
| `backend.yml` | Demande de fusion touchant `backend/`, ou appel par `deploy` | PHP 8.4, PostgreSQL et Redis jetables, `composer install`, Pint, Pest |
| `frontend.yml` | Demande de fusion touchant `frontend/` ou `design/`, ou appel par `deploy` | Node 24, `npm ci`, `vue-tsc` et build, Playwright sur Chromium |
| `images.yml` | Demande de fusion, ou appel par `deploy` | Build des images `app` et `pwa` avec Buildx et cache GitHub ; publication sur `ghcr.io` seulement depuis `main` |
| `deploy.yml` | Push sur `main` ; lancement manuel | Tests, images, déploiement en recette, contrôle de santé vu d'Internet, retour arrière automatique en cas d'échec |

La production ne se déploie qu'à la main, avec une étiquette déjà essayée en recette, ou avec `--rollback` pour revenir à la version précédente.

## Design : `design/`

- `tokens.css` : couleurs, polices et espacements, seule source des styles de la PWA.
- `icones.svg` : planche d'icônes. Pas de bibliothèque d'icônes externe, pas d'emoji.

## Développement local

Prérequis : PHP 8.3+ avec `pdo_pgsql`, `intl`, `mbstring` et `zip` ; Composer 2 ; Node.js 22+ ; Docker.

```
docker compose -f infra/docker-compose.dev.yml up -d --wait
composer --working-dir=backend setup
npm --prefix frontend install
php backend/artisan serve --port=8001
npm --prefix frontend run dev
```

API et administration sur http://localhost:8001, PWA sur http://localhost:5173.
