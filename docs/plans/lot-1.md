# Plan du lot 1 : socle

Échéance : lundi 23 novembre 2026. Statut : tâches A à G terminées et relues le 19 novembre 2026 ; en attente de la validation de Gislain et de la fusion dans `main`. Voir le compte rendu en fin de document.

À la fin du lot 1, le dépôt contient un backend Laravel et une PWA Vue qui démarrent, un schéma de base prêt pour le jeu, un joueur invité qui peut se créer et se retrouver, une administration où l'on se connecte avec un rôle, un journal d'audit qui trace les actions, et une intégration continue qui refuse un changement cassé.

## Périmètre

Dans le lot :

- Création des projets `backend/` et `frontend/`, environnement de développement, dépôt Git.
- Migrations de toutes les tables du MVP (lots 1 à 4).
- Authentification du joueur invité (jeton Sanctum) et de l'équipe (panneau d'administration).
- Rôles et droits de l'équipe, double authentification.
- Journal d'audit et table des réglages.
- Socle d'API : préfixe, format d'erreur, langue, point de santé.
- Socle d'interface : jetons, icônes, coquille de l'application, multilingue.
- Intégration continue.

Hors du lot (ne pas commencer) :

- Moteur de duel, score, classement, défi du jour, cartes : lot 2.
- Modules d'administration métier (questions, saisons, sponsors, etc.) : lot 3.
- Envoi réel de SMS, anti-triche, sauvegardes, mise en production : lot 4.
- Paiements, parcours, API partenaires, animation : lots 5 à 8.

## Prérequis du poste

À vérifier en premier, avant toute installation. Le poste est sous Windows avec WampServer.

| Outil | Version visée | Commande de contrôle |
| --- | --- | --- |
| PHP | 8.3 ou plus | `php -v` |
| Composer | 2.x | `composer -V` |
| Node.js | 22 LTS | `node -v` |
| Git | récent | `git --version` |
| Docker Desktop | récent | `docker -v` |

- PostgreSQL et Redis tournent en conteneurs (`infra/docker-compose.dev.yml`). Si Docker est absent, installer PostgreSQL en local et utiliser le pilote de file `database` en développement ; le signaler dans le compte rendu.
- Le PHP de WampServer doit avoir les extensions `pdo_pgsql`, `pgsql`, `intl`, `mbstring`, `zip`, `redis` (ou le client `predis` à défaut).
- Les versions exactes de Laravel, Filament et des paquets sont celles que Composer installe ce jour-là : les noter dans le compte rendu au lieu de les supposer.

## Tâches

Chaque tâche se termine par un test ou un contrôle qui passe.

### A. Dépôt et environnement

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| A1 | Initialiser Git à la racine, branche `main`, premier commit après validation de Gislain | `git status` propre, `.gitignore` respecté |
| A2 | Créer le projet Laravel dans `backend/` | `php artisan about` répond |
| A3 | Créer `infra/docker-compose.dev.yml` (PostgreSQL, Redis) et `backend/.env.example` | `php artisan migrate` réussit sur la base de développement |
| A4 | Installer Sanctum, Pest, Pint, Filament, Horizon, Reverb | `php artisan test` passe à vide, `./vendor/bin/pint --test` passe |
| A5 | Créer le projet Vue 3 dans `frontend/` avec Vite, Tailwind, vue-i18n, Pinia, greffon PWA | `npm run build` réussit |
| A6 | Compléter la section « Commandes » de `CLAUDE.md` avec les commandes réelles | Les commandes écrites ont été exécutées |

### B. Schéma de base

Toutes les tables du MVP sont créées maintenant, pour que le lot 2 ne touche plus à la structure. Noms en anglais, `created_at` et `updated_at` partout, suppression logique sur `players`, `questions`, `duels`.

| Table | Colonnes principales |
| --- | --- |
| `players` | `id` (ULID), `nickname`, `city`, `country` (défaut BJ), `locale` (défaut fr), `phone` (nul), `phone_verified_at` (nul), `elo` (défaut 1200), `streak_days`, `last_played_on`, `status` (active, suspended), `device_hash` |
| `seasons` | `name`, `starts_on`, `ends_on`, `event`, `country`, `sponsor_id` (nul), `status` (draft, scheduled, active, closed) |
| `questions` | `theme`, `event`, `difficulty` (1 à 3), `correct_index` (0 à 3), `source`, `status` (draft, pending, published, retired), `author_id`, `validated_by` (nul), `validated_at`, `valid_from`, `valid_until`, `country`, `plays_count`, `correct_count` |
| `question_translations` | `question_id`, `locale`, `prompt`, `answers` (JSON de 4 textes), `explanation`, `reviewed_by` ; unique sur (`question_id`, `locale`) |
| `duels` | `id` (ULID), `mode` (live, async, daily), `season_id`, `player_a_id`, `player_b_id` (nul), `seed`, `state` (searching, playing, finished, cancelled), `score_a`, `score_b`, `winner_id` (nul), `finished_at` |
| `duel_questions` | `duel_id`, `position` (1 à 7), `question_id` |
| `duel_answers` | `duel_id`, `player_id`, `position`, `answer_index` (nul si temps écoulé), `is_correct`, `elapsed_ms` (mesuré par le serveur), `points` ; unique sur (`duel_id`, `player_id`, `position`) |
| `city_scores` | `season_id`, `city`, `country`, `kind` (home, diaspora), `points` ; unique sur (`season_id`, `city`) |
| `cards` | `code`, `icon`, `exclusive` (booléen) |
| `card_translations` | `card_id`, `locale`, `name` |
| `player_cards` | `player_id`, `card_id`, `earned_at` ; unique sur la paire |
| `question_reports` | `question_id`, `player_id`, `reason`, `status` (open, handled), `handled_by` |
| `cheat_flags` | `duel_id`, `rule`, `detail`, `decision` (pending, cancelled, cleared) |
| `sponsors` | `name`, `sector`, `tier` (bronze, silver, gold), `amount`, `currency`, `season_id`, `contact`, `status` (prospect, signed, paid) |
| `rewards` | `label`, `season_id`, `sponsor_id` (nul), `condition`, `winner_id` (nul), `status` (to_assign, assigned, delivered) |
| `admin_users` | `name`, `email` (unique), `password`, `role` (admin, validator, sales, support), `status` (invited, active, suspended), colonnes de double authentification |
| `audit_logs` | `actor_type`, `actor_id`, `action`, `subject_type`, `subject_id`, `before` (JSON), `after` (JSON), `ip`, `created_at` ; jamais modifiée ni supprimée |
| `settings` | `key` (unique), `value` (JSON), `updated_by` |

Index à poser : `questions(status, event, difficulty)`, `duels(state, mode)`, `duel_answers(duel_id)`, `players(city)`, `audit_logs(subject_type, subject_id)`, `audit_logs(created_at)`.

Données de départ (seeders) :

- `settings` : `duel.questions` 7, `duel.seconds` 8, `duel.points` 100, `duel.bonus_max` 50, `duel.min_ms` 400, `quality.rate_high` 95, `quality.rate_low` 10, `notifications.per_day` 1, `locales` [fr, en], `maintenance` faux, `features` (parcours, achats, tournois, robot WhatsApp : tous à faux au lot 1).
- `cards` : les 12 cartes de la démo du jeu, avec leurs noms en français et en anglais.
- `seasons` : la saison Vodun, du 28 décembre 2026 au 17 janvier 2027, statut `scheduled`.
- Un compte `admin_users` de développement, créé par une commande artisan qui demande le mot de passe (jamais écrit dans le code).

Critère d'acceptation : `php artisan migrate:fresh --seed` réussit ; un test vérifie les contraintes d'unicité et les valeurs par défaut.

### C. Authentification et droits

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| C1 | `POST /api/v1/players` crée un joueur invité et renvoie un jeton Sanctum | Test : 201, jeton utilisable, pseudo validé (3 à 20 caractères), ville dans la liste |
| C2 | `GET /api/v1/me` renvoie le profil du joueur | Test : 200 avec jeton, 401 `unauthenticated` sans jeton |
| C3 | Limite de création de comptes par adresse IP | Test : 429 `rate_limited` au-delà de la limite |
| C4 | Panneau d'administration sur `/admin`, garde `admin`, modèle `AdminUser` | Connexion réussie, joueur refusé |
| C5 | Rôles en énumération PHP, Policies de base, compte suspendu refusé | Test par rôle : accès au panneau, refus si `suspended` |
| C6 | Double authentification par application (TOTP) obligatoire | Un compte sans second facteur est redirigé vers l'activation |
| C7 | Ressource d'administration « Équipe et rôles » : inviter, activer, suspendre | Conforme au module de la démo ; seul le rôle `admin` y accède |

Remarque : utiliser la double authentification intégrée à la version de Filament installée si elle existe, sinon un paquet dédié. Le choix est noté dans le compte rendu.

### D. Journal d'audit et réglages

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| D1 | Service `Audit::record()` et trait `Auditable` pour les modèles d'administration | Test : une modification écrit acteur, action, avant, après |
| D2 | Page « Journal » en lecture seule, de la plus récente à la plus ancienne | Aucune action de modification ni de suppression disponible |
| D3 | Service `Settings` avec cache, et page « Réglages » (règles du duel, seuils, langues, fonctionnalités, maintenance) | Test : une valeur modifiée est relue ; la modification apparaît au journal |

### E. Socle d'API

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| E1 | Groupe de routes `/api/v1`, réponses JSON uniquement | Une route inconnue renvoie 404 au format du projet |
| E2 | Gestionnaire d'erreurs au format `{ "error": { "code", "message", "details" } }` | Tests : 401, 403, 404, 422, 429 portent le bon `code` |
| E3 | Intergiciel de langue : `Accept-Language` choisit `fr` ou `en`, repli sur `fr` | Test : message d'erreur traduit |
| E4 | Mode maintenance piloté par `settings` | Test : 503 quand `maintenance` est vrai, sauf `/health` |
| E5 | `GET /api/v1/health` : base, cache, file d'attente | 200 avec l'état de chaque service |
| E6 | Fichier `backend/openapi.yaml` avec les trois points d'accès du lot | Le fichier est valide |

### F. Socle d'interface

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| F1 | Brancher `design/tokens.css` et la configuration Tailwind sur les jetons | Aucune couleur écrite en dur dans les composants |
| F2 | Composant `Icone` qui lit `design/icones.svg` | Les 31 icônes s'affichent |
| F3 | Coquille de l'application : en-tête, bande de motifs, navigation basse à cinq entrées, routes vides | Fidèle à `demo/jeu/index.html` |
| F4 | vue-i18n avec `fr` et `en`, bouton de langue, aucun texte en dur | Le changement de langue traduit toute la coquille |
| F5 | Écran d'arrivée : pseudo et ville, appel de `POST /players`, puis accueil alimenté par `GET /me` | Test Playwright : création du joueur et affichage du niveau 1200 |
| F6 | Client d'API : jeton, langue, erreurs au format du projet | Une erreur 401 ramène à l'écran d'arrivée |

### G. Intégration continue

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| G1 | Flux GitHub Actions `backend` : Pint, Pest sur PostgreSQL | Rouge si un test échoue |
| G2 | Flux `frontend` : contrôle de types, construction, Playwright | Rouge si la construction échoue |
| G3 | `infra/README.md` : démarrer l'environnement de développement en cinq commandes au plus | Procédure rejouée sur un dossier propre |

Le dépôt distant GitHub n'est créé que sur demande de Gislain ; sans dépôt distant, les flux sont écrits et vérifiés localement.

## Contrats d'API du lot

### POST /api/v1/players

Corps :

```json
{ "nickname": "Koffi_229", "city": "Ouidah", "locale": "fr", "device_hash": "..." }
```

Réponse 201 :

```json
{
  "data": {
    "player": { "id": "01J...", "nickname": "Koffi_229", "city": "Ouidah", "country": "BJ", "locale": "fr", "elo": 1200, "streak_days": 0, "phone_verified": false },
    "token": "..."
  }
}
```

Erreurs : 422 `validation_failed`, 429 `rate_limited`, 503 en maintenance.

### GET /api/v1/me

Réponse 200 : `{ "data": { "player": { ... }, "cards_count": 0, "season": { "name": "Vodun", "starts_on": "2026-12-28", "ends_on": "2027-01-17" } } }`

Erreur : 401 `unauthenticated`.

### GET /api/v1/health

Réponse 200 : `{ "data": { "database": "ok", "cache": "ok", "queue": "ok" } }`

## Tests attendus

- Schéma : contraintes d'unicité, valeurs par défaut, suppression logique.
- API : les trois points d'accès, chaque code d'erreur, les deux langues.
- Droits : les quatre rôles sur le panneau et sur « Équipe et rôles », compte suspendu.
- Audit : écriture à chaque modification d'administration, lecture seule du journal.
- Réglages : lecture, écriture, cache invalidé.
- Interface : un parcours Playwright (arrivée, création, accueil, changement de langue).

## Calendrier proposé

| Jour | Travail |
| --- | --- |
| Mercredi 18 novembre | Validation du plan, contrôle du poste, tâches A1 à A4 |
| Jeudi 19 novembre | Schéma B, seeders, tests de schéma |
| Vendredi 20 novembre | Authentification et droits C, socle d'API E |
| Samedi 21 novembre | Audit et réglages D, socle d'interface F1 à F4 |
| Dimanche 22 novembre | F5 et F6, intégration continue G |
| Lundi 23 novembre | Relecture par l'agent `qualite`, corrections, compte rendu |

## Risques et questions

| Risque | Parade |
| --- | --- |
| Docker absent ou lent sur le poste | PostgreSQL local, file `database` ; noté au compte rendu |
| Extension PHP manquante dans WampServer | Contrôle en premier ; activer dans `php.ini` du PHP en ligne de commande |
| Écart de version entre Laravel, Filament et les paquets | Installer, lire la documentation de la version obtenue, ne rien supposer |
| Schéma trop ambitieux pour cinq jours | Les tables du lot 2 sont créées vides ; aucune logique dessus |

Questions pour Gislain avant de coder :

1. Docker Desktop est-il installé, ou faut-il partir sur PostgreSQL local ?
2. Faut-il créer un dépôt GitHub privé maintenant, et sous quel compte ?
3. La liste des villes proposées au joueur est-elle celle de la démo (six villes du Bénin, quatre de la diaspora), ou faut-il toutes les communes ?
4. L'identifiant du joueur est-il un pseudo libre, ou faut-il réserver l'unicité du pseudo dès maintenant ?

## Définition de terminé

- `migrate:fresh --seed`, `php artisan test`, Pint, `npm run build` et le test Playwright passent.
- Un joueur invité se crée depuis la PWA et retrouve son profil.
- Un administrateur se connecte avec second facteur ; chaque rôle voit ce qu'il doit voir.
- Toute modification d'administration est au journal.
- `CLAUDE.md` contient les commandes réelles.
- Le compte rendu liste ce qui est testé, ce qui ne l'est pas, et les versions installées.

## Compte rendu du 19 novembre 2026

Sept commits, sur des branches `lot-1/…` empilées ; la dernière, `lot-1/review-fixes`, contient tout le lot. Rien n'est poussé ni fusionné dans `main`.

### État des tâches

| Tâche | État | Preuve |
| --- | --- | --- |
| A1 à A6 | [x] | Commit `d88694a` ; commandes de `CLAUDE.md` exécutées |
| B (schéma, seeders) | [x] | Commit `0d55507` ; `SchemaTest` ; `migrate --seed` rejoué sur une base vide |
| C1, C2, C3 | [x] | Commit `27e72ca` ; `PlayerApiTest` |
| C4, C5, C7 | [x] | `AdminPanelTest`, `ReviewFixesTest` |
| C6 | [x] | Test : mot de passe seul refusé, code faux refusé, bon code accepté. Pas joué dans un navigateur |
| D1, D2, D3 | [x] | Commit `f4765b9` ; `AuditTest`, `SettingsTest` |
| E1 à E6 | [x] | Commit `a482505` ; `ApiBaseTest` |
| F1 à F6 | [x] | Commit `b327bde` ; 4 tests Playwright ; un essai manuel contre la vraie API |
| G1, G2 | [x] écrits | Commit `bb78b38`. Jamais exécutés sur GitHub : pas de dépôt distant |
| G3 | [x] | Procédure rejouée sur un clone propre, base jetable |
| Relecture | [x] | Agent indépendant ; corrections au commit `4665f0a` |

### Ce qui est testé et passe

- Backend : 144 tests Pest, 512 assertions ; Pint.
- Frontend : `npm run build` (contrôle de types compris) ; 4 tests Playwright, API simulée d'après `backend/openapi.yaml`.
- Installation : `composer setup`, `npm install`, démarrage de l'API et construction de la PWA sur un clone neuf.

### Ce qui n'est pas testé

- Les deux flux GitHub Actions, et les versions des actions qu'ils appellent.
- Le parcours de la double authentification dans un navigateur ; la fidélité visuelle de l'administration à `demo/admin/index.html` (seuls les libellés sont comparés).
- La forme des réponses de l'API face à `openapi.yaml` (le test ne compare que chemins et méthodes) ; le fichier n'est pas passé par un validateur OpenAPI.
- Le repli de la langue de l'API quand la base et le cache sont en panne.
- La PWA hors connexion et sur réseau lent (prompt 5.5).

### Versions installées

PHP 8.4.0, Laravel 12.73, Filament 5.11, Pest 3.8, PostgreSQL 16, Redis 7 ; Node 24.19, Vue 3.5, Vite 8.3, Tailwind 4.3, vue-i18n 11.4, Pinia 4.1, vue-router 5.5, TypeScript 6.0, Playwright 1.65.1.

### Décisions prises sans validation

1. Code d'erreur `maintenance` pour le 503 du mode maintenance. Il manque à la liste des codes stables de `docs/contexte-projet.md`.
2. `GET /health` répond 503 quand un service est en panne (le plan ne décrivait que le 200).
3. Les tests Playwright simulent l'API : la limite de 30 créations par heure les ferait échouer contre la vraie.
4. Adresses de la PWA en `#`, comme la démo.
5. Liste des villes et total de 12 cartes recopiés dans le frontend, faute de point d'accès.
6. Script `composer setup` pour tenir la procédure en cinq commandes.
7. Redis ajouté au flux `backend` : sans lui les tests passent, mais huit fois plus lentement sur le poste.
8. Un admin ne peut plus changer son propre rôle.
9. La racine `/` du backend mène à `/admin` ; la page d'accueil du gabarit Laravel est retirée.

### Écarts avec les démos

- Jeu : pas de panneau de présentation ni de badge « Démo » ; accueil sans défi du jour, sponsor ni changement de ville (lot 2) ; la saison s'affiche sans la mention de l'événement.
- Administration : aucun écart connu sur « Équipe et rôles », « Journal » et « Réglages » ; comparaison limitée aux libellés.

### Reste à faire, hors lot 1

| Sujet | Où |
| --- | --- |
| Proxys de confiance derrière Traefik (limite par IP, adresse au journal) | Lot 4, avant la production |
| Joueur suspendu refusé par l'API | Début du lot 2 |
| Mot de passe provisoire sans changement forcé | Décision de Gislain |
| Écriture du journal dans la même transaction que la modification | À vérifier sur Filament 5 |
| Test de contrat sur la forme des réponses | Prompt 7.3 |
| Polices hébergées localement, manifeste et icônes de la PWA | Prompt 5.5 |
| Détail des erreurs par champ sur l'écran d'arrivée | Lot 2 |
| `device_hash` envoyé par la PWA | Lot 4 (anti-triche) |

### Questions pour Gislain

1. Fusionner le lot 1 dans `main` maintenant ?
2. Créer le dépôt GitHub privé, pour faire tourner les deux flux une première fois ?
3. Mot de passe provisoire : lien d'invitation à usage unique, ou changement obligatoire à la première connexion ?
4. Garder le code d'erreur `maintenance` et l'ajouter à `docs/contexte-projet.md` ?
5. Renommer `claude-a-installer/` en `.claude/` : les agents et les skills cités par `docs/prompts.md` ne sont pas installés.
6. Contenu : 12 questions sur les 500 visées au lancement. Lancer la rédaction en parallèle du lot 2 ?
