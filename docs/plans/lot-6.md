# Plan du lot 6 : parcours

Statut : **validé le 29 novembre 2026**, avec ses seize recommandations. Écrit le 29 novembre 2026, à partir de `docs/contexte-projet.md`, des prompts 10.1 à 10.4 de `docs/prompts.md`, de `demo/admin/index.html` (module « Parcours », lignes 159 à 162 et 267 à 269), de `demo/jeu/index.html` (écran Parcours, lignes 189 à 193 et 345 à 359 ; offre sur l'écran de résultat, lignes 328 à 331), des deux dossiers PDF (chapitre « Parcours vendus par les duels ») et du code du lot 5.

À la fin du lot 6, un joueur voit le catalogue des parcours, en achète un pour lui ou pour un proche, valide ses étapes dans l'ordre (code QR sur place, énigme à distance) et reçoit la carte exclusive à la dernière. L'équipe gère parcours, étapes et créateurs dans l'administration, et lit les ventes et la part due à chaque créateur.

Le lot part de `lot-5/cloture` (les paiements ne sont pas dans `main`) et reste sur ses branches `lot-6/*`, non fusionnées dans `main` avant le lancement du 28 décembre, sauf demande contraire.

## Ce que le lot attend de Gislain

| N° | Il faut | Bloque | Délai |
| --- | --- | --- | --- |
| 1 | Les documents sources du parcours de Ouidah (prompt 10.4 : « à partir des documents du dossier [chemin] ») | Le contenu du parcours pilote. Rien ne s'écrit de mémoire (règle 4) | Avant le groupe G |
| 2 | Le valideur culturel, toujours inconnu | La publication du parcours pilote : la Route des Esclaves est un lieu de mémoire | Avant toute publication |
| 3 | Les clés du bac à sable FedaPay (déjà demandées au lot 5) | Tout achat réel, même d'essai | Dès que possible |
| 4 | Le nom d'un créateur réel et l'accord écrit sur sa part | La mise en vente réelle, pas le développement | Avant la mise en vente |

Sans les points 1 et 2, le lot se développe et se teste en entier avec un parcours fictif de test ; **le parcours de Ouidah ne sera ni écrit ni publié**, et ce sera dit dans le compte rendu.

## Constats à trancher

Chaque ligne porte une recommandation ; le reste du plan la suppose acceptée.

| N° | Constat | Recommandation |
| --- | --- | --- |
| 1 | **Rien n'existe pour les parcours** : ni `trails`, ni `trail_steps`, ni `trail_purchases`, ni `creators`. Le contexte les décrit, le schéma du MVP ne les a pas créées. | Une migration les crée (voir « Modèle de données »). |
| 2 | **L'euro.** Le prompt dit « prix en XOF ou en EUR selon le joueur » ; FedaPay n'encaisse que le XOF (constat 5 du lot 5). | Chaque parcours a ses deux prix, comme la démo. Le joueur hors zone CFA **voit** le prix en euros, à titre indicatif ; le paiement part **en XOF**, au prix XOF, et l'écran le dit avant le paiement. Aucune conversion calculée par nous. À rouvrir si FedaPay ouvre l'euro. |
| 3 | **Le pseudo n'est pas unique** (aucune contrainte en base). « Désigner un bénéficiaire par son pseudo » peut donc viser plusieurs joueurs. | Le bénéficiaire se désigne par son **numéro vérifié**, ou par son pseudo si un seul joueur actif le porte. Pseudo partagé : `422`, « précisez son numéro ». |
| 4 | **Chercher un joueur par numéro révèle qui a un compte.** | Même réponse `422 validation_failed` que le bénéficiaire soit introuvable, suspendu ou ambigu par numéro ; 10 achats par minute (limite déjà posée sur les paiements). Le pseudo du bénéficiaire n'est rendu qu'après l'achat. |
| 5 | **Cinq types dans la démo**, deux seulement se vendent par ce circuit. « Sur place guidé » (le guide encaisse, commission de 15 %) et « Groupe » (sur devis) sont un autre modèle de revenus. | Les cinq types existent dans l'administration ; seuls « Sur place autoguidé », « À distance » et « À distance, 8 à 14 ans » peuvent passer à « Publié » dans ce lot. Les deux autres restent en brouillon. |
| 6 | **« 7 épisodes sur 7 jours »** (démo, parcours à distance) : un épisode par jour, certificat final. Le prompt 10.2 ne demande que l'ordre. | Ordre imposé seulement. Ni délai d'un jour entre étapes, ni certificat, ni récit audio : hors du lot, à redemander. |
| 7 | **« Propose un duel final »** : le dossier parle d'un duel « contre les autres visiteurs du jour », mode qui n'existe pas. | La réponse de la dernière étape porte `final_duel: true` ; la PWA propose alors un duel ordinaire (`POST /duels`) et le défi à partager. Aucun nouveau mode de duel. |
| 8 | **La « maîtrise d'un thème » n'existe pas côté serveur**, et l'offre « une seule fois par jour » ne peut pas se décider dans le navigateur (règle 3). | Le serveur décide. `GET /duels/{id}` gagne un champ `trail_offer`, vide ou rempli. Maîtrise = part de bonnes réponses du joueur sur le thème du parcours, à partir de 5 réponses. L'offre sort après une victoire dont une question portait ce thème, ou au passage d'un palier (50, 70, 90 %), jamais après une défaite, jamais pour un parcours déjà possédé, une fois par jour (date gardée sur le joueur). |
| 9 | **La mesure part du serveur**, jamais du navigateur (lot 4). « Offre ouverte » est un geste du navigateur. | Quatre événements ajoutés à la liste fermée : `trail_offer_seen` (offre servie), `trail_offer_opened` (`GET /trails/{id}?source=offer`), `trail_purchased`, `trail_completed`. Propriétés : identifiant du parcours, type, cadeau ou non. Rien de personnel. |
| 10 | **Les créateurs** : la démo n'a qu'un champ texte, le dossier une table (`nom`, `type`, coordonnées de reversement), et aucun des 27 modules ne leur est consacré. | Table `creators`, gérée depuis la fiche du parcours (choisir ou créer). Pas de 28e module. |
| 11 | **La part du créateur** : « calculée et enregistrée à chaque vente ». Rien ne dit comment elle est versée. | Le pourcentage est copié et le montant calculé (arrondi à l'entier inférieur) sur l'achat, au moment où le paiement réussit ; un remboursement l'annule. Le module affiche le total dû par créateur. **Le reversement lui-même reste manuel**, hors du jeu. |
| 12 | **Les étapes n'ont pas d'écran dans la démo** (le module Parcours n'a que la liste). Sans elles, aucun parcours ne peut être saisi. | Un onglet « Étapes » dans la fiche du parcours : ordre, titre, récit, énigme, réponse, code QR, carte. Écart avec la démo, à valider. |
| 13 | **Le code QR et la réponse à l'énigme sont des secrets** (règle 3). | Jamais envoyés au client. Comparaison à temps constant ; réponse comparée sans casse, sans accents, sans espaces superflus. 10 essais par minute et par achat. Le code QR d'une étape se régénère depuis l'administration (un code photographié circule vite). |
| 14 | **Aucun jeu d'argent** (règle 2). | Conforme : prix fixe, contenu connu d'avance, carte désignée et non tirée au sort. Rien d'aléatoire ne s'achète. |
| 15 | **Le retour après paiement** : FedaPay renvoie vers `/paiement/{id}`, route que la PWA n'a pas. | Le groupe E crée cet écran : il lit `GET /payments/{id}` jusqu'au résultat, puis mène au parcours. |
| 16 | **Calendrier.** Le lot 6 est prévu pour février 2027, et les points bloquants du lancement du 28 décembre (VPS, valideur, questions, règlement) ne sont pas levés. | Le lot se fait maintenant puisque vous le demandez ; il ne touche pas `main` et ne retarde donc pas le MVP. À vous de dire si le lancement doit repasser devant. |

## Contrats d'API

Toutes les routes sont sous `/api/v1`, jeton joueur, fonctionnalité `trails` active (sinon `503 endpoint_disabled`). Erreurs au format du projet.

### `GET /trails`

Parcours publiés du pays du joueur, dans sa langue (français à défaut).

```json
{ "data": [ { "id": 1, "name": "…", "type": "self_guided", "summary": "…", "icon": "porte",
              "steps_count": 6, "price": { "amount": 2000, "currency": "XOF" },
              "display_price": { "amount": 10, "currency": "EUR" },
              "purchase": { "id": "01J…", "status": "active", "steps_done": 2, "gift_from": null } } ] }
```

- `display_price` : vide pour un joueur de la zone CFA. `price` est toujours ce qui sera encaissé.
- `purchase` : l'achat dont le joueur est **bénéficiaire**, ou vide. C'est ainsi qu'un parcours offert apparaît chez le proche.

### `GET /trails/{trail}`

Même forme, plus `steps` : `position`, `title`, `status` (`done`, `current`, `locked`), et `story` et `riddle` **seulement** pour les étapes faites et pour l'étape en cours d'un bénéficiaire. Jamais la réponse ni le code QR. `?source=offer` note l'ouverture de l'offre. Parcours non publié : `404`.

### `POST /trails/{trail}/purchases`

Fonctionnalité `purchases` active aussi. En-tête `Idempotency-Key` obligatoire. 10 requêtes par minute.

```json
{ "beneficiary": "+22997000000" }
```

`beneficiary` est facultatif (absent : pour soi) : un numéro ou un pseudo. `201` (ou `200` si la même clé rejoue) :

```json
{ "data": { "id": "01J…", "status": "pending", "trail_id": 1, "gift": true, "beneficiary": "Koffi_229",
            "payment": { "id": "01J…", "status": "pending", "amount": 2000, "currency": "XOF", "checkout_url": "https://…" } } }
```

- Le prix vient du parcours, jamais de la requête.
- Bénéficiaire introuvable, suspendu ou ambigu : `422 validation_failed`.
- Le bénéficiaire possède déjà ce parcours (achat actif ou terminé) : `409 conflict`.
- Agrégateur injoignable : `502 payment_provider_unavailable`, rien n'est gardé.
- L'achat ne devient `active` qu'au passage du paiement à « Réussi » (webhook ou relecture) ; un remboursement le passe à `revoked`. La carte exclusive déjà gagnée n'est pas reprise.

### `POST /trail-purchases/{purchase}/steps/{n}/complete`

Réservé au bénéficiaire (`404` sinon), achat `active`. 10 requêtes par minute.

```json
{ "code": "…" }
```

ou `{ "answer": "…" }` : `code` pour un parcours sur place, `answer` pour un parcours à distance. `200` :

```json
{ "data": { "step": 6, "steps_done": 6, "completed": true,
            "card": { "code": "porte", "icon": "porte", "name": "…" }, "final_duel": true } }
```

- Étape hors d'ordre ou déjà validée : `409 conflict`. Mauvais code ou mauvaise réponse : `422 validation_failed`, rien n'avance.
- La carte de l'étape s'attribue une seule fois (contrainte unique déjà en base) ; `card` est vide si le joueur l'avait.
- `completed` et `final_duel` ne sont vrais qu'à la dernière étape.

### `GET /duels/{id}` (ajout)

Champ `trail_offer`, vide le plus souvent : `{ "trail_id": 1, "name": "…", "theme": "…", "mastery": 70 }`.

## Modèle de données

- `creators` : `name`, `type` (`guide`, `museum`, `historian`), `payout_contact` (texte libre, écarté du journal), dates.
- `trails` : `type` (`self_guided`, `guided`, `remote`, `remote_kids`, `group`), `theme` (thème de questions lié, facultatif), `icon`, `price_xof`, `price_eur`, `creator_id`, `creator_share_percent`, `country`, `status` (`draft`, `published`), dates, suppression logique.
- `trail_translations` : `trail_id`, `locale`, `name`, `summary` (règle 5).
- `trail_steps` : `trail_id`, `position` (unique par parcours), `qr_code`, `answer`, `card_id` (facultatif).
- `trail_step_translations` : `trail_step_id`, `locale`, `title`, `story`, `riddle`.
- `trail_purchases` : `id` (ULID), `trail_id`, `buyer_id`, `beneficiary_id`, `payment_id` (unique), `status` (`pending`, `active`, `completed`, `revoked`), `steps_done`, `creator_id`, `creator_share_percent`, `creator_amount`, `activated_at`, `completed_at`, dates.
- `players` : `trail_offer_shown_on` (date).
- `payments.product` vaut `trail:{id}` pour un parcours ; le module Paiements affiche alors « Parcours » et le nom, comme la démo.

## Architecture

- `App\Services\Trails` : catalogue, achat (appelle `Payments::start`, crée l'achat dans la même transaction), validation d'étape (verrou sur la ligne de l'achat), offre.
- Livraison : `Payments::sync()` porte déjà l'endroit prévu (« le lot 6 branche ici les parcours »). Au passage à « Réussi », l'achat lié devient actif et la part du créateur est figée ; au passage à « Remboursé », il est retiré. Rien d'autre ne change dans les paiements.
- `Catalog::find()` apprend à lire `trail:{id}` : prix du parcours publié, en XOF.
- `Cards` : une méthode pour attribuer une carte désignée, sans duel.
- Chaque action d'administration écrit dans `audit_logs` ; le code QR, la réponse et les coordonnées de reversement n'y figurent pas en clair.

## Groupes de tâches

| Groupe | Contenu | Contrôles |
| --- | --- | --- |
| A | Migration, modèles, fabriques, noms courts du journal, ce plan, catalogue du contexte | Migration aller et retour, tests de schéma, Pint |
| B | `GET /trails`, `GET /trails/{trail}`, `POST /trails/{trail}/purchases`, livraison et retrait dans `sync()`, part du créateur, `openapi.yaml` | Tests : achat pour soi, cadeau par numéro et par pseudo, bénéficiaire introuvable, pseudo partagé, déjà possédé, double clic, fonctionnalité coupée (`trails`, puis `purchases`), prix jamais lu dans la requête, livraison après webhook, remboursement, part calculée et annulée, secrets absents des réponses |
| C | `POST /trail-purchases/{purchase}/steps/{n}/complete` | Tests : ordre imposé, mauvais code, mauvaise réponse, réponse avec accents et majuscules, étape déjà validée, achat d'un autre, achat non payé ou retiré, carte attribuée une seule fois, deux validations simultanées |
| D | Module « Parcours » de l'administration : colonnes et statuts de la démo, onglet « Étapes », créateurs, ventes et part due, publication | Tests par rôle (administrateur et commercial ; valideur et support exclus), publication refusée sans étape ou pour un type non vendu, journal |
| E | PWA : écran Parcours, écran d'étape, achat et cadeau, retour de paiement `/paiement/{id}` | Playwright contre l'API simulée ; textes dans vue-i18n ; icônes de `design/icones.svg` |
| F | Offre sur l'écran de résultat (`trail_offer`), les quatre événements de mesure | Tests : jamais après une défaite, une fois par jour, pas pour un parcours possédé, palier ; Playwright |
| G | Parcours pilote de Ouidah : six étapes, français et anglais, sources | **Seulement si les documents sont fournis.** Livré en brouillon, jamais publié par moi |
| H | Relecture indépendante (qualité et sécurité), corrections, compte rendu | Suite complète, Pint, construction du frontend |

## Ce qui ne sera pas vérifié dans ce lot

- Un achat réel, même en bac à sable, tant que les clés FedaPay manquent.
- La lecture d'un vrai code QR sur place : la PWA saisit ou reçoit le code par un lien ; l'impression des codes et leur pose sur les sites ne sont pas du code.
- Le reversement aux créateurs : il est manuel.
- Le parcours de Ouidah, tant que les documents et le valideur manquent.

## Hors du lot

Parcours guidés et de groupe à la vente, épisodes quotidiens, certificat, récit audio, coupons chez les commerçants et réduction « à distance puis sur place » (lot 8), `GET /partner/trails` et webhooks `trail.purchased` et `trail.completed` (lot 7), notification du bénéficiaire (lot 8), parcours offert comme lot de sponsor, pass retour, paiement en euros, reversement automatique, titre d'explorateur.

## Écarts constatés en cours de lot

- Groupe B : le catalogue rend les parcours de **l'édition** (`config('duel.country')`), pas ceux du pays du joueur : un joueur de Paris a `FR` pour pays et ne verrait sinon aucun parcours du Bénin. Son pays ne sert qu'à décider d'afficher le prix en euros.
- Groupe B : dans `GET /trails`, `purchase` n'est rempli que pour un parcours **possédé** (achat actif ou terminé). Un achat encore en attente de paiement se suit par `GET /payments/{id}`.
- Groupe B : la réponse d'un achat porte le paiement entier, au format de `GET /payments/{id}` (avec `product` et `created_at`), plutôt qu'un extrait.
- Groupe B : `POST /payments` refuse un article `trail:{id}` (`422`) : un parcours ne se paie que par son achat.
- Groupe B : si deux paiements sont réglés pour le même parcours et le même joueur (deux clés d'idempotence différentes), le second est « Réussi » mais ne livre rien (`delivered_at` vide, achat resté en attente, ligne au journal du serveur) : il est à rembourser à la main. Rien ne le signale encore dans l'administration (groupe D).
- Groupe B : sans créateur désigné sur le parcours, la part due est 0, quel que soit le pourcentage.
- Groupe D : les étapes se saisissent par un geste « Étapes » sur la ligne du parcours (une fenêtre, une ligne par étape), pas par un onglet : le module est une liste à fenêtres, comme les autres.
- Groupe D : la part due s'affiche par parcours (colonne « Dû au créateur »), à côté du nom du créateur, et non en un total par créateur.
- Groupe D : une fois le parcours possédé par un joueur, ses étapes se corrigent ou s'ajoutent à la fin ; elles ne se retirent ni ne se déplacent (les achats comptent les étapes faites par leur position).
- Groupe D : un parcours dépublié reste lisible et jouable par ceux qui le possèdent (`GET /trails`, `GET /trails/{trail}`) ; il n'est plus vendu.
- Groupe D : le module « Paiements » affiche « Parcours « nom » » et signale un paiement encaissé qui n'a rien livré.
- Groupe D : le code du QR s'affiche en texte dans l'administration ; l'image du code QR et son impression ne sont pas faites.
- Groupe E : l'achat et le cadeau se font depuis la liste, comme dans la démo ; l'écran des étapes (`/parcours/{id}`) n'existe que pour celui qui possède le parcours. La liste ne détaille pas les étapes d'un parcours possédé : elle donne l'avancement et mène à l'écran des étapes.
- Groupe E : pas de lecteur de code QR dans la PWA. Le code QR imprimé sur un lieu contient l'adresse `{PWA}/#/parcours/{id}?code={code}` : l'appareil photo du téléphone l'ouvre, le champ est rempli, le joueur valide. Le code se saisit aussi à la main.
- Groupe E : l'adresse de retour donnée à FedaPay devient `{PWA}/#/paiement/{id}` (elle était sans `#`, donc introuvable sur un hébergement statique). Non vérifié : que FedaPay garde la partie après `#` au retour.
- Groupe E : après un paiement, l'écran mène à la liste des parcours, pas au parcours lui-même (un parcours offert n'est pas chez celui qui paie).
- Groupe F : le déclenchement « au passage d'un palier » n'est pas codé à part. Hors défaite, la maîtrise d'un thème ne bouge que si le duel portait une question de ce thème : ce cas est déjà celui de « victoire avec une question du thème ». Une égalité ne déclenche rien.
- Groupe F : `mastery` est nul en dessous de cinq réponses sur le thème ; l'écran dit alors « Envie d'aller plus loin ? » au lieu d'un pourcentage.
- Groupe F : `trail_offer_seen` porte `trail_id` et `type` ; `trail_purchased` et `trail_completed` portent en plus `gift`. Aucun ne porte la maîtrise ni rien de personnel.
- Groupe F : l'offre mène à la liste des parcours (`/parcours?offre={id}`), d'où part `GET /trails/{id}?source=offer`.
- Groupe H : `GET /payments/{id}` porte un champ `delivered` (ajout au contrat du lot 5), pour que l'écran de retour ne dise pas « le parcours est ouvert » d'un paiement qui n'a rien livré.
- Groupe H : le pseudo du bénéficiaire n'est rendu qu'une fois le paiement réussi (constat 4 appliqué à la lettre).

## Compte rendu du lot 6

Écrit le 29 novembre 2026. Le lot est fait sauf le parcours pilote, sur les branches locales `lot-6/*` (la dernière : `lot-6/cloture`), non poussées, non fusionnées dans `main` (constat 16).

### Ce qui est livré

| Groupe | Contenu | Commit |
| --- | --- | --- |
| A | Plan, tables des parcours, modèles, fabriques | `8745627` |
| B | `GET /trails`, `GET /trails/{trail}`, `POST /trails/{trail}/purchases`, livraison et retrait par le paiement, part du créateur | `4ec1de4` |
| C | `POST /trail-purchases/{purchase}/steps/{n}/complete` | `a2a1e0b` |
| D | Module « Parcours » de l'administration | `29e6233` |
| E | PWA : écrans Parcours, étapes, retour de paiement | `3c1ea4d` |
| F | Offre après un duel, quatre événements de mesure | `89b4e35` |
| G | Parcours pilote de Ouidah | **non fait** |
| H | Relecture indépendante, corrections, ce compte rendu | commit de clôture |

### Le parcours de Ouidah n'est pas écrit

Ni les documents sources ni le valideur culturel n'ont été fournis. Rien n'a été rédigé de mémoire (règle 4), et aucun parcours n'existe en base : les tests emploient un parcours fictif. Le jour où les documents arrivent, le parcours se saisit dans l'administration (fiche, puis « Étapes »), reste en brouillon, et ne se publie qu'avec l'accord du valideur.

### Relecture indépendante

Faite par un relecteur distinct, en lecture seule, sur tout le diff du lot. Aucun défaut critique ni élevé. Les chemins d'argent tiennent à la lecture : prix jamais lu chez le client, livraison sous verrou, part figée au paiement et annulée au remboursement, idempotence tenue ; les secrets des étapes ne sortent ni des réponses ni du journal.

| N° | Gravité | Constat | Suite |
| --- | --- | --- | --- |
| 1 | Moyenne | Ouvrir un achat-cadeau sans le payer rendait le pseudo du proche : un numéro se reliait à un pseudo | Corrigé : pseudo rendu après paiement seulement |
| 2 | Moyenne | Un parcours publié pouvait être rendu invendable ou injouable en le modifiant (type, prix, étapes retirées ou sans réponse) | Corrigé : les contrôles de la publication sont rejoués à chaque modification d'un parcours publié |
| 3 | Moyenne | « Dû au créateur » attribuait au créateur actuel la part figée pour l'ancien | Corrigé : seules comptent les ventes figées pour le créateur affiché |
| 4 | Faible | Un paiement encaissé sans livraison affichait « le parcours est ouvert » | Corrigé : champ `delivered`, texte dédié |
| 5 | Faible | Un identifiant de parcours non numérique répondait 500 | Corrigé : 404 |
| 6 | Faible | Les coordonnées de reversement d'un créateur se saisissent à sa création et ne se relisent ni ne se corrigent ensuite | Corrigé le 1er décembre 2026 : geste « Créateur » sur la ligne du parcours (commercial et administrateur), qui relit et corrige la fiche ; la correction est au journal avec « *** » pour les coordonnées |
| 7 | Faible | Le lien d'un code QR ou le retour de paiement, ouvert sans compte, était perdu | Corrigé : gardé pour après l'inscription |
| 8 | Faible | Un parcours d'une autre édition s'achetait par son numéro | Corrigé |

Ajouté en plus, sur des points que le relecteur n'avait pas pu trancher : l'offre après un duel ne sort ni pour un défi du jour, ni pour une partie sans adversaire, ni pour un ancien duel relu.

### Ce qui n'a pas été vérifié

- **Aucun achat réel**, même en bac à sable : pas de clés FedaPay. En particulier, que FedaPay conserve la partie après `#` de l'adresse de retour.
- **La PWA contre le vrai serveur** : les écrans sont testés contre une API simulée, le serveur par ses propres tests ; les deux ne se sont jamais parlé pour un achat.
- **La concurrence réelle** : verrous et index unique sont jugés justes à la lecture et par des tests qui rejouent à la suite, pas par deux connexions simultanées.
- **L'écran de l'administration** n'a pas été regardé dans un navigateur ; ceux de la PWA l'ont été sur le frontend construit, avec des données fictives.
- **L'envoi réel d'un événement à PostHog** : les tests s'arrêtent à la mise en file.
- **L'image Docker et Octane** n'ont pas été essayés avec le lot.

### Ce qui reste à décider ou à faire

- Parcours de Ouidah : repoussé à février 2027 (décision du 1er décembre 2026), après le choix du valideur culturel. Documents attendus dans `contenu/sources/ouidah/`.
- FedaPay : le porteur pose lui-même les clés dans `recette.env` (1er décembre 2026). À son signal, refaire un achat de bout en bout, y compris le retour avec `#`.
- `trails` et `purchases` restent fermées au lancement du 28 décembre et s'ouvrent en février 2027 (décision du 1er décembre 2026) : l'onglet affiche « Bientôt disponible ».
- Constat 6 de la relecture : fait le 1er décembre 2026. Les coordonnées de reversement se relisent et se corrigent par le geste « Créateur » de la ligne d'un parcours. Restent : elles sont en clair en base (cachées des réponses et du journal, pas chiffrées), leur lecture n'est pas tracée, et un créateur lié à aucun parcours ne s'atteint qu'après l'avoir choisi sur un parcours.
- Le code QR à imprimer : fait le 1er décembre 2026. Le geste « QR codes » d'un parcours sur place montre, pour chaque étape à code, l'image qui porte `{PWA}/#/parcours/{id}?code={code}`, le code et l'adresse. Restent : pas de mise en page d'impression (l'image se copie ou s'imprime depuis la fenêtre), et l'image n'a pas été lue par un vrai téléphone.
- Le remboursement d'un second paiement pour un parcours déjà possédé : signalé dans le module Paiements, fait à la main.
- Fusionner les lots 5 et 6 dans `main` : après le lancement du 28 décembre, sauf demande contraire.
- Hors du lot, inchangé : parcours guidés et de groupe à la vente, épisodes quotidiens, certificat, récit audio, notification du bénéficiaire, paiement en euros, reversement automatique.
