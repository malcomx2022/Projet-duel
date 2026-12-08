# Contexte du projet Duel Bénin

Référence de travail condensée, à jour au 18 novembre 2026. Les deux PDF de ce dossier contiennent le détail ; les documents vivants sont liés dans `docs/README.md`.

## Le projet en bref

- **Produit** : PWA de quiz en duel de 60 secondes (7 questions, 8 secondes chacune), jouable par lien WhatsApp, sans installation.
- **Modèle en quatre étages** : duels gratuits, sponsors et commerçants, parcours payants, marque blanche et éditions pays.
- **Publics** : joueurs au Bénin, visiteurs, diaspora (régionale, lointaine, afro-descendants).
- **Lancement visé** : lundi 28 décembre 2026, avant les Vodun Days (2 au 9 janvier 2027, Ouidah).

## Décisions prises

| Date | Décision |
| --- | --- |
| 17 nov. 2026 | Nom retenu : Duel Bénin. Éditions pays en déclinaison (Duel Togo, Duel Nigeria). |
| 17 nov. 2026 | Multilingue intégré au code dès le MVP ; seul le français livré au lancement. |
| 17 nov. 2026 | Aucune mise d'argent entre joueurs ; lots offerts par les sponsors. |
| 18 nov. 2026 | Administration en 27 modules, 4 rôles ; API pilotées depuis l'administration. |
| 18 nov. 2026 | MVP limité au jeu et à l'administration de base (lots 1 à 4). |
| 19 nov. 2026 | Lot 1 terminé et fusionné dans `main`. Plan du lot 2 validé (`docs/plans/lot-2.md`). |
| 19 nov. 2026 | Points de ville : chaque joueur crédite sa ville de son score divisé par 10 à chaque duel, victoire ou défaite. |
| 19 nov. 2026 | Égalité : question décisive en duel direct seulement ; sinon le résultat est « Égalité ». |
| 19 nov. 2026 | Trois signalements ouverts repassent la question au statut « À valider ». |
| 19 nov. 2026 | Le joueur change de ville et de langue par `PATCH /me`. |
| 19 nov. 2026 | Jamais d'adversaire simulé : l'équipe enregistre des parties avant le lancement, avec des comptes marqués et exclus des classements. |
| 19 nov. 2026 | Commande `questions:import` : crée les questions « À valider » depuis `contenu/questions/`, sans jamais publier. L'import en lot de l'administration reste au lot 8. |
| 19 nov. 2026 | La série de jours n'avance que par le défi du jour. L'onglet Parcours reste « Bientôt disponible » jusqu'au lot 6. |
| 29 nov. 2026 | Plan du lot 7 validé (`docs/plans/lot-7.md`). API partenaires : les clés ne servent qu'aux partenaires, cinq portées ; `GET /partner/questions` construit mais désactivé par défaut ; un webhook déclaré par un partenaire naît désactivé ; le bilan sponsor par API attend le lot 8 ; aucune donnée de joueur dans un webhook. |
| 30 nov. 2026 | Plan du lot 8 validé (`docs/plans/lot-8.md`). Animation : import en lot en brouillons seulement ; table `merchants` pour les commerçants, réglés hors du jeu ; coupon à un usage par numéro vérifié ; tournoi gratuit en épreuve commune, sans tirage au sort, aucun tournoi doté ouvert avant l'avis juridique ; campagnes par SMS avec accord du joueur ; bilan sponsor fait des seules mesures enregistrées. |
| 1er déc. 2026 | Nom de domaine acheté : duelbenin.com. Le .bj est écarté pour le lancement (nom géographique soumis à l'avis du registre, pièces de l'entité exigées). Comptes sociaux à créer sous @duelbenin, Facebook d'abord. |
| 1er déc. 2026 | Le lot 8 entier entre au lancement du 28 décembre : emplacement du sponsor dans le jeu, bilans sponsors, QR et coupons des commerçants, tournois gratuits, notifications, import en lot. Aucun tournoi doté avant l'avis juridique, comme prévu au plan du lot 8. Revient sur le garde-fou de `CLAUDE.md` qui l'excluait du MVP ; les supports commerciaux de `marketing/` reposent sur cette décision. |
| 1er déc. 2026 | Décisions sur les lots 6 et 7. `GET /partner/questions` et la portée `questions:read` retirés, à refaire avec les packs de marque blanche ; `duel.completed` sans villes (`id`, `mode`, scores, issue) ; parcours de Ouidah repoussé à février, après le choix du valideur culturel, documents attendus dans `contenu/sources/ouidah/` ; `trails` et `purchases` fermés au lancement du 28 décembre, ouverts en février ; `SESSION_ENCRYPT=true` en recette et en production ; notice de vérification des signatures au premier partenaire. |
| 29 nov. 2026 | Plan du lot 6 validé (`docs/plans/lot-6.md`). Parcours : prix encaissé en XOF, l'euro n'est qu'affiché ; bénéficiaire d'un cadeau désigné par son numéro vérifié ; seuls l'autoguidé et les deux parcours à distance se vendent ; part du créateur figée à la vente, reversement manuel. |

## Questions ouvertes

- Avis juridique sur le règlement des lots et prise de contact avec la LNB (précédent : Kabou Kabou, quiz sur WhatsApp autorisé en 2023).
- Compte marchand FedaPay ou KKiaPay à ouvrir (vérification d'une à trois semaines).
- Identité du valideur culturel.
- Entité juridique qui exploite et facture le jeu.
- Comptes sociaux @duelbenin (Facebook, TikTok, Instagram, WhatsApp Business) à créer.
- Dates 2027 des événements hors Vodun Days, à confirmer à l'annonce officielle.

## Règles du duel

- 7 questions tirées dans au moins 4 thèmes ; 2 faciles, 3 moyennes, 2 difficiles.
- Bonne réponse : 100 points, plus un bonus de rapidité de 0 à 50 points.
- Égalité : question décisive.
- Classement de type Elo, remis à zéro par saison ; chaque duel rapporte des points à la ville du joueur.
- Duel direct si un adversaire est trouvé en 10 secondes, sinon duel différé contre une partie enregistrée.
- Défi du jour : 5 questions identiques pour tous.

Ces valeurs vivent dans la table `settings` et se modifient depuis le module Réglages.

## Anti-triche

- La bonne réponse ne quitte pas le serveur avant la réponse du joueur.
- Temps mesuré par le serveur ; réponse en moins de 400 ms ignorée pour le bonus.
- Limite de duels par appareil et par heure.
- Lot retiré seulement avec un téléphone vérifié, un compte gagnant par numéro.
- Détection des paires de comptes qui s'affrontent en boucle (`cheat_flags`).

## Rôles

| Rôle | Accès |
| --- | --- |
| Administrateur | Tout |
| Valideur culturel | Tableau de bord, Questions, Import en lot, Traductions, Signalements |
| Commercial | Tableau de bord, Rapports sponsors, Saisons, Tournois, Notifications, Sponsors, Commerçants, Coupons, Lots, Parcours, Paiements (lecture) |
| Support | Joueurs, Duels, Signalements, Paiements (vérifier, proposer un remboursement) |

L'auteur d'une question ne peut pas la valider. Remboursement et révocation de clé : Administrateur seulement. Double authentification pour toute l'équipe.

## Modules d'administration

| Groupe | Modules |
| --- | --- |
| Pilotage | Tableau de bord, Rapports sponsors, Journal |
| Contenu | Questions, Import en lot, Traductions, Saisons, Tournois, Signalements |
| Communauté | Joueurs, Duels et anti-triche, Ligues, Notifications |
| Revenus | Sponsors, Commerçants et QR, Coupons, Lots, Parcours, Paiements |
| Technique | Clés d'API, Points d'accès, Webhooks, Intégrations, Journal des appels, État du système, Équipe et rôles, Réglages |

Statuts de référence (voir `demo/admin/index.html`) :

- Question : Brouillon, À valider, Publiée, Retirée.
- Saison : Brouillon, Programmée, Active, Terminée.
- Sponsor : Prospect, Signé, Payé.
- Lot : À attribuer, Attribué, Remis.
- Paiement : En attente, Réussi, Échoué, Remboursé.
- Joueur et membre d'équipe : Actif, Suspendu (et Invité pour l'équipe).

## Modèle de données

Tables de jeu : `players`, `questions`, `question_translations`, `question_reports`, `question_imports`, `duels`, `duel_answers`, `seasons`, `tournaments`, `tournament_entries`, `city_scores`, `cheat_flags`, `cards`, `player_cards`.

Tables de revenus : `sponsors`, `sponsor_reports`, `partners` (commerçants), `coupons`, `coupon_redemptions`, `rewards` (lots), `trails`, `trail_steps`, `trail_purchases`, `creators`, `payments`.

Tables techniques : `api_keys`, `api_endpoint_settings`, `webhooks`, `webhook_deliveries`, `integrations`, `api_request_logs`, `admin_users`, `audit_logs`, `settings`, `notification_campaigns`.

Points d'attention :

- `questions` : thème, événement, difficulté, source, statut, valideur, période de validité, pays.
- `api_keys` : préfixe et empreinte SHA-256, jamais la clé en clair.
- `trail_purchases` : acheteur et bénéficiaire distincts (parcours offert depuis la diaspora) ; un joueur ne possède un parcours qu'une fois (index unique partiel).
- `trail_steps` : le code QR et la réponse sont des secrets, jamais envoyés au client ni écrits en clair au journal.
- `payments` : montant entier, devise, référence de l'agrégateur, clé d'idempotence.
- Suppression logique sur les données de jeu ; `api_request_logs` et `webhook_deliveries` purgés après 90 jours.

## API

Trois clients : le jeu (jeton Sanctum), l'administration (session et double authentification), les partenaires (clé d'API avec portées : `leaderboards:read`, `reports:read`, `trails:read`, `webhooks:manage`).

### Jeu

| Méthode | Chemin | Livraison |
| --- | --- | --- |
| POST | /players | MVP |
| POST | /players/verify-phone | MVP |
| POST | /players/verify-phone/confirm | MVP |
| GET | /me | MVP |
| PATCH | /me | MVP |
| POST | /duels | MVP |
| GET | /duels/{id}/question | MVP |
| POST | /duels/{id}/answers | MVP |
| GET | /duels/{id} | MVP |
| GET | /daily-challenge | MVP |
| GET | /leaderboards/cities | MVP |
| GET | /leaderboards/players | MVP |
| GET | /cards | MVP |
| POST | /question-reports | MVP |
| POST | /payments | Lot 5 |
| GET | /payments/{id} | Lot 5 |
| GET | /trails | Lot 6 |
| GET | /trails/{id} | Lot 6 |
| POST | /trails/{id}/purchases | Lot 6 |
| POST | /trail-purchases/{id}/steps/{n}/complete | Lot 6 |
| POST | /qr/{code}/scan | Lot 8 |
| POST | /coupons/{code}/redeem | Lot 8 |
| GET | /tournaments | Lot 8 |

### Entrant et partenaires

| Méthode | Chemin | Livraison |
| --- | --- | --- |
| POST | /webhooks/payments/{provider} | Lot 5 |
| GET | /partner/leaderboards/cities | Lot 7 |
| GET | /partner/reports/sponsors/{id} | Lot 7 |
| GET | /partner/trails | Lot 7 |
| POST | /partner/webhooks | Lot 7 |

Tous les chemins sont préfixés par `/api/v1`. Codes d'erreur stables : `unauthenticated`, `forbidden`, `not_found`, `validation_failed`, `rate_limited`, `endpoint_disabled`, `conflict`, `maintenance` (503 : jeu fermé par le réglage de maintenance, ou banque de questions insuffisante).

Webhooks sortants : `duel.completed`, `season.closed`, `payment.succeeded`, `payment.refunded`, `trail.purchased`, `trail.completed`, `reward.assigned`, `question.published`. Signature HMAC-SHA256 dans `X-DuelBenin-Signature`, cinq tentatives sur 24 heures.

## Lots de développement

| Lot | Contenu | Échéance |
| --- | --- | --- |
| 1. Socle | Dépôt, schéma, authentification, rôles, journal d'audit, CI | 23 novembre 2026 |
| 2. Jeu | Duels, score, classement, défi du jour, cartes | 7 décembre 2026 |
| 3. Administration de base | Questions, saisons, joueurs, duels, signalements, sponsors, lots, réglages, tableau de bord | 14 décembre 2026 |
| 4. Mise en production | Anti-triche, SMS, mesure, sauvegardes, test de charge | 21 décembre 2026 |
| 5. Paiements | Agrégateur, webhooks entrants, remboursements | Dès validation du compte marchand |
| 6. Parcours | Catalogue, étapes, achats et cadeaux, créateurs | Février 2027 |
| 7. API partenaires | Clés, points d'accès, webhooks sortants, journal des appels | Mars 2027 |
| 8. Animation | Tournois, notifications, coupons, import en lot, rapports sponsors | Avril 2027 |

Si le lot 3 a plus de trois jours de retard au 10 décembre, Sponsors et Lots se gèrent dans un tableur jusqu'en janvier.

## Contraintes de terrain

- Première page sous 200 Ko, images en WebP, aucune vidéo.
- Repli du WebSocket vers des requêtes courtes ; reprise d'un duel interrompu pendant 2 minutes.
- Une transaction mobile money peut expirer si le client tarde : webhooks idempotents, vérification du statut auprès de l'agrégateur avant de livrer l'achat.
- Test de charge avant lancement : 500 duels simultanés sur le VPS.

## Saisons 2027

Vodun (28 déc. au 17 janv., confirmée), Royaumes (février et mars), Langues et proverbes (avril), Littoral (mai), Masques (mi-juillet à début août), Nord et Gaani (août), Rentrée (septembre et octobre), Musique et diaspora (novembre et décembre). Hors Vodun, les dates suivent les éditions passées et restent à confirmer.
