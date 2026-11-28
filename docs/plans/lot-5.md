# Plan du lot 5 : paiements

Statut : validé par Gislain le 28 novembre 2026, avec les douze recommandations. Écrit le 28 novembre 2026, à partir de `docs/contexte-projet.md`, des prompts 9.1 et 9.2 de `docs/prompts.md`, de `demo/admin/index.html` (module « Paiements », lignes 163 à 168, 271 à 273 et 479), des deux dossiers PDF et de la documentation officielle de FedaPay lue ce jour (`docs.fedapay.com`).

Agrégateur retenu : **FedaPay** (décision de Gislain, 28 novembre 2026). Mode test (bac à sable) uniquement dans ce lot.

À la fin du lot 5, le serveur sait encaisser : un joueur lance un paiement, FedaPay le confirme par webhook, le serveur revérifie auprès de FedaPay avant de livrer, l'équipe suit les transactions dans l'administration, vérifie celles qui traînent et enregistre les remboursements. Aucun joueur ne paie encore pour de vrai : il n'y a rien à vendre avant le lot 6 (constat 1).

## Ce que le lot attend de Gislain

| N° | Il faut | Bloque | Délai |
| --- | --- | --- | --- |
| 1 | Un compte FedaPay. Le bac à sable est utilisable dès l'inscription ; la validation du compte marchand (une à trois semaines) ne sert qu'au passage en production, hors de ce lot | Tout essai réel contre FedaPay (groupe B) | Immédiat pour le bac à sable |
| 2 | La clé secrète du bac à sable et le secret du webhook, posés par vous dans `backend/.env` (`FEDAPAY_SECRET_KEY`, `FEDAPAY_WEBHOOK_SECRET`). Je ne lis ni n'affiche ce fichier (règle 6) | Les essais réels ; les tests automatiques, eux, tournent sans | Immédiat |
| 3 | Une adresse HTTPS publique pour recevoir les webhooks. La recette n'existe pas encore (pas de VPS) | L'essai d'un vrai webhook FedaPay | Dépend du VPS |

Sans ces trois points, le lot se développe et se teste quand même en entier contre un agrégateur simulé, mais **aucun échange réel avec FedaPay n'aura été vérifié** : ce sera dit dans le compte rendu.

## Constats à trancher

Chaque ligne porte une recommandation ; le reste du plan la suppose acceptée.

| N° | Constat | Recommandation |
| --- | --- | --- |
| 1 | **Rien n'est à vendre.** Les parcours arrivent au lot 6. Le dossier commercial cite « pass saison à 500 FCFA, lot de vies à 200 FCFA, avatars à 300 », mais aucun n'est spécifié, et le même dossier interdit les « vies payantes qui bloquent la partie ». | Le lot 5 livre la tuyauterie, pas un produit. Un catalogue minimal dans `config/products.php`, avec un seul article d'essai, refusé en production. La fonctionnalité « Achats dans le jeu » des réglages reste coupée. Le lot 6 y branchera les parcours. Définir un pass saison ou des avatars est une décision de modèle de revenus : à vous. |
| 2 | **La table `payments` n'existe pas.** Le contexte la décrit, mais le schéma du MVP ne l'a pas créée. | Une migration la crée (voir « Modèle de données »). |
| 3 | **La signature des webhooks FedaPay n'est pas documentée** : la doc nomme l'en-tête `X-FEDAPAY-SIGNATURE` et renvoie à sa bibliothèque (`Webhook::constructEvent`), sans donner ni format ni algorithme. | Installer la bibliothèque officielle `fedapay/fedapay-php` et l'utiliser pour la signature et les appels. Réécrire à la main une vérification de signature non documentée serait le mauvais endroit pour économiser une dépendance. |
| 4 | **FedaPay n'a pas d'API de remboursement.** Le remboursement se fait à la main dans leur tableau de bord, et « uniquement via MTN Mobile Money ». | « Rembourser » dans l'administration n'envoie pas d'argent : l'administrateur rembourse d'abord dans le tableau de bord FedaPay, puis clique. Le serveur interroge FedaPay ; s'il confirme le remboursement, le paiement passe à « Remboursé », ce qui a été livré est retiré et le journal est écrit. Sinon, refus avec un message clair. Un paiement Moov, Celtiis ou carte ne peut pas être remboursé par FedaPay : l'écran le dit. |
| 5 | **FedaPay ne mentionne que le XOF.** Le lot 6 prévoit des prix « en XOF ou en EUR selon le joueur ». | Lot 5 en XOF seul ; la colonne devise existe. La diaspora paie par carte en XOF (conversion par sa banque). La question de l'EUR est à rouvrir avec FedaPay avant le lot 6. |
| 6 | **Aucun délai d'expiration documenté** pour une transaction en attente. | Le nôtre : après 30 minutes (réglage), une tâche planifiée interroge FedaPay ; toujours en attente, le paiement passe à « Échoué » (motif : expiré). Si FedaPay l'approuve plus tard, le webhook le repasse à « Réussi » après revérification et livre : l'argent encaissé prime. |
| 7 | **Le catalogue n'a que `POST /payments`.** Au retour de la page de paiement, la PWA doit pouvoir lire où en est le paiement. | Ajouter `GET /payments/{payment}`, réservé au payeur. Catalogue du contexte et `openapi.yaml` mis à jour. |
| 8 | **La démo n'a que quatre statuts**, FedaPay davantage. | Correspondance : `pending` → En attente ; `approved`, `transferred` → Réussi ; `declined`, `canceled`, expiré → Échoué ; remboursé → Remboursé. Le statut exact de FedaPay est gardé à part. |
| 9 | **Le rôle Support peut « proposer un remboursement »** (contexte), mais la démo n'a que « Rembourser ». | Action « Proposer un remboursement » pour le Support : un motif obligatoire, une marque sur la ligne, une entrée au journal. Seul l'Administrateur rembourse. Écart avec la démo, à valider. |
| 10 | **La démo montre une catégorie « Commerçant »** (QR partenaire payé par mobile money) : le payeur n'est pas un joueur. | Hors du lot : les commerçants sont au lot 8. `player_id` est obligatoire pour l'instant. |
| 11 | **Pousser sur `main` déclenche la chaîne de déploiement**, et le MVP du 28 décembre s'arrête au lot 4. | Le lot 5 reste sur ses branches `lot-5/*` et n'est fusionné dans `main` qu'après le lancement, sauf demande contraire. |
| 12 | **Aucun écran de paiement dans la PWA** : les prompts 9.1 et 9.2 sont tous deux « backend ». | Pas de frontend dans ce lot. L'écran d'achat vient avec le premier produit (lot 6, prompt 10.3). |

## Contrats d'API

Toutes les routes sont sous `/api/v1`. Erreurs au format du projet.

### `POST /payments`

Jeton joueur, joueur actif, fonctionnalité `purchases` active (sinon `503 endpoint_disabled`), 10 requêtes par minute. En-tête `Idempotency-Key` obligatoire (`422 validation_failed` sinon).

```json
{ "product": "test_item" }
```

`201` (ou `200` si la même clé rejoue la même demande) :

```json
{ "data": { "id": "01J…", "status": "pending", "amount": 100, "currency": "XOF",
            "product": "test_item", "checkout_url": "https://…", "created_at": "2026-11-28T18:00:00Z" } }
```

- Le montant vient du catalogue du serveur, jamais du client (règle 3).
- Même clé, autre produit : `409 conflict`.
- Produit inconnu ou indisponible : `422 validation_failed`.
- FedaPay injoignable : `502`, code `payment_provider_unavailable` ; rien n'est gardé « en attente » sans transaction chez FedaPay.

### `GET /payments/{payment}`

Jeton joueur ; `404` si le paiement n'est pas le sien. Même forme, sans `checkout_url` une fois le paiement terminé. Un paiement encore en attente est revérifié auprès de FedaPay, au plus une fois toutes les 10 secondes.

### `POST /webhooks/payments/{provider}`

Sans jeton : la signature fait foi. 300 requêtes par minute.

- Fournisseur inconnu : `404`. Signature absente ou fausse : `400`, rien n'est écrit.
- L'événement n'est jamais cru sur parole : le serveur relit la transaction chez FedaPay, puis applique le statut lu.
- Idempotent : un webhook rejoué, ou arrivé deux fois en même temps, ne livre qu'une fois (verrou sur la ligne, livraison seulement au passage vers « Réussi »).
- Transaction inconnue de nous : `200`, rien n'est fait (FedaPay désactive un webhook après dix échecs).
- Le webhook peut arriver avant le retour du client : c'est le cas normal, pas une exception.

## Modèle de données

`payments` : `id` (ULID), `player_id`, `product` (code du catalogue), `amount` (entier), `currency` (XOF), `country`, `status` (`pending`, `succeeded`, `failed`, `refunded`), `provider` (`fedapay`), `provider_reference` (unique par fournisseur), `provider_status`, `method` (MTN, Moov, Celtiis, carte : lu chez FedaPay), `failure_reason`, `idempotency_key` (unique par joueur), `checkout_url`, `delivered_at`, `paid_at`, `refunded_at`, `refunded_by`, `refund_requested_at`, `refund_requested_by`, `refund_reason`, `last_checked_at`, dates.

Réglage ajouté : `payments.pending_minutes` (30).

## Architecture

- `App\Payments\PaymentGateway` : interface à trois méthodes (créer une transaction, lire son statut, authentifier un webhook). Deux mises en œuvre : `FedaPayGateway` et un agrégateur simulé pour les tests, sur le modèle de `App\Sms`.
- `App\Services\Payments` : création idempotente, `sync()` (lit FedaPay et applique le statut : chemin unique emprunté par le webhook, par « Vérifier », par la lecture du joueur et par la tâche d'expiration), livraison et retrait.
- Livraison : chaque produit du catalogue nomme une classe qui livre et qui retire. Au lot 5, l'article d'essai ne fait qu'horodater `delivered_at`.
- Chaque action d'administration écrit dans `audit_logs` (règle 7) ; les changements de statut venus de FedaPay aussi, avec l'acteur « système ».

## Groupes de tâches

| Groupe | Contenu | Contrôles |
| --- | --- | --- |
| A | Migration `payments`, modèle, catalogue, interface et agrégateur simulé, catalogue du contexte | Migration aller et retour, tests, Pint |
| B | `FedaPayGateway`, `POST /payments`, `GET /payments/{payment}`, `openapi.yaml` | Tests : double clic (même clé), même clé et autre produit, fonctionnalité coupée, produit inconnu, FedaPay injoignable, paiement d'un autre joueur |
| C | Webhook, `sync()`, tâche d'expiration | Tests : signature fausse, webhook rejoué, deux webhooks simultanés, webhook avant le retour du client, événement mensonger (approuvé dans le corps, en attente chez FedaPay), transaction expirée puis payée |
| D | Module « Paiements » de l'administration : colonnes et statuts de la démo, « Vérifier », « Proposer un remboursement », « Rembourser » | Tests par rôle (admin, commercial en lecture, support, valideur exclu) et par statut ; remboursement refusé si FedaPay ne le confirme pas ; retrait de la livraison ; journal |
| E | Ligne « Agrégateur de paiement » dans « État du système » (mode, dernier webhook reçu) ; source « paiements » dans les revenus du tableau de bord | Tests |
| F | Relecture indépendante (qualité et sécurité), corrections, compte rendu | Suite complète, Pint |

## Ce qui ne sera pas vérifié dans ce lot

- Un paiement réel, même en bac à sable, tant que les clés et une adresse publique manquent.
- Le format réel des webhooks FedaPay : la doc n'en donne pas le schéma ; il sera lu dans le code de leur bibliothèque, puis confirmé au premier webhook reçu.
- Le remboursement de bout en bout : il passe par le tableau de bord FedaPay.
- La production : validation du compte marchand, clés « live », bascule de mode.

## Hors du lot

Parcours, cadeaux et part du créateur (lot 6) ; webhooks sortants `payment.succeeded` et `payment.refunded` (lot 7) ; commerçants, coupons (lot 8) ; tout écran de la PWA ; tout produit réel.

## Écarts constatés en cours de lot

- Groupe A : le catalogue est dans `config/payments.php` (clé `products`), avec le choix de l'agrégateur, plutôt que dans un fichier `config/products.php` à part.
- Groupe A : `openapi.yaml` n'est pas touché. Un test existant (`ApiBaseTest`) exige que chaque chemin documenté soit une vraie route : les chemins s'écrivent donc avec leurs routes, aux groupes B et C.
- Groupe A : les classes de livraison et de retrait ne sont pas créées ; elles viendront au groupe C, avec le code qui les appelle.
- Groupe B : `sync()`, prévu au groupe C, est écrit ici : `GET /payments/{payment}` en a besoin pour relire un paiement en attente. Le groupe C y ajoute le webhook et la tâche d'expiration.
- Groupe B : pas de classe de livraison par article. L'article d'essai n'a rien à livrer : le passage à « Réussi » horodate `delivered_at`, le remboursement le remet à vide. Le lot 6 branchera les parcours à cet endroit.
- Groupe B : la référence gardée est l'identifiant numérique de la transaction FedaPay (c'est lui qui sert à la relire), pas sa référence lisible.
- Groupe B : la passerelle refuse tout autre environnement que le bac à sable, et refuse tout webhook si le secret n'est pas configuré.
- Groupe B : la signature des webhooks est maintenant connue, lue dans la bibliothèque : en-tête `t=<horodatage>,s=<HMAC-SHA256 de « horodatage.corps »>`, tolérance de cinq minutes. La forme du corps (`name`, `entity.id`) reste à confirmer au premier vrai webhook.
- Groupe B : l'adresse de retour donnée à FedaPay est `/paiement/{id}` sur la PWA ; cet écran n'existe pas encore (constat 12).
- Groupe C : une panne de l'agrégateur pendant la relecture d'un webhook répond 502, pour que l'agrégateur renvoie le webhook (le plan ne le précisait pas).
- Groupe C : « deux webhooks simultanés » est tenu par le verrou sur la ligne du paiement ; le test rejoue le webhook trois fois de suite, il ne lance pas deux requêtes réellement en même temps.
- Groupe C : la tâche `payments:expire` tourne toutes les cinq minutes. Un paiement peut donc rester « En attente » jusqu'à cinq minutes de plus que le réglage.
- Groupe D : « Vérifier » est offert aussi sur un paiement « Échoué », pas seulement « En attente » comme dans la démo : un paiement abandonné peut avoir été encaissé ensuite, et l'équipe doit pouvoir le retrouver si le webhook s'est perdu.
- Groupe D : le journal garde la proposition et le remboursement comme des modifications du paiement (« Paiement mis à jour », avec le membre de l'équipe, l'avant et l'après), sans nom d'action propre.
- Groupe D : la colonne « Objet » montre le libellé de l'article du catalogue ; la catégorie de la démo (Jeu, Parcours, Commerçant) n'existe pas encore, faute de produits.
- Groupe E : la ligne « Agrégateur de paiement » n'appelle pas FedaPay à l'affichage. Elle dit si l'agrégateur est simulé, si les clés manquent, le mode, et la date du dernier webhook bien signé (gardée en cache : elle repart de zéro si Redis est vidé).
- Groupe E : les paiements comptés dans les revenus de la saison sont ceux réglés entre le premier et le dernier jour de la saison, à l'heure de Cotonou ; un paiement n'est pas rattaché à une saison en base.
- Groupe E : le compteur « paiement(s) en attente » de la rubrique « À traiter » de la démo n'est pas fait : il n'était pas dans le plan, et un paiement en attente se dénoue seul. À décider.
- Groupe F : `refunded_by` n'est rempli que par le geste « Rembourser ». Un remboursement constaté d'abord par un webhook ou par « Vérifier » passe à « Remboursé » sans nom : le journal dit alors « système » ou le membre qui a vérifié (constat 3 de la relecture, assumé).

## Compte rendu du lot 5

Écrit le 28 novembre 2026. Le lot est fait, sur les branches `lot-5/*`, non fusionné dans `main` (constat 11).

### Ce qui est livré

| Groupe | Contenu | Commit |
| --- | --- | --- |
| A | Plan, table `payments`, modèle, catalogue, agrégateur simulé | `54f9486` |
| B | Passerelle FedaPay, `POST /payments`, `GET /payments/{payment}` | `542e103` |
| C | `POST /webhooks/payments/{provider}`, tâche `payments:expire` | `3968057` |
| D | Module « Paiements » de l'administration | `ca1e7ac` |
| E | Ligne « Agrégateur de paiement », paiements dans les revenus | `f3fedcd` |
| F | Relecture indépendante, corrections, ce compte rendu | commit de clôture |

### Relecture indépendante

Faite par un relecteur distinct, sur tout le lot. Aucun défaut critique ni élevé. Les chemins d'argent tiennent à la lecture : pas de double livraison, pas de livraison sans paiement, un statut ne redescend pas, l'idempotence est tenue par un verrou et par une contrainte unique, le corps d'un webhook n'est jamais cru.

| N° | Gravité | Constat | Suite |
| --- | --- | --- | --- |
| 1 | Moyenne | Un en-tête de signature malformé (« t », « t=1,s ») faisait répondre 500 au lieu de 400 : la bibliothèque FedaPay lève alors une erreur PHP, pas son exception | Corrigé, deux cas de test ajoutés |
| 2 | Moyenne | Une transaction que FedaPay ne connaît plus passait pour une panne : 502 sans fin sur le webhook (jusqu'à sa désactivation), paiement « En attente » pour toujours | Corrigé : réponse 200 au webhook, et la tâche d'expiration classe le paiement « Échoué » (motif `not_found`) |
| 3 | Faible | `refunded_by` peut rester vide, ou désigner l'administrateur qui clique juste après un webhook | Assumé, noté dans les écarts |
| 4 | Faible | Le commentaire annonçait 15 s de verrou, il y a deux appels de 15 s | Commentaire corrigé |
| 5 | Faible | L'agrégateur simulé, pilote par défaut, ne vit que dans un processus | Documenté ; `infra/recette.env.example` pose `PAYMENT_DRIVER=fedapay` |

### Ce qui n'a pas été vérifié

- **Aucun échange réel avec FedaPay**, ni appel ni webhook : il n'y a ni clés du bac à sable ni adresse publique. Restent à confirmer au premier essai : la forme du corps des webhooks (`name`, `entity.id`), le champ `mode` employé comme moyen de paiement, et le code HTTP d'une transaction supprimée (supposé 404).
- **La concurrence réelle** : le verrou de ligne et le verrou consultatif sont jugés justes à la lecture et par des tests qui rejouent à la suite, pas par deux connexions simultanées.
- **Le remboursement de bout en bout** : il passe par le tableau de bord de FedaPay.
- **L'image Docker** n'a pas été reconstruite avec la bibliothèque FedaPay ; **Octane** à plusieurs processus n'a pas été essayé avec les paiements.
- **L'écran de l'administration** n'a pas été regardé dans un navigateur : il est vérifié par les tests.

### Ce qui reste à décider ou à faire

- Fusionner le lot dans `main` : après le lancement du 28 décembre, sauf demande contraire.
- Ouvrir le compte FedaPay et poser les deux clés du bac à sable ; refaire alors un paiement et un webhook réels.
- Le compteur de la rubrique « À traiter » : paiements en attente (démo), remboursements proposés, ou aucun.
- Que vend-on ? Le catalogue ne contient qu'un article d'essai, fermé en production (constat 1).
- L'euro pour la diaspora : FedaPay ne mentionne que le XOF (constat 5), à rediscuter avant le lot 6.
- Le passage en production : la passerelle refuse aujourd'hui tout autre environnement que le bac à sable.
- Sept avis de sécurité sur trois paquets Symfony (`composer audit`), antérieurs au lot : mise à jour à prévoir avant le lancement.
