# Plan du lot 8 : Animation

Statut : **validé le 30 novembre 2026**, avec ses trente-trois recommandations. Écrit le 30 novembre 2026, à partir de `docs/contexte-projet.md`, des prompts 11.4 à 11.6 de `docs/prompts.md`, de `demo/admin/index.html` (modules « Rapports sponsors », « Import en lot », « Tournois », « Notifications », « Commerçants et QR », « Coupons » : données lignes 154 à 158 et 216 à 229, définitions lignes 263 à 295, vues et gestes lignes 361 à 366, 419 à 448, 477 à 482 et 509 à 515), de `demo/jeu/index.html`, des comptes rendus de `docs/plans/lot-6.md` et `docs/plans/lot-7.md`, et du code des lots 1 à 7. Les deux PDF de `docs/` n'ont pas pu être lus (constat 4).

À la fin du lot 8, l'équipe colle des questions en lot et les retrouve en brouillon avec un rapport d'erreurs gardé ; elle inscrit des commerçants, imprime leur QR et crée leurs coupons, qu'un joueur utilise une seule fois sur place ; elle programme un tournoi gratuit à heure fixe, dont le classement final désigne le gagnant du lot offert ; elle envoie des campagnes de notifications plafonnées, dont un joueur peut se désabonner ; elle remet à chaque sponsor un bilan fait de chiffres mesurés, figé à la clôture de la saison, en PDF et par l'API des partenaires.

Le lot part de `lot-7/relecture` et reste sur ses branches `lot-8/*`, non fusionnées dans `main` avant le lancement du 28 décembre, sauf demande contraire.

## Ce que le lot attend de Gislain

Rien ne bloque le début du développement : l'import en lot, les commerçants et les coupons se font sans rien attendre. Six décisions engagent le projet et sont à trancher avant le groupe concerné :

- **Calendrier** (constat 2) : faire le lot 8 maintenant, ou après le lancement.
- **Cadre légal des tournois** (constat 17) : un tournoi doté d'un lot ne s'ouvre aux joueurs qu'après l'avis juridique sur le règlement des lots.
- **Tarif et encaissement des commerçants** (constat 11) : prix des deux formules, période couverte, mode de règlement.
- **Consentement aux notifications et fournisseur de SMS** (constats 29, 30 et 33) : aucun envoi réel n'est possible aujourd'hui.
- **Bilan sponsor** (constats 23 à 25) : accepter qu'il ne montre que ce qui est mesuré, donc moins de lignes que la démo.
- **Taille du lot** (constat 3) : ce qui saute en premier s'il faut réduire.

Il n'y a aujourd'hui ni commerçant, ni sponsor signé, ni fournisseur de SMS, ni tournoi joué : tout sera vérifié par des tests.

## Constats à trancher

Chaque ligne porte une recommandation ; le reste du plan la suppose acceptée.

| N° | Constat | Recommandation |
| --- | --- | --- |
| 1 | **Rien n'existe.** Aucune des tables `tournaments`, `tournament_entries`, `coupons`, `coupon_redemptions`, `partners`, `sponsor_reports`, `question_imports`, `notification_campaigns` n'est dans `backend/database/migrations/` ; aucun modèle, service, module Filament ni route (`backend/routes/api.php`, `backend/openapi.yaml`). Existent déjà : l'interrupteur `features.tournaments` (`DatabaseSeeder.php` ligne 40, `EnsureFeatureEnabled`), le réglage `notifications.per_day` à 1 (`Settings::KEYS`, `ManageSettings.php` ligne 92), que rien ne lit, la portée `reports:read`, `QuestionImporter` et la commande `questions:import`. | Une migration par module, créée dans le groupe du module : un groupe retiré ne laisse pas de table vide. |
| 2 | **Calendrier.** Le lot 8 est prévu pour avril 2027. Le lancement du 28 décembre n'est pas fait, les lots 5 à 7 ne sont pas fusionnés dans `main`, et le lot 6 attend toujours le parcours de Ouidah et les clés FedaPay (`docs/plans/lot-7.md`, « Ce qui reste à décider »). | Le lot se fait maintenant si vous le demandez ; il ne touche pas `main`. Seul l'import en lot (groupe B) sert le lancement : il peut être fait seul et le reste attendre. À vous de dire. |
| 3 | **Taille.** Cinq modules d'administration, six tables au moins, des écrans nouveaux dans la PWA, deux bibliothèques à ajouter : c'est le plus gros lot depuis le lot 2. | Onze groupes livrables un par un (voir « Groupes de tâches »), arrêt et relecture après chacun, comme le demande le prompt 11.6. S'il faut réduire, retirer dans cet ordre : 1. la notification du navigateur (groupe J) ; 2. les tournois en entier (groupes E et F), la partie la plus lourde et la plus exposée au cadre légal ; 3. le contrôle de présence du coupon par le scan (constat 13). L'import, les coupons et le bilan sponsor restent. |
| 4 | **Les deux PDF de `docs/` n'ont pas été lus** : l'outil de lecture demande `pdftoppm`, absent du poste. Ce que la spécification dit de `POST /qr/{code}/scan`, du format d'un tournoi ou du bilan sponsor n'est donc pas repris ici. | Les contrats ci-dessous sont à comparer à `docs/02-specification-backend-api.pdf` avant le groupe concerné. Toute différence se tranche avec vous. |
| 5 | **Droits par rôle.** `docs/contexte-projet.md` donne au commercial Rapports sponsors, Tournois, Notifications, Commerçants, Coupons ; au valideur Import en lot ; rien de neuf au support. La démo dit la même chose (ligne 321) mais n'a pas de rôle Support. Dans `AdminRole.php`, la clé `reports` désigne déjà les Signalements. | Six clés de module : `imports`, `merchants`, `coupons`, `tournaments`, `notifications`, `sponsor_reports`. Tableau des droits dans « Architecture ». Par analogie avec les saisons (`docs/plans/lot-3.md`, ligne 65) : lancer ou clore un tournoi à la main est réservé à l'administrateur. |
| 6 | **Multilingue et pays** (règle 5). | Champ `country` sur `tournaments`, `merchants` et `notification_campaigns`. Le texte de la remise d'un coupon va dans `coupon_translations`, sur le modèle de `trail_translations`. Une campagne s'écrit dans une langue (`locale`) et ne part qu'aux joueurs de cette langue. Les noms de tournoi et de commerce restent un seul texte, comme `seasons.name`. |
| 7 | **Import en lot : deux chemins qui ne se ressemblent pas.** La commande lit un fichier JSON, crée au statut « À valider », en tout ou rien (`QuestionImporter.php`). La démo et le prompt 11.6 demandent un texte collé, contrôlé ligne par ligne, créé en **brouillon**, avec un rapport gardé. | Ne pas dupliquer : un lecteur de ligne transforme chaque ligne en la même entrée que le JSON, puis passe par les mêmes règles (`QuestionImporter::check`) et la même création. Deux options s'ajoutent au service : statut de création, et mode ligne à ligne. La commande garde son comportement. |
| 8 | **Le format texte de la démo est plus pauvre que le JSON** : pas de `ref`, pas de difficulté (la démo met 2 partout, ligne 513), pas d'anglais ; une source vide devient « À compléter », que `QuestionImporter` refuse. | Le formulaire porte Thème, Événement et **Difficulté** pour tout le lot (écart avec la démo, qui n'a pas la difficulté). La `ref` est fabriquée (`import-{n° d'import}-{ligne}`). Une source vide reste vide : le schéma l'accepte pour un brouillon et la refuse à la soumission. Un énoncé déjà présent en base est rejeté avec sa ligne. 200 lignes au plus par import, traité dans la requête. |
| 9 | **Règle 4.** Rien ne doit se publier par l'import. L'auteur d'une question ne peut pas la valider (`QuestionPolicy`). | L'import ne crée que des brouillons ; soumettre exige une source, publier exige le valideur. Un valideur qui importe est l'auteur : ses questions se valident par un autre valideur ou par l'administrateur. L'écran le dit. |
| 10 | **Le nom `partners`.** `docs/contexte-projet.md` nomme ainsi la table des commerçants, alors que « partner » désigne déjà les clients de l'API (`/partner/*`, `PartnerController`, `api_keys.client`). | Table `merchants`. Écart avec la documentation, pour ne pas confondre deux populations sans rapport. |
| 11 | **Formules et encaissement des commerçants.** La démo fixe « QR partenaire » à 15 000 FCFA et « QR vedette » à 40 000 FCFA (ligne 265), sans dire pour quelle durée, montre un commerçant payant par mobile money dans « Paiements » (ligne 168) et additionne les commerçants actifs dans « Revenus de la saison » (ligne 363). Or `payments` n'encaisse que des joueurs (`player_id` obligatoire). | Les deux prix viennent de la démo et restent modifiables par fiche. « Activer » constate un règlement reçu hors du jeu, comme « Marquer payé » d'un sponsor : aucun encaissement de commerçant par l'agrégateur dans ce lot. La ligne « Commerçants actifs » s'ajoute aux revenus du tableau de bord. **À vous de fixer le tarif et sa période** (saison, mois, année) : c'est le modèle de revenus. |
| 12 | **Ce que fait `POST /qr/{code}/scan` n'est écrit nulle part de lisible** (constat 4). La démo montre un QR par commerce, une adresse `…/qr/{code}` et une colonne « Scans ». | Le scan note le passage (un par joueur, par commerce et par jour) et rend le commerce et ses coupons en cours. Il ne donne **rien** : ni points, ni carte, ni chance de gain. Une récompense au scan ferait circuler la photo du QR. L'adresse imprimée est `{PWA}/#/qr/{code}?t={jeton}`. |
| 13 | **Qui valide le coupon chez le commerçant ?** Le seul point d'accès est `POST /coupons/{code}/redeem`, appelé avec le jeton du joueur : le commerçant n'a ni compte ni application. | Le joueur scanne le QR du commerce, choisit le coupon et appuie sur « Utiliser » devant le commerçant. L'écran montre alors le commerce, la remise, l'heure du serveur et un code de contrôle de quatre caractères, que l'équipe retrouve dans l'administration. L'utilisation exige un scan de ce commerce dans les quinze minutes qui précèdent. Pas d'application ni de compte pour le commerçant dans ce lot. |
| 14 | **Un usage par joueur, plafond, expiration.** Un compte invité ne coûte rien (`docs/plans/lot-4.md`, ligne 331) : « un par joueur » ne retient personne. | Téléphone vérifié obligatoire, et un usage par **numéro**, comme pour les lots (`Rewards.php`). Le plafond se compte sous verrou : le dernier coupon ne part pas deux fois. Statuts enregistrés : Actif, Suspendu ; « Expiré » se déduit de la date, comme dans la démo. Rejouer la même demande rend la même utilisation, sans erreur : le réseau peut couper devant le commerçant. |
| 15 | **Fraude.** Les codes de la démo se devinent (`OUI-001`, `VODUN-REPAS`) ; un QR se photographie et s'envoie ; un commerçant peut gonfler ses propres scans. La remise est à la charge du commerçant. | Le QR porte un jeton tiré au hasard en plus du code lisible, remplaçable depuis la fiche. Le plafond borne la perte. Les scans se comptent en joueurs distincts par jour. Limite d'appels sur les deux routes. Ce qui reste possible et n'est pas empêché : deux personnes sur place avec deux numéros, une photo du QR utilisée à distance dans le quart d'heure. |
| 16 | **La démo montre `POST /coupons/{code}/redeem` désactivé** dans « Points d'accès » (ligne 196). | Les deux routes naissent fermées par `Endpoints::CLOSED_BY_DEFAULT` (lot 7) : l'administrateur les ouvre quand le premier commerçant est prêt. Pas de nouvel interrupteur de fonctionnalité. |
| 17 | **Tournois et règle 2 (aucun jeu d'argent).** Un tournoi doté d'un lot est ce qui ressemble le plus à un concours. Ce qui, dans les démos, s'en approcherait : les achats « Pass saison » et « Lot de vies » de la démo (lignes 165 et 167) s'ils donnaient un accès ou un avantage au tournoi ; un départage au hasard en cas d'égalité ; la carte tirée au hasard après une victoire dans `demo/jeu/index.html` (ligne 240), gratuite et sans valeur, déjà en place. L'avis juridique sur le règlement des lots et le contact avec la LNB sont toujours des questions ouvertes. | Inscription gratuite, jamais liée à un paiement ni à un achat ; aucun achat n'a d'effet dans un tournoi. Le lot est offert par un sponsor, ou par Duel Bénin. Le gagnant est le premier du classement final ; à égalité, le temps total de réponse puis l'heure d'inscription départagent. Jamais de tirage au sort. `features.tournaments` reste coupé par défaut. **À vous de dire** si un tournoi doté peut s'ouvrir avant l'avis juridique ; je recommande que non. |
| 18 | **Le format d'un tournoi n'est défini nulle part de lisible.** La démo dit « en direct à heure fixe ». Un tableau à élimination pour 412 inscrits demande des tours, des absents à gérer et un orchestrateur en temps réel. | Une **épreuve commune** : à l'heure dite, pendant une fenêtre (30 minutes par défaut), chaque inscrit joue une fois la même série de questions, aux règles du duel lues dans `settings`. Classement par score, puis temps total. C'est le moteur du défi du jour (`duels.daily_challenge_id`, unique par joueur), avec un mode `tournament`. Pas de points de ville ni de niveau en jeu. |
| 19 | **Heure fixe contre boutons.** Le prompt demande un démarrage à heure fixe ; la démo a une date sans heure et deux boutons « Lancer » et « Clore ». | Date et heure de début et de fin sur la fiche. Une tâche planifiée chaque minute ouvre et clôt. Les deux boutons restent, pour l'administrateur seul, en secours. Écart avec la démo. |
| 20 | **Le jeu ne montre aucun tournoi.** La démo de l'administration dit « Les inscrits viennent du jeu », mais `demo/jeu/index.html` n'a ni écran, ni onglet, et le catalogue d'API ne liste que `GET /tournaments`. | Un bloc sur l'accueil de la PWA, sans nouvel onglet : prochain tournoi, s'inscrire, compte à rebours, jouer, rang final. Deux routes en plus du catalogue : l'inscription, et `POST /duels` avec `tournament`. L'écran n'a pas de référence : il est à valider sur capture avant le groupe F. |
| 21 | **Le lot d'un tournoi** est un texte libre dans la démo, alors que le module Lots existe, avec ses règles d'attribution (`Rewards::assignToFirst`). | `rewards.tournament_id` : le lot d'un tournoi est un lot du module Lots. « Attribuer au 1er » lit alors le classement du tournoi clos, avec les mêmes conditions (joueur actif, hors équipe, téléphone vérifié, un lot par numéro et par saison). |
| 22 | **Triche en tournoi.** Tous ont les mêmes questions pendant la fenêtre : les réponses peuvent circuler. | Série tirée par le serveur à l'ouverture, pas avant ; ordre des questions et des réponses propre à chaque joueur ; une seule partie par inscrit ; un classement ne se fige pas tant qu'une alerte anti-triche attend, comme à la clôture d'une saison. Deux téléphones côte à côte ne sont pas empêchés. |
| 23 | **Ce que le bilan sponsor peut dire.** Le prompt 11.4 liste six mesures ; la démo en affiche quatre comme « chiffres d'exemple » (ligne 442). Deux seulement sont enregistrées aujourd'hui. | Voir le tableau « Mesures du bilan sponsor » ci-dessous. Une mesure absente n'a pas de ligne dans le bilan : ni zéro, ni estimation. |
| 24 | **Aucun sponsor n'est montré dans le jeu.** La démo du jeu a un « Emplacement sponsor » sur l'accueil (ligne 268) ; `frontend/src` ne contient pas le mot, `GET /me` ne rend que le nom et les dates de la saison (`MeController.php`, ligne 47), et `sponsors` n'a ni logo ni thème. Sans affichage, il n'y a ni « joueurs exposés » ni « affichages du logo ». | Groupe G : logo du sponsor (PNG ou WebP, 50 Ko au plus, pas de SVG), emplacement sur l'accueil et sur le classement des villes pour le sponsor principal de la saison, et une ligne par joueur, par jour et par emplacement quand le serveur sert le logo. Le bilan dit « joueurs à qui le logo a été servi », pas « qui l'ont vu ». |
| 25 | **« Figé à la clôture »** : or un lot ne s'attribue qu'après la clôture (`Rewards.php`), donc « lots remis » vaudrait toujours zéro dans un bilan figé à cet instant. | `Seasons::close()` fige les mesures d'audience et les tournois dans `sponsor_reports`. Les lots se lisent dans le module au moment de l'affichage, avec leur statut, et le PDF porte sa date. Avant la clôture, le bilan s'affiche avec la mention « provisoire » et n'est servi ni en PDF ni par l'API. Écart avec le prompt, à valider. |
| 26 | **Export en PDF.** Aucune bibliothèque de PDF n'est installée (`backend/composer.json`, `composer.lock`). | `dompdf/dompdf` : PHP seul, ni binaire ni navigateur sur le serveur. Une page A4, sans image distante. Sa compatibilité avec le poste et l'image Docker est à vérifier à l'installation. Si vous préférez n'ajouter aucune dépendance : une page imprimable, et le navigateur enregistre le PDF. |
| 27 | **Données personnelles.** Un bilan part chez un tiers, en PDF et par `GET /partner/reports/sponsors/{id}` (en attente depuis le lot 7). Une clé d'API n'est liée à aucun sponsor : avec `reports:read`, elle lirait tous les bilans. | Le bilan ne contient que des comptes, des noms de lots et de tournois : ni pseudo, ni numéro, ni identifiant de joueur, ni gagnant, ni montant du contrat. `api_keys.sponsor_id` : une clé de sponsor ne lit que son bilan, les autres reçoivent 404. Le détail par joueur des affichages est purgé 90 jours après le gel. |
| 28 | **La démo propose « Copier le bilan »** (texte), le prompt un export en PDF ; elle liste les sponsors signés ou payés, pas les prospects. | Les deux boutons : « Copier le bilan » et « Télécharger le PDF ». Sponsors signés ou payés seulement, comme la démo. |
| 29 | **Canaux réels.** La démo propose « Notification push », « WhatsApp », « SMS ». SMS : seul le pilote « journal » existe (`AppServiceProvider.php`, lignes 50 à 53), le fournisseur n'est pas choisi (`docs/plans/lot-4.md`, ligne 249). WhatsApp : aucun code, l'intégration est « Non configuré » dans la démo. Navigateur : la PWA a un service worker (`frontend/vite.config.ts`) mais ni abonnement, ni clés, ni bibliothèque d'envoi. | Le module est construit avec le SMS, par `SmsSender` déjà en place : il fonctionne en test, et en vrai le jour où le fournisseur est branché. La notification du navigateur vient au groupe J (`minishlink/web-push`, clés dans l'environnement). WhatsApp reste visible mais non sélectionnable. Sur iPhone, la notification du navigateur demande que le jeu soit ajouté à l'écran d'accueil : à vérifier sur de vrais téléphones. |
| 30 | **Consentement et désabonnement.** `players` n'a aucun champ de consentement. Le numéro a été donné pour vérifier le compte et retirer un lot, pas pour recevoir des messages. | `players.notifications_opt_in_at`, vide par défaut : aucun SMS de campagne sans accord donné dans le jeu. Pour le navigateur, l'autorisation du téléphone vaut accord. Désabonnement par `PATCH /me` et par un lien signé à la fin de chaque SMS, sans connexion. Le SMS du code de vérification n'est pas une notification. Le texte de l'accord est à faire relire avec l'avis juridique. |
| 31 | **Plafond par joueur et par jour**, tous canaux réunis (prompt 11.5). | `notifications.per_day` est lu à l'envoi. Chaque envoi prend une place numérotée du jour dans `notification_deliveries`, sous un index unique : deux campagnes simultanées ne dépassent pas le plafond, c'est la base qui refuse. Le jour est celui de Cotonou. Un joueur au plafond est sauté, et compté. |
| 32 | **Cibles et cible vide.** La démo propose : tous, inactifs depuis 7 jours, une ville, diaspora, acheteurs de parcours. Les comptes de l'équipe, suspendus, sans accord ou sans moyen d'être joints n'y sont pas. | Les cinq cibles se calculent en base (`players`, `duel_answers`, `trail_purchases`). L'écran affiche le nombre de destinataires avant l'envoi. Cible vide : « Envoyer maintenant » refuse et le dit ; une campagne programmée dont la cible est vide à l'heure dite passe à « Envoyée » avec 0 envoyé et une ligne au journal. |
| 33 | **Coût.** Chaque SMS coûte, et une campagne à tous les joueurs en envoie des milliers. Le prix à l'unité n'est pas connu. | Un réglage `notifications.sms_per_day` (budget quotidien de SMS de campagne, créé par migration), séparé des plafonds du code de vérification : une campagne ne prive jamais un joueur de son code. Au-delà, la campagne s'arrête et le signale. Seul l'administrateur change ces réglages. |

### Mesures du bilan sponsor

| Mesure du prompt 11.4 | Enregistrée aujourd'hui ? | Dans le bilan |
| --- | --- | --- |
| Joueurs exposés | Non : aucun sponsor n'est affiché dans le jeu | Après le groupe G : joueurs distincts à qui le logo a été servi pendant la saison |
| Affichages du logo | Non | Après le groupe G : un affichage par joueur, par jour et par emplacement |
| Parties sur le thème sponsorisé | En partie : `duel_questions` et `questions.theme` existent, mais un sponsor n'a pas de thème | Si un thème est choisi sur la fiche du sponsor (`sponsors.theme`) : duels finis de la saison contenant une question du thème. Sinon, pas de ligne |
| Défis partagés | Non : le partage est un lien `wa.me` ouvert par le téléphone, le serveur n'en sait rien | Pas de ligne. À la place, ce qui est mesuré : « défis relevés » (duels de mode `challenge`, `Matchmaker.php` ligne 201) |
| Lots remis | Oui : `rewards.sponsor_id` et `rewards.status` | Lots du sponsor avec leur statut, sans le gagnant |
| Tournois associés | Non : les tournois n'existent pas | Après le groupe E : nom, date, inscrits, joueurs ayant joué |

La mesure d'audience PostHog (`Analytics.php`) ne sert pas au bilan : elle se coupe dans les réglages et vit hors de la base.

## Contrats d'API

Routes du jeu sous `/api/v1`, jeton du joueur, erreurs au format du projet. Tout est ajouté à `backend/openapi.yaml`.

### `POST /qr/{code}/scan`

Corps : `{ "token": "…" }`. Fermé par défaut (constat 16). `200` :

```json
{ "data": { "merchant": { "name": "…", "city": "Ouidah", "featured": false },
            "coupons": [ { "code": "VODUN-REPAS", "discount": "10 % sur l'addition", "expires_on": "2027-01-17", "available": true, "used": false } ] } }
```

Commerce inconnu, en attente, ou jeton faux : `404 not_found`, sans distinction.

### `POST /coupons/{code}/redeem`

Fermé par défaut. `201` à la première utilisation, `200` si le même joueur rejoue la demande :

```json
{ "data": { "code": "VODUN-REPAS", "merchant": "…", "discount": "10 % sur l'addition", "redeemed_at": "2027-01-03T18:42:10Z", "control": "K7P4" } }
```

| Cas | Réponse |
| --- | --- |
| Coupon inconnu | `404 not_found` |
| Téléphone non vérifié, ou pas de scan du commerce depuis 15 minutes | `403 forbidden`, `details.reason` : `phone_unverified` ou `scan_required` |
| Plafond atteint, expiré, suspendu, numéro déjà servi par un autre compte | `409 conflict`, `details.reason` : `exhausted`, `expired`, `suspended`, `already_used` |

### `GET /tournaments`

Sous `feature:tournaments`. Tournois programmés ou en cours de l'édition, et le dernier terminé : `id`, `name`, `starts_at`, `ends_at`, `state` (`scheduled`, `live`, `finished`), `sponsor` (nom et logo, ou nul), `prize` (nom du lot, ou nul), `entries_count`, `me` (`registered`, `played`, `score`, `rank`) et, pour un tournoi terminé, `top` : les dix premiers (rang, pseudo, ville, score), comme `GET /leaderboards/players`.

### `POST /tournaments/{tournament}/entries`

Inscription, ouverte jusqu'à la clôture. `201`, ou `200` si déjà inscrit. Tournoi terminé : `409 conflict`. Téléphone non vérifié : `403 forbidden`, `details.reason` : `phone_unverified` (groupe K).

### `POST /duels` (ajout)

Champ `tournament` (identifiant), à côté de `challenge` déjà accepté (`StoreDuelRequest.php`). Crée la partie de l'épreuve, de mode `tournament`, jouée ensuite par les routes du duel. Tournoi pas en cours, joueur non inscrit ou partie déjà jouée : `409 conflict`. Téléphone non vérifié, même pour un inscrit d'avant la règle : `403 forbidden`, `details.reason` : `phone_unverified` (groupe K).

### `GET /me` et `PATCH /me` (ajouts)

`GET /me` : `season.sponsor` (`name`, `logo_url`, ou nul), `notifications.opt_in` et, depuis le groupe J, `notifications.push_key` : la clé publique VAPID (base64url sans remplissage), ou nul si le serveur n'a pas de clés. `PATCH /me` accepte `notifications_opt_in` (booléen).

### `POST /notifications/unsubscribe`

Sans jeton de joueur. Corps : `{ "token": "…" }`, le jeton signé du lien reçu par SMS. `204`, toujours, même pour un jeton inconnu. Répond aussi en maintenance et ne se coupe pas dans « Points d'accès » (groupe K).

### `POST /push-subscriptions` et `DELETE /push-subscriptions` (groupe J)

Jeton du joueur. `POST` : corps `{ "endpoint": "https://…", "keys": { "p256dh": "…", "auth": "…" } }`, l'abonnement rendu par le navigateur. `204`. Idempotent sur `endpoint` : l'appareil qui se réabonne, ou qui change de compte, met sa ligne à jour. `endpoint` hors des services de push connus, ou clés mal formées : `422`.

`DELETE` : corps `{ "endpoint": "…" }`. `204`, même si rien n'existe ; ne retire que l'abonnement du joueur connecté.

Charge envoyée au navigateur : `{ "title": <titre de la campagne>, "body": <message>, "url": "/" }`.

### `GET /partner/reports/sponsors/{sponsor}`

Portée `reports:read`. `404` tant que le bilan n'est pas figé, ou si la clé est liée à un autre sponsor. Sans clé : `401`, que le sponsor existe ou non (groupe K).

```json
{ "data": { "sponsor": "…", "tier": "gold", "season": { "name": "Vodun", "starts_on": "2026-12-28", "ends_on": "2027-01-17" }, "frozen_at": "…",
            "metrics": { "players_exposed": 0, "logo_views": 0, "themed_duels": 0, "challenges_accepted": 0 },
            "tournaments": [ { "name": "…", "starts_at": "…", "entries": 0, "played": 0 } ],
            "rewards": [ { "name": "…", "status": "delivered" } ] } }
```

Une mesure non enregistrée pour ce sponsor est absente de `metrics`, pas à zéro.

## Modèle de données

- `question_imports` : `admin_user_id`, `theme`, `event`, `difficulty`, `lines_total`, `created_count`, `rejected_count`, `errors` (liste : ligne, raison, texte), dates. `questions.import_id` (nul) pour retrouver les brouillons d'un import.
- `merchants` : `name`, `city`, `country`, `tier` (`partner`, `featured`), `price`, `currency`, `qr_code` (unique), `qr_token`, `status` (`pending`, `active`), `activated_at`, dates.
- `merchant_scans` : `merchant_id`, `player_id`, `scanned_on`, `created_at` ; uniques ensemble.
- `coupons` : `code` (unique), `merchant_id`, `max_uses`, `uses_count`, `expires_on`, `status` (`active`, `suspended`), dates. `coupon_translations` : `coupon_id`, `locale`, `discount`.
- `coupon_redemptions` : `coupon_id`, `player_id`, `phone_hash`, `control_code`, `created_at` ; unique par coupon et joueur, et par coupon et numéro.
- `tournaments` : `name`, `season_id`, `country`, `sponsor_id` (nul), `starts_at`, `ends_at`, `status` (`scheduled`, `live`, `finished`), `question_ids` (série figée à l'ouverture), `finished_at`, dates.
- `tournament_entries` : `tournament_id`, `player_id`, `duel_id` (nul), `score`, `elapsed_ms`, `rank` (figé à la clôture), `created_at` ; unique par tournoi et joueur.
- `duels.tournament_id` (nul), unique avec `player_a_id` ; `rewards.tournament_id` (nul).
- `sponsors.logo_path`, `sponsors.theme` (nuls). `sponsor_exposures` : `sponsor_id`, `player_id`, `placement` (`home`, `leaderboard`), `seen_on` ; uniques ensemble.
- `sponsor_reports` : `sponsor_id` (unique : une ligne de sponsor vaut pour une saison), `season_id`, `metrics`, `frozen_at`, dates. `api_keys.sponsor_id` (nul).
- `notification_campaigns` : `title`, `message`, `locale`, `country`, `target`, `target_city`, `channel` (`sms`, `push`, `whatsapp`), `scheduled_at`, `status` (`draft`, `scheduled`, `sent`), `recipients_count`, `sent_count`, `skipped_count`, `created_by`, `sent_at`, dates.
- `notification_deliveries` : `campaign_id`, `player_id`, `channel`, `sent_on`, `slot`, `status`, `created_at` ; unique par joueur, jour et place, et par campagne et joueur.
- `players.notifications_opt_in_at` (nul). Réglage `notifications.sms_per_day`, créé par migration.
- `push_subscriptions` (groupe J) : `player_id`, `endpoint` (unique), `p256dh`, `auth`, `last_used_at`, dates ; supprimée en cascade avec le joueur.

`merchant_scans`, `sponsor_exposures` (après le gel) et `notification_deliveries` sont purgés après 90 jours par `model:prune`, comme au lot 7. Les rapports d'import se gardent.

## Architecture

- `QuestionImporter` : reçoit des entrées déjà lues, avec le statut de création et le mode (tout ou rien, ou ligne à ligne). Un lecteur transforme une ligne de texte en entrée. La page « Import en lot » écrit une ligne dans `question_imports` et une au journal ; « Voir les brouillons » filtre les questions de l'import.
- `App\Services\Merchants` : activation, jeton du QR, scan. L'image du QR est produite par `chillerlan/php-qrcode`, déjà présent dans `composer.lock` comme dépendance d'une autre bibliothèque et à déclarer dans `composer.json`.
- `App\Services\Coupons` : utilisation sous verrou du coupon, contrôles du constat 14, code de contrôle. Les utilisations se lisent dans l'administration, sans numéro.
- `App\Services\Tournaments` : inscription, ouverture (tirage de la série par `QuestionDraw`), partie par `DuelEngine` en mode `tournament`, clôture (classement figé). Commande `tournaments:tick`, planifiée chaque minute. `Rewards::assignToFirst` lit le classement du tournoi quand le lot en porte un.
- `App\Services\SponsorExposure` : appelé quand `GET /me` ou `GET /leaderboards/cities` sert un logo. Une clé de cache par joueur, jour et emplacement évite toute écriture après la première du jour.
- `App\Services\SponsorReports` : calcule les mesures, fige à la clôture (appelé par `Seasons::close()`, dans la même transaction), rend le PDF. Le calcul provisoire et le calcul figé passent par la même fonction.
- `App\Services\Notifications` : calcul de la cible, mise en file d'une tâche par destinataire, prise de la place du jour, envoi par le canal. Commande `notifications:dispatch`, planifiée chaque minute, pour les campagnes programmées. Une campagne ne part qu'une fois : son statut se relit sous verrou.
- Les routes nouvelles sont vues par `api:sync-endpoints` (lot 7). Aucun nouvel événement de webhook : `reward.assigned` part déjà pour le lot d'un tournoi.
- Chaque geste d'administration écrit dans `audit_logs` : import, activation d'un commerce, jeton de QR remplacé, coupon suspendu, tournoi lancé ou clos, campagne programmée ou envoyée, bilan figé ou téléchargé. Ni numéro, ni jeton de QR en clair au journal.

### Droits par rôle

D'après `docs/contexte-projet.md`. Un test par case.

| Module | Administrateur | Valideur | Commercial | Support |
| --- | --- | --- | --- | --- |
| Import en lot | oui | oui | non | non |
| Commerçants et QR | oui | non | oui | non |
| Coupons | oui | non | oui | non |
| Tournois | oui | non | oui, sauf lancer et clore à la main | non |
| Notifications | oui | non | oui | non |
| Rapports sponsors | oui | non | oui | non |

Un commerce qui a des coupons ou des scans, un coupon déjà utilisé, un tournoi qui a des inscrits et une campagne envoyée ne se suppriment pas. Écart avec la démo, qui montre « Supprimer » partout.

## Groupes de tâches

Chaque groupe se livre et se teste seul. B, C, E, G et I ne dépendent d'aucun autre ; D suit C, F suit E, H suit G, J suit I.

| Groupe | Contenu | Contrôles |
| --- | --- | --- |
| A | Ce plan, les six clés de module dans `AdminRole`, libellés | Tests des droits par rôle sur des modules encore vides, Pint |
| B | Import en lot : migration, lecteur de ligne, options de `QuestionImporter`, page de l'administration, rapport gardé | Tests : ligne valide en brouillon, chaque motif de rejet avec son numéro de ligne, doublon, source vide acceptée en brouillon et refusée à la soumission, rien de publié, rapport relu plus tard, la commande `questions:import` inchangée, droits |
| C | Commerçants et QR : migration, module, image du QR, `POST /qr/{code}/scan`, ligne « Commerçants actifs » des revenus | Tests : colonnes et gestes de la démo, activation, un scan par joueur et par jour, jeton faux et commerce en attente en 404, route fermée par défaut, jeton absent du journal |
| D | Coupons : migration, module, `POST /coupons/{code}/redeem`, écran de la PWA (scan, coupons, utilisation) | Tests : un usage par joueur et par numéro, plafond tenu, expiration, suspension, scan exigé, téléphone exigé, demande rejouée, statut « Expiré » déduit ; Playwright sur l'écran |
| E | Tournois côté serveur : migration, inscription, ouverture et clôture à l'heure, épreuve, classement, lot | Tests : inscription gratuite sans aucun paiement, démarrage et clôture par la tâche, une seule partie, mêmes questions pour tous, départage sans hasard, classement figé, lot au premier éligible, alerte en attente qui bloque, fonctionnalité coupée en 503 |
| F | Tournois : module de l'administration, bloc d'accueil de la PWA, `GET /tournaments` | Tests par rôle, colonnes et statuts de la démo, boutons de secours réservés à l'administrateur ; Playwright ; capture validée avant de coder l'écran |
| G | Emplacement sponsor : logo, thème, `GET /me`, accueil et classement de la PWA, `sponsor_exposures` | Tests : une ligne par joueur, jour et emplacement, aucune écriture au second appel du jour, rien sans sponsor principal, logo refusé s'il est trop lourd ou en SVG, comptes de l'équipe exclus |
| H | Rapports sponsors : calcul, gel à la clôture, page, « Copier le bilan », PDF, `GET /partner/reports/sponsors/{sponsor}`, `api_keys.sponsor_id` | Tests : chaque mesure contre des données posées, mesure non enregistrée absente, bilan figé qui ne bouge plus, lots lus au moment de l'affichage, rien de personnel dans la page, le PDF et l'API, clé d'un autre sponsor en 404, droits |
| I | Notifications : migration, module, cibles, programmation, file d'attente, plafond, accord et désabonnement, canal SMS | Tests du prompt : plafond, désabonnement, cible vide ; et : plafond tenu par deux campagnes simultanées, joueur sans accord jamais joint, budget de SMS, campagne envoyée une seule fois, code de vérification jamais bloqué, lien de désabonnement |
| J | Notification du navigateur : abonnement, envoi, gestion dans le service worker, écran d'accord | Tests : abonnement, désabonnement, abonnement expiré retiré, plafond commun avec le SMS ; envoi réel non vérifié |
| K | Relecture indépendante (qualité et sécurité), corrections, compte rendu | Suite complète, Pint, Playwright |

## Ce qui ne sera pas vérifié dans ce lot

- Un vrai SMS de campagne, son coût, son délai : pas de fournisseur.
- Une notification du navigateur reçue sur un vrai téléphone, Android ou iPhone.
- Un coupon utilisé chez un vrai commerçant, et la lecture d'un QR imprimé.
- Un tournoi joué par des centaines de joueurs à la même minute : le test de charge du lot 4 ne couvre pas ce cas.
- Le planificateur et les files d'attente sous Horizon, absents du poste : démarrage des tournois à l'heure, campagnes programmées, purges.
- Le rendu du PDF sur le serveur et dans l'image Docker.
- Les écrans de l'administration dans un navigateur, sauf demande.
- La conformité du plan aux deux PDF de `docs/` (constat 4).

## Hors du lot

WhatsApp (robot de défi et campagnes), une application ou un compte pour le commerçant, l'encaissement des commerçants par l'agrégateur, un relevé envoyé au commerçant, les tournois à élimination ou en plusieurs tours, le classement d'un tournoi en temps réel, la mesure des partages, de nouveaux événements de mesure ou de webhook, l'import par fichier (CSV, JSON) dans l'administration, l'envoi du bilan par courriel, le module « Intégrations », l'image du QR des étapes de parcours (reste du lot 6), la traduction anglaise des textes ajoutés.

## Écarts constatés en cours de lot

### Groupe A (plan et droits)

- **Les libellés des modules** s'écrivent avec chaque module, dans son groupe, et non au groupe A : pas de texte sans écran.

### Groupe B (import en lot)

- **La lecture ligne par ligne vit dans `App\Services\QuestionBatchImporter`**, et non dans deux options de `QuestionImporter` : celui-ci rend seulement publiques ses règles (`check`) et sa création (`store`), que l'import en lot réutilise. La commande `questions:import` ne change pas.
- **Le module est une liste des imports** avec un bouton « Contrôler et importer en brouillon » qui ouvre le formulaire, au lieu de la page à formulaire de la démo : chaque import garde sa ligne (date, auteur, thème, événement, difficulté, lignes, créées, rejetées), « Voir le rapport » et « Voir les brouillons ».
- **Place dans le menu** : après Signalements, et non juste après Questions comme dans la démo, pour ne pas renuméroter les modules existants. Rattrapé le 8 décembre 2026 : le menu suit maintenant l'ordre de la démo (voir lot-3, revue des écrans).
- **Motifs de rejet** : ceux de la démo, plus trois : plus de cinq parties, deux réponses identiques, énoncé déjà présent (plus haut dans le texte collé, ou dans la banque, sans tenir compte de la casse ni des espaces, insécables comprises depuis le groupe K). L'énoncé s'enregistre normalisé : espaces insécables et multiples ramenées à une espace.
- **« À compléter »** saisi comme source, avec ou sans accents (groupe K), vaut source vide : le brouillon naît sans source et ne se soumet pas ainsi.
- **Le texte d'une ligne rejetée** est gardé au rapport, coupé à 200 caractères.
- **Journal** : une ligne `question.imported` par import, sans sujet, avec le numéro de l'import et ses deux comptes ; aucune ligne par question.
- **Le filtre « Import en lot » du module Questions** liste les cinquante derniers imports.
- **Import d'un fichier Excel** (ajouté le 22 décembre à la demande de Gislain ; le hors périmètre ci-dessus l'excluait) : bouton « Importer un fichier Excel », pour le valideur et l'administrateur. Le canevas de `contenu/questions/`, 500 lignes au plus, passe par le lecteur et les règles de `questions:import`, mais ligne par ligne et en brouillon. L'import n'a alors ni thème ni difficulté propres (colonnes devenues facultatives) ; le fichier n'est pas gardé. La règle de l'auteur ne change pas.

### Groupe C (commerçants et QR)

- **Le prix d'un commerce** est celui de sa formule à la création (15 000 ou 40 000 FCFA) ; il se corrige ensuite sur la fiche. Le tarif et sa période restent à fixer (constat 11).
- **Le code du QR ne change plus après la création** : il est imprimé. Majuscules, chiffres et tirets seulement ; le scan le lit sans tenir compte de la casse.
- **Le jeton du QR** est gardé en clair en base (il faut le réimprimer) et masqué au journal. « Remplacer le QR » en tire un nouveau : l'affiche déjà imprimée cesse de répondre.
- **La fenêtre « QR code »** montre l'image (SVG), le code et l'adresse complète, jeton compris : c'est ce que porte l'affiche. Pas de bouton d'impression ni de téléchargement : l'image s'enregistre depuis le navigateur.
- **La colonne « Coupons »** de la démo arrive au groupe D ; `POST /qr/{code}/scan` rend d'ici là une liste de coupons vide.
- **`chillerlan/php-qrcode`** est déclarée dans `composer.json` (version déjà installée par Filament : seule l'empreinte de `composer.lock` change).
- **Fermeture par défaut** : `POST /api/v1/qr/{code}/scan` rejoint `Endpoints::CLOSED_BY_DEFAULT`. L'avertissement « bonne réponse » du lot 7 a disparu le 1er décembre 2026, avec `GET /partner/questions` : rouvrir un point d'accès fermé se confirme sans avertissement propre.
- **Limite d'appels** : 20 scans par minute et par joueur, en plus de la limite générale du jeu, sur un compteur propre à la route depuis le groupe K.
- **« Commerçants actifs »** des revenus additionne les formules des commerces actifs, sans borne de saison, comme la démo.
- **Place dans le menu** : après Paiements, et non entre Sponsors et Coupons, pour ne pas renuméroter les modules existants. Rattrapé le 8 décembre 2026 : le menu suit maintenant l'ordre de la démo (voir lot-3, revue des écrans).
- **Un compte de l'équipe qui scanne** est compté comme un joueur.

### Groupe D (coupons)

- **Ordre des contrôles** de `POST /coupons/{code}/redeem` : coupon inconnu (404), utilisation déjà faite par ce joueur (200, même si le coupon est entre-temps suspendu ou expiré), téléphone non vérifié puis scan récent (403), enfin sous verrou : suspendu, expiré, numéro déjà servi, épuisé (409).
- **« Sur place »** : le passage du jour garde l'heure du dernier scan. Un nouveau scan le même jour la rafraîchit, sans créer de second passage. La purge à 90 jours compte depuis ce dernier scan.
- **Le dernier jour d'un coupon** est encore utilisable, à l'heure de Cotonou.
- **Code de contrôle** : quatre caractères tirés au hasard, sans 0, O, 1 ni I. Il n'est pas unique : avec l'heure et le commerce, il sert à retrouver une utilisation, pas à la prouver seul.
- **Empreinte du numéro** : HMAC-SHA-256 du numéro vérifié, lié à la clé de l'application (groupe K ; SHA-256 nu auparavant). Elle tient la règle « un usage par numéro » quand un numéro change de compte ; le numéro reste lisible ailleurs, dans `players`.
- **Une utilisation n'écrit rien au journal** : ce n'est pas un geste de l'équipe. Elle se lit dans « Utilisations » du coupon (date, code de contrôle, pseudo, jamais le numéro), limitée aux cent dernières.
- **Le code d'un coupon ne change plus après sa création**, comme celui d'un QR.
- **Le commerce d'un coupon** se choisit parmi tous les commerces, actifs ou en attente : un coupon peut se préparer avant l'activation.
- **Un commerce qui a des coupons ne se supprime pas** ; « Coupons » du module Commerçants compte les coupons utilisés.
- **Une seule langue saisie** : la remise s'écrit en français dans l'administration ; `coupon_translations` accepte l'anglais, qu'aucun écran ne saisit encore.
- **Limite d'appels** : dix utilisations par minute et par joueur, sur un compteur propre à la route depuis le groupe K.

### Groupe E (tournois côté serveur)

- **Aucune colonne de prix** sur un tournoi : l'inscription est gratuite et rien ne la relie à un paiement. `features.tournaments` reste coupé ; coupé, ni l'inscription ni la partie ne répondent, et la tâche planifiée n'ouvre ni ne clôt rien (groupe K).
- **L'inscription se ferme à l'heure de fin**, même si le tournoi n'est pas encore clos. Elle exige un téléphone vérifié depuis le groupe K, comme la partie. Elle rend `{ tournament_id, registered, registered_at }`.
- **La série est tirée à l'ouverture**, d'une graine tirée au hasard à cet instant, aux règles du duel (nombre et mélange des réglages). Elle est masquée au journal.
- **Ordre propre à chaque joueur** : chaque partie mélange la série et l'ordre des réponses d'après sa propre graine. La difficulté ne monte donc pas dans le même ordre pour tous.
- **Une partie de tournoi ne rapporte rien** : ni niveau, ni carte, ni points de ville. Elle ne compte ni dans la limite de duels par heure, ni dans les duels par jour du tableau de bord, ne bloque pas un duel ordinaire, ne sert pas de partie enregistrée et ne se relève pas par lien.
- **Clôture** : la tâche attend que les parties en cours soient finies (un joueur parti est clos par le moteur après le délai de reprise), puis qu'aucune alerte anti-triche n'attende. Tant que l'un des deux manque, le tournoi reste « En cours » et la tâche réessaie chaque minute ; plus aucune partie ne peut commencer après l'heure de fin.
- **Classement** : score, puis temps total de réponse, puis heure d'inscription. Ni les comptes de l'équipe, ni les joueurs suspendus ou supprimés, ni les parties annulées ne sont classés ; un inscrit qui n'a pas joué n'a pas de rang.
- **Lot** : `rewards.tournament_id`. `Rewards::assignToFirst` lit alors le classement du tournoi clos, avec les mêmes conditions que pour une saison ; le journal note le rang et le score du gagnant.
- **Série impossible à tirer** (banque insuffisante) : le tournoi reste programmé, la tâche le dit et réessaie.
- **`tournaments:tick`** est planifiée chaque minute ; ses messages ne vont que dans la sortie de la commande.
- **`GET /tournaments`**, le module de l'administration et l'écran de la PWA sont au groupe F.

### Groupe F (tournois : administration et jeu)

- **`GET /tournaments`** rend les tournois programmés et en cours de l'édition, dans l'ordre de leur début, puis le dernier terminé avec ses dix premiers. `sponsor.logo_url` est nul tant que l'emplacement sponsor (groupe G) n'existe pas ; `prize` est le nom du premier lot rattaché.
- **`me`** : `played` vaut dès que la partie est commencée ; `score` n'apparaît qu'une fois la partie finie, `rank` qu'une fois le tournoi clos.
- **Module « Tournois »** : début et fin saisis à l'heure de Cotonou, gardés en UTC. Un tournoi naît « Programmé », dans l'édition du jeu (`duel.country`, posé à la création depuis le groupe K) ; ouvert, il ne se modifie plus. « Lancer » et « Clore » sont réservés à l'administrateur, en secours de la tâche planifiée ; le commercial crée, modifie et supprime un tournoi programmé sans inscrit.
- **Le lot** ne se saisit pas sur la fiche du tournoi : il se crée dans le module Lots, qui gagne un champ « Tournoi ». La colonne « Lot » du module Tournois le relit.
- **« Classement »** d'un tournoi terminé : les vingt premiers, dans une fenêtre du module. Un joueur suspendu, supprimé ou passé dans l'équipe après la clôture n'y figure plus, ni dans `top` (groupe K) : le rang qu'il occupait manque alors dans la liste.
- **Place dans le menu** : après Import en lot, pour ne pas renuméroter les modules existants. Rattrapé le 8 décembre 2026 : le menu suit maintenant l'ordre de la démo (voir lot-3, revue des écrans).
- **Bloc de la PWA** : un seul bloc sur l'accueil, sous le défi du jour, dans les quatre états de la maquette validée le 30 novembre 2026. Il n'apparaît pas tant que les tournois sont coupés ou qu'aucun n'existe.

### Groupe G (emplacement du sponsor)

- **Où est le logo** : sur le disque `public` de Laravel (`storage/app/public/sponsors/`), servi sous `/storage/sponsors/…`. Sur le serveur, il faut le lien `php artisan storage:link` et un volume gardé d'un déploiement à l'autre ; ni l'un ni l'autre n'est encore dans `infra/`.
- **Qui est montré** : le sponsor principal de la saison active (`seasons.sponsor_id`) ; celui d'une saison seulement programmée n'est ni servi ni compté (groupe K), sur l'accueil (`GET /me`, `season.sponsor`) et sur le classement des villes (`GET /leaderboards/cities`, `meta.sponsor`). Sans sponsor : nul. Sponsor sans logo : son nom, et rien n'est compté.
- **Ce qui est compté** : une ligne par joueur, par jour de Cotonou et par emplacement, quand le serveur sert le logo. « Servi », pas « vu » : le serveur ne sait pas si l'image s'est affichée. Les comptes de l'équipe voient l'emplacement sans être comptés ; les partenaires de l'API ne reçoivent pas le sponsor.
- **Coût** : une clé de cache par joueur, jour et emplacement évite toute écriture après le premier affichage du jour ; l'index unique fait foi si le cache est vidé. Si l'écriture échoue, la clé est rendue et l'accueil répond quand même (groupe K). La lecture du sponsor ajoute une requête à `GET /me` et deux au classement des villes.
- **Pas de modèle `SponsorExposure`** : le service écrit directement dans la table.
- **Pas de purge** des affichages dans ce groupe : elle dépend du gel du bilan, au groupe H.
- **`sponsors.theme`** se choisit sur la fiche ; il ne sert qu'au bilan (groupe H).
- **Le refus d'un logo trop lourd, en SVG ou d'un autre type** repose sur le réglage du champ (PNG ou WebP, 50 Ko) ; les tests vérifient ce réglage, pas un vrai envoi de fichier, que le téléversement simulé de Filament ne sait pas typer.

### Groupe H (rapports sponsors)

- **`dompdf/dompdf` n'est pas installée** : `composer require` n'a pas abouti en deux minutes sur le poste (arrêté au chargement des dépôts ; `composer.json` et `composer.lock` sont inchangés). À la place, la solution de repli du constat 26 : le bouton « Télécharger la version imprimable » rend une page HTML A4 (`resources/views/reports/sponsor.blade.php`), sans image ni ressource distante, datée, que le navigateur imprime ou enregistre en PDF. Le jour où la bibliothèque s'installe, seule `ViewSponsorReports::download` change : la vue reste la même.
- **Ce qui se fige** : `sponsor_reports.metrics` garde, en un seul JSON, les mesures d'audience (`metrics`) et les tournois (`tournaments`). Les lots n'y sont jamais : ils se lisent à chaque affichage.
- **Qui est figé** : les sponsors signés ou payés dont `sponsors.season_id` est la saison close, dans la transaction de `Seasons::close()`. Le sponsor principal de la saison (`seasons.sponsor_id`) l'est aussi depuis le groupe K, même si sa fiche est rattachée à une autre saison ou à aucune, sous les mêmes conditions de statut ; le bilan garde alors la saison close (`sponsor_reports.season_id`), et la saison de la fiche ne se change plus. Un sponsor signé après la clôture de sa saison n'a pas de bilan figé : il reste « provisoire », ni téléchargeable ni servi par l'API.
- **Un bilan figé ne se réécrit pas** : un second gel ne change rien et n'écrit rien au journal.
- **Mesures absentes** : `players_exposed` et `logo_views` n'existent que si le sponsor a un logo ou des affichages enregistrés ; `themed_duels` que s'il a un thème. `challenges_accepted` existe toujours : défis par lien de la saison, non annulés et non supprimés, finis ou non.
- **`themed_duels`** compte aussi un défi par lien fini qui porte une question du thème : seuls les modes `daily` et `tournament` sont exclus.
- **Tournois du bilan** : tous ceux du sponsor, quel que soit leur statut au moment du gel ; « ayant joué » compte les inscrits dont la partie a commencé.
- **Journal** : `sponsor_report.frozen` et `sponsor_report.downloaded`, avec le sponsor pour sujet. `SponsorReport` n'est donc pas un modèle tracé et n'entre pas dans la carte des modèles de `AppServiceProvider`. « Copier le bilan » se fait dans le navigateur et n'écrit rien.
- **Texte du bilan** : celui de la démo, sans le montant du contrat ni le statut du sponsor (constat 27), avec une ligne « provisoire » ou « figé le … », et les libellés de ce qui est réellement mesuré (« Joueurs à qui le logo a été servi », « Défis relevés »). Les tournois disent inscrits et joueurs ayant joué.
- **Boutons** : « Copier le bilan » et « Télécharger la version imprimable » sont en tête de page, et non sous le texte comme dans la démo. Le second n'apparaît que pour un bilan figé.
- **Place dans le menu** : groupe « Pilotage », après le tableau de bord.
- **API** : une clé sans sponsor ne lit aucun bilan (lecture la plus stricte du constat 27). Clé d'un autre sponsor, clé sans sponsor, bilan non figé, sponsor inconnu : le même 404. Sans clé : le même 401, sponsor connu ou non (groupe K). Aucun client, même `internal`, ne lit tous les bilans.
- **Clés d'API** : champ « Sponsor lié », parmi tous les sponsors. Un sponsor supprimé délie ses clés, qui ne lisent alors plus rien.
- **Purge** : `App\Models\SponsorExposure` n'existe que pour `model:prune`, déjà planifié chaque nuit ; il retire les affichages d'un sponsor 90 jours après le gel de son bilan. Les affichages d'un sponsor jamais figé (prospect, saison jamais close) ne sont pas purgés.
- **Non vérifié** : la page et ses deux boutons dans un navigateur (la copie vers le presse-papiers, l'infobulle « Bilan copié. », l'impression en A4) ; le rendu PDF, faute de bibliothèque.

### Groupe I (notifications par campagne)

- **Canaux** (état au groupe I ; « Notification push » se choisit depuis le groupe J) : les trois canaux de la démo restent dans la liste ; seul « SMS » se choisit. « Notification push » (groupe J) et « WhatsApp » (hors du lot) sont grisés, refusés par le formulaire, et `Notifications::send` refuse d'envoyer une campagne qui porterait l'un d'eux. Le SMS part par `App\Sms\SmsSender`, déjà en place : seul le pilote « journal » existe, aucun SMS réel ne part.
- **Gestes de la démo** : « Programmer » d'un brouillon, « Envoyer maintenant » d'une campagne programmée. Un brouillon ne s'envoie pas sans être programmé. Une campagne envoyée ne se modifie ni ne se supprime.
- **Formulaire** : la ville est un second champ (« Une ville », puis la ville) au lieu d'une entrée par ville ; la campagne a une langue (constat 6) ; la date d'envoi porte une heure, saisie à l'heure de Cotonou, et elle est obligatoire. Écarts avec la démo.
- **Le titre ne part pas dans le SMS** : il nomme la campagne dans l'administration (il servira à la notification du navigateur). Le SMS porte le message, puis « STOP : » et le lien.
- **Message limité à 80 caractères** : « STOP : » et le lien de désabonnement en prennent près de 80 (adresse de la PWA, puis `/#/stop?t=` et 39 caractères). Avec une adresse de vingt caractères, le SMS tient en 160. Le nom de domaine définitif et le découpage du fournisseur (accents, plusieurs segments) ne sont pas connus.
- **Le lien de désabonnement** est `{PWA}/#/stop?t={joueur}.{signature}` : signature HMAC de 72 bits liée à la clé de l'application, sans date de fin. À la livraison du groupe I, la PWA n'avait pas l'écran `#/stop` qui lit le jeton et appelle `POST /notifications/unsubscribe` ; il est écrit depuis le groupe J (1er décembre 2026, voir plus bas).
- **`POST /notifications/unsubscribe`** répond 204 pour tout jeton, connu ou non ; un corps sans jeton répond 422, au format du projet (écart avec « 204, toujours »). Limite : trente appels par minute et par adresse, sur un compteur propre à la route depuis le groupe K. Rien au journal : ce n'est pas un geste de l'équipe.
- **L'accord** : `PATCH /me` avec `notifications_opt_in` ; la date du premier accord se garde tant qu'il n'est pas retiré. Le texte de l'accord et son écran sont à faire dans la PWA.
- **Qui est joint** : joueur actif, hors équipe, non supprimé, de la langue de la campagne, accord donné, téléphone vérifié. Le pays de la campagne est l'édition du jeu (`BJ`) et ne filtre pas les joueurs : la diaspora en fait partie. « Inactifs depuis 7 jours » : aucune question reçue depuis sept jours, comme les joueurs actifs du tableau de bord. « Acheteurs de parcours » : un achat actif ou terminé.
- **Les conditions se relisent à l'envoi** de chaque SMS : un joueur désabonné, suspendu ou supprimé après la mise en file n'est pas joint, et ne consomme ni place ni budget.
- **Plafond** : la place du jour est le nombre d'envois du jour du joueur plus un, tous canaux réunis, prise sous l'index unique (joueur, jour, place). Une place prise est gardée même si l'envoi au fournisseur échoue ensuite. Un plafond à zéro coupe toutes les campagnes.
- **Budget de SMS** : `notifications.sms_per_day` vaut 500 à la création (valeur choisie sans connaître le prix d'un SMS, à régler). Il est contrôlé deux fois : à l'envoi de la campagne, qui ne met en file que ce que le budget permet et le dit (« non envoyés » dans la colonne « Envoyés », avertissement, journal) ; puis à chaque SMS, sous un verrou par jour, ce qui fait foi si deux campagnes partent ensemble. Il compte les places prises, pas les SMS confirmés par le fournisseur.
- **« Envoyés »** compte les SMS remis au pilote d'envoi ; les destinataires sautés (plafond, budget, plus joignables) sont comptés à part. Aucune ligne par destinataire au journal.
- **Tâche en échec** : une tâche est rejouée trois fois, après 60 puis 300 secondes (groupe K). Si l'envoi échoue les trois fois, l'envoi reste « pending » en base et n'est compté ni envoyé ni sauté ; l'écran ne le montre pas. Si le fournisseur accepte le SMS mais que la suite échoue, la tâche rejouée peut l'envoyer une seconde fois.
- **Mise en file dans la requête** : « Envoyer maintenant » lit toute la cible et met une tâche en file par destinataire avant de répondre, dans la transaction qui marque la campagne « Envoyée » et sur la file `campaigns` (groupe K). Convient à quelques milliers de joueurs ; au-delà, une tâche de répartition par tranches sera nécessaire.
- **Journal** : `notification_campaign.created`, `.updated`, `.deleted`, `.scheduled` et `.sent` (titre, cible, canal, nombre de destinataires, nombre hors budget). Ni numéro ni jeton.
- **Cible vide** : « Envoyer maintenant » refuse et le dit ; à l'heure dite, la tâche planifiée marque la campagne « Envoyée » avec 0 destinataire et l'écrit au journal.
- **Réglages** : le budget s'affiche à côté de « Notifications par joueur », dans le bloc « Qualité et anti-triche », réservé à l'administrateur comme toute la page.
- **Place dans le menu** : groupe « Communauté », après Duels.
- **Non vérifié** : un vrai SMS (pas de fournisseur) ; deux campagnes réellement simultanées (les tests posent la même place deux fois et vérifient que la base refuse, sans processus concurrents) ; `notifications:dispatch` sous le planificateur et les tâches sous Horizon ; le module dans un navigateur (champ « Ville » qui apparaît, options grisées, fenêtre de confirmation et son nombre de destinataires) ; les tests Playwright, dont l'API simulée (`frontend/e2e/mock.ts`) ne rend pas encore `notifications` dans `GET /me`.

### Groupe J (notification du navigateur)

- **Bibliothèque** : `minishlink/web-push` 11.0, déjà installée. Charge chiffrée pour l'appareil en `aes128gcm` (RFC 8291), requête signée par les clés VAPID. Durée de vie d'une notification non remise : un jour, comme le plafond. `composer.json` la déclare avec la contrainte `*` : à resserrer (`^11.0`) au prochain passage de composer.
- **Clés VAPID** : `VAPID_SUBJECT`, `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` dans l'environnement, lues par `config/push.php` ; jamais en base ni au journal. Le sujet est une adresse `mailto:` ou `https://`. Tant que l'une des trois manque : `push_key` est nul dans `GET /me`, la PWA ne propose pas l'interrupteur, et « Envoyer maintenant » d'une campagne push est refusé avec « La notification push n'est pas configurée sur ce serveur ». Une campagne push programmée reste « Programmée » et la tâche planifiée le redit chaque minute dans sa sortie. Changer de paire de clés invalide tous les abonnements.
- **Adresse de l'abonnement** : le serveur fait une requête vers une adresse fournie par le client. Elle n'est acceptée qu'en `https`, sans port, ni identifiants, ni fragment (groupe K), et vers un hôte de la liste de `config/push.php` : `fcm.googleapis.com`, `*.push.services.mozilla.com`, `*.notify.windows.com`, `*.push.apple.com`. Tout le reste répond 422. 1 000 caractères au plus ; `p256dh` de 87 caractères et `auth` de 22, en base64url sans remplissage, tels que le navigateur les rend. L'hôte est rangé en minuscules (groupe K). À l'envoi, une redirection n'est pas suivie ; délai de cinq secondes (dix avant le groupe K). Un navigateur dont le service de push n'est pas dans la liste ne peut pas s'abonner : la liste s'allonge dans la configuration.
- **Dix appareils par joueur** (`push.max_per_player`) : au-delà, les plus anciens sont retirés. Sans borne, un seul compte ferait partir autant de requêtes qu'il déclare d'adresses à chaque campagne. Ajout au contrat.
- **Abonnement** : idempotent sur l'adresse, en une requête (`upsert`). Le même appareil qui change de compte passe au nouveau joueur. `DELETE` ne retire que la ligne du joueur connecté. Les deux routes : vingt appels par minute, sur un compteur qu'elles ne partagent qu'entre elles depuis le groupe K. Rien au journal d'audit : ce n'est pas un geste de l'équipe.
- **Qui est joint par une campagne push** : joueur actif, hors équipe, non supprimé, de la langue de la campagne, avec au moins un appareil abonné. Ni téléphone vérifié ni accord SMS (constat 30 : l'autorisation du navigateur vaut accord). L'interrupteur des SMS et celui de l'appareil sont indépendants.
- **Plusieurs appareils** : une seule place du jour, la notification part à tous. Dès qu'un appareil l'a reçue, le joueur est compté « envoyé » ; l'échec d'un autre appareil est alors perdu, pour ne pas notifier deux fois le premier en rejouant la tâche. Si aucun appareil ne reçoit et qu'au moins un envoi échoue, la tâche est rejouée (trois essais, comme le SMS).
- **Abonnement expiré** : un 404 ou un 410 du service de push supprime la ligne. Le joueur dont tous les abonnements étaient morts est compté sauté, et sa place du jour lui est **rendue** : il n'a rien reçu, un SMS du même jour le joint encore. Avec un plafond à 2 ou plus, une place rendue sous une place plus haute laisse un trou que le joueur ne reprend pas ce jour-là. `last_used_at` porte le dernier envoi accepté.
- **Plafond commun** : la place du jour se compte tous canaux réunis, sans changement : un SMS reçu bloque un push le même jour, et l'inverse.
- **Budget de SMS** : `notifications.sms_per_day` ne concerne que le SMS. Une campagne push ne le lit ni à l'envoi ni à chaque destinataire, n'est pas arrêtée par lui et ne le consomme pas ; le verrou quotidien du budget n'est pris que pour un SMS.
- **Message limité à 80 caractères, pour les deux canaux** : la limite posée pour le SMS est gardée pour le push. Un seul champ et une seule règle ; une notification est de toute façon coupée après deux lignes sur un téléphone. Le titre (100 caractères) part dans la notification, alors qu'il reste dans l'administration pour un SMS : l'aide du champ le dit. La notification ne porte pas de lien de désabonnement : elle se coupe sur l'appareil ou dans le jeu.
- **`url`** vaut toujours `/` : une campagne n'a pas de page de destination dans ce lot.
- **Module** : « Notification push » et « SMS » se choisissent ; « WhatsApp » reste grisé et refusé. La fenêtre de confirmation compte les joueurs abonnés. Une cible vide en push a son propre message.
- **Joueur supprimé** : la suppression d'un joueur est logique (`deleted_at`) ; ses abonnements restent en base jusqu'à la suppression définitive, mais il n'est plus joint.
- **Écarts au contrat** : `422` pour un corps mal formé sur les deux routes, et pour un hôte refusé ; `push_key` est nul aussi quand la paire est incomplète.
- **Partie PWA** (écrite par un autre agent) : bloc « Notifications » sur l'accueil, puisqu'il n'y a pas d'écran de profil, avec l'interrupteur des SMS (masqué si le téléphone n'est pas vérifié, avec un lien vers l'écran du téléphone) et l'interrupteur « sur cet appareil » (masqué si `push_key` est nul ou si le navigateur n'en est pas capable). Écran `#/stop`, sans connexion : il dit « Demande prise en compte » sans affirmer le désabonnement, puisque le serveur répond 204 à tout jeton. Réception dans `frontend/public/push-sw.js`, chargé par `workbox.importScripts`. Ces écrans n'ont pas de référence dans la démo. La phrase d'accord dit « au plus un message par jour » : elle devient fausse si `notifications.per_day` dépasse 1.
- **`frontend/e2e/mock.ts`** suit le serveur : `notifications.push_key` dans `GET /me`, 204 sur les deux routes d'abonnement, 204 ou 422 (`validation_failed`, `details.token`) sur `POST /notifications/unsubscribe`. Seuls les textes des messages d'erreur diffèrent, sans effet. Il ne simule ni le 422 d'un hôte refusé ni le 401.
- **Non vérifié** : un vrai envoi. Aucune notification n'est partie vers un service de push : les tests simulent le service, et le pilote réel n'est exercé que jusqu'à la requête chiffrée et signée, remise à un client HTTP simulé (201, 404, 410, 500). Restent donc à essayer avec de vraies clés : l'acceptation du jeton VAPID et du sujet par FCM, Mozilla, Windows et Apple ; le parcours dans un navigateur (Playwright bloque les service workers) ; un vrai téléphone, Android ou iPhone (sur iPhone, le jeu doit d'abord être ajouté à l'écran d'accueil) ; les tâches sous Horizon ; le module dans un navigateur.


### Groupe K (relecture indépendante)

Cinq relecteurs indépendants ont relu le lot 8 le 1er décembre 2026. Ce groupe applique leurs corrections, et rien d'autre.

Sécurité :

- **Les actions de l'administration revérifient la politique** : « Lancer » et « Clore » d'un tournoi, « Activer » et « Remplacer le QR » d'un commerce, « Suspendre » et « Réactiver » d'un coupon, « Programmer » et « Envoyer maintenant » d'une campagne refusent par 403 en tête d'exécution. Le bouton caché n'est plus la seule protection.
- **`GET /partner/reports/sponsors/{sponsor}`** reçoit l'identifiant brut (un à neuf chiffres) et cherche le sponsor après le contrôle de la clé. Sans clé, un sponsor connu et un sponsor inconnu rendent le même 401 : la route n'énumère plus les sponsors.
- **Compteurs d'appels propres** : `qr-scan`, `coupon-redeem`, `push-subscriptions` (les deux routes) et `unsubscribe`. Sans préfixe, toutes les routes `throttle:N,1` d'un joueur partagent un compteur : vingt scans consommaient la limite du coupon. Les routes des lots précédents (`verify-phone/confirm`, `payments`, achat d'un parcours, webhook de paiement) partagent toujours le leur. L'inscription au tournoi n'a pas de limite propre, seulement celle du jeu.
- **Adresse d'abonnement push** : hôte en minuscules à l'enregistrement et au retrait ; fragment (`#`), hôte commençant par un point ou contenant `..` refusés (422).
- **Empreinte du numéro des coupons** : HMAC-SHA-256 lié à la clé de l'application, calculé dans une seule fonction. Aucune donnée réelle n'existait : pas de migration de données. Changer `APP_KEY` défait la règle « un usage par numéro » pour les utilisations déjà enregistrées.

Tournois :

- **Téléphone vérifié exigé** à l'inscription et au lancement de la partie : `403 forbidden`, `details.reason` `phone_unverified`, la forme des coupons (même exception, `CouponRefused`). Un inscrit d'avant la règle sans téléphone est refusé aussi au lancement. Un compte invité ne joue plus l'épreuve en éclaireur.
- **Interrupteur coupé** : `tournaments:tick` ne fait rien ; un tournoi reste en l'état et reprend à la réouverture.
- **Course entre la partie et la clôture** : `start()` lit le tournoi sous verrou partagé ; `close()` (et `open()`) prenaient déjà la même ligne sous verrou exclusif. Aucune partie ne naît dans un tournoi en train de se clore.
- **Podium** : `top()` applique les filtres du classement (joueur actif, non supprimé, hors équipe).
- **Pays** posé à la création depuis `duel.country`, comme les campagnes.
- **Module Joueurs** : « Duels » ne compte plus les parties de tournoi, comme le tableau de bord.
- **Tâches planifiées** : `tournaments:tick` et `notifications:dispatch` gardent leur verrou cinq minutes au lieu de vingt-quatre heures.

Bilans des sponsors :

- **Un bilan figé garde sa saison** (`sponsor_reports.season_id`), et le champ « Saison » de la fiche est désactivé dès qu'un bilan figé existe.
- **Le sponsor principal de la saison est figé** même si sa fiche n'y est pas rattachée ; ses mesures de duels sont alors celles de la saison close. Un sponsor n'a toujours qu'un bilan : principal d'une saison et rattaché à une autre, il n'est pas refigé à la clôture de la seconde.
- **Saison programmée** : `Season::current()` rend la saison active, sinon la prochaine programmée ; `SponsorExposure::serve` lit maintenant `Season::active()`, comme le classement des villes. `GET /me` annonce toujours la saison programmée, sans son sponsor.
- **Affichage non noté** : si l'écriture échoue, la clé de cache est rendue, l'erreur va au journal de l'application et `GET /me` répond : l'accueil du joueur passe avant une mesure d'audience.

Notifications :

- **File `campaigns`** pour les tâches de campagne, ajoutée au superviseur de Horizon à côté de `default`. Avec `balance: auto`, chaque file garde ses processus : une campagne ne retarde pas le code de vérification du téléphone. Un travailleur lancé hors Horizon (`queue:work`) doit nommer les deux files.
- **Mise en file dans la transaction** de `send()` : si elle échoue, la campagne n'est pas marquée « Envoyée » et repart à la minute suivante. `after_commit` est à `false` : une tâche peut être prise avant la validation ; `deliver()` ne lit pas le statut `sent`, et ses compteurs attendent le verrou de la campagne. Une tâche partie avant un échec retrouve sa place au second passage : personne n'est joint deux fois.
- **`notifications:dispatch`** ne meurt plus sur une panne : elle la note (« En attente : … »), l'envoie au journal de l'application et passe à la campagne suivante.
- **Délai entre les essais** : 60 puis 300 secondes. Délai du client HTTP du push : 5 secondes, pour que dix appareils tiennent sous les 60 secondes de Horizon.
- **Désabonnement toujours joignable** : `POST /notifications/unsubscribe` répond en maintenance et rejoint `Endpoints::ALWAYS_OPEN`.

Import et coupons :

- **Doublon avec une espace insécable** : l'énoncé s'enregistre normalisé, et la comparaison normalise aussi en base (U+00A0, U+202F, espaces multiples) pour les questions saisies à la main. L'espace insécable devant « ? » d'un énoncé importé devient donc une espace ordinaire.
- **« A completer »** sans accent n'est plus une source, à l'import en lot, à l'import par fichier et à la soumission.
- **`used` du scan** tient compte de l'empreinte du numéro vérifié du joueur : un coupon déjà servi à son numéro sur un autre compte n'est plus proposé.

PWA (corrigée à part, avant ce groupe) :

- L'interrupteur push renvoie l'abonnement au serveur à l'ouverture.
- La preuve d'un coupon relue plus tard s'affiche « Déjà utilisé le … », sans la consigne de la montrer.
- Les boutons du tournoi disparaissent après l'heure de fin.
- L'inscription au tournoi renvoie vers la vérification du numéro.

Dépendances : Filament est monté de 5.11.4 à 5.12.3 (18 avis de sécurité fermés). Restent 7 avis sur `symfony/html-sanitizer`, `symfony/filesystem` et `symfony/yaml`, jugés non atteignables.

Laissé en l'état :

- Le bloc d'accueil ne montre pas le rang final si un autre tournoi est déjà programmé.
- Les raisons de rejet de l'import sont enregistrées en français.
- Un tournoi encore ouvert à la clôture de la saison est figé incomplet dans le bilan.
- Les duels des comptes de l'équipe comptent dans deux mesures du bilan.
- `POST /coupons/{code}/redeem` distingue un code inconnu (ordre écrit au plan).
- L'audience du bilan compte les comptes invités.
- Un joueur peut prendre l'adresse d'abonnement d'un autre s'il la connaît.
- Le logo du sponsor n'est pas servi en recette : ni `storage:link`, ni volume, ni règle Traefik pour `/storage`.
- Le pilote de SMS « journal » lève une exception en production : une campagne SMS y échouerait après avoir pris place et budget.

Non vérifié : la course entre `start()` et `close()` avec de vrais processus concurrents (le verrou est posé, aucun test ne le met en concurrence) ; la répartition des processus de Horizon entre `default` et `campaigns` (Horizon ne tourne pas sous Windows) ; le délai de cinq secondes du client HTTP du push (réglage lu, pas mesuré) ; le champ « Saison » grisé dans un navigateur.
