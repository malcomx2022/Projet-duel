# Revue des écrans, module par module

Faite le 12 décembre 2026 sur la branche `lot-4/correctifs-revue` (`459065b`), en lisant le code de chaque écran face à sa démo (`demo/jeu/index.html`, `demo/admin/index.html`). Elle complète `docs/revue-fonctionnelle.md` (9 décembre), qui suit les parcours de bout en bout : ici, on regarde chaque écran.

Ne sont pas répétés : les écarts déjà acceptés dans `docs/plans/lot-2.md` (jeu) et `lot-3.md` à `lot-8.md` (administration), tous revérifiés et toujours conformes au code, ni les constats de la revue fonctionnelle (§ 3 ci-dessous pour leur état).

Repères : **[vérifié]** relu dans le code le 12 décembre pour ce document ; **[relu]** constaté par une relecture, avec `fichier:ligne`, sans seconde lecture ; **[supposé]** déduit, pas constaté.

## Bilan

- **Aucun défaut bloquant.** Huit constats à corriger (trois dans le jeu, cinq dans l'administration dont deux sur le journal), soit sept correctifs, **faits le 12 décembre** (§ 4) ; le reste est mineur.
- **Droits conformes dans les 27 modules** [relu] : chaque action est gardée par sa Policy, et Filament revérifie la visibilité au moment de l'appel ; aucune action visible puis refusée, ni l'inverse.
- **Jeu** : toutes les clés de traduction existent, en français et en anglais ; aucune couleur, police ou icône hors charte ; aucun emoji ; la bonne réponse ne part jamais avant la réponse du joueur ; montants entiers ; chaque champ lu correspond à `openapi.yaml` [relu].
- **Tests après les correctifs** [vérifiés, 12 décembre] : Pest 1 599 tests passent, Pint passe, la construction de la PWA (vérification des types comprise) passe ; 101 tests Playwright sur 105 passent. Les 4 autres (parcours) échouent pour une raison de poste : le port 5173 était pris par le serveur Vite d'un autre projet, les tests ont tourné sur 5174, et le faux serveur des tests écrit l'adresse de paiement en dur sur 5173 (`e2e/mock.ts:186`). Un premier lancement avant les correctifs était tombé sur cet autre serveur : il ne prouvait rien.

## 1. Le jeu (PWA)

| Écran | Constat | Gravité | Preuve |
| --- | --- | --- | --- |
| Coquille | Changer d'écran ne remet pas la page en haut : la zone qui défile est `<main>`, et rien ne la remonte (la démo le fait à chaque changement). Ligues ouvert depuis un accueil défilé s'affiche décalé. Un `scrollBehavior` du routeur ne suffirait pas : il remonte la fenêtre, pas `<main>` | **À corriger** | [vérifié] `App.vue:57`, `router.ts:28` ; démo l. 380 |
| | Le lien du logo fait environ 28 px de haut, sous les 44 px visés ailleurs | Mineur | [relu] `App.vue:41-44` |
| Arrivée | L'erreur sur la ville n'est pas reliée au champ (`aria-describedby`, `aria-invalid`) | Mineur | [relu] `Arrivee.vue:71,76` |
| Accueil | Profil en mémoire et rechargement en échec : l'erreur s'affiche dans « Ma ville », sans « Réessayer » | Mineur | [relu] `Accueil.vue:74,145` |
| | Pendant le chargement du défi du jour, rien ne tient sa place | Mineur | [relu] `Accueil.vue:111-129` |
| | Tests : les états « défi fait » et « reprends-le » ne sont pas couverts (le faux serveur répond toujours `played: false`) | Mineur | [relu] `e2e/mock.ts:229` |
| Tournoi (accueil) | En cours : libellé de 11 px maïs sur rouge, contraste 2,64:1 (seuil 4,5:1). Combinaison absente de la démo. Sans effet tant que `features.tournaments` est coupé | **À corriger** | [vérifié] `TournoiAccueil.vue:128,136` |
| Duel | La bonne réponse n'est signalée que par la couleur : après une erreur, un lecteur d'écran dit « Mauvaise réponse » sans dire laquelle était juste | **À corriger** | [vérifié] `Duel.vue:231-237,325-336` |
| | Hors connexion pendant la recherche ou l'attente, l'erreur réseau est ignorée : « Recherche… » tourne sans message (le cas `maintenance` est corrigé depuis le 9 décembre) | Mineur | [relu] `Duel.vue:105-121,258-265` |
| | Après la correction, tous les losanges passent en kaolin ; la démo garde le maïs sur les réponses ni justes ni choisies. Écart non listé | Mineur | [relu] `Duel.vue:334` ; démo l. 289 |
| | Contrastes repris tels quels de la démo : étiquette rouge sur kaolin en 11 px (4,1:1), « Bonne réponse » feuille sur indigo (3,6:1), « Mauvaise réponse » rouge sur indigo (3,1:1). Question de charte, pas de code | Mineur | [relu] `Duel.vue:317,340` ; démo l. 302, 307 |
| Résultat | Rien à signaler | — | `DuelResult.vue` |
| Ligues | Rien à signaler (onglets au clavier, chargement, erreur) | — | `Ligues.vue:59-108` |
| Parcours | Devise écrite dans le code (« FCFA », « € ») et format figé : déjà au § 4.4 de la revue fonctionnelle, toujours vrai | Connu | [relu] `trails.ts:76-80` |
| Étapes d'un parcours | Parcours coupés : l'écran ne lit pas `features`, il montre le message brut du 503 et un « Réessayer » qui ne peut pas aboutir. On n'y arrive que par une adresse directe | Mineur | [vérifié] `ParcoursEtapes.vue:26-37` |
| Carnet | Rien à signaler | — | |
| Téléphone | « Changer de numéro » fait disparaître le bouton qui avait le focus, sans le replacer | Mineur | [relu] `Telephone.vue:65-69,143` |
| Paiement | Une région `aria-live` contient des `role=status` et `role=alert` : annonces peut-être doublées. Tests partiels (remboursé, non livré, attente dépassée non couverts) | Mineur | [supposé] `Paiement.vue:49,51,55` |
| Commerce (QR) | Rien à signaler | — | |
| Stop | Rien à signaler | — | |
| Règlement, données | « Supprimer mon compte » est remplacé par la question de confirmation et le focus est perdu | Mineur | [relu] `Legal.vue:106-115` |

## 2. L'administration

### 2.1 Pilotage

| Module | Constat | Gravité | Preuve |
| --- | --- | --- | --- |
| Tableau de bord | Les compteurs « À traiter » sont tous jaunes ; la démo colore par statut (duels suspects et intégrations en erreur en rouge, sponsors signés en bleu) | Mineur | [relu] `Widgets/TodoStats.php:50` ; démo l. 103 |
| Rapports sponsors | Le bilan provisoire est recalculé au moins trois fois par affichage (texte, « Copier », visibilité de « Télécharger ») | Mineur | [relu] `Pages/ViewSponsorReports.php:92-101,138-143` |
| Journal | Les actions des campagnes (`notification_campaign.scheduled`, `.sent`, et celles du modèle) n'ont pas de libellé : la colonne Action montre le code anglais | **À corriger** | [vérifié] aucune clé `notification_campaign` dans `lang/fr/admin.php` ; repli sur le code `AuditLogResource.php:56-58` ; écritures `Services/Notifications.php:72,117` |
| | Le détail montre en anglais les champs écrits par les services : `decision`, `recipients`, `open_reports`, `elo_a`, `rule`, et d'autres (`players`, `cards`, `state`, `import`…) ; valeurs `dismissed`, `retired`, `loop`, `fast_answers` idem. Contredit la correction « journal en français » du 8 décembre | **À corriger** | [vérifié] repli sur la clé `Models/AuditLog.php:61` ; liste [relu] dans `QuestionReports.php`, `AntiCheat.php`, `Seasons.php`, `Tournaments.php`, `Players.php` |

### 2.2 Contenu

| Module | Constat | Gravité | Preuve |
| --- | --- | --- | --- |
| Questions | Le formulaire accepte deux réponses identiques, que les deux imports refusent. Même trou dans Traductions | **À corriger** | [vérifié] `QuestionResource.php:101-108` (aucune règle `distinct`) ; refus à l'import `QuestionImporter.php:216`, `QuestionBatchImporter.php:100` ; [relu] `ManageTranslations.php:112-116` |
| Import en lot | Rien de nouveau | — | |
| Traductions | Si un autre membre a ajouté la traduction entre-temps, `abort(409)` affiche une page d'erreur au lieu d'un message | Mineur | [relu] `ManageTranslations.php:121` |
| Saisons | « Activer » à la main ne regarde pas les dates : une saison échue, ou qui commence dans un mois, devient active et crédite les villes | Mineur | [relu] `Services/Seasons.php:53-64` |
| Tournois | La saison se choisit parmi toutes, closes comprises, et le début n'est contrôlé ni dans le futur ni dans les dates de la saison | Mineur | [relu] `TournamentResource.php:87-96` |
| | Une requête par ligne pour décider de « Supprimer » (`entries()->exists()`), alors que le nombre d'inscrits est déjà chargé | Mineur | [relu] `Policies/TournamentPolicy.php:48` |
| Signalements | Jusqu'à deux requêtes par ligne pour les actions, alors que les signalements sont déjà chargés | Mineur | [relu] `Policies/QuestionPolicy.php:59,64-67` |

### 2.3 Communauté

| Module | Constat | Gravité | Preuve |
| --- | --- | --- | --- |
| Joueurs | Rien de nouveau | — | |
| Duels et anti-triche | Les recherches abandonnées (`searching` → `cancelled`, sans date de fin ni adversaire) entrent dans la liste comme « Annulé ». Triées sur `finished_at` décroissant, PostgreSQL les place en tête : elles recouvrent les vrais duels et se mêlent aux duels annulés après une alerte | **À corriger** | [vérifié] `DuelResource.php:73,108`, `Services/Matchmaker.php:113` ; ordre réel non observé sur une base |
| | Une requête par ligne et par action pour le droit « trancher », alors que les alertes sont déjà chargées | Mineur | [relu] `Policies/DuelPolicy.php:19` |
| Ligues | Rien à signaler | — | |
| Notifications | Une date d'envoi passée est acceptée, et la confirmation de « Programmer » dit qu'elle « partira seule à la date d'envoi » alors qu'elle part à la minute suivante | Mineur | [relu] `NotificationCampaignResource.php:113-117`, `lang/fr/admin.php:891` |
| | Une campagne « Programmée » reste modifiable (cible, canal, message) sans repasser en brouillon : ce qui part n'est plus ce qui a été confirmé | Mineur | [relu] `Policies/NotificationCampaignPolicy.php:29-32` |

### 2.4 Revenus

| Module | Constat | Gravité | Preuve |
| --- | --- | --- | --- |
| Sponsors | Montant toujours affiché en « FCFA », sans lire la devise (accepté au lot 3 ; la revue du 8 décembre disait « devise lue », vrai pour Paiements seulement) | Mineur | [relu] `SponsorResource.php:145-148` |
| Commerçants et QR | Prix de la formule sans plafond alors que la colonne est un `integer` : une très grande valeur passe le formulaire puis échoue en base | Mineur | [relu] `MerchantResource.php:93-98` |
| Coupons | Un coupon épuisé s'affiche « Actif » : son état ne regarde que l'expiration et le statut, alors que le scan le refuse | **À corriger** | [vérifié] `Models/Coupon.php:33-36`, `CouponResource.php:127-136` ; refus [relu] `Services/Coupons.php:129` |
| | Le plafond peut être baissé sous le nombre d'utilisations déjà faites, sans avertissement | Mineur | [relu] `CouponResource.php:88-93` |
| | ~~Fuseau horaire écrit en dur dans « Utilisations »~~ : corrigé le 12 décembre avec le correctif 4 | — | `CouponResource.php` |
| Lots | Rien de nouveau (le numéro du gagnant reste invisible : point 6 de la revue fonctionnelle) | — | |
| Parcours | Prix XOF et EUR sans plafond, même risque que les commerçants | Mineur | [relu] `TrailResource.php:152-161` |
| Paiements | Rien à signaler | — | |

### 2.5 Technique

| Module | Constat | Gravité | Preuve |
| --- | --- | --- | --- |
| Clés d'API | La colonne « Portée » montre les codes anglais (`leaderboards:read`…), alors que le formulaire montre leur libellé français | Mineur | [vérifié] `ApiKeyResource.php:117-121` |
| Points d'accès | Rien à signaler | — | |
| Webhooks | Rien à signaler (secret montré une seule fois, adresse HTTPS publique imposée) | — | |
| Intégrations | SMS et courriel passent « Production » dès qu'un service est configuré, même avec un compte bac à sable. Tests partiels (FedaPay, PostHog, stockage, courriel non couverts) | Mineur | [relu] `Services/Integrations.php:70` |
| Journal des appels | Le code 503 s'affiche en rouge ; la démo le met en gris (point d'accès coupé, pas une panne) | Mineur | [vérifié] `ApiRequestLogResource.php:71-75` ; démo l. 103 |
| | Fuseau horaire écrit en dur | Mineur | [relu] `ApiRequestLogResource.php:52` |
| État du système | Rien à signaler | — | |
| Équipe et rôles | Rien à signaler | — | |
| Réglages | L'anglais se recoche sans avertissement, alors que le correctif 3 du 9 décembre ne l'a retiré qu'en base : on peut recréer le joueur anglophone sans question | Mineur | [vérifié] `ManageSettings.php:98-102` |
| | Aucun contrôle croisé entre le temps minimum de réponse et la durée d'une question : un minimum trop haut ferait passer toute réponse pour de la triche | Mineur | [relu] `ManageSettings.php:82,90` |

## 3. Constats du 9 décembre

Aucun n'a été corrigé depuis, hors les points 1 à 4 de la branche. Revérifiés le 12 décembre [relu], toujours ouverts : l'administrateur peut valider une question ; pas de période de validité dans le formulaire ; republier ne referme pas les signalements ; une saison échue ne se clôt pas ; le compteur Traductions ne baissera pas ; une campagne push se programme sans clés VAPID ; le numéro du gagnant d'un lot est introuvable ; `reward.assigned` part à tous les webhooks ; sponsor de saison servi quel que soit son statut ; un seul bilan par sponsor ; un commerçant ne repasse jamais inactif ; « Tester » le stockage vise le disque public ; la file `campaigns` n'est pas mesurée ; pas de « mot de passe oublié ».

Erreur de la revue fonctionnelle, corrigée dans le même envoi : le Carnet ne porte ni la ville, ni les notifications, ni la suppression du compte. La ville et les notifications sont sur l'accueil (`Accueil.vue:133-166`), la suppression sur `#/donnees` (`Legal.vue:102-116`).

## 4. Correctifs

Les sept correctifs « À corriger » sont faits le 12 décembre sur la même branche, chacun avec son test. Non commités.

| N° | Correctif | Où | Test |
| --- | --- | --- | --- |
| 1 | Journal : libellés des actions (campagnes, parcours, créateurs, achats) et des champs et valeurs écrits par les services ; état, règle, décision et service traduits | `lang/fr/admin.php`, `Models/AuditLog.php` | `AuditLabelsTest` : chaque action et chaque champ écrits au journal doivent avoir un libellé |
| 2 | Questions et traductions : deux réponses identiques refusées, sans compter la casse ni les espaces, comme les imports | `QuestionResource::distinctAnswer`, `ManageTranslations.php` | `QuestionAdminTest`, `ContentTechAdminTest` |
| 3 | Duels : seuls les duels joués (avec une date de fin) sont listés ; les recherches abandonnées n'y entrent plus | `DuelResource.php` | `DuelAdminTest` |
| 4 | Coupons : état « Épuisé » et filtre du même nom ; « Suspendre » reste possible ; fuseau de « Utilisations » lu dans `config('duel.timezone')` | `Models/Coupon.php`, `CouponResource.php` | `CouponTest` |
| 5 | Jeu : `<main>` remonte en haut à chaque changement d'écran | `App.vue` | `jeu.spec.ts` |
| 6 | Duel : après une erreur ou un temps écoulé, « La bonne réponse était : … » est écrit pour les lecteurs d'écran | `Duel.vue`, `fr.json`, `en.json` | `jeu.spec.ts` |
| 7 | Tournoi en cours : libellé en kaolin sur rouge | `TournoiAccueil.vue` | — (classe seule) |

Les mineurs se traitent au fil de l'eau ; aucun ne gêne le lancement.

## 5. Ce qui n'a pas été vérifié

- Le rendu réel : aucun écran n'a été ouvert dans un navigateur. La pile de recette locale tourne sur une image du 5 décembre, plus ancienne que le code revu ; elle n'a pas servi.
- Les tests Pest : non lancés. La couverture de l'administration est jugée sur le contenu des fichiers de test.
- Les contrastes avec transparence (`kaolin/60`…) sont estimés ; ce qu'annonce vraiment un lecteur d'écran n'est pas écouté.
- Le coût réel des requêtes en trop sur les listes : non mesuré.
