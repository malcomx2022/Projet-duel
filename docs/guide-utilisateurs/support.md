# Guide du support

Le support répond aux joueurs et garde le jeu propre : il suspend les comptes qui trichent, tranche les duels suspects, écarte les signalements infondés et vérifie les paiements.

[Retour à l'index](README.md)

Modules visibles : **Tableau de bord**, **Joueurs**, **Duels et anti-triche**, **Signalements**, **Paiements**.

## 1. Se connecter

| Adresse et mot de passe | Code de double authentification |
| --- | --- |
| ![Connexion](captures/support/01-connexion.png) | ![Double authentification](captures/support/02-double-authentification.png) |

1. Ouvrir l'administration (`/admin`), saisir son adresse électronique et son mot de passe.
2. Saisir le code à 6 chiffres de l'application d'authentification du téléphone. Le formulaire part seul au sixième chiffre.

À la première connexion, changer le mot de passe provisoire et activer la double authentification dans son profil (avatar en haut à droite).

## 2. Tableau de bord

![Tableau de bord du support](captures/support/03-tableau-de-bord.png)

Le bloc **À traiter** donne le travail du jour : duels suspects, signalements ouverts, paiements en attente. Chaque ligne mène au module concerné.

## 3. Joueurs

![Joueurs](captures/support/04-joueurs.png)

La liste donne le pseudo, la ville, le niveau, le nombre de duels, le téléphone vérifié, la date d'inscription et le statut (Actif, Suspendu). La recherche trouve un joueur par son pseudo ou sa ville. Le numéro de téléphone n'est jamais affiché en entier.

![Suspendre un joueur](captures/support/04b-suspendre-un-joueur.png)

- **Suspendre** : le joueur est déconnecté de tous ses appareils, sort des classements, et ses parties ne sont plus servies. Attention : un joueur **invité** (sans numéro vérifié) ne pourra pas retrouver ce compte, même réactivé.
- **Réactiver** : le joueur revient dans les classements et ses parties sont de nouveau servies. Ses appareils restent déconnectés : il retrouve son compte en vérifiant son numéro dans le jeu.

Le support ne modifie pas un compte joueur et ne le supprime pas. Un joueur qui veut supprimer son compte le fait lui-même, en bas de la page **Données personnelles** du jeu.

## 4. Duels et anti-triche

![Duels et anti-triche](captures/support/05-duels-anti-triche.png)

La liste montre les derniers duels, tous modes confondus (direct, différé, défi du jour, défi par lien, tournoi), avec le score, l'alerte éventuelle et le statut (Terminé, Suspect, Annulé).

Deux alertes automatiques rendent un duel **Suspect** :

- **comptes en boucle** : trop de duels entre les deux mêmes comptes en une heure ;
- **réponses trop rapides** : trop de réponses sous le seuil de temps dans un même duel.

![Annuler un duel suspect](captures/support/05b-annuler-un-duel-suspect.png)

Pour chaque duel suspect, une décision :

- **Annuler le duel** : les niveaux et les points de ville reviennent à leur valeur d'avant le duel, et la carte gagnée est retirée. Le duel ne sert plus d'adversaire enregistré ;
- **Classer normal** : l'alerte était infondée, le duel compte.

Traiter les duels suspects **avant la fin de la saison ou du tournoi** : l'administrateur ne peut pas clore un tournoi tant qu'ils attendent, et un classement figé ne se corrige plus. Si un même compte revient souvent dans les alertes, le suspendre (partie 3).

## 5. Signalements

![Signalements](captures/support/06-signalements.png)

Questions signalées par les joueurs : date, question, motif, nombre de joueurs, statut. Trois signalements suspendent la question jusqu'à sa relecture.

- **Classer sans suite** : le signalement est infondé.
- Retirer une question est une décision de contenu : elle revient au valideur culturel ou à l'administrateur. Le support laisse le signalement ouvert pour eux.

Le jeu n'a pas encore d'écran pour qu'un joueur signale une question (point ouvert dans `docs/lancement.md`).

## 6. Paiements

![Paiements](captures/support/07-paiements.png)

Transactions mobile money et carte : date, payeur, objet, montant, moyen, référence, statut (En attente, Réussi, Échoué, Remboursé). La recherche trouve un paiement par le pseudo du payeur ou par sa référence.

- **Vérifier** (paiement En attente ou Échoué) : interroge l'agrégateur de paiement et met le statut à jour. À faire quand un joueur dit avoir payé sans rien recevoir.
- **Proposer un remboursement** (paiement Réussi) : saisir le motif. Le paiement affiche alors « Remboursement proposé » et le motif, pour l'administrateur.
- **Rembourser** est réservé à l'administrateur : il rembourse d'abord dans le tableau de bord de l'agrégateur, puis confirme dans l'administration.

Un paiement marqué « Encaissé, rien de livré » est à proposer au remboursement. Les parcours payants et les achats dans le jeu s'ouvrent dans les Réglages de l'administrateur : tant qu'ils sont fermés, aucun nouveau paiement n'arrive.

## Cas fréquents

| Le joueur dit… | Que faire |
| --- | --- |
| « J'ai changé de téléphone, j'ai perdu mon compte. » | S'il avait vérifié son numéro : vérifier le même numéro dans le jeu, sur le nouveau téléphone, et le compte revient. Sinon, rien ne relie ce compte au joueur : il ne peut pas être retrouvé. |
| « Je n'arrive pas à utiliser un coupon. » | Le jeu donne la raison : numéro non vérifié, QR scanné il y a plus de quinze minutes (rescanner), coupon épuisé, expiré ou suspendu, ou déjà utilisé par ce numéro. Les coupons sont gérés par le commercial. |
| « Mon adversaire triche. » | Chercher le duel dans **Duels et anti-triche**. S'il est Suspect, trancher. Sinon, regarder les autres duels de ce joueur. |
| « Mon duel a été annulé. » | Chercher le duel : s'il est Annulé, c'était une alerte anti-triche ; niveaux et points ont été remis à leur valeur d'avant. |
| « J'ai payé et je n'ai rien reçu. » | Trouver le paiement par sa référence, **Vérifier**, puis **Proposer un remboursement** si l'argent a été encaissé sans rien livrer. |
| « Je ne reçois pas le code SMS. » | Les codes sont plafonnés par jour : par numéro, par joueur, par adresse et pour tout le jeu (Réglages). Réessayer le lendemain, ou prévenir l'administrateur si personne ne reçoit de code (intégration SMS en erreur). |
| « Je veux arrêter les SMS. » | Ouvrir le lien à la fin du SMS, ou couper les SMS depuis le bloc Notifications de l'accueil. |

## Rappels

- Chaque suspension, annulation ou vérification est écrite dans le Journal, avec le nom du membre.
- Ne jamais demander au joueur un mot de passe ni un code reçu par SMS.
