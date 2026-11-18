# À installer à la main

Ce dossier contient les agents, les skills et les réglages Claude Code du projet. Un outil distant n'a pas le droit d'écrire dans un dossier `.claude` : c'est à vous de l'activer, après l'avoir relu.

## Installation

1. Relire `settings.json` : il autorise sans confirmation les commandes artisan, composer, npm et la lecture git, interdit la lecture des fichiers `.env` et déclare trois plugins officiels.
2. Renommer ce dossier `claude-a-installer` en `.claude` (il doit rester à la racine du projet).
   - Explorateur Windows : saisir `.claude.` comme nouveau nom, Windows retire le point final.
   - Ou dans PowerShell, à la racine du projet : `Rename-Item claude-a-installer .claude`
3. Supprimer ce fichier `LISEZ-MOI.md`.
4. Lancer `claude` à la racine, puis vérifier avec `/agents` et `/skills`.

## Contenu

- `agents/` : architecte, backend, frontend, contenu, qualite, deploiement, commercial.
- `skills/` : lot-duel-benin, api-duel-benin, charte-duel-benin, questions-duel-benin.
- `settings.json` : permissions et plugins du projet.
