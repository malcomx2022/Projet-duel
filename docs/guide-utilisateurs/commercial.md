# Guide du commercial

Le commercial fait vivre le jeu par ses partenaires : il signe les sponsors, prépare les saisons et les tournois, recrute les commerçants et leurs coupons, gère les lots, envoie les campagnes de notifications et remet aux sponsors leur bilan d'audience.

[Retour à l'index](README.md)

Modules visibles : **Tableau de bord**, **Rapports sponsors**, **Saisons**, **Tournois**, **Notifications**, **Sponsors**, **Commerçants et QR**, **Coupons**, **Lots**, **Parcours**, **Paiements** (en lecture seule).

Rappel du cadre : **aucun jeu d'argent**. Pas de mise entre joueurs, pas de droit d'entrée, pas de récompense aléatoire achetable. Les lots sont offerts par les sponsors. Aucun tournoi doté d'un lot avant l'avis juridique. Ne jamais présenter « Vodun Days » comme un partenaire officiel.

## 1. Se connecter

| Adresse et mot de passe | Code de double authentification |
| --- | --- |
| ![Connexion](captures/commercial/01-connexion.png) | ![Double authentification](captures/commercial/02-double-authentification.png) |

1. Ouvrir l'administration (`/admin`), saisir son adresse électronique et son mot de passe.
2. Saisir le code à 6 chiffres de l'application d'authentification du téléphone. Le formulaire part seul au sixième chiffre.

À la première connexion, changer le mot de passe provisoire et activer la double authentification dans son profil (avatar en haut à droite).

## 2. Tableau de bord

![Tableau de bord du commercial](captures/commercial/03-tableau-de-bord.png)

- **À traiter** : sponsors signés non payés, lots à attribuer, saisons finies à clore, tournois bloqués…
- **Revenus de la saison** : sponsors encaissés, commerçants actifs, parcours vendus, achats dans le jeu, total.
- L'activité du jeu : joueurs actifs, duels par jour.

## 3. Sponsors

![Sponsors](captures/commercial/08-sponsors.png)

Le suivi va de la prospection à l'encaissement. Les sponsors règlent **par virement**.

| Statut | Quand | Action |
| --- | --- | --- |
| Prospect | Premier contact | **Marquer signé** quand le contrat est signé |
| Signé | Contrat signé | **Marquer payé** à la réception du virement |
| Payé | Encaissé | — |

![Nouveau sponsor](captures/commercial/08b-nouveau-sponsor.png)

**Nouveau sponsor** :

- nom, secteur, contact ;
- formule : Bronze, Argent ou Or ;
- montant en FCFA et saison ;
- thème sponsorisé ;
- logo : PNG ou WebP, 50 Ko au plus. Il s'affiche sur l'accueil du jeu (« Saison offerte par ») et sur le classement des villes quand ce sponsor est celui de la saison en cours.

## 4. Saisons

![Saisons](captures/commercial/05-saisons.png)

Une saison a un nom, des dates, un événement d'appui (ou « Saison de contenu ») et un sponsor principal. Deux saisons ne se chevauchent pas.

- **Nouvelle saison** : créée en brouillon.
- **Programmer** : la saison est annoncée dans le jeu.
- **Activer** et **Clore** reviennent à l'administrateur, comme toute modification de la saison active. La clôture fige le classement, qui sert à attribuer les lots.

## 5. Tournois

![Tournois](captures/commercial/06-tournois.png)

Un tournoi est une épreuve **gratuite** à heure fixe, avec un sponsor et éventuellement un lot. Les joueurs s'inscrivent dans le jeu, avec un numéro vérifié.

- **Nouveau tournoi** : nom, saison, sponsor, début et fin (heure de Cotonou), lot.
- Un tournoi **programmé** se modifie, et se supprime tant que personne n'y est inscrit.
- Le tournoi **s'ouvre et se clôt seul** à l'heure dite. Le lancer plus tôt ou le clore à la main revient à l'administrateur.
- Tant que l'avis juridique n'est pas reçu, un tournoi doté d'un lot reste bloqué : l'interrupteur est dans les Réglages de l'administrateur.

## 6. Rapports sponsors

![Rapport d'un sponsor](captures/commercial/04-rapports-sponsors.png)

Le bilan d'audience à remettre au sponsor en fin de saison.

1. Choisir le sponsor (seuls les sponsors signés figurent dans la liste).
2. Le bilan donne :
   - les joueurs à qui le logo a été servi et le nombre d'affichages du logo ;
   - les parties jouées sur le thème sponsorisé et les défis relevés ;
   - les lots offerts ;
   - les tournois associés, avec inscrits et joueurs ayant joué.
3. **Copier le bilan** pour un courriel, ou **Télécharger la version imprimable** (Imprimer, puis « Enregistrer au format PDF »).

Tant que la saison est ouverte, le bilan est **provisoire**. Il est **figé** à la clôture de la saison : c'est cette version qu'on remet au sponsor.

## 7. Commerçants et QR

![Commerçants et QR](captures/commercial/09-commercants-qr.png)

Les commerces partenaires affichent un QR code. Le joueur le scanne et voit les coupons du commerce.

1. **Nouveau commerce** : nom, ville, formule (QR partenaire ou QR vedette), prix de la formule en FCFA, code du QR (par exemple OUI-003). Le commerce est « En attente ».
2. Une fois la formule réglée (hors du jeu) : **Activer**. Le QR répond dès lors.
3. **QR code** : afficher le code et l'imprimer pour le commerce.
4. **Remplacer le QR** si l'affiche est compromise : l'ancienne cesse de marcher, il faut réimprimer et porter le nouveau QR.

Les colonnes **Scans** et **Coupons** montrent l'activité de chaque commerce. Un commerce sans scan ni coupon peut être supprimé.

## 8. Coupons

![Coupons](captures/commercial/10-coupons.png)

Un coupon est une remise chez un commerçant partenaire.

- **Nouveau coupon** : commerce, code, remise, plafond d'utilisation, date d'expiration.
- Statuts : Actif, Épuisé (plafond atteint), Suspendu, Expiré.
- **Suspendre** et **Réactiver** à tout moment, sauf un coupon expiré.
- **Utilisations** : date, code de contrôle et joueur de chaque utilisation. Si un commerçant doute d'un code de contrôle présenté par un joueur, on le retrouve ici.
- Un coupon jamais utilisé peut être supprimé.

Côté joueur, un coupon ne sert qu'une fois par numéro. Le joueur doit avoir un numéro vérifié et avoir scanné le QR du commerce dans les quinze minutes.

## 9. Lots

![Lots](captures/commercial/11-lots.png)

Les lots sont **offerts par les sponsors** (ou par Duel Bénin). Chacun a une condition : rang dans la saison, tournoi, défi.

| Statut | Action |
| --- | --- |
| À attribuer | **Attribuer au 1er** |
| Attribué | **Contacter le gagnant**, puis **Marquer remis** |
| Remis | — |

- **Attribuer au 1er** donne le lot au joueur le mieux placé du classement figé, actif, au téléphone vérifié, et dont le numéro n'a encore rien gagné cette saison. Un lot de saison s'attribue après la clôture de la saison ; un lot de tournoi, après la fin du tournoi.
- **Contacter le gagnant** affiche son pseudo et son numéro. Ce numéro ne sert qu'à remettre le lot, et la consultation est écrite au Journal.
- Reprendre un lot à son gagnant (« Retirer l'attribution ») revient à l'administrateur.

## 10. Notifications

![Campagnes de notifications](captures/commercial/07-notifications.png)

![Nouvelle campagne](captures/commercial/07b-nouvelle-campagne.png)

1. **Nouvelle campagne** : titre, message, cible, canal, langue des destinataires, date d'envoi.
   - Cibles : tous les joueurs, inactifs depuis 7 jours, une ville, la diaspora, acheteurs de parcours.
   - Canaux : **SMS** (le SMS porte le message suivi du lien d'arrêt ; le titre reste dans l'administration) ou **notification push** (titre et message). WhatsApp n'est pas encore branché.
2. **Programmer** : la campagne partira seule à la date d'envoi. La confirmation indique combien de joueurs elle joindrait.
3. **Envoyer maintenant** (sur une campagne programmée) : elle part tout de suite. **Un envoi ne se rappelle pas.**

Seuls les joueurs qui ont donné leur accord sont joints, dans la limite de notifications par joueur et par jour et du budget de SMS du jour. Une cible vide n'envoie rien.

## 11. Parcours

![Parcours](captures/commercial/12-parcours.png)

Le catalogue des parcours (sur place, à distance), leurs prix, ventes et la part reversée aux créateurs locaux. Actions : **Nouveau parcours**, **QR codes** des étapes, **Publier**, **Dépublier**.

Les parcours payants **n'ouvrent pas au lancement** (lot 6) : dans le jeu, l'onglet affiche « Bientôt disponible. ». Ils peuvent se préparer ici.

## 12. Paiements (lecture)

![Paiements](captures/commercial/13-paiements.png)

Le commercial voit les transactions (date, payeur, objet, montant, moyen, référence, statut) pour suivre les ventes. Il ne peut ni vérifier, ni proposer un remboursement, ni rembourser : c'est le travail du support et de l'administrateur.

## Rappels

- Chaque action est écrite dans le Journal, avec le nom du membre.
- Les montants s'expriment en FCFA (XOF).
- Les données des captures sont fictives : les sponsors et les commerces cités n'existent pas.
