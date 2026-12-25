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

La recette et la production tournent sur le même VPS, côte à côte, à partir des deux mêmes images Docker : l'application (`backend/Dockerfile`) et la PWA (`frontend/Dockerfile`).

- `infra/docker-compose.traefik.yml` : Traefik, commun aux deux, seul ouvert sur Internet. Il envoie chaque domaine à sa pile.
- `infra/docker-compose.jeu.yml` : une pile du jeu. La même sert deux fois ; `STACK=recette` ou `STACK=production`, dans le fichier d'environnement, sépare le projet Docker, les volumes (base, Redis, sauvegardes, fichiers) et les routeurs de Traefik. Chaque pile a son réseau privé : la recette ne voit pas la base de la production.

Sur le serveur, une pile par dossier :

```
/srv/duel-benin/
  recette/      recette.env, images.env, images.precedent.env, infra/ (déposé par le flux deploy)
  production/   production.env, images.env, images.precedent.env, infra/
```

Ce qui suit décrit la recette ; la production suit la même procédure (voir « Production » plus bas).

| Service | Rôle |
| --- | --- |
| `traefik` | Pile à part, commune aux deux environnements. Seul service ouvert sur Internet (ports 80 et 443). Certificats Let's Encrypt, renvoi de HTTP vers HTTPS |
| `app` | API et administration (`/api`, `/admin`, Livewire, ressources de Filament). FrankenPHP en mode « worker » (Laravel Octane) : l'application reste chargée en mémoire |
| `pwa` | Le jeu : tout le reste du domaine |
| `reverb` | Temps réel (`/app`, `/apps`) |
| `horizon` | Files d'attente : SMS, mesure de l'audience |
| `scheduler` | Tâches planifiées : activation de la saison, sauvegarde de la nuit |
| `migrate` | Migre la base à chaque démarrage, puis s'arrête |
| `postgres`, `redis` | Base et cache, joignables du réseau interne seulement |

Horizon n'est pas exposé sur Internet. Le pilote SMS « log » écrit les codes dans les journaux : c'est voulu en recette, et refusé en production.

### Avant de commencer

- Un nom de domaine pour la recette, dont l'enregistrement A pointe vers le VPS. Sans lui, Let's Encrypt ne délivre pas de certificat.
- Docker et son greffon Compose sur le VPS ; les ports 80 et 443 ouverts.
- Les deux images publiées par le flux `images` (voir « Intégration continue »), donc le dépôt GitHub.
- Le dossier des règles propres au serveur, que Traefik lit à chaud : `/srv/duel-benin/traefik/dynamic`. Pour renvoyer `www.<domaine>` vers `<domaine>`, y copier `infra/traefik/www.yml.example` sous le nom `www.yml`, en y mettant le domaine de la production. Traefik demande alors le certificat de `www` et répond 301 vers la racine, chemin compris.
- Traefik 3.6 au moins avec Docker 29 : la 3.2 parle à Docker avec une version d'API qu'il refuse (« client version 1.24 is too old ») et ne voit alors aucun conteneur.
- Le même `ACME_EMAIL` dans `recette.env` et `production.env` : chaque déploiement relance Traefik avec le fichier de sa pile, et une valeur différente le redémarre.

### Mise en service

Les commandes se lancent sur le VPS. Après chacune, ce qu'elle doit afficher.

1. Récupérer le dépôt et préparer le fichier d'environnement, hors du dépôt :

   ```
   mkdir -p /srv/duel-benin/recette && cd /srv/duel-benin
   git clone <adresse du dépôt> depot
   cp depot/infra/recette.env.example recette/recette.env && chmod 600 recette/recette.env
   cp -r depot/infra recette/infra
   ```

2. Remplir `recette/recette.env` : `STACK=recette`, `DOMAIN`, `ACME_EMAIL`, `APP_URL`, `DUEL_FRONTEND_URL`, les deux images, puis les quatre valeurs à générer (`APP_KEY`, `DB_PASSWORD`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`). Les commandes qui les génèrent sont dans le fichier. Ces valeurs ne se copient nulle part ailleurs. Pour la notification du navigateur, la paire `VAPID_*` se génère aussi, une seule fois (commande dans le fichier) ; sans elle, le jeu ne la propose pas.

3. Si les images sont privées, se connecter au registre avec un jeton GitHub limité à la lecture des paquets :

   ```
   docker login ghcr.io
   ```

4. Démarrer, par le script de déploiement (`main` est l'étiquette de la dernière image publiée) :

   ```
   bash /srv/duel-benin/recette/infra/deploy.sh /srv/duel-benin/recette/recette.env main
   ```

   Attendu : `app` et `pwa` `Healthy`, les autres services `Started`, et la dernière ligne `Déployé : …`.

5. Contrôler :

   ```
   curl -s https://<domaine>/api/v1/health
   ```

   Attendu : `{"data":{"database":"ok","cache":"ok","queue":"ok"}}`. Puis `https://<domaine>/` affiche le jeu et `https://<domaine>/admin` la page de connexion.

### Contrôler et compléter le fichier d'environnement

`infra/env-serveur.sh`, déposé par le flux `deploy` dans le dossier de la pile, n'affiche jamais une valeur secrète :

```
D=/srv/duel-benin/recette
bash $D/infra/env-serveur.sh $D/recette.env                  # liste les lignes vides ou fausses, ne modifie rien
bash $D/infra/env-serveur.sh $D/recette.env --generer        # crée les secrets encore vides
bash $D/infra/env-serveur.sh $D/recette.env --saisir NOM     # demande une valeur sans l'afficher et l'écrit
```

Avant toute modification, le fichier est copié à côté (`recette.env.avant-<date>`) : cette copie contient les secrets, la supprimer ensuite. Un changement ne s'applique qu'au redéploiement.

### Données de recette

Dans cet ordre. `dc` abrège `docker compose --env-file /srv/duel-benin/recette/recette.env --env-file /srv/duel-benin/recette/images.env -f /srv/duel-benin/recette/infra/docker-compose.jeu.yml` (pour la production, remplacer `recette` par `production` aux trois endroits). Le second fichier, écrit par le script de déploiement, porte la version en service : sans lui, `dc` reviendrait à l'étiquette du premier.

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
dc down                    # arrêter, en gardant la base et les certificats
```

`dc down -v` efface la base et les certificats : à ne lancer qu'en connaissance de cause. Changer de version ne se fait pas par `dc` mais par le script de déploiement, ci-dessous.

### État de cette procédure

Écrite le 27 novembre 2026, sans VPS ni dépôt GitHub. La recette est déployée par GitHub depuis le 20 décembre, la production depuis le 24 ; la mise en service du serveur, faite à la main, n'a pas été relue pas à pas. Ce qui a pu être essayé sur le poste de développement, et ce qui ne l'a pas été, est noté dans `docs/plans/lot-4.md` (groupes E et F).

## Déploiement et retour arrière

Un seul script, `infra/deploy.sh`, lancé par le flux `deploy` ou à la main sur le VPS.

```
D=/srv/duel-benin/recette        # ou /srv/duel-benin/production
bash $D/infra/deploy.sh $D/recette.env <étiquette>    # déployer une version (production.env pour la production)
bash $D/infra/deploy.sh $D/recette.env --rollback     # revenir à la version précédente
```

L'étiquette est l'identifiant complet du commit : le flux `images` publie chaque image sous ce nom.

### Ce que fait un déploiement

1. Démarre Traefik s'il ne tourne pas (sans effet sinon), puis télécharge les deux images.
2. Migre la base avec la nouvelle version. Si la migration échoue, tout s'arrête ici : rien n'a changé pour les joueurs.
3. Démarre un conteneur de la nouvelle version de l'API à côté de l'ancien, puis un de la PWA. Traefik n'envoie personne à un conteneur tant que son contrôle de santé (`/api/v1/health` pour l'API : base, cache, file d'attente) n'est pas passé.
4. Les deux contrôles passés : les deux anciens conteneurs sont retirés. Un contrôle en échec après trois minutes au plus : les nouveaux conteneurs sont retirés, le script affiche les derniers journaux et sort en erreur. L'ancienne version n'a jamais cessé de servir, pour l'API comme pour la PWA : c'est le retour arrière automatique.
5. Note la version en service dans `images.env`, à côté du fichier d'environnement, et celle qu'elle remplace dans `images.precedent.env`. Chaque pile a les siens.
6. Redémarre Reverb, Horizon et les tâches planifiées (aucun joueur n'y est branché ; les tâches en file attendent dans Redis), puis vérifie qu'ils tournent. Sinon le script sort en erreur : le jeu est déjà sur la nouvelle version, c'est à vous de lire `dc logs` et de corriger ou de lancer le retour arrière.

### Retour arrière manuel

```
bash /srv/duel-benin/recette/infra/deploy.sh /srv/duel-benin/recette/recette.env --rollback
```

Redéploie la version notée dans `images.precedent.env`, par la même bascule sans coupure. Attendu : `Déployé : …` suivi de l'ancienne étiquette. Lancée deux fois, la commande revient à la version de départ. La base n'est pas ramenée en arrière : voir la règle des migrations.

Depuis GitHub, sans se connecter au VPS : flux `deploy`, « Run workflow », l'environnement, cible `--rollback`.

### Migrations : la règle

Pendant une bascule, et après un retour arrière, l'ancienne version du code tourne sur la base déjà migrée. Une migration ne doit donc jamais casser la version précédente :

- Autorisé dans un déploiement : ajouter une table, une colonne facultative ou avec valeur par défaut, un index.
- Interdit dans le même déploiement que le code qui s'en passe : supprimer ou renommer une table ou une colonne, la rendre obligatoire, changer son type.
- Ces changements se font en deux déploiements : le premier livre le code qui n'utilise plus l'ancienne forme ; le second, une fois le premier jugé bon, la supprime.

Une demande de fusion qui contient une migration dit dans sa description pourquoi elle respecte cette règle.

### Flux `deploy` : ce qu'il faut créer sur GitHub

Un seul VPS, donc les quatre secrets de connexion au niveau du dépôt (Settings > Secrets and variables > Actions > Repository secrets) :

| Nom | Valeur |
| --- | --- |
| `DEPLOY_HOST` | Adresse du VPS |
| `DEPLOY_USER` | Compte de déploiement du VPS (pas `root`) |
| `DEPLOY_SSH_KEY` | Clé privée créée pour ce seul usage : `ssh-keygen -t ed25519 -f deploiement -N ""` |
| `DEPLOY_KNOWN_HOSTS` | Sortie de `ssh-keyscan <adresse du VPS>`, vérifiée sur le serveur |

Puis deux environnements (Settings > Environments), `recette` et `production`, chacun avec une variable `SITE_URL` : `https://recette.<domaine>` et `https://<domaine>`. C'est l'adresse que le flux interroge après le déploiement.

Une poussée sur `main` déploie la recette, et elle seule. La production se déploie à la main : flux `deploy`, « Run workflow », environnement `production`, cible l'identifiant complet du commit déjà essayé en recette. Si l'offre GitHub du compte le permet, ajouter à l'environnement `production` une approbation obligatoire (« Required reviewers ») : un second garde-fou.

Sur le VPS, le compte de déploiement est membre du groupe `docker`, propriétaire de `/srv/duel-benin`, et la clé publique est dans son `~/.ssh/authorized_keys`. Un membre du groupe `docker` a de fait les droits de `root` sur la machine : cette clé se garde comme un mot de passe d'administration.

### Production

Même procédure que la recette, dans `/srv/duel-benin/production/`, avec `production.env` copié du même modèle. Les lignes qui changent :

| Ligne | Production |
| --- | --- |
| `STACK` | `production` |
| `DOMAIN`, `APP_URL`, `DUEL_FRONTEND_URL` | Le domaine du jeu, par exemple `duelbenin.bj` |
| `ENV_FILE` | `/srv/duel-benin/production/production.env` |
| `APP_ENV` | `production` |
| `APP_KEY`, `DB_PASSWORD`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `VAPID_*` | **Nouvelles valeurs**, jamais celles de la recette |
| `REVERB_APP_ID` | `duel-benin-production` |
| `SMS_DRIVER` | `textbee`, `twilio` ou `infobip` : `log` est refusé en production |
| `BACKUP_OFFSITE_DISK`, `AWS_*` | Le compartiment de la production, distinct de celui de la recette |
| `ACME_EMAIL` | Le même que la recette (Traefik est commun) |

Données de départ : `db:seed` et `admin:create`, comme en recette, mais **pas** `DemoQuestionsSeeder` (il refuse la production) : les questions entrent par `questions:import` et la validation (`contenu/questions/README.md`).

### Limites connues

- Pendant la demi-seconde où Traefik apprend que l'ancien conteneur est parti, une requête peut attendre jusqu'à trois secondes : Traefik la renvoie vers le nouveau, six fois s'il le faut. Essayé sur six bascules et 1 421 requêtes : aucune erreur, dix requêtes de plus de 0,9 s.
- `docker logs duel-benin-traefik-traefik-1` ne montre que les réponses en erreur (codes 400 à 599) : c'est là qu'on lit ce qui s'est passé pendant une bascule ou une panne.
- Pendant la bascule de la PWA, les deux versions servent ensemble quelques secondes ; un joueur peut recevoir la page de l'une et un fichier de l'autre. Recharger la page suffit.
- Modifier la configuration de Traefik lui-même le redémarre : coupure de quelques secondes, à faire hors des heures de jeu.
- Le retour arrière remet les images, pas les fichiers `infra/` de la pile : après un changement d'un compose, vérifier qu'il convient à l'ancienne version.
- Traefik est commun : modifier `docker-compose.traefik.yml`, ou mettre un `ACME_EMAIL` ou des ports différents dans les deux fichiers d'environnement, le redémarre et coupe les deux environnements quelques secondes.
- Les deux piles se partagent le processeur et le disque : un test de charge sur la recette ralentit la production. Le lancer hors des heures de jeu.
- Recette et production peuvent se déployer en même temps (un groupe de concurrence par environnement dans le flux `deploy`) ; seule l'étape Traefik, commune, passe l'une après l'autre sous le verrou `/srv/duel-benin/traefik.lock` (`flock`, paquet `util-linux`). Deux déploiements du même environnement s'attendent : un troisième lancé entre-temps annule celui qui attendait.
- Le conteneur `scheduler` a 60 s pour s'arrêter au redéploiement ; une tâche tuée quand même garde son verrou au plus 10 min (tâches fréquentes) ou 60 min (sauvegarde, purge).

## Sauvegardes et restauration

### Ce qui tourne tout seul

Chaque nuit à 3 h (heure de Cotonou), le service `scheduler` lance `php artisan backup:run` :

1. `pg_dump` écrit une sauvegarde complète dans le volume `sauvegardes` : `/sauvegardes/duel-benin-AAAAMMJJ-HHMMSS.dump` (heure UTC).
2. Si un stockage extérieur est configuré, la sauvegarde y est copiée.
3. Les sauvegardes de plus de 30 jours sont supprimées, sur le serveur et sur la copie.
4. Le résultat va au journal de l'administration (« Sauvegarde de la base faite » ou « en échec »).

La sauvegarde ne porte que sur la base. Les logos des sponsors sont dans le volume `fichiers` (`duel-benin-recette_fichiers`) : ils se renvoient depuis l'administration s'il est perdu.

Le module « État du système » de l'administration affiche la dernière sauvegarde. Elle y est « Dégradée » si elle a plus de 26 heures ou si sa copie extérieure manque, « En panne » s'il n'y en a aucune. Son bouton « Lancer une sauvegarde » fait la même chose à la demande ; en ligne de commande : `dc exec app php artisan backup:run`.

### Copie hors du serveur

Une sauvegarde qui reste sur le VPS disparaît avec lui. La copie part vers n'importe quel stockage compatible S3 : dans le fichier d'environnement de la pile, `BACKUP_OFFSITE_DISK=s3` et les cinq valeurs `AWS_*` données par le fournisseur (Cloudflare R2 : région `auto`, adresse `https://<compte>.r2.cloudflarestorage.com` sans le nom du compartiment). Tant que ce n'est pas fait, « État du système » le rappelle. **Un compartiment par environnement** : les deux piles nomment leurs sauvegardes de la même façon et purgent celles de plus de 30 jours ; dans un même compartiment, on ne saurait plus laquelle est laquelle.

Avec `AWS_REQUEST_CHECKSUM_CALCULATION=when_required` : sans cette ligne, certains stockages peuvent refuser l'envoi (Backblaze B2, d'après sa documentation ; Cloudflare R2, constaté par ses utilisateurs en 2025). Les valeurs s'écrivent par `env-serveur.sh --saisir` et s'appliquent au redéploiement.

Essayer l'accès, ou connaître la raison d'un échec (le journal dit seulement que la copie a échoué) :

```
dc exec app php artisan tinker --execute='$c = config("filesystems.disks.s3"); $c["throw"] = true; $d = Storage::build($c); $d->put("essai.txt", "ok"); echo $d->get("essai.txt"); $d->delete("essai.txt");'
```

Attendu : `ok`. Sinon, le message du fournisseur.

Reprendre une sauvegarde depuis la copie, si le serveur a perdu les siennes (puis « Restaurer ») :

```
dc exec app php artisan tinker --execute='Storage::disk("backups")->writeStream("<fichier>", Storage::disk("s3")->readStream("<fichier>"));'
```

### Restaurer

La restauration se fait sur une base vide, à côté de la base en service : on contrôle avant de basculer. `<fichier>` est le nom d'une sauvegarde, lu par `dc exec app ls -lh /sauvegardes`.

1. Créer la base vide et y restaurer la sauvegarde :

   ```
   dc exec postgres sh -c 'createdb -U "$POSTGRES_USER" restauration'
   dc exec app sh -c 'PGPASSWORD="$DB_PASSWORD" pg_restore --no-owner --exit-on-error -h "$DB_HOST" -U "$DB_USERNAME" -d restauration /sauvegardes/<fichier>'
   ```

   Attendu : aucune sortie, retour à l'invite.

2. Contrôler ce qui a été restauré :

   ```
   dc exec postgres sh -c 'psql -U "$POSTGRES_USER" -d restauration -c "select (select count(*) from players) as joueurs, (select count(*) from duels) as duels, (select max(created_at) from audit_logs) as derniere_action"'
   ```

   Attendu : des nombres cohérents avec le jeu, et une dernière action proche de l'heure de la sauvegarde.

3. Basculer l'application sur la base restaurée. Le jeu est coupé pendant cette étape, une dizaine de secondes :

   ```
   dc stop app horizon scheduler reverb
   dc exec postgres sh -c 'psql -U "$POSTGRES_USER" -d postgres -c "alter database $POSTGRES_DB rename to duel_benin_avant" -c "alter database restauration rename to $POSTGRES_DB"'
   dc up -d --no-deps app horizon scheduler reverb
   curl -s https://<domaine>/api/v1/health
   ```

   Attendu : `{"data":{"database":"ok","cache":"ok","queue":"ok"}}`. Démarrer par `dc up -d --no-deps`, pas par `dc start`, qui refuse de relancer `app`.

4. L'ancienne base reste sous le nom `duel_benin_avant`. La supprimer une fois la restauration jugée bonne :

   ```
   dc exec postgres sh -c 'dropdb -U "$POSTGRES_USER" duel_benin_avant'
   ```

Tout ce qui s'est joué entre la sauvegarde et la restauration est perdu : au pire, une journée.

### Temps mesuré

Le 27 novembre 2026, sur le poste de développement, base de 71 Mo (300 000 lignes de journal ajoutées pour l'essai) : sauvegarde de 13,5 Mo écrite en 2 s, restaurée en 4,8 s, application repartie en 7 s. À mesurer de nouveau sur le VPS, avec la base du test de charge.

## Test de charge

Le scénario `infra/charge/duel.js` (k6) fait jouer des joueurs comme la PWA : inscription, demande de duel, attente de l'adversaire, sept questions avec un temps de réflexion, résultat. Deux joueurs font un duel : 1 000 joueurs virtuels valent 500 duels simultanés.

Il se lance en recette ou sur le poste, jamais en production : il crée des milliers de joueurs.

### Préparer la recette

1. Dans `recette.env`, lever pour la durée du test la limite d'inscriptions par adresse, puis redéployer : `DUEL_PLAYER_CREATION_PER_HOUR=10000000`. Tous les joueurs du test sortent de la même adresse.
2. Vérifier que les questions de démonstration sont publiées (« Données de recette »).

### Lancer

Depuis une autre machine que le VPS, pour que l'outil ne lui prenne pas ses processeurs :

```
docker run --rm -v "$PWD/infra/charge:/scripts:ro" -e BASE_URL=https://<domaine de recette> -e PLAYERS=1000 grafana/k6 run /scripts/duel.js
```

`PLAYERS` règle le nombre de joueurs virtuels, `RAMP` la durée de chacun des trois paliers de montée (1 minute par défaut), `HOLD` la durée du plateau (3 minutes par défaut).

### Lire le résultat

| Ligne du résumé | Ce qu'elle dit |
| --- | --- |
| `http_req_duration p(95)` | Temps de réponse au 95e centile. Seuil : moins de 500 ms |
| `erreurs_serveur` | Part des réponses 5xx ou coupées. Seuil : moins de 1 % |
| `duels_finis`, `duels_interrompus` | Parties menées au bout, parties abandonnées par le scénario |
| `duree_du_duel_s` | Un duel sans attente dure 30 à 40 secondes ; au-delà, les joueurs attendent le serveur |
| `http_reqs{status:…}` | Réponses refusées : 429 (limite de débit), 502 et 503 (application retirée par Traefik) |
| `http_reqs{name:…}` | Part de chaque appel dans le trafic |

Un 409 fait partie du jeu (« plus de question pour moi ») : k6 le compte dans `http_req_failed`, qui n'est donc pas un taux d'erreur.

Pendant le test, sur le VPS : `docker stats` montre quel conteneur sature.

### Après le test

Remettre `DUEL_PLAYER_CREATION_PER_HOUR` à sa valeur, redéployer, et vider la base de recette de ses joueurs de test (restauration de la sauvegarde d'avant le test : voir « Restaurer »).

Les résultats du 27 novembre 2026, sur le poste de développement, sont dans `docs/plans/lot-4.md` (groupe H).

## Intégration continue

Quatre flux GitHub Actions, dans `.github/workflows/` :

| Flux | Se déclenche sur | Étapes | Rouge si |
| --- | --- | --- | --- |
| `backend` | demande de fusion touchant `backend/**` | Pint, Pest sur PostgreSQL 16 | le formatage ou un test échoue |
| `frontend` | demande de fusion touchant `frontend/**`, `design/**` | contrôle de types, construction, Playwright | les types, la construction ou un parcours échoue |
| `images` | demande de fusion touchant le code ou les Dockerfile | construction des deux images, sans publication | une image ne se construit pas |
| `deploy` | chaque push vers `main`, ou à la main | les trois flux ci-dessus dans l'ordre, publication des images, déploiement en recette, contrôle de santé | un test, une image, le déploiement ou le contrôle échoue |

Les trois premiers ne demandent aucun secret : la base du flux `backend` est jetable. Le flux `deploy` lit ceux de l'environnement `recette` (voir « Déploiement et retour arrière »).
