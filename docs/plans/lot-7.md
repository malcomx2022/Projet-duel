# Plan du lot 7 : API partenaires

Statut : **validé le 29 novembre 2026**, avec ses dix-sept recommandations. Écrit le 29 novembre 2026, à partir de `docs/contexte-projet.md`, des prompts 11.1 à 11.3 de `docs/prompts.md`, de `demo/admin/index.html` (modules « Clés d'API », « Points d'accès », « Webhooks », « Intégrations », « Journal des appels », lignes 177 à 213 et 296 à 314), de `docs/02-specification-backend-api.pdf` (pages 5 et 8 à 10) et du code des lots 1 à 6.

À la fin du lot 7, un partenaire muni d'une clé lit le classement des villes et le catalogue des parcours, et reçoit des webhooks signés quand un duel se finit, qu'un paiement réussit ou qu'un parcours se termine. L'équipe crée et révoque les clés, coupe ou limite n'importe quel point d'accès sans redéployer, suit les envois de webhooks et lit le journal des appels.

Le lot part de `lot-6/cloture` et reste sur ses branches `lot-7/*`, non fusionnées dans `main` avant le lancement du 28 décembre, sauf demande contraire.

## Ce que le lot attend de Gislain

Rien ne bloque le développement. Trois décisions engagent le projet et sont à trancher avant le groupe concerné : les constats 5, 6 et 7 ci-dessous.

Il n'y a aujourd'hui **aucun partenaire** pour essayer une clé ou recevoir un webhook : tout sera vérifié par des tests, contre un récepteur simulé.

## Constats à trancher

Chaque ligne porte une recommandation ; le reste du plan la suppose acceptée.

| N° | Constat | Recommandation |
| --- | --- | --- |
| 1 | **Rien n'existe** : ni `api_keys`, ni `api_endpoint_settings`, ni `webhooks`, ni `webhook_deliveries`, ni `api_request_logs`. | Une migration les crée (voir « Modèle de données »). |
| 2 | **La démo montre une clé « Application du jeu »** et des appels du jeu dans le journal. Or le jeu s'authentifie par le jeton du joueur, pas par une clé. | Les clés ne servent qu'aux partenaires (`/partner/*`). Le journal des appels ne garde que les appels faits avec une clé : journaliser le jeu ferait une ligne par requête de chaque joueur (une cinquantaine par minute et par duel). Écart avec la démo. |
| 3 | **Les portées** : la démo dit « Lecture seule » ou « Lecture et écriture », la spécification liste cinq portées. | Les cinq portées de la spécification, à cocher une par une : `leaderboards:read`, `reports:read`, `questions:read`, `trails:read`, `webhooks:manage`. Écart avec la démo. Depuis le 1er décembre 2026 : quatre portées, `questions:read` est retirée (constat 6). |
| 4 | **Les préfixes `db_live_` et `db_test_`** de la démo supposent un mode test qui n'existe pas. | Un seul préfixe, `db_live_`. Pas de clé de test. |
| 5 | **`GET /partner/reports/sponsors/{id}`** rend le bilan d'un sponsor, mais les rapports sponsors (`sponsor_reports`) sont du lot 8. | Le point d'accès attend le lot 8. La portée `reports:read` existe déjà, pour ne pas refaire les clés. Aucun chiffre n'est servi avant d'être mesuré. |
| 6 | **`GET /partner/questions`** (« marque blanche : questions d'un pack ») livre à un tiers des questions **avec leur bonne réponse**. Les packs n'existent pas, et une fuite de la banque ruine le jeu. | Le point d'accès est construit, mais **désactivé par défaut** dans « Points d'accès », et il ne rend que les questions publiées d'un thème demandé. Il ne s'ouvre que pour un contrat de marque blanche signé. À vous de dire s'il vaut mieux ne pas le construire du tout. **Tranché le 1er décembre 2026 : retiré** (route, contrat, tests, portée `questions:read`, ligne des points d'accès). À refaire avec les packs quand un contrat de marque blanche existera. |
| 7 | **`POST /partner/webhooks`** laisse un partenaire s'abonner lui-même à n'importe quel événement, y compris `payment.succeeded` (montants encaissés). | Un webhook déclaré par un partenaire naît **désactivé** : un administrateur le relit et l'active. Ceux que l'équipe crée dans l'administration naissent activés, comme dans la démo. |
| 8 | **L'adresse de réception est fournie par un tiers** : le serveur peut être amené à appeler une adresse interne. | `https` obligatoire ; l'hôte doit se résoudre vers une adresse publique (ni locale, ni privée) à la déclaration et à chaque envoi ; pas de redirection suivie ; délai de 5 secondes ; seul le code reçu est gardé, jamais le corps de la réponse. |
| 9 | **Aucune donnée personnelle ne doit sortir** par un webhook (pseudo, numéro, identifiant de joueur). | Les charges utiles sont définies une fois, dans ce plan : identifiants d'objets, montants, villes, dates. Pas de joueur. |
| 10 | **Le secret de signature** doit pouvoir signer chaque envoi : il ne peut pas être stocké en empreinte comme une clé d'API. | Stocké chiffré (clé de l'application), montré une seule fois à la création, remplaçable. Jamais écrit en clair au journal. |
| 11 | **« Cinq tentatives à intervalles croissants sur 24 heures »** : les intervalles ne sont pas donnés. | Tout de suite, puis 5 minutes, 30 minutes, 4 heures et 19 heures après. Vingt échecs consécutifs désactivent le webhook et le signalent au tableau de bord. |
| 12 | **Les points d'accès ont déjà des limites dans le code** (jeu, création de joueur, saisie de codes) et des interrupteurs de fonctionnalité (`trails`, `purchases`). | Ils restent : ce sont des planchers contre l'abus. La limite réglable de « Points d'accès » s'y ajoute, et la plus basse l'emporte. La lecture se fait en cache : aucune requête en base de plus par appel du jeu. |
| 13 | **Tout point d'accès peut être coupé**, y compris la confirmation de l'agrégateur de paiement. | Seul `GET /health` ne se coupe pas. Couper `POST /webhooks/payments/{provider}` reste possible (les paiements se rattrapent par la tâche d'expiration), mais demande une confirmation qui le dit. |
| 14 | **Le module « Intégrations »** de la démo (état, mode, dernier test des services tiers) n'est dans aucun des trois prompts du lot, et « État du système » montre déjà l'état de l'agrégateur, des SMS et de la mesure. | Hors du lot. À redemander si l'écran séparé manque. |
| 15 | **La collection Postman publiée** de la spécification est une publication vers un service extérieur. | Hors du lot. Le contrat reste `backend/openapi.yaml`, tenu à jour et vérifié par les tests. |
| 16 | **L'adresse IP** figure dans `api_request_logs` (spécification). C'est celle du serveur d'un partenaire, pas d'un joueur. | Gardée, purgée avec le reste après 90 jours. |
| 17 | **Calendrier.** Le lot 7 est prévu pour mars 2027. Les points bloquants du lancement du 28 décembre ne sont pas levés, et le lot 6 attend encore le parcours de Ouidah et les clés FedaPay. | Le lot se fait maintenant puisque vous le demandez ; il ne touche pas `main`. À vous de dire si le lancement doit repasser devant. |

## Contrats d'API

Toutes les routes sont sous `/api/v1/partner`. En-tête `Authorization: Bearer db_live_…`. Erreurs au format du projet.

| Cas | Réponse |
| --- | --- |
| Clé absente, inconnue ou révoquée | `401 unauthenticated` |
| Portée manquante | `403 forbidden` |
| Quota de la clé dépassé | `429 rate_limited`, avec `Retry-After` |
| Point d'accès désactivé | `503 endpoint_disabled` |

### `GET /partner/leaderboards/cities`

Portée `leaderboards:read`. Paramètre `kind` (`home` ou `diaspora`). Le classement des villes de la saison en cours, comme `GET /leaderboards/cities` sans le champ `mine`.

### `GET /partner/trails`

Portée `trails:read`. Les parcours publiés de l'édition : identifiant, nom, type, résumé, nombre d'étapes, prix en XOF et en euros. Ni étapes, ni récit, ni secret.

### `GET /partner/questions`

Retiré le 1er décembre 2026, avec la portée `questions:read` (constat 6). Aucune route des partenaires ne rend une bonne réponse.

### `POST /partner/webhooks`

Portée `webhooks:manage`. Corps : `{ "url": "https://…", "events": ["trail.completed"] }`. `201` :

```json
{ "data": { "id": 4, "url": "https://…", "events": ["trail.completed"], "enabled": false, "secret": "whsec_…" } }
```

Le secret n'est rendu que là. Adresse refusée (constat 8) ou événement inconnu : `422 validation_failed`. Dix webhooks au plus par clé.

## Webhooks sortants

Requête `POST`, corps JSON, en-têtes :

- `X-DuelBenin-Event` : le nom de l'événement.
- `X-DuelBenin-Delivery` : identifiant de l'envoi, le même d'une tentative à l'autre.
- `X-DuelBenin-Signature` : `t={horodatage},v1={HMAC-SHA256 du secret sur « horodatage.corps »}`. Le récepteur refuse un horodatage vieux de plus de cinq minutes.

Corps : `{ "id": "…", "event": "…", "created_at": "…", "data": { … } }`. Une réponse `2xx` vaut succès ; tout le reste, ou l'absence de réponse en 5 secondes, vaut échec.

| Événement | Déclencheur | `data` |
| --- | --- | --- |
| `duel.completed` | Fin d'un duel | identifiant, mode, scores des deux côtés, issue (villes retirées le 1er décembre 2026) |
| `season.closed` | Clôture d'une saison | identifiant, nom, dates |
| `payment.succeeded` | Paiement réussi | identifiant, objet, montant, devise |
| `payment.refunded` | Remboursement | identifiant, objet, montant, devise |
| `trail.purchased` | Parcours livré | identifiant du parcours, type, cadeau ou non |
| `trail.completed` | Dernière étape validée | identifiant du parcours, type |
| `reward.assigned` | Lot attribué | identifiant du lot, nom, sponsor |
| `question.published` | Question publiée | identifiant, thème, difficulté |

Les événements partent après la transaction, par la file d'attente : un envoi lent ou en échec ne ralentit ni ne casse le jeu.

## Modèle de données

- `api_keys` : `name`, `client` (`partner`, `sponsor`, `internal`), `prefix` (unique), `key_hash` (SHA-256), `scopes` (liste), `quota_per_minute`, `last_used_at`, `revoked_at`, `created_by`, dates.
- `api_endpoint_settings` : `method`, `path` (uniques ensemble), `description`, `auth` (`none`, `player`, `api_key`, `signature`), `enabled`, `limit_per_minute` (nul : pas de limite réglée), dates.
- `webhooks` : `url`, `events` (liste), `secret` (chiffré), `enabled`, `api_key_id` (nul pour ceux de l'équipe), `consecutive_failures`, `last_delivery_at`, `disabled_reason`, dates.
- `webhook_deliveries` : `id` (ULID), `webhook_id`, `event`, `payload`, `attempt`, `status_code`, `delivered_at`, `next_attempt_at`, dates.
- `api_request_logs` : `api_key_id`, `method`, `path`, `status_code`, `duration_ms`, `ip`, `created_at`.

`api_request_logs` et `webhook_deliveries` sont purgés après 90 jours par une tâche planifiée.

## Architecture

- `App\Services\ApiKeys` : création (la clé complète n'est rendue qu'une fois), révocation, régénération. La clé : `db_live_`, quatre caractères de préfixe visible, puis quarante caractères tirés au hasard.
- Intergiciel `partner:{portée}` : retrouve la clé par son préfixe, compare l'empreinte à temps constant, contrôle la portée et le quota, note l'appel après la réponse. `last_used_at` n'est écrit qu'une fois par minute.
- Intergiciel `endpoint` sur toutes les routes de l'API : lit l'état et la limite du point d'accès dans le cache. Commande `api:sync-endpoints` : ajoute les routes nouvelles, signale celles qui ont disparu, ne touche pas aux réglages faits. Avec `--prune` (1er décembre 2026), elle supprime la ligne d'une route disparue.
- `App\Services\Webhooks` : `dispatch($event, $data)` crée un envoi par webhook abonné et activé ; la tâche `DeliverWebhook` signe, envoie, replanifie ou clôt. Les huit points d'émission sont dans les services existants (`DuelEngine`, `Seasons`, `Payments`, `Trails`, `Rewards`, `QuestionWorkflow`).
- Chaque geste d'administration écrit dans `audit_logs` ; ni la clé, ni son empreinte, ni le secret d'un webhook n'y figurent en clair.

## Groupes de tâches

| Groupe | Contenu | Contrôles |
| --- | --- | --- |
| A | Migration, modèles, fabriques, noms courts du journal, ce plan | Migration aller et retour, tests de schéma, Pint |
| B | Clés d'API : service, intergiciel `partner`, portées, quota, journal des appels, purge | Tests : clé révoquée, régénérée, inconnue, portée insuffisante, quota dépassé, clé jamais stockée en clair, appel journalisé, purge |
| C | `GET /partner/leaderboards/cities`, `GET /partner/trails`, `GET /partner/questions`, `POST /partner/webhooks`, `openapi.yaml` | Tests de contrat ; aucun secret ni joueur dans les réponses ; questions fermées par défaut ; adresse interne refusée |
| D | Points d'accès : table, intergiciel `endpoint`, commande `api:sync-endpoints` | Tests : désactivation, limite, route nouvelle détectée, `GET /health` jamais coupé, aucune requête de plus par appel du jeu |
| E | Webhooks sortants : envoi, signature, reprises, désactivation après 20 échecs, les huit événements | Tests : signature, horodatage, reprise aux bons intervalles, abandon à la cinquième, désactivation, rien de personnel dans les charges utiles, le jeu ne ralentit pas quand le récepteur est en panne |
| F | Administration : modules « Clés d'API », « Points d'accès », « Webhooks », « Journal des appels » ; signaux du tableau de bord (clé inutilisée depuis 90 jours, webhook désactivé) | Tests par rôle (administrateur seul), colonnes et gestes de la démo, clé montrée une seule fois, bouton « Tester », journal |
| G | Relecture indépendante (qualité et sécurité), corrections, compte rendu | Suite complète, Pint |

## Ce qui ne sera pas vérifié dans ce lot

- Un appel d'un vrai partenaire, ni la réception d'un webhook par un vrai serveur.
- La tenue du journal des appels et des envois sous une charge réelle.
- Les tâches en file d'attente sous Horizon, qui ne tourne pas sur le poste de développement.

## Hors du lot

`GET /partner/reports/sponsors/{id}` et les rapports sponsors (lot 8), le module « Intégrations », la collection Postman, les packs de questions de la marque blanche, un mode test des clés, la rotation automatique des secrets, un portail où le partenaire gère lui-même ses clés.

## Écarts constatés en cours de lot

### Groupe B (clés d'API)

- **Le journal des appels ne garde que les appels passés sous le quota.** Une clé inconnue ou révoquée (401) et un appel au-delà du quota (429) n'écrivent rien : sinon, insister suffirait à remplir la base. Un refus de portée (403) est noté.
- **Une clé révoquée reste révoquée**, même régénérée : il faut en créer une autre.
- **La purge passe par `model:prune`** de Laravel, planifié chaque nuit à 3 h 30, plutôt que par une commande du projet. La durée est dans `config/duel.php` (`api_log_keep_days`, 90).
- **Les routes des partenaires arrivent au groupe C** : l'intergiciel `partner` est vérifié sur une route d'essai, déclarée dans le test seulement.

### Groupe C (points d'accès des partenaires)

- **`GET /partner/questions` est fermé sans interrupteur pour l'instant.** Il attend une fonctionnalité `partner_questions` qui n'est dans aucun réglage : personne ne peut l'ouvrir depuis l'administration avant « Points d'accès » (groupe D), qui reprendra cette fermeture par défaut.
- **`GET /partner/trails` suit l'interrupteur des parcours** : coupés dans le jeu, ils ne se montrent pas non plus aux partenaires (503).
- **Le prix en euros** d'un parcours sort dans `price_eur`, à côté de `price` en XOF ; il reste indicatif.
- **Le curseur des questions** est l'identifiant de la dernière question de la page, cinquante par page.
- **Le onzième webhook d'une clé** répond `409 conflict`.
- **L'adresse d'un webhook** est jugée sur toutes les adresses IPv4 et IPv6 de son nom ; un nom qui ne se résout pas est refusé. Le contrôle sera rejoué à chaque envoi (groupe E), car un nom peut changer d'adresse après la déclaration.
- **`Leaderboards::cities()`** accepte désormais l'absence de joueur ; le champ `mine` ne sort alors pas.

### Groupe D (points d'accès réglables)

- **L'intergiciel `endpoint` passe avant l'authentification.** Un point d'accès coupé répond 503 à tout le monde, clé ou non, et cet appel n'est pas au journal des appels. La limite réglée se compte par jeton présenté, à défaut par adresse : elle borne un joueur ou un partenaire, pas un flot de jetons inventés, que l'authentification rejette de toute façon.
- **Une route à objet lié** (`/duels/{duel}`, `/payments/{payment}`…) répond 404 avant 503 quand l'objet n'existe pas : la liaison se fait plus tôt.
- **`GET /partner/questions` naît fermé** par `Endpoints::CLOSED_BY_DEFAULT`, avec ou sans ligne en base ; la fonctionnalité provisoire `partner_questions` du groupe C a disparu.
- **Une route que la synchronisation n'a pas encore vue est ouverte** : un déploiement ne coupe rien par oubli. `api:sync-endpoints` suit la migration dans `infra/docker-compose.recette.yml`.
- **La colonne `description` reste vide** à la synchronisation : `openapi.yaml` ne se lit pas en production (`symfony/yaml` n'y est pas installé). Elle se remplira à la main dans l'administration.
- **`GET /health` a sa ligne** dans la table, pour figurer dans la liste, mais son réglage n'est jamais lu.

### Groupe E (webhooks sortants)

- **Les reprises sont les nôtres**, comptées dans `webhook_deliveries` : la tâche `DeliverWebhook` se remet elle-même en file avec son délai, la file ne rejoue rien. Une tâche perdue (file vidée, serveur arrêté au mauvais moment) laisse un envoi en attente que personne ne reprend ; un balayage se rajoutera si cela arrive.
- **`data` par événement** : `duel.completed` (`id`, `mode`, `score_a`, `score_b`, `outcome` : `a`, `b`, `draw` ou nul sans adversaire ; `city_a` et `city_b` retirés le 1er décembre 2026) ; `season.closed` (`id`, `name`, `starts_on`, `ends_on`) ; `payment.succeeded` et `payment.refunded` (`id`, `product`, `amount`, `currency`) ; `trail.purchased` (`trail_id`, `type`, `gift`) ; `trail.completed` (`trail_id`, `type`) ; `reward.assigned` (`id`, `name`, `sponsor`) ; `question.published` (`id`, `theme`, `difficulty`).
- **`id` du corps** est l'identifiant de l'événement, le même pour tous les webhooks abonnés ; `X-DuelBenin-Delivery` est celui de l'envoi à un webhook.
- **`duel.completed` part pour tout duel terminé**, défi du jour et défi par lien compris.
- **`payment.succeeded` part dès l'encaissement**, même si rien n'a pu être livré (paiement à rembourser).
- **Une adresse devenue interne** compte pour un échec, sans appel. La connexion est faite aux adresses qui viennent d'être jugées (`CURLOPT_RESOLVE`), pas à une seconde résolution du nom.
- **La désactivation au vingtième échec** s'écrit dans `audit_logs` (`webhook.updated`, sans auteur) avec `disabled_reason = failures` ; l'envoi en cours n'est pas repris. Un webhook désactivé entre la mise en file et l'envoi ne reçoit rien et ne compte pas d'échec.
- **`last_delivery_at`** est la date de la dernière tentative, réussie ou non.
- **Le compteur d'échecs** se lit puis s'écrit sans verrou : deux envois simultanés en échec peuvent n'en compter qu'un.
- **Coût pour le jeu** : une lecture de `webhooks` par événement, après la transaction ; aucun appel sortant dans la requête du joueur quand la file n'est pas immédiate.

### Groupe F (administration)

- **Quatre modules, rôle admin seul**, en tête du groupe « Technique » dans l'ordre de la démo : Clés d'API, Points d'accès, Webhooks, Journal des appels. « Intégrations » reste hors du lot.
- **Clés d'API** : la portée se coche parmi les cinq portées du plan, au lieu de « Lecture seule / Lecture et écriture » ; le client « Application du jeu » n'existe pas (le jeu passe par le jeton du joueur) ; une clé ne se supprime pas, elle se révoque, et révoquée elle ne se modifie plus. Le quota va de 1 à 6000.
- **La clé complète et le secret d'un webhook** se montrent une fois, dans une notification qui reste à l'écran jusqu'à sa fermeture, comme le mot de passe provisoire d'un membre. Ni l'un ni l'autre n'est au journal.
- **Points d'accès** : ni création ni suppression (les lignes viennent de `api:sync-endpoints`) ; une limite vide veut dire « pas de limite réglée » ; `GET /health` n'a pas de bouton « Désactiver ». Couper la route signée par l'agrégateur affiche un avertissement propre avant confirmation.
- **Webhooks** : les événements se cochent parmi les huit, au lieu d'un texte libre ; un webhook créé par l'équipe naît activé (`Webhooks::register` sans clé). « Réussite » se compte sur les envois gardés (90 jours). L'état dit pourquoi un webhook est désactivé : après 20 échecs, ou déclaré par un partenaire et à relire.
- **« Tester »** envoie un événement `ping` signé, une seule fois, écrit `webhook.tested` au journal ; un échec n'est ni repris ni compté. Comme dans la démo, un webhook désactivé ne se teste pas.
- **Réactiver un webhook** remet son compteur d'échecs à zéro.
- **Journal des appels** : lecture seule, filtres par classe de code (2xx, 4xx, 5xx) et par clé ; l'adresse IP est gardée en base mais pas affichée.
- **Tableau de bord** : deux compteurs « À traiter » de plus pour l'administrateur, « clé(s) d'API inutilisée(s) depuis 90 jours » (clé active, jamais servie ou muette depuis 90 jours) et « webhook(s) désactivé(s) ».

### Groupe G (relecture)

- **Un échec ne compte qu'à l'abandon d'un envoi** (cinquième tentative), et non à chaque tentative : vingt envois abandonnés de suite désactivent le webhook. Écart avec le constat 11, voulu : sinon une panne d'une minute pendant vingt duels coupait le webhook et jetait ses reprises.
- **Révoquer une clé désactive ses webhooks** (`disabled_reason = key_revoked`).
- **La limite d'un point d'accès se compte par adresse sur une route publique**, par jeton sur une route authentifiée.
- **Le cache des réglages des points d'accès vit cinq minutes au plus**, au lieu de « jusqu'au prochain changement » : une requête de plus toutes les cinq minutes.
- **Le secret d'un webhook se régénère** dans l'administration (constat 10).

## Compte rendu du lot 7

Écrit le 29 novembre 2026. Le lot est fait, sur les branches locales `lot-7/*` (la dernière : `lot-7/relecture`), non poussées, non fusionnées dans `main` (constat 17).

### Ce qui est livré

| Groupe | Contenu | Commit |
| --- | --- | --- |
| A | Plan, tables, modèles, fabriques | `ba21baf` |
| B | Clés d'API : service, intergiciel `partner`, portées, quota, journal des appels, purge | `ea9a7da` |
| C | `GET /partner/leaderboards/cities`, `GET /partner/trails`, `GET /partner/questions`, `POST /partner/webhooks`, contrat | `d10d2e4` |
| D | Points d'accès réglables : intergiciel `endpoint`, commande `api:sync-endpoints` | `bf1edac` |
| E | Webhooks sortants : envoi signé, reprises, désactivation, huit événements | `c78a07c` |
| F | Administration : Clés d'API, Points d'accès, Webhooks, Journal des appels, signaux du tableau de bord | `acba2e4` |
| G | Relecture indépendante, corrections, ce compte rendu | commit de clôture |

Contrôles de clôture : suite complète, 1 172 tests réussis, aucun échec (7 407 assertions) ; Pint conforme.

### Relecture indépendante

Faite par deux relecteurs distincts, en lecture seule, sur tout le diff du lot : l'un pour la qualité (rôle `qualite`), l'autre pour la sécurité. Aucun défaut critique. Tiennent à la lecture : la clé jamais stockée ni journalisée en clair et comparée à temps constant, la bonne réponse des questions qui ne sort que par le point d'accès fermé par défaut, l'accès réservé à l'administrateur, l'absence de donnée de joueur dans les huit événements, le refus des adresses internes sous leurs formes décimale, octale, à point final ou avec identifiants.

| N° | Gravité | Constat | Suite |
| --- | --- | --- | --- |
| 1 | Élevée | Une clé révoquée gardait ses webhooks actifs : un partenaire parti continuait de recevoir les montants encaissés | Corrigé : la révocation désactive ses webhooks |
| 2 | Moyenne | Une panne courte du récepteur pendant vingt événements désactivait le webhook et jetait les reprises | Corrigé : un échec ne compte qu'à l'abandon d'un envoi |
| 3 | Moyenne | Sur une route publique, un jeton inventé ouvrait un compteur neuf : la limite réglée ne s'appliquait pas | Corrigé : compte par adresse sur ces routes |
| 4 | Moyenne | Des adresses IPv6 de traduction (NAT64, 6to4, IPv4 compatible ou traduite) passaient pour publiques | Corrigé : refusées |
| 5 | Moyenne | La réponse du récepteur était lue en entier en mémoire | Corrigé : seul le code est lu (`stream`) ; non éprouvé contre un vrai récepteur |
| 6 | Moyenne | Le secret d'un webhook ne se remplaçait pas, contrairement au constat 10 | Corrigé : « Régénérer le secret », montré une fois, tracé |
| 7 | Faible | Un réglage périmé pouvait rester en cache sans fin si une lecture croisait un changement | Corrigé : durée de vie de cinq minutes |
| 8 | Faible | Le compteur « webhook(s) désactivé(s) » comptait ceux coupés exprès | Corrigé : seuls comptent ceux à relire ou coupés après échecs |
| 9 | Faible | Ouvrir `GET /partner/questions` passait par la confirmation ordinaire | Corrigé : avertissement propre. Sans objet depuis le retrait du point d'accès, le 1er décembre 2026 |
| 10 | Faible | L'écran ne disait pas quelle clé avait déclaré un webhook à relire | Corrigé : nom de la clé affiché |
| 11 | Faible | Le « ping » de « Tester » entrait dans le pourcentage de réussite | Corrigé : exclu |
| 12 | Faible | La résolution DNS d'une adresse de webhook n'a pas de délai propre | **Ouvert** : à borner si cela se voit |
| 13 | Faible | Un partenaire peut déclarer l'adresse publique du serveur lui-même | **Ouvert** : sans effet connu (aucun jeton ni secret de joueur dans l'envoi), et le webhook naît désactivé |
| 14 | Faible | La clé complète et le secret d'un webhook transitent par le magasin des notifications de Filament jusqu'à leur affichage | Tranché le 1er décembre 2026 : `SESSION_ENCRYPT=true` en recette et en production ; voir plus bas |
| 15 | Faible | `duel.completed` porte deux villes, deux scores et l'heure : dans une petite ville, une partie peut se reconnaître | Corrigé le 1er décembre 2026 : villes retirées |
| 16 | Faible | Un jeton inventé sur une route authentifiée à limite réglée crée des compteurs en cache pendant une minute | **Ouvert** : l'authentification rejette l'appel ; à revoir si le cache gonfle |

### Ce qui n'a pas été vérifié

- **Aucun partenaire réel** : ni appel avec une vraie clé depuis l'extérieur, ni webhook reçu par un vrai serveur. Tous les envois sont simulés.
- **Le client HTTP réel** : l'épinglage des adresses (`CURLOPT_RESOLVE`, avec plusieurs adresses ou une adresse IPv6), le refus des redirections, la lecture du seul code de réponse et le délai de 5 secondes ne sont jamais exercés contre une vraie connexion. Un mandataire sortant (`HTTPS_PROXY`) rendrait l'épinglage sans effet.
- **La file d'attente réelle** : les reprises différées jusqu'à 19 heures n'ont pas tourné sous Redis et Horizon, absents du poste. Une tâche perdue est reprise par le balayage `webhooks:sweep` (1er décembre 2026), lui aussi jamais exécuté par le planificateur réel.
- **Le planificateur** : la purge à 90 jours du journal des appels et des envois n'a jamais tourné sur le poste.
- **La concurrence réelle** : onzième webhook d'une clé, compteur d'échecs, quota d'une clé en rafale ; jugés à la lecture.
- **Les écrans de l'administration** n'ont pas été regardés dans un navigateur : colonnes, libellés et gestes sont comparés à la démo par le code et les tests.
- **Le fichier `infra/docker-compose.recette.yml`** modifié (synchronisation des points d'accès après la migration) n'a pas été exécuté.
- **Le cache des réglages** n'a été essayé qu'avec le cache en mémoire des tests, pas avec Redis.
- **La résolution d'un vrai nom de domaine** : les tests emploient des adresses IP.
- **Les deux PDF de spécification** n'ont pas été relus par les relecteurs : la comparaison s'est faite contre ce plan et `backend/openapi.yaml`.

### Ce qui reste à décider ou à faire

- **Constat 6** : tranché le 1er décembre 2026. `GET /partner/questions` est retiré, avec sa portée et son avertissement ; à refaire avec les packs quand un contrat de marque blanche existera. Sur le serveur, une fois : `php artisan api:sync-endpoints --prune`, qui supprime sa ligne des points d'accès.
- **Constat 15 de la relecture** : tranché le 1er décembre 2026. `duel.completed` ne porte plus de ville : `id`, `mode`, `score_a`, `score_b`, `outcome`.
- **Constat 14 de la relecture** : tranché le 1er décembre 2026. `SESSION_ENCRYPT=true` en recette (`infra/recette.env.example`) et en production. Reste à faire sur le serveur : poser la ligne dans le vrai `recette.env`, redéployer, et vérifier que Redis n'est pas joignable du dehors. Je n'ai lu aucun fichier `.env`.
- **Sur le serveur, au déploiement** : lancer `php artisan api:sync-endpoints` après la migration (fait en recette, pas ailleurs), puis remplir le « Rôle » des points d'accès à la main.
- **Avant le premier partenaire** : un essai de bout en bout avec un vrai récepteur, et la notice de vérification de la signature à lui remettre (elle n'est pas écrite ; reportée au premier partenaire, décision du 1er décembre 2026).
- **Un balayage des envois restés en attente** : fait le 1er décembre 2026. `webhooks:sweep`, toutes les quinze minutes, remet en file un envoi en retard de plus de quinze minutes sur sa prochaine tentative (pas ceux d'un webhook désactivé ou d'une clé révoquée) ; la tâche ne prend une tentative qu'à son heure et une seule fois, donc une tâche en double n'envoie rien. Sur une file immédiate (`sync`), une reprise n'attend plus : elle passe par le balayage.
- **Hors du lot, inchangé** : `GET /partner/reports/sponsors/{id}` (lot 8), le module « Intégrations », la collection Postman, les packs de marque blanche, un mode test des clés, un portail partenaire.
- **Restes du lot 6** : tranchés le 1er décembre 2026, voir `docs/plans/lot-6.md` (Ouidah en février, `trails` et `purchases` fermés jusque-là).
- **Fusion dans `main`** des lots 5, 6 et 7 : après le lancement du 28 décembre, sauf demande contraire.
