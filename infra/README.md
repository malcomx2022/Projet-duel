# infra

Docker, Traefik, pipeline GitHub Actions, sauvegardes et procédure de retour arrière. Environnement de développement au lot 1, production au lot 4.

## Environnement de développement

Prérequis : PHP 8.3 ou plus avec `pdo_pgsql`, `intl`, `mbstring`, `zip` ; Composer 2 ; Node.js 22 ou plus ; Docker Desktop démarré.

Cinq commandes, depuis la racine du dépôt :

```
docker compose -f infra/docker-compose.dev.yml up -d --wait
composer --working-dir=backend setup
npm --prefix frontend install
php backend/artisan serve --port=8001
npm --prefix frontend run dev
```

1. PostgreSQL (port 5436) et Redis (port 6381), en conteneurs. La base de test `duel_benin_test` est créée au premier démarrage.
2. Installe les paquets PHP, crée `backend/.env` à partir de `.env.example` s'il n'existe pas (avec sa clé), migre la base et pose les données de départ : réglages, 12 cartes, saison Vodun. Se relance sans risque : un `.env` existant et un réglage déjà modifié ne sont pas écrasés.
3. Installe les paquets de la PWA.
4. L'API et l'administration sur http://localhost:8001 (le port 8000 du poste est pris).
5. La PWA sur http://localhost:5173 ; elle renvoie `/api` vers le port 8001.

Les commandes 4 et 5 restent au premier plan : un terminal chacune.

### Compte d'administration

```
php backend/artisan admin:create vous@exemple.bj
```

La commande demande le mot de passe ; il n'est écrit nulle part. Connexion sur http://localhost:8001/admin, puis activation de la double authentification.

### Tests

```
cd backend  && php artisan test && ./vendor/bin/pint --test
cd frontend && npx playwright install chromium && npm run build && npm run test:e2e
```

- Pest tourne sur `duel_benin_test`, jamais sur la base de développement.
- Playwright simule l'API d'après `backend/openapi.yaml` et démarre lui-même le serveur Vite : ni backend ni base à lancer. `npx playwright install chromium` ne sert qu'une fois par poste.

### Arrêter, repartir de zéro

```
docker compose -f infra/docker-compose.dev.yml down        # arrête, garde les données
docker compose -f infra/docker-compose.dev.yml down -v     # arrête et efface les deux bases
```

### Limites sous Windows

Horizon exige `pcntl` et `posix`, absentes sous Windows : il ne tourne qu'en conteneur ou sur le serveur. En développement, la file d'attente se lit avec `php artisan queue:listen`.

## Recette

L'environnement de recette tourne sur le VPS, derrière Traefik, à partir de deux images Docker : l'application (`backend/Dockerfile`) et la PWA (`frontend/Dockerfile`). Tout est dans `infra/docker-compose.recette.yml`.

| Service | Rôle |
| --- | --- |
| `traefik` | Seul service ouvert sur Internet (ports 80 et 443). Certificat Let's Encrypt, en-têtes de sécurité, renvoi de HTTP vers HTTPS |
| `app` | API et administration (`/api`, `/admin`, Livewire, ressources de Filament) |
| `pwa` | Le jeu : tout le reste du domaine |
| `reverb` | Temps réel (`/app`, `/apps`) |
| `horizon` | Files d'attente : SMS, mesure de l'audience |
| `scheduler` | Tâches planifiées : activation de la saison |
| `migrate` | Migre la base à chaque démarrage, puis s'arrête |
| `postgres`, `redis` | Base et cache, joignables du réseau interne seulement |

Horizon n'est pas exposé sur Internet. Le pilote SMS « log » écrit les codes dans les journaux : c'est voulu en recette, et refusé en production.

### Avant de commencer

- Un nom de domaine pour la recette, dont l'enregistrement A pointe vers le VPS. Sans lui, Let's Encrypt ne délivre pas de certificat.
- Docker et son greffon Compose sur le VPS ; les ports 80 et 443 ouverts.
- Les deux images publiées par le flux `images` (voir « Intégration continue »), donc le dépôt GitHub.

### Mise en service

Les commandes se lancent sur le VPS. Après chacune, ce qu'elle doit afficher.

1. Récupérer le dépôt et préparer le fichier d'environnement, hors du dépôt :

   ```
   sudo mkdir -p /srv/duel-benin && cd /srv/duel-benin
   git clone <adresse du dépôt> depot
   sudo cp depot/infra/recette.env.example recette.env && sudo chmod 600 recette.env
   ```

2. Remplir `recette.env` : `DOMAIN`, `ACME_EMAIL`, `APP_URL`, `DUEL_FRONTEND_URL`, les deux images, puis les quatre valeurs à générer (`APP_KEY`, `DB_PASSWORD`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`). Les commandes qui les génèrent sont dans le fichier. Ces valeurs ne se copient nulle part ailleurs.

3. Si les images sont privées, se connecter au registre avec un jeton GitHub limité à la lecture des paquets :

   ```
   docker login ghcr.io
   ```

4. Démarrer :

   ```
   cd /srv/duel-benin/depot
   docker compose --env-file /srv/duel-benin/recette.env -f infra/docker-compose.recette.yml up -d --wait
   ```

   Attendu : chaque service `Started` ou `Healthy`, et `migrate` `Exited (0)`.

5. Contrôler :

   ```
   curl -s https://<domaine>/api/v1/health
   ```

   Attendu : `{"data":{"database":"ok","cache":"ok","queue":"ok"}}`. Puis `https://<domaine>/` affiche le jeu et `https://<domaine>/admin` la page de connexion.

### Données de recette

Dans cet ordre, toujours depuis `/srv/duel-benin/depot`. `dc` abrège `docker compose --env-file /srv/duel-benin/recette.env -f infra/docker-compose.recette.yml`.

```
dc exec app php artisan db:seed --force
dc exec app php artisan admin:create vous@exemple.bj
dc exec app php artisan db:seed --class=DemoQuestionsSeeder --force
```

1. Réglages, 12 cartes, saison Vodun. Rejouable sans rien écraser.
2. Le compte d'administration ; la commande demande le mot de passe. La double authentification s'active à la première connexion.
3. Les 12 questions de la démo, publiées. Elles n'ont ni source ni accord du valideur : ce seeder refuse de tourner en production.

Un duel se joue alors depuis un téléphone, sur `https://<domaine>/`. Le code de vérification d'un numéro se lit dans les journaux : `dc logs horizon`.

### Au quotidien

```
dc ps                      # état des services
dc logs -f app             # journaux de l'application
dc pull && dc up -d --wait # passer à la dernière image
dc down                    # arrêter, en gardant la base et les certificats
```

`dc down -v` efface la base et les certificats : à ne lancer qu'en connaissance de cause.

### État de cette procédure

Écrite le 27 novembre 2026, sans VPS ni dépôt GitHub : elle n'a pas encore été suivie. Ce qui a pu être essayé sur le poste de développement, et ce qui ne l'a pas été, est noté dans `docs/plans/lot-4.md` (groupe E).

## Intégration continue

Trois flux GitHub Actions, dans `.github/workflows/` (le troisième, `images`, construit les deux images Docker et les publie sur `main`) :

| Flux | Se déclenche sur | Étapes | Rouge si |
| --- | --- | --- | --- |
| `backend` | `backend/**` | Pint, Pest sur PostgreSQL 16 | le formatage ou un test échoue |
| `frontend` | `frontend/**`, `design/**` | contrôle de types, construction, Playwright | les types, la construction ou un parcours échoue |

Ils tournent sur chaque demande de fusion et sur chaque push vers `main`. Aucun secret n'est nécessaire : la base du flux `backend` est jetable.
