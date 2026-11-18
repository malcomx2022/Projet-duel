# Outils Claude du projet

Ce dossier est prêt pour Claude Code. Trois niveaux d'outils : ceux qui sont déjà dans le dossier, les plugins à installer une fois, et les connecteurs de Claude Desktop.

## 1. Déjà dans le dossier

Les agents, les skills et les réglages sont livrés dans `claude-a-installer/`. Renommez ce dossier en `.claude` après l'avoir relu (voir son `LISEZ-MOI.md`) : Claude Code les charge alors automatiquement quand il est lancé depuis la racine du projet.

### Sous-agents (`.claude/agents/`)

| Agent | Rôle | Quand l'appeler |
| --- | --- | --- |
| `architecte` | Plan du lot, schéma, contrats d'API | Avant de coder un lot |
| `backend` | Laravel : API, score, anti-triche, administration | Code serveur |
| `frontend` | Vue 3, PWA, charte graphique | Code client |
| `contenu` | Questions sourcées au format d'import | Production de contenu |
| `qualite` | Relecture indépendante, tests, charge | Avant chaque fusion |
| `deploiement` | Docker, Traefik, CI/CD, sauvegardes | Infrastructure |
| `commercial` | Dossier sponsor, offres, messages | Livrables commerciaux |

Exemple : « Utilise l'agent architecte pour écrire le plan du lot 1. »

### Skills (`.claude/skills/`)

| Skill | Ce qu'il apporte |
| --- | --- |
| `lot-duel-benin` | Démarrer un lot : `/lot-duel-benin 1` |
| `api-duel-benin` | Conventions d'API et gabarit d'un point d'accès |
| `charte-duel-benin` | Jetons, motifs, icônes, règles d'interface |
| `questions-duel-benin` | Format, règles de qualité et contrôle des questions |

### Réglages (`.claude/settings.json`)

- Commandes courantes autorisées sans confirmation : artisan, composer, npm, lecture git.
- Lecture des fichiers `.env` interdite.
- Trois plugins officiels déclarés pour le projet (voir ci-dessous).

## 2. Plugins Claude Code à installer une fois

Les plugins déclarés dans `.claude/settings.json` ne s'installent pas tout seuls. Dans Claude Code, à la racine du projet :

```
/plugin install frontend-design@claude-plugins-official
/plugin install code-review@claude-plugins-official
/plugin install commit-commands@claude-plugins-official
/reload-plugins
```

| Plugin | Usage dans le projet |
| --- | --- |
| `frontend-design` | Garder une interface distinctive, fidèle à la charte |
| `code-review` | Relecture des changements avant fusion |
| `commit-commands` | Commits et demandes de fusion homogènes |

À chercher dans le menu `/plugin`, sans garantie de nom exact : un plugin d'intelligence de code pour PHP et un pour TypeScript, un plugin GitHub, un plugin de revue de sécurité. Vérifier ce que chaque plugin ajoute avant de l'installer : un plugin exécute du code avec vos droits.

## 3. Serveurs MCP utiles au développement

À ajouter dans un fichier `.mcp.json` à la racine quand le backend existe :

- **Laravel Boost** : donne à Claude Code le schéma, les routes, les journaux et la documentation de la version installée. S'installe dans `backend/` avec Composer, au lot 1.
- **Playwright** : pilote un navigateur pour les tests de bout en bout du jeu.
- **PostgreSQL** en lecture seule, sur la base de développement uniquement.

Ne jamais brancher un serveur MCP sur la base de production.

## 4. Claude Desktop

Les connecteurs se règlent dans l'application, pas dans ce dossier. Ceux qui servent au projet :

| Connecteur | Usage |
| --- | --- |
| Figma ou Canva | Visuels sponsors, écrans, supports de communication |
| Gmail | Prospection des sponsors, relances |
| Google Drive | Dossiers partagés avec les partenaires |
| PostHog | Lecture des mesures d'audience après le lancement |
| Postman | Collection et tests de contrat des API |
| Vercel ou Netlify | Pages de présentation, si besoin |

Répartition conseillée : Claude Desktop pour le cadrage, la documentation, les démos et le commercial ; Claude Code dans ce dossier pour le logiciel.

## 5. Mise en route

1. Renommer `claude-a-installer` en `.claude`, puis ouvrir un terminal à la racine et lancer `claude`.
2. Accepter la confiance accordée au dossier, puis installer les trois plugins.
3. Vérifier que les agents et les skills sont vus : `/agents` puis `/skills`.
4. Lancer `/lot-duel-benin 1`.
