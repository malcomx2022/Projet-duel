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

## Intégration continue

Deux flux GitHub Actions, dans `.github/workflows/` :

| Flux | Se déclenche sur | Étapes | Rouge si |
| --- | --- | --- | --- |
| `backend` | `backend/**` | Pint, Pest sur PostgreSQL 16 | le formatage ou un test échoue |
| `frontend` | `frontend/**`, `design/**` | contrôle de types, construction, Playwright | les types, la construction ou un parcours échoue |

Ils tournent sur chaque demande de fusion et sur chaque push vers `main`. Aucun secret n'est nécessaire : la base du flux `backend` est jetable.
