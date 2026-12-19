# Duel Bénin

Jeu de duels de quiz sur la culture et le tourisme du Bénin. Le duel gratuit attire et fidélise ; les sponsors financent le jeu ; les parcours payants (sur place et à distance) et la diaspora en font une activité durable.

Porteur du projet : Gislain (développeur full stack, Abomey-Calavi). Langue de travail : français.

## Où trouver quoi

| Besoin | Fichier |
| --- | --- |
| Décisions, modèle de données, catalogue d'API, lots | `docs/contexte-projet.md` (à lire avant toute tâche) |
| Dossier fonctionnel, technique et commercial complet | `docs/01-dossier-fonctionnel-technique-commercial.pdf` |
| Spécification du backend et des API | `docs/02-specification-backend-api.pdf` |
| Écrans de référence du jeu | `demo/jeu/index.html` |
| Écrans de référence de l'administration (27 modules) | `demo/admin/index.html` |
| Charte graphique, jetons, icônes | `design/` |
| Questions et format d'import | `contenu/questions/` |
| Outils Claude du projet (agents, skills, plugins) | `docs/outils-claude.md` |

Les deux démos sont le cahier des charges des écrans : colonnes, statuts, actions et libellés font foi. Tout écart se justifie dans la demande de fusion.

## Structure

```
backend/     Laravel 12 : API /api/v1, temps réel Reverb, administration Filament, files Horizon
frontend/    Vue 3 + Vite + Tailwind, PWA du jeu
infra/       Docker, Traefik, CI/CD, sauvegardes
contenu/     Questions sourcées, par saison
design/      Charte, jetons CSS, planche d'icônes
demo/        Démos HTML de référence (ne pas modifier sans demande)
docs/        Documentation du projet
.claude/     Agents, skills et réglages Claude Code du projet (livrés dans claude-a-installer/, à renommer)
```

`backend/` et `frontend/` contiennent l'application ; l'avancement des lots est suivi dans le journal des décisions de `docs/contexte-projet.md`.

## Pile technique

- Backend : PHP 8.3+, Laravel 12, PostgreSQL, Redis, Sanctum, Reverb, Horizon, Filament, Pest.
- Frontend : Vue 3 (Composition API, `<script setup>`), Vite, Tailwind, vue-i18n, Playwright.
- Déploiement : Docker, Traefik, GitHub Actions, VPS personnel, bascule blue-green.
- Paiement : FedaPay ou KKiaPay (mobile money et carte). Mesure : PostHog.

## Commandes

Commandes exécutées sur le poste le 18 novembre 2026 (Laravel 12.73, Filament 5.11, Pest 3.8, Vue 3.5, Vite 8, Tailwind 4).

```
racine/    docker compose -f infra/docker-compose.dev.yml up -d --wait   # PostgreSQL sur 5436, Redis sur 6381
backend/   composer install · php artisan migrate · php artisan test · ./vendor/bin/pint --test · ./vendor/bin/pint
frontend/  npm install · npm run build · npx playwright install chromium · npm run test:e2e
```

- Les tests Playwright simulent l'API d'après `backend/openapi.yaml` et démarrent eux-mêmes le serveur Vite : ils tournent sans backend ni base.

- Le fichier `backend/.env` se crée par copie de `.env.example`, puis `php artisan key:generate`.
- Les tests tournent sur la base `duel_benin_test` (voir `backend/phpunit.xml`), jamais sur la base de développement.
- Redis passe par `predis` (extension PHP `redis` absente de WampServer). Horizon exige `pcntl` et `posix`, absentes sous Windows : elles sont déclarées dans `config.platform` de `composer.json`, et Horizon ne tourne qu'en conteneur ou sur le serveur.
- Serveur de développement de l'API : `php artisan serve --port=8001` (le port 8000 du poste est pris). Le serveur Vite (`npm run dev`, port 5173) renvoie `/api` vers ce port.

## Règles du projet

1. **Rester dans le cadre.** Comprendre d'abord le contexte et la logique déjà en place, puis améliorer sans sortir du périmètre demandé ni réécrire ce qui fonctionne.
2. **Aucun jeu d'argent.** Pas de mise entre joueurs, pas de droit d'entrée, pas de récompense aléatoire achetable. Les lots sont offerts par les sponsors. Toute mécanique proche d'un jeu de hasard est refusée tant que la LNB n'a pas donné son accord.
3. **Le serveur fait foi.** Score, temps, tirage des questions et droits se calculent côté serveur. La bonne réponse ne part jamais au client avant que le joueur ait répondu.
4. **Contenu validé.** Une question ne se publie qu'avec une source et l'accord du valideur culturel. Rien sur ce qui est réservé aux initiés ; respect du sacré. Une IA rédige à partir de documents fournis, jamais de mémoire seule.
5. **Multilingue et multi-pays dès le schéma.** Textes d'interface externalisés ; table `question_translations` ; champ pays sur questions, saisons, sponsors, classements. Seul le français est livré au lancement.
6. **Secrets hors du dépôt.** Clés d'agrégateur, de SMS et d'API dans l'environnement du serveur. Ne jamais lire, afficher ni committer un fichier `.env`.
7. **Tout est tracé.** Chaque action d'administration écrit dans `audit_logs`.
8. **Marque.** Ne pas utiliser le nom ni le logo « Vodun Days » comme s'il s'agissait d'un partenariat officiel.

## Conventions de code

- Code, noms de tables, de colonnes, de classes et de routes en anglais. Interface, messages et documentation en français.
- API : JSON sous `/api/v1`, erreurs `{ "error": { "code", "message", "details" } }`, pagination par curseur, `Idempotency-Key` sur paiements et achats, dates ISO 8601 en UTC, montants entiers avec code de devise (XOF, EUR).
- Laravel : Form Requests pour la validation, Policies pour les droits, Resources pour les réponses, pas de logique métier dans les contrôleurs. Formatage avec Pint.
- Vue : composants en `<script setup>`, pas de texte en dur (vue-i18n), couleurs et polices uniquement par les jetons de `design/tokens.css`.
- Icônes : uniquement celles de `design/icones.svg`. Pas de bibliothèque d'icônes externe, pas d'emoji.
- Tests : Pest pour chaque point d'accès et chaque rôle sur chaque module ; un test par règle de score et d'anti-triche.

## Façon de travailler

- Un lot à la fois, dans l'ordre de `docs/contexte-projet.md`. Le lancement du 28 décembre 2026 comprend les lots 1 à 4 et le lot 8 (décision du 1er décembre 2026).
- Une branche par fonctionnalité : `lot-N/sujet-court`. Pas de commit ni de push sans demande explicite.
- Avant de coder un lot : plan écrit et contrats d'API (agent `architecte`). Après : relecture indépendante (agent `qualite`).
- Signaler tout ce qui n'a pas pu être vérifié, plutôt que de l'affirmer.
- Poser une question quand une décision engage le projet (modèle de revenus, cadre légal, calendrier) ; décider seul pour le reste et le dire.

## Garde-fous de périmètre

Ne pas ajouter au lancement : parcours, API partenaires, webhooks sortants (lots 6 et 7). Ils sont spécifiés et planifiés, et le schéma les prévoit. Le lot 8 (tournois gratuits, coupons, import en lot, notifications, bilans sponsors) entre au lancement depuis la décision du 1er décembre 2026 ; aucun tournoi doté avant l'avis juridique.
