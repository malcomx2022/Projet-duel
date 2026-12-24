# Guide de l'administrateur

L'administrateur voit **les 27 modules** de l'administration. Lui seul gère l'équipe, les réglages du jeu et la partie technique, rembourse un paiement et révoque une clé d'API. Ce guide sert aussi de référence pour les autres rôles : chaque module y est décrit.

[Retour à l'index](README.md)

L'administration se trouve à l'adresse du serveur suivie de `/admin`. Le menu de gauche range les modules en cinq groupes : Pilotage, Contenu, Communauté, Revenus, Technique. Les heures sont celles de Cotonou.

Actions réservées à l'administrateur, même dans un module ouvert à d'autres rôles :

- **Activer** et **Clore** une saison, et modifier la saison active ;
- **Lancer** et **Clore** un tournoi ;
- **Retirer l'attribution** d'un lot ;
- **Marquer équipe** un compte joueur ;
- **Rembourser** un paiement ;
- **Révoquer** une clé d'API ;
- tout le groupe Technique, le Journal et les Ligues.

## 1. Se connecter

| Adresse et mot de passe | Code de double authentification |
| --- | --- |
| ![Connexion](captures/administrateur/01-connexion.png) | ![Double authentification](captures/administrateur/02-double-authentification.png) |

1. Saisir son adresse électronique et son mot de passe.
2. Saisir le **code à 6 chiffres** affiché par l'application d'authentification du téléphone (Google Authenticator, Microsoft Authenticator, 2FAS…). Le formulaire part seul au sixième chiffre.

La double authentification est **obligatoire pour toute l'équipe**.

### Première connexion d'un membre invité

Un membre invité reçoit un **mot de passe provisoire**. À sa première connexion, l'administration ne s'ouvre pas tant qu'il n'a pas, dans son profil :

- choisi un nouveau mot de passe, différent du provisoire ;
- activé la double authentification (scanner le code QR avec l'application du téléphone, puis saisir un code).

![Profil : mot de passe et double authentification](captures/administrateur/30-profil.png)

Le profil s'ouvre par l'avatar en haut à droite.

---

## 2. Pilotage

### Tableau de bord

![Tableau de bord](captures/administrateur/03-tableau-de-bord.png)

- **Quatre chiffres clés** : joueurs actifs sur 7 jours, duels d'hier, retour à J+7, défis par lien relevés sur 7 jours.
- **Duels par jour** sur les 14 derniers jours.
- **À traiter** : le travail en attente, chaque ligne menant au module concerné. Par exemple : questions à valider, signalements ouverts, duels suspects, lots à attribuer, sponsors signés non payés, paiements en attente, saisons finies à clore, tournois bloqués, intégrations en erreur, webhooks désactivés, clés d'API inutilisées depuis 90 jours.
- **Revenus de la saison** : sponsors encaissés, commerçants actifs, parcours vendus, achats dans le jeu, total.

Chaque rôle voit ce tableau de bord, limité aux lignes de ses modules.

### Rapports sponsors

![Rapports sponsors](captures/administrateur/04-rapports-sponsors.png)

C'est le bilan d'audience à remettre à un sponsor en fin de saison.

1. Choisir le sponsor dans la liste (seuls les sponsors signés y figurent).
2. Lire le bilan :
   - **audience** : joueurs à qui le logo a été servi, affichages du logo, parties jouées sur le thème sponsorisé, défis relevés ;
   - **lots offerts** ;
   - **tournois associés**, avec inscrits et joueurs ayant joué.
3. **Copier le bilan**, ou **Télécharger la version imprimable** (puis Imprimer, « Enregistrer au format PDF »).

Tant que la saison n'est pas close, le bilan est **provisoire** : les chiffres bougent encore. Il est **figé** à la clôture. Un sponsor dont la saison n'a pas commencé a un bilan vide.

### Journal

![Journal des actions](captures/administrateur/05-journal.png)

Le Journal trace **toutes les actions faites dans l'administration**, de la plus récente à la plus ancienne : qui, quoi, sur quel objet, quand. Il se consulte, il ne se modifie pas. Seul l'administrateur y a accès.

---

## 3. Contenu

### Questions

![Liste des questions](captures/administrateur/06-questions.png)

L'équipe rédige ici les questions, les valide sur le plan culturel, les publie et les retire. La colonne **Réussite** montre le taux de bonnes réponses. Une question réussie à plus de 95 % ou à moins de 10 % est marquée **À retirer**.

| Statut | Ce qui se passe | Actions |
| --- | --- | --- |
| Brouillon | Rédaction en cours | **Soumettre** (ou **Soumettre la sélection** pour plusieurs) |
| À valider | Attend la relecture d'un autre membre | **Valider** : elle entre dans le tirage des duels. **Rejeter** : elle revient en brouillon |
| Publiée | Servie dans les duels | **Retirer** : elle sort du tirage (les duels en cours la gardent) |
| Retirée | Plus servie | **Resoumettre** : elle repasse « À valider » |

Une question publiée ne se modifie pas : la retirer, la corriger, puis la resoumettre.

![Nouvelle question](captures/administrateur/06b-nouvelle-question.png)

**Nouvelle question** ouvre le formulaire :

- énoncé en français (anglais facultatif) ;
- quatre réponses, toutes différentes, et le numéro de la bonne ;
- explication affichée après la réponse ;
- thème, événement, difficulté (1 facile à 3 difficile) ;
- **source** (lien ou référence) : facultative pour un brouillon, **obligatoire pour soumettre** ;
- période jouable, facultative, pour une question liée à une date.

Règles :

- **pas de publication sans source** ni sans l'accord d'un valideur culturel ;
- **l'auteur d'une question ne peut pas la valider**, ni celui qui l'a modifiée : un autre membre la relit ;
- rien sur ce qui est réservé aux initiés ; respect du sacré ;
- une question rédigée avec une IA doit partir de documents fournis, jamais de la mémoire seule.

### Import en lot

![Import en lot](captures/administrateur/07-import-en-lot.png)

**Importer un fichier Excel** (le canevas de `contenu/questions/`), ou coller **une question par ligne** puis **Contrôler et importer en brouillon**. Les lignes valides entrent en brouillon. Les autres sont listées avec leur numéro et la raison du rejet. Le format attendu est décrit dans `contenu/questions/`. L'auteur d'un import ne valide pas ses propres questions.

### Traductions

![Traductions](captures/administrateur/08-traductions.png)

Couverture des questions publiées ou en validation, **par langue**. Une question non traduite n'est pas servie dans la langue concernée. Seul le français est livré au lancement.

### Saisons

![Saisons](captures/administrateur/09-saisons.png)

Calendrier des saisons, avec l'événement d'appui (ou « Saison de contenu ») et le sponsor principal. **Nouvelle saison** crée une saison en brouillon. Deux saisons ne peuvent pas se chevaucher.

| Statut | Action | Effet |
| --- | --- | --- |
| Brouillon | **Programmer** | La saison est annoncée dans le jeu |
| Programmée | **Activer** | Les duels créditent les villes de cette saison. Une seule saison active à la fois |
| Active | **Clore** | Le classement est figé, puis tous les niveaux reviennent à leur valeur de départ |
| Terminée | — | — |

**Clore ne se défait pas.** Pour confirmer, il faut saisir le nom de la saison. Traiter d'abord les duels suspects : un classement figé ne se corrige plus.

Le commercial crée, modifie et programme les saisons. **Activer**, **Clore** et modifier la saison active reviennent à l'administrateur. Une saison terminée ne se modifie plus.

### Tournois

![Tournois](captures/administrateur/10-tournois.png)

Tournois gratuits à heure fixe, avec sponsor et lot. Les inscrits viennent du jeu. Un tournoi **s'ouvre et se clôt seul**, à l'heure dite. Statuts : Programmé, En cours, Terminé.

- **Nouveau tournoi** : nom, saison, sponsor, début et fin (heure de Cotonou), lot. Un tournoi programmé se modifie, et se supprime tant que personne n'y est inscrit.
- **Lancer** (administrateur) : ouvre le tournoi tout de suite, sans attendre l'heure.
- **Clore** (administrateur) : fige le classement, qui attribue le lot. **Cela ne se défait pas.**
- **Classement** : affiche le rang, le pseudo, la ville et le score de chaque joueur.

Un tournoi reste « bloqué » (et le tableau de bord le signale) si la banque de questions ne suffit pas, si des parties suspectes attendent une décision, ou s'il porte un lot alors que les tournois dotés sont fermés. Aucun tournoi **doté d'un lot** avant l'avis juridique : l'interrupteur est dans Réglages.

### Signalements

![Signalements](captures/administrateur/11-signalements.png)

Questions signalées par les joueurs. **Trois signalements suspendent la question** jusqu'à sa relecture.

- **Retirer la question** si le signalement est fondé (administrateur et valideur : c'est une décision de contenu) ;
- **Classer sans suite** sinon (le support le peut aussi).

Le jeu n'a pas encore d'écran pour signaler une question : ce point est ouvert dans `docs/lancement.md`.

---

## 4. Communauté

### Joueurs

![Joueurs](captures/administrateur/12-joueurs.png)

Comptes, ville, niveau, nombre de duels, téléphone vérifié, date d'inscription, statut.

- **Suspendre** : le joueur est déconnecté de tous ses appareils, sort des classements, et ses parties ne sont plus servies. Un joueur invité (sans numéro vérifié) ne pourra pas retrouver ce compte, même réactivé.
- **Réactiver** : le joueur revient dans les classements ; ses appareils restent déconnectés.
- **Marquer équipe** (administrateur) : le compte sert d'adversaire mais sort des classements et des lots.

Le numéro de téléphone n'est jamais affiché en entier.

### Duels et anti-triche

![Duels et anti-triche](captures/administrateur/13-duels-anti-triche.png)

Les derniers duels, tous modes confondus (direct, différé, défi du jour, défi par lien, tournoi), et les **alertes automatiques** :

- **comptes en boucle** : trop de duels entre les deux mêmes comptes en une heure ;
- **réponses trop rapides** : trop de réponses sous le seuil de temps dans un même duel.

Un duel alerté passe au statut **Suspect**. Deux décisions :

- **Annuler le duel** : les niveaux et les points de ville reviennent à leur valeur d'avant, la carte gagnée est retirée ;
- **Classer normal**.

Les seuils se règlent dans Réglages.

### Ligues

![Ligues](captures/administrateur/14-ligues.png)

Classement des villes (Bénin) et de la diaspora pour la saison en cours : rang, ville, joueurs, points, part du premier. Le tableau est **en lecture seule** : les points viennent des duels. Le bouton **Clore la saison et remettre à zéro** sert à la fin de la saison.

### Notifications

![Notifications](captures/administrateur/15-notifications.png)

Campagnes par **cible** et par **canal**.

- Cibles : tous les joueurs, joueurs inactifs depuis 7 jours, une ville, la diaspora, acheteurs de parcours.
- Canaux : **SMS** (joueurs qui ont donné leur accord et vérifié leur téléphone ; le SMS porte le message suivi du lien d'arrêt) et **notification push** (joueurs qui l'ont activée sur un appareil). WhatsApp n'est pas encore branché.
- Statuts : Brouillon, Programmée, Envoyée.

1. **Nouvelle campagne** : titre, message, cible, canal, langue des destinataires, date d'envoi. Elle est créée en brouillon.
2. **Programmer** : elle partira seule à la date d'envoi. La confirmation indique combien de joueurs elle joindrait.
3. Une campagne programmée peut aussi partir tout de suite : **Envoyer maintenant**. **Un envoi ne se rappelle pas.**

Une campagne non envoyée se modifie ou se supprime. Le jeu respecte la limite de notifications par joueur et par jour, et le budget de SMS du jour, fixés dans Réglages.

---

## 5. Revenus

### Sponsors

![Sponsors](captures/administrateur/16-sponsors.png)

Prospection, contrats par saison et encaissements. Les sponsors règlent **par virement**.

| Statut | Action |
| --- | --- |
| Prospect | **Marquer signé** |
| Signé | **Marquer payé** (à la réception du virement) |
| Payé | — |

**Nouveau sponsor** : nom, secteur, formule (Bronze, Argent, Or), montant en FCFA, saison, contact, thème sponsorisé, logo (PNG ou WebP, 50 Ko au plus). Le logo s'affiche sur l'accueil du jeu et le classement des villes quand ce sponsor est celui de la saison en cours.

### Commerçants et QR

![Commerçants et QR](captures/administrateur/17-commercants-qr.png)

Commerces partenaires, **codes QR** à afficher en boutique, nombre de scans et de coupons utilisés.

- **Nouveau commerce** : nom, ville, formule (QR partenaire ou QR vedette), prix de la formule, code du QR (par exemple OUI-003). Le commerce est créé « En attente ».
- **Activer** : constate que la formule a été réglée, hors du jeu. Le QR répond dès lors.
- **QR code** : affiche le code à imprimer.
- **Remplacer le QR** : l'affiche déjà imprimée cesse de marcher ; il faut réimprimer et porter le nouveau QR au commerce.

### Coupons

![Coupons](captures/administrateur/18-coupons.png)

Codes de réduction chez les commerçants partenaires : commerce, remise, plafond d'utilisation, date d'expiration. Statuts : Actif, Épuisé, Suspendu, Expiré.

- **Nouveau coupon**, **Suspendre**, **Réactiver**.
- **Utilisations** : date, code de contrôle et joueur de chaque utilisation. Le commerçant peut ainsi confirmer un code de contrôle présenté par un joueur (voir le [guide du joueur](joueur.md#7-coupons-des-commerçants)).

### Lots

![Lots](captures/administrateur/19-lots.png)

Lots **offerts par les sponsors** (ou par Duel Bénin), avec leur condition : rang, tournoi, défi.

| Statut | Action |
| --- | --- |
| À attribuer | **Attribuer au 1er** |
| Attribué | **Contacter le gagnant**, **Marquer remis**, ou **Retirer l'attribution** |
| Remis | — |

- **Attribuer au 1er** donne le lot au joueur le mieux placé du classement figé, actif, au téléphone vérifié, et dont le numéro n'a encore rien gagné cette saison. Un lot de saison s'attribue une fois la saison close ; un lot de tournoi, une fois le tournoi terminé.
- **Contacter le gagnant** affiche son pseudo et son numéro, qui ne sert qu'à remettre le lot. La consultation est écrite au Journal.
- **Retirer l'attribution** (administrateur) reprend le lot et le remet « À attribuer », par exemple si le gagnant a supprimé son compte. Le retrait est noté au Journal.

### Parcours

![Parcours](captures/administrateur/20-parcours.png)

Catalogue des parcours, prix, ventes et part reversée aux créateurs locaux. Actions : **Nouveau parcours**, **QR codes** des étapes, **Publier**, **Dépublier**. Les parcours payants **n'ouvrent pas au lancement** (lot 6) : le jeu affiche « Bientôt disponible. ».

### Paiements

![Paiements](captures/administrateur/21-paiements.png)

Transactions mobile money et carte. Colonnes : date, payeur, objet, montant, moyen, référence, statut (En attente, Réussi, Échoué, Remboursé).

- **Vérifier** : interroge l'agrégateur et met le statut à jour.
- **Proposer un remboursement** : avec un motif. Le support peut aussi le faire.
- **Rembourser** : **administrateur seulement**. Ce bouton **n'envoie pas d'argent**. Rembourser d'abord le joueur dans le tableau de bord de l'agrégateur (FedaPay ne rembourse que les paiements MTN Mobile Money), puis confirmer ici : le paiement passe à « Remboursé » et ce qui avait été livré est retiré. Si l'agrégateur ne confirme pas le remboursement, l'administration refuse.

Un paiement « Encaissé, rien de livré » est à rembourser. Il est compté dans **À traiter** (« paiement(s) à rembourser », qui ouvre la liste déjà filtrée) et déclenche une alerte à l'équipe.

---

## 6. Technique

Selon `CLAUDE.md`, l'API partenaires et les webhooks sortants (lot 7) n'entrent pas au lancement du 28 décembre 2026. Les écrans ci-dessous existent déjà.

### Clés d'API

![Clés d'API](captures/administrateur/22-cles-api.png)

Clés des applications et des partenaires. La clé complète **ne s'affiche qu'une fois**, à la création ; ensuite seul son préfixe reste visible. Actions : **Nouvelle clé**, **Régénérer**, **Révoquer** (administrateur seulement). Le tableau de bord signale les clés inutilisées depuis 90 jours.

### Points d'accès

![Points d'accès](captures/administrateur/23-points-acces.png)

Catalogue des API. Un point d'accès **désactivé répond 503**. Sa limite se règle par minute et par appelant. Actions : **Activer**, **Désactiver**.

### Webhooks

![Webhooks](captures/administrateur/24-webhooks.png)

Envois automatiques et **signés** vers les partenaires. **Cinq tentatives sur 24 heures** avant abandon. Actions : **Nouveau webhook**, **Tester**, **Activer**, **Désactiver**.

### Intégrations

![Intégrations](captures/administrateur/25-integrations.png)

Services tiers : agrégateur de paiement, fournisseur de SMS, mesure d'audience, stockage de médias, courriel transactionnel. Les clés secrètes restent sur le serveur : l'écran montre seulement l'état (Connecté, Erreur, Jamais testé, Non configuré), le mode (Test ou Production) et le dernier test. Action : **Tester la connexion**.

### Journal des appels

![Journal des appels](captures/administrateur/26-journal-des-appels.png)

Derniers appels d'API par clé, avec le code de réponse et la durée. Filtrer par code pour isoler les erreurs.

### État du système

![État du système](captures/administrateur/27-etat-du-systeme.png)

État des services, des files d'attente et des sauvegardes. Action : **Sauvegarde de la base**, pour lancer une sauvegarde sans attendre.

### Équipe et rôles

![Équipe et rôles](captures/administrateur/28-equipe-et-roles.png)

Comptes de l'équipe. **Le rôle décide des modules visibles** : Administrateur, Valideur culturel, Commercial, Support (voir le tableau de l'[index](README.md#qui-voit-quoi-dans-ladministration)).

![Inviter un membre](captures/administrateur/28b-inviter-un-membre.png)

1. **Inviter un membre** : nom, adresse électronique, rôle. Le compte est créé au statut Invité.
2. **Activer** : un **mot de passe provisoire** s'affiche **une seule fois**. Le transmettre au membre par un canal sûr.
3. À sa première connexion, le membre change ce mot de passe et active la double authentification.

Autres actions :

- **Suspendre** : le membre est déconnecté et ne peut plus entrer ;
- **Réactiver** un membre suspendu ;
- **Réinitialiser l'accès** : nouveau mot de passe provisoire, double authentification à refaire. À n'utiliser qu'après avoir vérifié l'identité du membre, de vive voix.

On ne peut pas changer son propre rôle.

### Réglages

![Réglages](captures/administrateur/29-reglages.png)

Ces valeurs pilotent le jeu **sans redéploiement**. **Enregistrer les réglages** en bas de page.

| Bloc | Contenu |
| --- | --- |
| Duel | Questions par duel (7), temps par question (8 s), points par bonne réponse (100), bonus de rapidité maximal (50) |
| Qualité et anti-triche | Seuils de retrait (95 % et 10 %), alertes « réponses trop rapides » et « comptes en boucle », notifications par joueur et par jour, SMS de campagne par jour |
| Langues | Langues servies. Les questions sans traduction restent masquées dans la langue concernée |
| Fonctionnalités | Parcours payants, achats dans le jeu, tournois en direct, tournois dotés d'un lot (seulement après l'avis juridique), robot de défi WhatsApp |
| Exploitation | Mode maintenance, mesure de l'audience, délai d'abandon d'un paiement en attente |
| SMS de vérification | Plafonds de codes par numéro, par joueur, par adresse et pour tout le jeu. Chaque SMS coûte : le plafond pour tout le jeu atteint, plus aucun code ne part jusqu'au lendemain |
| Règlement et données personnelles | Les textes affichés dans le jeu, en français et en anglais. À faire valider par le juriste |
| Moteur du duel | Réglages fins : recherche d'adversaire, écart de niveau, répartition des difficultés, part de questions de l'événement, défi du jour, jokers, seuil de suspension d'une question. À ne changer qu'en connaissance de cause |

Une fonctionnalité désactivée disparaît du jeu.

---

## Rappels

- Chaque action d'administration est écrite dans le Journal.
- Aucune mécanique de jeu d'argent : pas de mise, pas de droit d'entrée, pas de récompense aléatoire achetable.
- Ne jamais présenter « Vodun Days » comme un partenaire officiel.
- Les clés des agrégateurs, du SMS et des API vivent dans l'environnement du serveur, jamais dans l'administration ni dans le dépôt.
