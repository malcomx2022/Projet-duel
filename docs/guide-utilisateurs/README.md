# Guide des utilisateurs de Duel Bénin

Ce guide montre, écran par écran, ce que voit et ce que fait chaque type d'utilisateur. Il y a un guide par profil. Chaque guide se lit seul.

| Profil | Où il travaille | Guide |
| --- | --- | --- |
| Joueur, avec le visiteur sans compte | Le jeu, sur téléphone (application web installable) | [joueur.md](joueur.md) |
| Administrateur | L'administration, `/admin` : les 27 modules | [administrateur.md](administrateur.md) |
| Valideur culturel | L'administration : questions, import, traductions, signalements | [valideur.md](valideur.md) |
| Commercial | L'administration : sponsors, saisons, tournois, commerçants, coupons, lots, notifications | [commercial.md](commercial.md) |
| Support | L'administration : joueurs, duels, signalements, paiements | [support.md](support.md) |

## Qui voit quoi dans l'administration

Le rôle décide des modules affichés dans le menu. Un module absent du menu est aussi fermé par son adresse.

| Module | Administrateur | Valideur | Commercial | Support |
| --- | :-: | :-: | :-: | :-: |
| Tableau de bord | oui | oui | oui | oui |
| Rapports sponsors | oui | | oui | |
| Journal | oui | | | |
| Questions, Import en lot, Traductions | oui | oui | | |
| Signalements | oui | oui | | oui |
| Saisons, Tournois, Notifications | oui | | oui | |
| Joueurs, Duels et anti-triche | oui | | | oui |
| Ligues | oui | | | |
| Sponsors, Commerçants et QR, Coupons, Lots, Parcours | oui | | oui | |
| Paiements | oui (rembourser) | | lecture | vérifier, proposer un remboursement |
| Clés d'API, Points d'accès, Webhooks, Intégrations, Journal des appels, État du système | oui | | | |
| Équipe et rôles, Réglages | oui | | | |

Règles communes à toute l'équipe :

- la double authentification est obligatoire pour tous les comptes ;
- l'auteur d'une question ne peut pas la valider ;
- seul l'administrateur rembourse un paiement et révoque une clé d'API ; il est aussi le seul à activer ou clore une saison, lancer ou clore un tournoi et reprendre un lot attribué ;
- chaque action d'administration est écrite dans le Journal.

## Comment les captures ont été faites

- **Administration** : l'application réelle (Laravel et Filament), lancée sur une base de démonstration séparée, `duel_benin_doc`, en 1440 × 900. Chaque rôle a été capturé avec son propre compte : le menu de gauche est donc celui que ce rôle voit vraiment.
- **Jeu** : l'application réelle (Vue), en format téléphone (390 px de large). Les réponses du serveur sont simulées comme dans les tests de bout en bout du projet : les écrans sont les vrais, les données sont simulées.
- **Toutes les données sont fictives** : joueurs, sponsors, commerces, paiements et montants sont inventés pour la démonstration. Aucun sponsor cité n'est un partenaire réel.
- Captures prises le 17 décembre 2026, sur la branche `docs/lancement-14-decembre`. Un écran modifié depuis peut différer.

Limites connues des captures :

- dans les captures pleine page de l'administration, le menu de gauche reste en haut de la page et paraît coupé : c'est l'effet de la capture, pas de l'écran ;
- certains chiffres du tableau de bord (par exemple « Retour à J+7 », affiché « — ») dépendent de l'historique, que la base de démonstration n'a pas ;
- les parcours payants sont fermés au lancement : le jeu affiche « Bientôt disponible. » ;
- tournois et achats dépendent des interrupteurs du module Réglages.

Les captures sont rangées dans [captures/](captures/), un dossier par profil.

## Version Word

Le dossier [word/](word/) contient les mêmes guides au format .docx, un par profil, captures incluses. Après une modification d'un guide, d'une capture ou de ce fichier, on les refait depuis la racine du dépôt (il faut `python-docx`) :

```
python docs/guide-utilisateurs/word/generer.py
```

Ouvrir ensuite chaque document dans Word pour remplir le sommaire (clic droit sur le sommaire, Mettre à jour les champs), puis enregistrer.
