# Plan du lot 4 : mise en production

Échéance : lundi 21 décembre 2026. Lancement : lundi 28 décembre 2026. Statut : validé par Gislain le 19 novembre 2026, avec les dix recommandations (voir « Décisions »). Écrit le 19 novembre 2026, à partir de `docs/contexte-projet.md`, des prompts 7.4 à 7.6 et 8.1 à 8.4 de `docs/prompts.md`, de `demo/admin/index.html` (module « État du système », lignes 228 et 449 à 452) et des points que les lots 1 à 3 ont reportés ici.

À la fin du lot 4, le jeu tourne sur le VPS, en recette puis en production : un joueur vérifie son téléphone, un lot peut donc lui être attribué ; l'équipe déploie sans coupure et revient en arrière en une commande ; la base est sauvegardée chaque nuit et une restauration a été faite pour de vrai ; le serveur a tenu 500 duels simultanés ; l'audience se mesure.

Le lot 3 est fini et fusionné depuis le 19 novembre : le lot 4 part avec quatre semaines devant lui, au lieu d'une.

## Ce que le lot attend de Gislain avant de commencer

Rien de ce qui suit ne se code : ce sont des comptes et des accès. Quatre points bloquent chacun un groupe de tâches.

| N° | Il faut | Bloque | Délai à prévoir |
| --- | --- | --- | --- |
| 1 | Un dépôt GitHub pour le projet (aujourd'hui, aucun dépôt distant : rien n'a jamais été poussé) | La chaîne de déploiement (F) ; les deux flux d'intégration continue existants ne tournent pas non plus | Immédiat |
| 2 | L'accès au VPS et deux noms de domaine, un pour la recette, un pour la production | La recette (E), le test de charge (H), tout le reste du déploiement | Quelques jours pour le DNS |
| 3 | Un compte chez un fournisseur de SMS qui livre au Bénin, et un nom d'expéditeur | L'envoi réel du code (A) ; le reste de A se développe sans | Souvent une à deux semaines : les opérateurs valident les noms d'expéditeur |
| 4 | Un projet PostHog (hébergement en Europe) et sa clé | La mesure (D) | Immédiat |

Les secrets correspondants vont dans l'environnement du serveur, jamais dans le dépôt (règle 6).

## Périmètre

| Groupe | Contenu |
| --- | --- |
| A | Vérification du téléphone : API et envoi du code par SMS |
| B | Écran de vérification dans la PWA |
| C | Durcissement avant production : revue de sécurité, chasse à la triche, proxys, limites de débit |
| D | Mesure de l'audience (PostHog) |
| E | Environnement de recette sur le VPS |
| F | Chaîne de déploiement, bascule blue-green, retour arrière |
| G | Sauvegardes, restauration, module « État du système » |
| H | Test de charge : 500 duels simultanés |
| I | Liste de contrôle du lancement |
| K | Relecture indépendante, corrections, compte rendu |

Hors du lot (ne pas commencer) :

- Paiements (lot 5), parcours (lot 6), API partenaires et webhooks sortants (lot 7), tournois, notifications, coupons, import en lot, rapports sponsors (lot 8).
- La ligne « Agrégateur de paiement » du module « État du système » de la démo : elle arrive avec le lot 5.
- La rédaction des 500 questions et leur validation : c'est du contenu, pas du code. Elle conditionne pourtant le lancement (voir I).

L'anti-triche, que le contexte plaçait au lot 4, a été livré au lot 3 (constat 4 du plan du lot 3). Il reste ici la chasse aux contournements (C2).

## Constats à trancher

Chaque ligne porte une recommandation ; le reste du plan est écrit en la supposant acceptée.

| N° | Constat | Recommandation |
| --- | --- | --- |
| 1 | Le catalogue d'API prévoit un seul point d'accès, `POST /players/verify-phone`. Vérifier un numéro demande deux gestes : demander le code, puis le saisir. | Deux points d'accès : `POST /players/verify-phone` envoie le code, `POST /players/verify-phone/confirm` le vérifie. Le catalogue du contexte et `openapi.yaml` sont mis à jour. |
| 2 | `demo/jeu/index.html` n'a aucun écran de vérification du téléphone. Sans lui, aucun joueur ne peut gagner un lot. | Un écran simple, accessible depuis l'accueil, présenté comme la condition pour recevoir un lot : numéro, puis code à six chiffres. Jamais imposé pour jouer. Écart avec la démo, à valider. |
| 3 | Un numéro peut-il être vérifié par plusieurs comptes ? Le lot 3 compare les numéros au moment d'attribuer un lot, mais rien n'empêche dix comptes sur un numéro. | Un numéro vérifié appartient à un seul compte (index unique en base). |
| 4 | Un joueur invité qui change de téléphone, ou qu'on réactive après une suspension, perd son compte : il n'a ni mot de passe ni jeton (constat 8 du lot 3). | Vérifier un numéro déjà rattaché à un compte reconnecte à ce compte : le téléphone devient le moyen de retrouver son compte. Le compte invité du nouvel appareil est abandonné. Un joueur suspendu reste refusé. |
| 5 | Les numéros se comparent tels qu'ils sont écrits (limite notée au lot 3) : avec ou sans indicatif, un même numéro passerait pour deux. | Tout numéro est mis au format international (E.164) à l'entrée, d'après le pays de la ville du joueur. Le Bénin est passé à dix chiffres en 2024 : les deux écritures sont acceptées et ramenées à une seule. |
| 6 | Chaque SMS coûte, et un script peut en demander des milliers. | Plafonds lus dans les réglages : par numéro, par compte et par adresse IP, plus un plafond quotidien global qui coupe l'envoi et alerte l'équipe. Le code est valable dix minutes, cinq essais, et n'est gardé que haché. |
| 7 | La PWA suit un duel par une requête toutes les deux secondes ; le temps réel (Reverb) est prêt côté serveur mais n'est pas branché à l'écran (point ouvert du lot 2). À 500 duels simultanés, cela fait environ 500 requêtes par seconde. | Ne rien brancher avant le test de charge. Si le serveur tient, garder les requêtes pour le lancement, plus simples à dépanner. Sinon, brancher le temps réel devient la première correction du groupe H. |
| 8 | La saison Vodun ne passe pas seule à « Active » le 28 décembre : quelqu'un doit cliquer (point ouvert du lot 3). | Une tâche planifiée active à minuit, heure de Cotonou, la saison programmée dont c'est le premier jour, et l'écrit au journal. La clôture reste manuelle : elle ne se défait pas. |
| 9 | Le module « État du système » de la démo affiche des mesures (réponse médiane, connexions ouvertes, part du disque) que rien ne collecte aujourd'hui. | Afficher ce qui se lit directement : état de la base, du cache, de la file d'attente et du temps réel, nombre de tâches en attente, date et taille de la dernière sauvegarde. Les mesures fines viendront de la surveillance du serveur, hors de l'administration. |
| 10 | Mesurer l'audience envoie des données à un tiers. | Événements envoyés par le serveur, jamais par le navigateur, avec l'identifiant du joueur et sans pseudo, numéro ni adresse IP. Hébergement en Europe. À relire avec le règlement du jeu (question 4). |

## Droits

| Module ou action | Administrateur | Valideur | Commercial | Support |
| --- | --- | --- | --- | --- |
| État du système | oui | non | non | non |
| Lancer une sauvegarde | oui | non | non | non |

Le module Joueurs (lot 3) ne montre pas le numéro en entier au support : les quatre derniers chiffres suffisent pour répondre à un joueur.

## Migrations

| Table | Changement | Pourquoi |
| --- | --- | --- |
| `phone_verifications` (nouvelle) | `player_id`, `phone`, `code_hash`, `attempts`, `expires_at`, `verified_at` | Codes en attente, jamais en clair |
| `players` | index unique partiel sur `phone` quand `phone_verified_at` n'est pas nul | Un numéro vérifié, un seul compte (constat 3) |
| `duel_answers` | index sur `served_at` | Joueurs actifs du tableau de bord (relevé à la relecture du lot 3) |
| `settings` | réglages des plafonds de SMS, créés par migration | Même leçon qu'au lot 3 : un réglage lu par le jeu ne dépend pas du seeder |

Aucune table existante n'est recréée.

## Tâches

Chaque tâche de code se termine par ses tests. Les tâches d'infrastructure se terminent par une procédure écrite dans `infra/README.md` et par la preuve qu'elle a été suivie une fois en recette. Je ne lance aucune commande sur le VPS : je les écris, Gislain les lance et me rend la sortie.

### A. Vérification du téléphone

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| A1 | Migrations ci-dessus | `migrate` réussit sur la base du lot 3 |
| A2 | Mise au format international des numéros | Tests : les écritures à huit et dix chiffres d'un même numéro béninois donnent le même résultat ; un numéro invalide est refusé |
| A3 | Envoi du code : interface d'envoi, pilote « journal » en développement, pilote du fournisseur en production, par la file d'attente | Test : le code n'apparaît ni en base ni dans les journaux en production ; l'envoi passe par la file |
| A4 | `POST /players/verify-phone` et `/confirm` | Tests : code juste, code faux, cinq essais, code expiré, numéro déjà vérifié par un autre compte |
| A5 | Plafonds (constat 6) | Un test par plafond ; le plafond global coupe l'envoi et écrit une alerte |
| A6 | Retrouver son compte par le téléphone (constat 4) | Tests : le joueur reçoit un jeton de son ancien compte ; un joueur suspendu est refusé |
| A7 | `openapi.yaml`, test de contrat, catalogue du contexte | Le test de contrat couvre les deux points d'accès |

### B. Écran de vérification dans la PWA

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| B1 | Écran en deux temps : numéro, puis code | Textes externalisés, jetons de la charte, utilisable au clavier et au lecteur d'écran |
| B2 | Entrée depuis l'accueil, présentée comme la condition pour recevoir un lot | Jouer reste possible sans vérifier |
| B3 | Erreurs : code faux, code expiré, trop de demandes, réseau coupé | Un test Playwright par cas |

### C. Durcissement avant production

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| C1 | Revue de sécurité du backend (prompt 7.4) : injection, droits contournables par changement d'identifiant, fuite de la bonne réponse, jetons, en-têtes, secrets | Un rapport : constat, preuve, correction proposée. Rien n'est modifié sans accord |
| C2 | Chasse à la triche (prompt 7.5) : cinq attaques, un test par attaque | Le rapport dit lesquelles passent aujourd'hui |
| C3 | Proxys de confiance derrière Traefik (reporté du lot 1) | Test : l'adresse du joueur, pas celle du proxy, sert aux limites et au journal |
| C4 | Limite de débit générale sur les routes du jeu (reporté du lot 2) | Test : au-delà de la limite, `429 rate_limited` |
| C5 | Corrections retenues après C1 et C2 | Un test par correction |
| C6 | Activation automatique de la saison (constat 8) | Tests : la saison du jour s'active ; rien ne se passe si une autre est active |

### D. Mesure de l'audience

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| D1 | Liste des événements, validée avant de coder : inscription, duel fini, défi du jour, défi par lien relevé, téléphone vérifié | La liste tient en une page et dit à quelle question chaque événement répond |
| D2 | Envoi par le serveur, par la file d'attente, coupé par un réglage | Tests : aucune donnée personnelle dans l'événement ; une panne de PostHog ne gêne aucun joueur |

### E. Environnement de recette

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| E1 | Images Docker de l'application et de la PWA | Construites en intégration continue |
| E2 | Docker Compose et Traefik de la recette : application, Reverb, Horizon, tâches planifiées, PostgreSQL, Redis, certificats | Procédure dans `infra/README.md` ; `/api/v1/health` répond en recette |
| E3 | Données de recette : comptes de test, banque de questions de démonstration | Un duel complet se joue en recette depuis un téléphone |

### F. Chaîne de déploiement

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| F1 | Flux GitHub Actions : tests, image, déploiement, contrôle de santé, bascule | Un déploiement en recette sans coupure visible |
| F2 | Retour arrière automatique si le contrôle de santé échoue | Essayé en recette avec une version volontairement cassée |
| F3 | Retour arrière manuel, en une commande | Procédure écrite et suivie une fois en recette |
| F4 | Migrations compatibles avec la bascule : l'ancienne version tourne encore quand la base change | Règle écrite dans `infra/README.md` |

### G. Sauvegardes et « État du système »

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| G1 | Sauvegarde quotidienne de PostgreSQL, gardée 30 jours, copiée hors du VPS | Une sauvegarde de la veille existe en recette |
| G2 | Restauration complète sur une base vide | Faite pour de vrai ; le temps mesuré est noté |
| G3 | Module « État du système » (constat 9) | Colonnes de la démo : Service, État, Mesure ; administrateur seul |
| G4 | « Lancer une sauvegarde » | Test : l'action lance la tâche et écrit au journal |

### H. Test de charge

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| H1 | Scénario k6 : création du joueur, demande de duel, sept réponses, résultat | Lancé en recette, jamais en production |
| H2 | 500 duels simultanés | Rapport : temps au 95e centile, taux d'erreur, premier composant qui sature |
| H3 | Corrections : les suspects connus sont le verrou unique à la création d'un duel, la relecture du cache des réglages et les requêtes du tableau de bord | Le test repasse après chaque correction |
| H4 | Décision sur le temps réel (constat 7) | Écrite dans le plan, avec les chiffres |

### I. Liste de contrôle du lancement

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| I1 | Liste technique, contenu, légal, commercial (prompt 8.4) | Pour chaque ligne : fait, à faire, bloquant ou non, et ce qui n'a pas pu être vérifié |
| I2 | Répétition du lancement en recette : mise en service, premier duel, sauvegarde, retour arrière | Faite une fois, de bout en bout |

### K. Clôture

Relecture par un agent indépendant, corrections, compte rendu.

## Calendrier proposé

| Jours | Travail |
| --- | --- |
| Vendredi 20 novembre | Validation du plan et des dix constats ; Gislain lance les quatre démarches du début |
| Samedi 21 au mardi 24 | A |
| Mercredi 25 et jeudi 26 | B |
| Vendredi 27 au lundi 30 | C |
| Mardi 1er décembre | D |
| Mercredi 2 au vendredi 4 | E |
| Samedi 5 au lundi 7 | F |
| Mardi 8 et mercredi 9 | G |
| Jeudi 10 au samedi 12 | H |
| Lundi 14 et mardi 15 | I, K |

Cela laisse six jours avant l'échéance du 21 décembre, et treize avant le lancement. Les groupes A à D ne dépendent pas du VPS : ils avancent même si l'accès tarde.

Ligne de coupe, si le lot est en retard au 16 décembre : la mesure se réduit à trois événements (inscription, duel fini, téléphone vérifié) ; le module « État du système » reste en lecture seule, la sauvegarde manuelle se lançant en ligne de commande ; l'écran de vérification du téléphone peut suivre le lancement d'une semaine, car aucun lot ne s'attribue avant la clôture de la saison, le 17 janvier. Ne se coupent pas : les sauvegardes et leur restauration, le retour arrière, le test de charge.

## Risques

| Risque | Parade |
| --- | --- |
| Le nom d'expéditeur SMS n'est pas validé à temps | Démarche lancée le premier jour ; l'écran de vérification peut suivre le lancement (ligne de coupe) |
| Le VPS ne tient pas 500 duels simultanés | Test de charge dix jours avant l'échéance, pour garder le temps de corriger ; à défaut, limiter les entrées par le plafond de duels par heure, déjà réglable |
| Une bascule casse la production le jour du lancement | Retour arrière essayé en recette ; aucun déploiement après le 24 décembre, sauf correctif |
| Une sauvegarde qui ne se restaure pas | Restauration faite pour de vrai (G2), pas seulement écrite |
| Les SMS sont détournés pour coûter cher | Plafonds par numéro, par compte, par adresse et global (constat 6) |
| Je ne peux rien lancer sur le VPS | Commandes écrites, lancées par Gislain ; chaque étape a une vérification dont il me rend la sortie |
| Le contenu n'est pas prêt : 12 questions aujourd'hui, 500 visées, aucun valideur désigné | Hors du code, mais bloquant pour le lancement : suivi dans la liste de contrôle dès le premier jour |

## Questions pour Gislain avant de coder

1. **Les dix constats** : accord sur chaque recommandation ?
2. **Les quatre démarches du début** (dépôt GitHub, VPS et domaines, fournisseur de SMS, PostHog) : lesquelles sont déjà faites, et quel fournisseur de SMS retenez-vous ?
3. **Retrouver son compte par le téléphone** (constat 4) : d'accord pour que la vérification d'un numéro connu reconnecte à l'ancien compte ?
4. **Règlement du jeu et données personnelles** : le numéro de téléphone est une donnée personnelle, et la mesure d'audience en produit d'autres. Qui rédige le règlement et vérifie les obligations auprès de l'autorité béninoise de protection des données ? Je peux préparer un projet de texte ; je ne peux pas dire s'il est conforme.
5. **Valideur culturel** : toujours ouvert depuis le lot 1. Sans second compte, aucune question ne se publie, donc pas de lancement.
6. **Plafonds de SMS** : je propose 3 codes par numéro et par jour, 5 par compte, 10 par adresse IP, et 2 000 par jour pour tout le jeu.

## Décisions (19 novembre 2026)

Gislain a validé le plan sans remarque. Sont donc retenus :

- Les dix recommandations du tableau des constats, dont : deux points d'accès pour la vérification ; un numéro vérifié pour un seul compte ; retrouver son compte par le téléphone ; activation automatique de la saison à sa date de début ; temps réel laissé débranché jusqu'au test de charge.
- Plafonds de SMS de départ : 3 codes par numéro et par jour, 5 par compte, 10 par adresse IP, 2 000 par jour pour tout le jeu. Tous restent des réglages.

Restent sans réponse, parce qu'ils demandent autre chose qu'un accord :

- Les quatre démarches du début : lesquelles sont faites, et quel fournisseur de SMS (question 2). Tant que le fournisseur n'est pas choisi, le groupe A se développe avec le pilote « journal » ; le pilote du fournisseur (fin de A3) attend.
- Qui rédige le règlement du jeu et vérifie les obligations sur les données personnelles (question 4).
- Qui est le valideur culturel (question 5).

## Avancement

### Groupe A, vérification du téléphone (19 novembre 2026, branche `lot-4/telephone`)

Fait :

- A1 : migration `2026_11_19_000008_add_phone_verification` (table `phone_verifications`, index unique partiel sur le numéro vérifié, index sur `duel_answers.served_at`, quatre réglages de plafonds).
- A2 : mise au format international (`PhoneNumber::normalize`). Six écritures d'un même numéro béninois, dont l'ancienne à huit chiffres, donnent la même valeur.
- A3 : envoi par la file d'attente (`SendVerificationCode`, chiffrée), interface `SmsSender`, pilote « journal » pour le développement, refusé en production.
- A4 : `POST /players/verify-phone` (202) et `POST /players/verify-phone/confirm` (200). Code à six chiffres, dix minutes, cinq essais ; seule son empreinte est en base.
- A5 : quatre plafonds quotidiens, par numéro, par joueur, par adresse et pour tout le jeu, réglables dans la page Réglages. Le plafond global atteint, une alerte est écrite au journal du serveur.
- A6 : vérifier un numéro déjà rattaché à un compte reconnecte à ce compte et rend un jeton neuf ; le compte invité est supprimé. Un compte suspendu n'est pas rendu.
- A7 : `openapi.yaml`, test de contrat et catalogue de `docs/contexte-projet.md` à jour.

Testé : 38 tests dans `PhoneVerificationTest`, tous verts. Suite complète : 760 tests, 759 verts et 1 échec. L'échec était un test du lot 3 (`RewardAdminTest`) qui créait deux comptes vérifiés sur le même numéro, ce que l'index unique interdit désormais ; il vérifie maintenant que le même joueur ne gagne pas deux lots dans la saison, et repasse avec son fichier (29 tests). La suite complète n'a pas été relancée après ce changement d'un seul test. Pint passe.

Décidé seul :

- Une dépendance est ajoutée : `giggsey/libphonenumber-for-php-lite` (version 9), la bibliothèque de numéros de Google portée en PHP. Cinq pays sont concernés par les villes du jeu, chacun avec ses règles : l'écrire à la main aurait été une source d'erreurs sur un point qui coûte de l'argent.
- Redemander un code annule le précédent : un seul code vivant par joueur.
- Une demande refusée pour numéro invalide ne compte dans aucun plafond.
- La saisie du code a sa propre limite, vingt requêtes par minute, en plus des cinq essais par code.
- La réponse ne répète jamais le numéro en entier : « +229 •••• ••00 ».

Non fait, et pourquoi :

- Le pilote du fournisseur de SMS (fin de A3) : le fournisseur n'est pas choisi. Tant qu'il ne l'est pas, aucun vrai SMS ne part, et la production refuserait de démarrer l'envoi.
- Le numéro n'est affiché nulle part dans l'administration : la règle « quatre derniers chiffres pour le support » n'a donc rien à masquer pour l'instant.

Non vérifié, à savoir :

- Aucun vrai SMS n'a été envoyé : tout repose sur un faux expéditeur.
- La validité des numéros vient des données de la bibliothèque. Le passage du Bénin à dix chiffres y est bien pris en compte (les tests le montrent), mais je n'ai vérifié ni les préfixes de chaque opérateur ni les quatre autres pays au-delà d'un numéro français.
- Un joueur qui retrouve son compte perd le compte invité de son nouvel appareil, avec ce qu'il y avait joué : c'est la règle validée, sans avertissement à l'écran avant le groupe B.
- Deux comptes qui vérifient le même numéro au même instant : l'index unique en refuse un, qui reçoit une erreur du serveur au lieu d'un message. Non testé.
- `composer audit` signale cinq avis de sécurité sur deux paquets déjà présents avant ce lot, `symfony/html-sanitizer` et `symfony/yaml` (un avis classé élevé). Rien n'a été mis à jour : à traiter dans le groupe C.

### Groupe B, écran de vérification dans la PWA (26 novembre 2026, branche `lot-4/ecran-telephone`)

Fait :

- B1 : écran `Telephone.vue` (route `/#/telephone`) en deux temps, numéro puis code. Textes dans `fr.json` et `en.json`, couleurs par les jetons, icônes `cle` et `ok` de la planche. Champs étiquetés, erreurs annoncées (`role="alert"`), envoi par la touche Entrée, curseur placé dans le champ du code dès qu'il apparaît, boutons de 44 px au moins.
- B2 : entrée depuis l'accueil, sous « Ma ville » : « Vérifie ton numéro. Nécessaire pour recevoir un lot. Jouer reste possible sans. » Une fois le numéro vérifié, la carte devient une ligne « Numéro vérifié ». L'écran n'est pas un onglet : la navigation basse garde ses cinq entrées.
- B3 : dix tests Playwright dans `e2e/telephone.spec.ts` : parcours complet au clavier, joueur déjà vérifié, numéro invalide, code faux, code expiré, trop de demandes, réseau coupé, changement de numéro, compte retrouvé, lecture en anglais.

Testé : `npm run build` passe ; `npm run test:e2e` : 27 tests, tous verts. Quatre captures de l'écran regardées (accueil, numéro, code faux, numéro vérifié).

Décidé seul :

- L'avertissement « tu retrouveras ce compte et ce que tu as joué sur cet appareil sera abandonné » est affiché à tous, avant l'envoi du code : le serveur ne dit pas à l'avance si un numéro est déjà relié à un compte, et il ne doit pas le dire.
- « Renvoyer un code » redemande un code pour le même numéro ; « Changer de numéro » revient au premier temps en gardant la saisie.
- Un joueur déjà vérifié ne revoit pas le formulaire : changer de numéro vérifié n'est pas proposé.
- La lecture des erreurs par champ est une fonction commune (`fieldErrorsOf` dans `api.ts`). L'écran d'arrivée garde son propre code, identique : il n'a pas été retouché.

Non vérifié, à savoir :

- Les tests et les captures tournent sur une API simulée au contrat de `openapi.yaml`. L'écran n'a pas été essayé contre le vrai serveur, ni avec un vrai SMS.
- Aucun essai avec un lecteur d'écran réel : seuls les rôles, les étiquettes et le déplacement du curseur sont testés.
- Le remplissage automatique du code depuis le SMS (`autocomplete="one-time-code"`) dépend du téléphone et du texte du SMS : non essayé.

## Définition de terminé

- `php artisan test`, Pint, `npm run build` et `npm run test:e2e` passent.
- Un duel complet a été joué en recette depuis un téléphone, et un numéro y a été vérifié par un vrai SMS.
- Un déploiement et un retour arrière ont été faits en recette.
- Une restauration complète a été faite, et son temps est noté.
- Le rapport du test de charge est écrit, avec la décision sur le temps réel.
- La liste de contrôle du lancement est remplie, avec ce qui n'a pas pu être vérifié.
- Le compte rendu liste ce qui est testé, ce qui ne l'est pas, les décisions prises seul et les questions ouvertes.
