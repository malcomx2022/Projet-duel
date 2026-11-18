---
name: lot-duel-benin
description: "Démarrer ou reprendre un lot de développement de Duel Bénin. À utiliser quand on demande de lancer, planifier ou poursuivre un lot (lot 1 à 8)."
---

# Démarrer un lot

Argument : le numéro du lot (1 à 8).

1. Lire `CLAUDE.md` et la section « Lots de développement » de `docs/contexte-projet.md`.
2. Vérifier l'état réel du dépôt : ce qui existe dans `backend/`, `frontend/`, `infra/`, et le plan `docs/plans/lot-N.md` s'il existe.
3. Si le plan manque, le faire écrire par l'agent `architecte` et le soumettre au porteur du projet avant de coder.
4. Découper en tâches, puis confier le serveur à l'agent `backend`, le client à l'agent `frontend`, l'infrastructure à l'agent `deploiement`.
5. Faire relire par l'agent `qualite` avant toute fusion.
6. Terminer par un point : fait, testé, non testé, questions ouvertes.

Ne pas déborder du lot. Le MVP du 28 décembre 2026 s'arrête au lot 4.

## Particularité du lot 1

- Créer le projet Laravel dans `backend/` et le projet Vue dans `frontend/`.
- Vérifier d'abord les versions installées sur la machine : PHP, Composer, Node, PostgreSQL, Git.
- Le poste de développement est sous Windows avec WampServer : préférer Docker pour PostgreSQL et Redis, ou le signaler si Docker est absent.
- Compléter la section « Commandes » de `CLAUDE.md` avec les commandes réelles.
