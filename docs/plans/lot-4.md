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

### Groupe C, durcissement avant production (26 novembre 2026, branche `lot-4/durcissement`)

Fait : C1 (rapport), C2 (rapport et tests), C3, C4, C6, et C5 pour les quatre corrections que Gislain a retenues le 26 novembre (S2, S4, S6, S7).

- C5, S2 : retrouver son compte par téléphone révoque tous les anciens jetons de ce compte. Un test : l'ancien jeton répond 401, le nouveau ouvre le compte.
- C5, S4 : contrôle et comptage des plafonds de SMS sous un verrou. Une demande qui n'obtient pas le verrou en deux secondes répond 429 sans rien envoyer ni rien compter. Deux tests ; la rafale simultanée elle-même n'est pas rejouée par un test.
- C5, S6 : variables de production notées dans `.env.example` (`APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`). Elles restent à poser sur le serveur au groupe E.
- C5, S7 : `symfony/http-kernel`, `symfony/routing`, `symfony/mailer` et `league/csv` mis à jour. `composer audit` passe de 12 avis sur 6 paquets à 6 avis sur 2 (`symfony/html-sanitizer`, `symfony/yaml`), sans version corrigée installable.

Restent à trancher par Gislain, parce que ce sont des décisions de produit : réserver les classements aux numéros vérifiés (S1 et les deux attaques qui passent), faire expirer les jetons, changer le seuil d'alerte des comptes complices. S3 et S5 sont acceptés en l'état ; S8 se traite au groupe E.

- C3 : `config/trustedproxy.php`, variable `TRUSTED_PROXIES`, vide par défaut. Sans proxy déclaré, `X-Forwarded-For` est ignoré. Quatre tests, dont l'en-tête forgé par un client et l'adresse écrite au journal d'audit.
- C4 : limite générale `throttle:game` sur toutes les routes du jeu qui demandent un jeton, 240 requêtes par minute et par joueur (`DUEL_REQUESTS_PER_MINUTE`). Par joueur et non par adresse. Un test vérifie qu'aucune route du jeu n'y échappe ; le contrôle de santé n'est pas limité.
- C6 : commande `seasons:activate-due`, planifiée toutes les quinze minutes. Elle active la saison programmée dont la période a commencé, à l'heure de Cotonou, par le même service que le bouton de l'administration ; le journal porte l'acteur « console ». Sans effet si une autre saison est active. Six tests.

Testé : suite complète, 790 tests verts après les corrections et la mise à jour des paquets ; Pint passe.

#### Rapport C1 : revue de sécurité

Faite par un agent indépendant, en lecture seule ; les deux constats moyens ont été relus dans le code. Aucun constat critique ni élevé. Sont sains : droits sur les duels et le canal temps réel, absence de fuite de la bonne réponse, affectation de masse, injection, droits de l'administration, journal d'audit, vérification du code SMS.

| N° | Gravité | Constat | Preuve | Correction proposée |
| --- | --- | --- | --- | --- |
| S1 | Moyenne | Défi du jour : mêmes questions pour tous et correction rendue après chaque réponse. Un compte jetable répond à vide, lit les cinq bonnes réponses, et un second compte prend la tête du classement du jour. | `DailyChallenges::ranked()` ne filtre que l'équipe et les suspendus | Classer au défi du jour les seuls joueurs au téléphone vérifié (un numéro, un compte). Décision de produit. |
| S2 | Moyenne | Retrouver son compte par téléphone ne révoque pas les anciens jetons de ce compte, et aucun jeton n'expire : un téléphone perdu ou volé reste connecté. | `PhoneVerification.php:114`, `config/sanctum.php:53` | Révoquer les jetons du compte retrouvé avant d'en créer un ; l'expiration des jetons est une décision de produit (la PWA doit alors gérer le retour à l'arrivée). |
| S3 | Faible | L'identifiant d'appareil est déclaré par le client : la limite de duels par appareil et l'interdiction de s'affronter entre comptes d'un même appareil se contournent. | `Matchmaker.php:117` et `:150` | Voir C2. Ne pas compter dessus comme sur un contrôle de sécurité. |
| S4 | Faible | Plafonds de SMS : contrôle puis comptage en deux temps. Une rafale simultanée peut dépasser les plafonds. Probable, non testé. | `PhoneVerification.php:129` et `:140` | Compter et contrôler en une opération (`RateLimiter::attempt`). |
| S5 | Faible | N'importe qui peut épuiser le plafond de 3 codes par jour d'un numéro, et empêcher son propriétaire de retrouver son compte ce jour-là. | même méthode | Acceptable au lancement ; à documenter pour le support. |
| S6 | Faible | Cookie de session de l'administration sans l'attribut `Secure` si `SESSION_SECURE_COOKIE` n'est pas posé ; `.env.example` est en `APP_DEBUG=true`. | `config/session.php:172` | Variables de production à poser au groupe E ; les noter dans `.env.example`. |
| S7 | Information | `composer audit` : 12 avis sur 6 paquets indirects, aucun atteignable par une entrée non fiable aujourd'hui. Quatre se corrigent par mise à jour (`symfony/http-kernel`, `symfony/routing`, `symfony/mailer`, `league/csv`). `symfony/html-sanitizer` et `symfony/yaml` (développement seulement) n'ont pas de version corrigée installable trouvée. | `composer audit` | Mettre à jour les quatre premiers, relancer les tests. `http-kernel` devient plus pertinent une fois les proxys déclarés. |
| S8 | Information | Aucun en-tête de sécurité (HSTS, CSP, `X-Content-Type-Options`) ; CORS ouvert à toute origine, acceptable avec des jetons sans cookie. | pas de configuration | À poser dans Traefik au groupe E ; restreindre CORS à l'adresse de la PWA. |

Non vérifié par la revue : le comportement à l'exécution (aucun test lancé par l'agent), l'importateur de questions (lu en diagonale), tout ce qui relève de la production (TLS, en-têtes, accès réseau à Reverb, Redis et PostgreSQL).

#### Rapport C2 : chasse à la triche

Quatorze tests dans `tests/Feature/CheatHuntTest.php`, par l'API réelle. Le nom de chaque test dit le résultat.

| Attaque | Tentatives | Résultat aujourd'hui |
| --- | --- | --- |
| 1. Rejouer une requête | Renvoyer une réponse ; redemander un duel pendant qu'un autre est en cours | Tient : 409, aucun point en double |
| 2. Modifier le temps | Envoyer son propre temps, ses propres points, `is_correct` ; redemander la question pour relancer le chrono ; répondre hors délai ; sauter une question | Tient : seul le temps du serveur compte |
| 3. Comptes en série | Plusieurs comptes sur un appareil | Tient tant que le client déclare honnêtement son appareil |
| 3 bis | Un identifiant d'appareil inventé par compte, ou aucun | **Passe** : chaque compte a sa propre limite de duels. Restent la limite de 30 créations par heure et par adresse, et le téléphone vérifié pour tout lot. |
| 4. Lire la réponse dans le réseau | Lire l'état du duel et la question en cours de partie ; lire le score d'une partie enregistrée avant de répondre ; lire le duel d'un autre | Tient : ni bonne réponse, ni explication, ni graine ; le score adverse ne devance pas le mien ; 403 sur le duel d'un autre |
| 5. S'affronter soi-même | Son propre lien de défi ; deux comptes du même appareil | Tient |
| 5 bis | Deux comptes, deux identifiants d'appareil, l'un perd exprès | **Passe** sous le seuil : quatre duels par heure ne déclenchent aucune alerte, le niveau du compte principal monte. Au cinquième, l'alerte part, sans rien bloquer. |

Les deux attaques qui passent, et S1, ont la même racine : un compte invité ne coûte rien. La parade commune est de réserver ce qui a de la valeur (classement des joueurs, classement du défi du jour, lots) aux joueurs dont le téléphone est vérifié. Les lots le sont déjà.

### Groupe D, mesure de l'audience (27 novembre 2026, branche `lot-4/mesure`)

#### D1 : liste des événements

Cinq événements, ceux du plan. Chacun porte l'identifiant du joueur et les seules propriétés listées ; toute autre est écartée par le code (`Analytics::EVENTS`).

| Événement | Envoyé quand | Propriétés | Question à laquelle il répond |
| --- | --- | --- | --- |
| `player_registered` | Un joueur invité se crée | pays, ville, langue | Combien de nouveaux joueurs par jour ? Quelle part hors du Bénin ? |
| `duel_finished` | Un duel se clôt, une fois par joueur présent | mode (direct, différé, défi par lien), issue, score | Combien de joueurs actifs, de duels par joueur ? Reviennent-ils le lendemain et à sept jours ? |
| `daily_challenge_finished` | Un défi du jour se clôt | score, série | Le défi du jour fait-il revenir ? Jusqu'où vont les séries ? |
| `challenge_accepted` | Un ami relève un défi par lien | aucune | Quelle part des duels vient d'un lien partagé sur WhatsApp ? |
| `phone_verified` | Un numéro est vérifié | compte retrouvé ou non | Combien de joueurs peuvent recevoir un lot ? Combien retrouvent un compte ? |

Ce que ces événements ne disent pas : l'abandon par écran (demandé par le prompt 13.6). Il ne se voit que du navigateur, et la décision du lot est de ne rien envoyer depuis le navigateur.

#### D2 : envoi

Fait :

- Service `Analytics` et tâche `SendAnalyticsEvent`, par la file d'attente, vers l'API de capture de PostHog en Europe (`https://eu.i.posthog.com/i/v0/e/`, vérifiée dans la documentation de PostHog le 26 novembre). Chaque événement demande à PostHog de ne créer aucun profil de personne.
- Deux interrupteurs : sans `POSTHOG_KEY` dans l'environnement, rien ne part ; la case « Mesure de l'audience » de la page Réglages coupe l'envoi sans redéploiement. Le réglage `analytics.enabled` est créé par migration.
- Une panne ne gêne aucun joueur : file d'attente arrêtée, événement mal nommé ou PostHog en panne, la requête du joueur aboutit. La tâche est réessayée trois fois.

Testé : 15 tests dans `AnalyticsTest`. Suite complète : 805 tests verts. Pint passe.

Décidé seul :

- Événements anonymes chez PostHog (`$process_person_profile` à faux) : c'est le choix le plus protecteur. Les comptages par joueur restent possibles par l'identifiant ; certains rapports de PostHog réservés aux profils (cycle de vie) ne le seront pas. Se change en une ligne si le besoin apparaît.
- La ville part avec l'inscription : dix villes, pas une donnée qui désigne quelqu'un, et c'est elle qui mesure la diaspora.
- Un événement par requête, pas d'envoi groupé : au volume du lancement, la file suffit. À revoir après le test de charge (groupe H).

Non fait, et pourquoi :

- Aucun événement n'a été envoyé pour de vrai : le projet PostHog et sa clé n'existent pas encore (démarche 4 du début du plan).

Non vérifié, à savoir :

- La propriété `$geoip_disable` vient de ma connaissance de PostHog, pas de la documentation relue : les pages lues ne la mentionnent pas. Elle ne protège rien d'essentiel : l'adresse que voit PostHog est celle du serveur, jamais celle du joueur. À compléter en désactivant la capture d'adresse IP dans les réglages du projet PostHog.
- La forme exacte de la réponse de PostHog et ses codes d'erreur ne sont pas documentés dans les pages lues : la tâche traite tout code hors 2xx comme un échec.
- La conformité de cette mesure avec les obligations sur les données personnelles reste à faire vérifier (question 4 du plan).

### Groupe E, environnement de recette (27 novembre 2026, branche `lot-4/recette`)

Écrit et essayé sur le poste de développement. Rien n'a tourné sur le VPS : il n'y a encore ni VPS, ni nom de domaine, ni dépôt GitHub.

Fait :

- E1 : `backend/Dockerfile` (FrankenPHP 1.14, PHP 8.4, une image pour l'API, l'administration, Reverb, Horizon et les tâches planifiées) et `frontend/Dockerfile` (PWA servie par nginx). Les deux se construisent depuis la racine du dépôt. Flux `.github/workflows/images.yml` : construit les deux images sur chaque demande de fusion, les publie dans le registre de GitHub sur `main`.
- E2 : `infra/docker-compose.recette.yml` (Traefik, application, PWA, Reverb, Horizon, tâches planifiées, migration, PostgreSQL, Redis), `infra/recette.env.example`, procédure dans `infra/README.md`. Traefik pose aussi les en-têtes de sécurité (constat S8 de la revue). Ni la base ni Redis ne publient de port.
- E3 : `DemoQuestionsSeeder` accepte l'environnement `staging` en plus de `local` ; il reste refusé en production. Le compte d'administration se crée par `admin:create`.

Essayé sur le poste, avec la pile complète démarrée sur les ports 8088 et 8443 :

| Contrôle | Résultat |
| --- | --- |
| Construction des deux images | Réussie : PWA 74 Mo, application 493 Mo |
| Démarrage, migration | Tous les services debout, `migrate` terminé sans erreur, `app` sain |
| `GET /api/v1/health` par Traefik, en HTTPS | `{"data":{"database":"ok","cache":"ok","queue":"ok"}}` |
| HTTP | Renvoi 301 vers HTTPS |
| Administration | Page de connexion 200, avec son script Livewire et sa feuille de style Filament |
| PWA | Page 200, manifeste et service worker servis |
| En-têtes | HSTS, `nosniff` et `X-Frame-Options: DENY` sur l'application et sur la PWA |
| Horizon | Non servi par Laravel : l'adresse `/horizon` tombe sur la PWA |
| Données de recette | Réglages, compte créé, 12 questions publiées |
| Un duel complet par l'API | Inscription, recherche, bascule en différé, sept réponses, état « terminé » |
| Tâches planifiées | `seasons:activate-due` programmée toutes les quinze minutes dans le conteneur |

Défauts trouvés par l'essai, et corrigés :

- La mise en cache des vues échouait au démarrage : les dossiers vides que Laravel attend n'étaient pas copiés dans l'image.
- L'image de base apporte un contrôle de santé du serveur web, qui aurait déclaré malades Horizon, Reverb et les tâches planifiées.
- Sur un réseau instable, l'étape Composer de la construction échouait ; elle garde maintenant ses téléchargements d'une tentative à l'autre.

Décidé seul :

- FrankenPHP plutôt que nginx et PHP-FPM : un seul conteneur pour servir l'application.
- Un seul domaine par environnement, réparti par chemin : `/api`, `/admin`, Livewire et les ressources de Filament vont à l'application, le reste à la PWA.
- Horizon n'a pas d'adresse publique en recette.
- Certificat par le défi HTTP de Let's Encrypt : rien à configurer chez le fournisseur du domaine.
- Les fichiers d'environnement réels (`*.env`) sont ignorés par Git ; seuls leurs modèles sont suivis.

Non vérifié, à savoir :

- Rien sur le VPS : ni le certificat Let's Encrypt (l'essai local utilisait le certificat par défaut de Traefik), ni le DNS, ni la procédure telle qu'elle est écrite.
- Le flux `images` n'a jamais tourné : pas de dépôt GitHub. Les mêmes Dockerfile se construisent sur le poste.
- Horizon et Reverb ont démarré et sont restés debout, mais je n'ai pas lu leur état ni fait passer une tâche ou une connexion WebSocket par eux.
- L'adresse du joueur lue derrière Traefik (`TRUSTED_PROXIES`) : couverte par les tests du groupe C, pas contrôlée dans la pile.
- Le critère « un duel complet se joue en recette depuis un téléphone » : joué par l'API sur le poste, pas depuis un téléphone ni sur la recette.
- La taille de l'image de l'application (493 Mo) n'a pas été réduite.

### Groupe F, chaîne de déploiement (27 novembre 2026, branche `lot-4/deploiement`)

Écrit et essayé sur le poste de développement, avec la pile de recette démarrée sur les ports 8088 et 8443. Rien n'a tourné sur le VPS ni sur GitHub : ils n'existent pas encore.

Fait :

- F1 : `infra/deploy.sh` fait la bascule : la nouvelle version démarre à côté de l'ancienne, Traefik ne lui envoie personne avant que `/api/v1/health` réponde, puis l'ancienne est retirée. Flux `.github/workflows/deploy.yml` : sur `main`, tests du backend et de la PWA, images, déploiement par SSH, contrôle de santé vu d'Internet. Les flux `backend`, `frontend` et `images` sont appelés par lui sur `main`, au lieu de tourner chacun de leur côté.
- F2 : si la nouvelle version ne passe pas son contrôle de santé, le script la retire et sort en erreur ; l'ancienne n'a jamais cessé de servir. Si le déploiement réussit mais que le contrôle vu d'Internet échoue, le flux lance le retour arrière.
- F3 : `infra/deploy.sh <fichier d'environnement> --rollback`, ou le flux `deploy` lancé à la main avec la cible `--rollback`.
- F4 : règle des migrations écrite dans `infra/README.md` (« Migrations : la règle »).

Changements à la pile de recette : le contrôle de santé de `app` passe de `/up` à `/api/v1/health` ; `pwa` reçoit un contrôle de santé ; Traefik réessaie une requête sur l'autre conteneur et abandonne en une seconde un conteneur qui ne répond plus.

Essayé sur le poste, sous une boucle de requêtes continue sur l'API et sur la PWA :

| Essai | Résultat |
| --- | --- |
| Premier déploiement (v1), pile vide | Réussi, `/api/v1/health` 200 |
| Bascule v1 vers v2 | 228 requêtes, 228 réponses 200 ; deux ont attendu une seconde de plus |
| Retour arrière manuel (`--rollback`, v2 vers v1) | 162 requêtes, 162 réponses 200, deux ralenties ; les deux fichiers d'état échangés |
| Version volontairement cassée (`public/index.php` supprimé) | Script en erreur après 90 s, nouveau conteneur retiré, v1 toujours en service, fichiers d'état inchangés ; 450 requêtes, 450 réponses 200 |

Défaut trouvé par l'essai, et corrigé : à la première bascule, une requête sur 200 a échoué. Traefik continuait d'écrire au conteneur retiré pendant une à deux secondes. D'où le délai de connexion court et la nouvelle tentative.

Décidé seul :

- Pas de deux piles « bleue » et « verte » permanentes : la bascule se fait conteneur par conteneur, dans la même pile. Même effet (nouvelle version vérifiée avant de recevoir des joueurs, ancienne gardée jusque-là), moitié moins de configuration.
- Le retour arrière ne ramène pas la base en arrière ; c'est la règle des migrations qui le rend sûr.
- Le serveur reçoit le script et le compose par `scp` à chaque déploiement : il n'a pas besoin d'un accès au dépôt.
- Le flux déploie en recette seulement. La production aura son propre environnement GitHub, avec approbation manuelle, quand elle existera.

Non vérifié, à savoir :

- Le flux `deploy` n'a jamais tourné : pas de dépôt GitHub. Seule sa syntaxe YAML est contrôlée. L'enchaînement des quatre flux, la connexion SSH, la copie des fichiers et le retour arrière déclenché par le contrôle extérieur restent à voir à la première exécution.
- Le téléchargement des images depuis le registre : l'essai utilisait des images locales.
- Une migration qui échoue en cours de déploiement : le script s'arrête avant de toucher aux conteneurs, mais ce cas n'a pas été provoqué.
- Une bascule sous la charge de vrais duels : la boucle d'essai lisait le contrôle de santé et la page d'accueil, à quelques requêtes par seconde.
- Les critères « en recette » du plan (F1, F2, F3) : tout a été fait sur le poste, pas sur la recette.

### Groupe G, sauvegardes et « État du système » (27 novembre 2026, branche `lot-4/sauvegardes`)

Écrit, testé par Pest, et essayé pour de vrai dans la pile de recette démarrée sur le poste. Rien n'a tourné sur le VPS.

Fait :

- G1 : commande `backup:run` (`pg_dump`, format personnalisé), planifiée chaque nuit à 3 h, heure de Cotonou. Purge au-delà de 30 jours. Copie vers un stockage compatible S3 quand `BACKUP_OFFSITE_DISK` est renseigné. Chaque résultat va au journal. L'image de l'application reçoit le client PostgreSQL 16 ; la pile de recette, un volume `sauvegardes`.
- G2 : restauration faite pour de vrai, sur une base vide, puis bascule de l'application sur la base restaurée. Procédure dans `infra/README.md` (« Restaurer »).
- G3 : page « État du système » de l'administration, aux colonnes de la démo (Service, État, Mesure), réservée à l'administrateur. Cinq lignes : API, Reverb, PostgreSQL, Redis et files d'attente, sauvegarde. Les mesures sont celles du constat 9 : taille de la base, tâches en attente et en échec depuis 24 h, date et taille de la dernière sauvegarde.
- G4 : bouton « Lancer une sauvegarde » : confirmation, tâche en file d'attente, ligne au journal au nom du membre.

Contrôles :

| Contrôle | Résultat |
| --- | --- |
| `php artisan test` | 825 tests passent, dont 20 nouveaux (`BackupTest`) |
| Pint | Passe |
| Sauvegarde par la commande, dans la pile | Fichier écrit, ligne au journal |
| Sauvegarde par la file d'attente (Horizon) | Fichier écrit, après correction (voir plus bas) |
| Planification | `backup:run` listée à 2 h UTC, soit 3 h à Cotonou |
| État du système, lu dans la pile | Cinq lignes ; sauvegarde « Dégradée » tant que la copie extérieure n'est pas configurée |

Restauration mesurée, base de 71 Mo (300 000 lignes de journal ajoutées pour l'essai) :

| Étape | Temps |
| --- | --- |
| Sauvegarde (fichier de 13,5 Mo) | 2 s |
| Restauration sur une base vide | 4,8 s |
| Redémarrage de l'application sur la base restaurée | 7 s |

Base d'origine et base restaurée comparées : 29 tables, 66 index, 2 déclencheurs, 14 migrations, 32 réglages, 300 000 lignes de journal des deux côtés. Le journal restauré refuse toujours la suppression (« audit_logs is append-only »).

Défauts trouvés par l'essai, et corrigés :

- Horizon ne traitait aucune tâche en recette : `config/horizon.php` ne déclarait de travailleurs que pour `production` et `local`, pas pour `staging`. Les SMS et la mesure de l'audience seraient restés en file. C'est le point « Horizon non vérifié » du groupe E. Un test garde l'entrée.
- `dc start app` refuse de relancer l'application après une restauration (dépendance à `migrate`) : la procédure utilise `dc up -d --no-deps`.

Décidé seul :

- La copie extérieure passe par un stockage compatible S3 (paquet `league/flysystem-aws-s3-v3`, le pilote officiel de Laravel). Le choix du fournisseur reste à faire.
- Sans copie extérieure, la sauvegarde s'affiche « Dégradée » : une sauvegarde qui reste sur le VPS ne protège pas de sa perte.
- La restauration ne se lance pas depuis l'administration : elle écrase tout, elle se fait en ligne de commande, base vide d'abord.
- La sauvegarde manuelle est limitée à 80 secondes (délai de la file d'attente). Celle de la nuit n'a pas cette limite.
- Reverb est jugé sur sa seule joignabilité ; le nombre de connexions ouvertes de la démo n'est pas affiché.

Non vérifié, à savoir :

- La copie vers un vrai stockage extérieur : aucun n'est choisi. Elle est testée sur un disque simulé seulement.
- La page « État du système » dans un navigateur : son rendu est couvert par un test, ses lignes ont été lues dans la pile en ligne de commande.
- Le clic sur « Lancer une sauvegarde » de bout en bout : le test couvre le clic jusqu'à la mise en file, l'essai couvre la tâche de la file jusqu'au fichier, mais pas les deux d'un trait.
- La sauvegarde de 3 h déclenchée par l'horloge : la planification est listée, je n'ai pas attendu l'heure.
- Le critère « une sauvegarde de la veille existe en recette », et le temps de restauration sur le VPS avec la base du test de charge.

### Groupe H, test de charge (27 et 28 novembre 2026, branche `lot-4/charge`)

Fait sur le poste de développement, contre la pile de recette locale. Pas en recette : il n'y a pas de VPS. Les chiffres valent pour ce poste (12 processeurs logiques, 8 Go donnés à Docker), où l'outil de test, Traefik, l'application et PostgreSQL se partagent la même machine. Ils ne disent pas ce que tiendra le VPS.

**Résultat : l'objectif de 500 duels simultanés n'est pas atteint.** Après corrections, le poste tient 100 duels simultanés sous le seuil du plan ; il décroche à 150.

Fait :

- H1 : scénario k6 `infra/charge/duel.js`, qui joue comme la PWA (inscription, demande de duel, attente de l'adversaire, sept questions avec temps de réflexion, résultat). Procédure dans `infra/README.md` (« Test de charge »).
- H2 : cinq passages, rapport ci-dessous.
- H3 : cinq corrections, le test relancé après chacune des deux séries.
- H4 : décision sur le temps réel, ci-dessous.

Passages à 1 000 joueurs virtuels (500 duels visés), trois minutes de plateau :

| Passage | Version | Duels finis | Requêtes par seconde | 95e centile | Erreurs serveur | Refus |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | Groupe G | 605 | 104 | 25,1 s | 0 % | 47 % des inscriptions |
| 2 | Réglages, connexions persistantes, OPcache, contrôle de santé | 1 396 | 78 | 11,4 s | 0 % | aucun |
| 3 | Mode « worker » en plus | 3 197 | 146 | 6,4 s | 0 % | aucun |

Passages de recherche du palier, version du passage 3, deux minutes de plateau :

| Joueurs | Duels simultanés | Requêtes par seconde | 95e centile | Durée médiane d'un duel | Seuil de 500 ms |
| --- | --- | --- | --- | --- | --- |
| 200 | 100 | 82 | 93 ms | 32 s | tenu |
| 300 | 150 | 112 | 820 ms | 35 s | manqué |

Premier composant qui sature : l'application PHP, puis PostgreSQL. À 100 duels, l'application occupe 3,6 processeurs et PostgreSQL 1,7. Redis et Traefik restent négligeables. Aucune requête n'attendait un verrou de façon durable (une à trois à la fois) : le verrou unique à la création d'un duel, suspect du plan, n'est pas le goulot.

Corrections faites (H3) :

1. Les réglages étaient relus dans Redis à chaque appel, une dizaine de fois par requête de duel. Ils sont lus une fois par requête (`Settings`, service partagé par requête). C'était un des trois suspects du plan.
2. Chaque requête ouvrait une connexion à PostgreSQL et à Redis, authentification comprise. Connexions persistantes (`DB_PERSISTENT`, `REDIS_PERSISTENT`). Le processeur pris par PostgreSQL a baissé de moitié.
3. OPcache ne revérifie plus les fichiers à chaque requête.
4. Le contrôle de santé à 5 secondes échouait sous saturation, et Traefik retirait alors la seule instance : tout le jeu était coupé, d'où les 47 % d'inscriptions refusées du passage 1. Délai porté à 20 secondes.
5. Laravel redémarrait en entier à chaque requête (901 fichiers, 45 services) : même le contrôle de santé plafonnait à 260 requêtes par seconde. Passage au mode « worker » de FrankenPHP par Laravel Octane : 830 requêtes par seconde sur le même appel.

Le troisième suspect du plan, les requêtes du tableau de bord, n'a pas été mesuré : le scénario ne passe pas par l'administration.

Décision sur le temps réel (H4, constat 7) : **ne pas le brancher pour le lancement.** Le constat 7 supposait une lecture toutes les deux secondes pendant tout le duel. La PWA ne lit ainsi que pendant la recherche d'un adversaire et l'attente de la fin. Mesuré au passage 3 :

| Appel | Part du trafic |
| --- | --- |
| Lire une question | 43 % |
| Envoyer une réponse | 37 % |
| Suivre le duel (ce que le temps réel remplacerait) | 8 % |
| S'inscrire, demander un duel | 11 % |

Brancher Reverb retirerait au mieux 8 % des requêtes, en ajoutant un service à surveiller le jour du lancement. Le gain est à chercher dans les deux appels qui font 80 % du trafic.

Ce qui reste pour atteindre 500 duels, par ordre d'effet attendu :

- Alléger « lire une question » et « envoyer une réponse » : à 100 duels, chaque requête coûte environ 44 ms de processeur à l'application et 21 ms à PostgreSQL. Pas encore analysé requête par requête.
- Mesurer sur le VPS réel, l'outil de test lancé depuis une autre machine. Le chiffre du poste est pessimiste d'une part (l'outil de test lui prend des processeurs) et optimiste de l'autre (12 processeurs, sans doute plus que le VPS).
- À défaut : le plafond de duels par heure, déjà réglable, et la page de maintenance, comme le prévoit le tableau des risques.

Décidé seul :

- Laravel Octane (paquet officiel) pour le mode « worker ». L'application n'a ni état statique ni service partagé entre requêtes (vérifié par recherche) ; les workers sont recyclés toutes les 1 000 requêtes.
- Limite de mémoire des tests portée à 512 Mo : la suite dépassait 128 Mo depuis l'ajout d'Octane et du pilote S3.
- Le Dockerfile sépare les extensions PHP (étape `base`) du code (étape `app`), pour reconstruire l'un sans recompiler l'autre.

Contrôles : `php artisan test`, 825 tests passent ; Pint passe ; sous le mode « worker », `/api/v1/health`, la page de connexion de l'administration (avec Livewire) et la PWA répondent 200 ; 10 012 joueurs créés et 4 091 duels finis pendant les essais, aucune tâche en échec.

Incidents pendant le groupe, sans effet sur le dépôt :

- Le pilote S3 du groupe G n'était pas installé sur le poste : son téléchargement avait échoué sans que je le voie. Le verrou Composer commité était bon, les images Docker l'installaient. Corrigé sur le poste le 28 novembre.
- Un arrêt brutal de Docker a abîmé son cache de construction : une image est sortie avec des fichiers vides. Le script de déploiement s'est arrêté à la migration, sans toucher à la version en service. Cache vidé, image reconstruite.

Non vérifié, à savoir :

- Rien en recette ni sur un VPS : le critère H1 (« lancé en recette ») n'est pas rempli.
- Le mode « worker » sur la durée : fuite de mémoire lente, état gardé d'une requête à l'autre. Les essais ont duré quelques minutes ; l'application occupait 394 Mo en fin d'essai. L'administration n'a été ouverte que jusqu'à sa page de connexion.
- Les connexions persistantes pendant une bascule de version ou un redémarrage de PostgreSQL.
- Une bascule de version sous cette charge.

### Groupe H, suite : allègement des deux appels du duel (28 novembre 2026, branche `lot-4/charge`)

« Lire une question » et « envoyer une réponse » font 80 % du trafic. Leurs requêtes SQL ont été comptées une à une, puis regroupées.

| Appel | Requêtes SQL avant | Après |
| --- | --- | --- |
| Lire une question | 16 | 11 |
| Envoyer une réponse | 15 | 12 |

Ce qui a changé, sans toucher à ce que l'API renvoie :

- Le nombre de questions du duel était compté trois fois par requête : une fois.
- Les réponses de chaque joueur étaient lues séparément, puis recomptées pour savoir si le duel est fini : une seule lecture sert à tout, y compris à trouver la question courante du joueur.
- Sanctum réécrivait la date d'usage du jeton à chaque requête, soit une écriture en base par appel du jeu. Elle n'est plus réécrite qu'au plus toutes les cinq minutes (`PlayerToken`). Rien ne lit cette date.

Un test (`QueryBudgetTest`) compte les requêtes des deux appels, jeton compris, et échoue si le compte remonte.

Comparaison sous charge, les deux versions en alternance sur la même pile, 200 joueurs, un échauffement avant chaque mesure :

| Mesure | Version | Temps médian | 95e centile | Duels finis | Processeur application | Processeur PostgreSQL |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | allégée | 81 ms | 1,67 s | 692 | 2,3 | 1,0 |
| 2 | avant | 146 ms | 1,53 s | 673 | 6,3 | 2,9 |
| 3 | allégée | 70 ms | 431 ms | 747 | 4,8 | 2,0 |
| 4 | avant | 280 ms | 3,03 s | 560 | 6,8 | 3,2 |

Ce que ces chiffres permettent de dire, et pas plus :

- À charge égale, la version allégée répond deux à trois fois plus vite en médiane, finit plus de duels et consomme moins de processeur. Le gain est réel.
- Le 95e centile varie trop d'une mesure à l'autre (de 431 ms à 1,67 s pour la même version) pour fixer un nouveau palier. Le poste était plus lent ce jour-là que la veille : la version d'avant, mesurée à 93 ms la veille, sort ici entre 1,5 et 3 s. Les chiffres des deux jours ne se comparent pas entre eux.
- L'objectif de 500 duels simultanés n'est donc ni atteint ni démontré. Seule une mesure sur le VPS, l'outil de test sur une autre machine, tranchera.

Constat de passage, non corrigé : un conteneur tout juste démarré est lent pendant ses premières secondes (workers et OPcache à froid, quelques requêtes à plus de 20 s). Après une bascule de version, les premiers joueurs le sentiraient. À traiter au groupe K ou avec la mesure sur le VPS : échauffer la nouvelle version avant de retirer l'ancienne.

Contrôles : `php artisan test`, 829 tests passent (4 nouveaux) ; Pint passe ; 8 733 joueurs créés et 4 324 duels finis pendant ces essais, aucune erreur serveur, aucune tâche en échec.

### Groupe I, liste de contrôle du lancement (28 novembre 2026, branche `lot-4/lancement`)

Fait :

- I1 : `docs/lancement.md`. Quatre tableaux (technique, contenu, légal, commercial) ; pour chaque ligne l'état, si elle bloque, et la preuve. Les décisions à prendre, un calendrier conseillé et ce qui n'a pas pu être vérifié.
- I2 : répétition du lancement, sur le poste et non en recette : mise en service, données, premiers duels, sauvegarde, bascule de version, retour arrière, duels après retour. Tableau en fin de `docs/lancement.md`.

Vérifié pour dresser la liste : 829 tests Pest et Pint ; 27 parcours Playwright et la construction de la PWA ; les fichiers d'environnement suivis par Git ; le contenu de `contenu/questions/` ; la saison, les cartes, les sponsors et les lots des données de départ ; l'absence de règlement, de texte sur les données personnelles et de surveillance dans le dépôt ; les avis de sécurité des paquets ; l'usage du nom « Vodun Days ».

Constats :

- Sept points bloquent le lancement, et aucun n'est du code : pas de dépôt distant, pas de VPS ni de domaine, 12 questions sur 500 sans valideur, pas de règlement ni d'avis juridique, pas d'information sur les données personnelles, pas de copie extérieure des sauvegardes, pas d'alerte en cas de panne.
- Deux lignes demanderont du code une fois les textes rédigés : un écran pour le règlement et un pour les données personnelles. Ils ne sont dans aucun groupe du plan.
- Pendant la répétition, une requête sur 287 a reçu une erreur 504 au cours des deux bascules. Les essais du groupe F, avant le mode « worker », n'en avaient aucune. Non corrigé : à traiter au groupe K, avec l'échauffement de la nouvelle version.
- Les avis de sécurité sont passés de 6 à 7, sur 3 paquets Symfony. Aucune version corrigée n'était installable ce jour.

Non vérifié : le critère I2 demande une répétition en recette ; elle a eu lieu sur le poste. La liste elle-même dit, ligne par ligne, ce qui n'a pas pu être constaté.

### Groupe K, relecture indépendante et corrections (28 novembre 2026, branche `lot-4/cloture`)

Relecture de tout le lot 4 (`git diff main...HEAD`, 85 fichiers) par un agent indépendant, en lecture seule, sans connaître mes conclusions. Résultat : aucun défaut critique ni élevé, trois moyens, quatre faibles.

| N° | Gravité | Constat | Suite donnée |
| --- | --- | --- | --- |
| M1 | Moyenne | Si la nouvelle PWA échouait après la bascule de l'API, la production restait sur une version de l'une et une autre de l'autre, avec un fichier d'état faux et le message « l'ancienne version sert toujours » | Corrigé : les deux nouvelles versions doivent être saines avant qu'une ancienne soit retirée. Essayé avec une PWA cassée : ni l'API ni la PWA ne basculent, 260 requêtes sans erreur |
| M1 bis | Moyenne | Reverb, Horizon et les tâches planifiées redémarraient sans contrôle : le script disait « Déployé » même s'ils plantaient | Corrigé : le script vérifie qu'ils tournent et sort en erreur sinon |
| M2 | Moyenne, non vérifié par le relecteur | Les connexions Redis persistantes de la file (base 0) et du cache (base 1) pourraient partager la même prise | Non reproduit dans la pile : chaque connexion garde sa base, et Horizon traite une tâche. Identifiant de prise distinct par connexion ajouté, par précaution |
| M3 | Moyenne | Une sauvegarde manuelle interrompue par la file ne laissait aucune ligne au journal, et son fichier `.part` restait pour toujours | Corrigé : ligne au journal quand la file interrompt la tâche ou quand `pg_dump` dépasse 30 minutes ; les `.part` de plus d'un jour sont purgés. Trois tests |
| F1 | Faible | Le pilote SMS d'essai écrit le numéro complet dans les journaux de la recette | Corrigé : numéro masqué. Le code reste lisible, c'est le but de ce pilote |
| F2 | Faible | Deux comptes confirmant le même numéro au même instant : le second recevait une erreur 500 | Corrigé : verrou par numéro. Pas de test : il faudrait deux connexions simultanées |
| F3 | Faible | Deux retours arrière de suite reviennent à la version quittée | Voulu et documenté ; rien changé |
| F4 | Faible | Le compte de questions gardé par le moteur du duel se périmerait si le moteur devenait un service partagé | Commentaire d'interdiction ajouté ; pas de défaut aujourd'hui |

Le relecteur a aussi confirmé, ligne à ligne contre la version d'avant, que la refonte de `settle` (groupe H) clôt un duel exactement dans les mêmes cas.

Défaut du groupe I traité : l'erreur 504 pendant une bascule. Cause : quand l'ancien conteneur est retiré, Traefik continue de lui écrire le temps d'apprendre son départ ; une tentative sur deux le vise, et avec trois tentatives une requête sur huit de cette fenêtre échouait. Corrigé dans Traefik : six tentatives, abandon en une demi-seconde, départ appris en une demi-seconde au lieu de deux. Essayé : six bascules, 1 421 requêtes, aucune erreur ; dix ont dépassé 0,9 s, la plus lente 3 s. Traefik journalise maintenant les réponses en erreur.

Traité le 5 décembre : les requêtes à plus de 20 s vues dans chaque test de charge. Ce n'était ni le démarrage à froid, ni les points de contrôle de PostgreSQL (leur `sync` reste sous 1 s). Le journal des requêtes lentes de PostgreSQL a montré deux files d'attente :

- **Le verrou de l'appariement** (`Matchmaker::start`) : unique pour tout le jeu, il était tenu jusqu'à l'écriture du `COMMIT` sur disque (0,6 à 1,5 s sous Docker Desktop). Les créations de duel passaient une par une, et la file montait par vagues jusqu'à plus de 20 s. Corrigé : les contrôles du joueur passent sous un verrou à lui ; la transaction d'appariement ne fait plus attendre son `COMMIT` sur le disque (`synchronous_commit = off` pour elle seule) ; les questions du duel s'insèrent en une fois.
- **Le compteur de la question** (`plays_count`) : sa ligne restait verrouillée jusqu'au `COMMIT` de la réponse, et tous les joueurs sur la même question faisaient la queue (jusqu'à 1,2 s). Corrigé : il est mis à jour après le `COMMIT` du duel, dans sa propre transaction.

Une panne de PostgreSQL peut perdre la dernière fraction de seconde de créations de duel (le joueur relance) et de comptes de questions (une statistique) ; jamais une réponse ni un score.

Mesure sur le poste, 200 joueurs, base restaurée, même scénario : médiane de 1,26 s à 93 ms ; 95e centile de 2,94 s à 0,97 s ; maximum de 7,3 s à 1,99 s ; 470 à 636 duels finis ; requêtes SQL de plus de 300 ms d'environ 200 à 25, toutes sous 0,5 s. Le reste des lenteurs vient du disque de Docker Desktop : à remesurer sur le VPS.

Contrôles : `php artisan test`, 832 tests passent ; Pint passe ; 27 parcours Playwright passent (groupe I).

Le relecteur n'a rien lancé sous Docker et n'a lu qu'en survol les tests, le scénario de charge et `infra/README.md`. Il n'a pas confronté `openapi.yaml` aux contrôleurs.

## Compte rendu du lot 4 (28 novembre 2026)

Le lot 4 est écrit en entier, trois semaines avant son échéance du 21 décembre. Il n'est pas « terminé » au sens de la définition ci-dessous : quatre de ses sept critères demandent une recette, et il n'y a ni VPS, ni domaine, ni dépôt distant.

| Critère de la définition de terminé | État |
| --- | --- |
| `php artisan test`, Pint, `npm run build` et `npm run test:e2e` passent | Rempli : 832 tests, 27 parcours |
| Un duel complet joué en recette depuis un téléphone, un numéro vérifié par un vrai SMS | Non rempli : duels joués par l'API sur le poste ; ni téléphone, ni fournisseur de SMS |
| Un déploiement et un retour arrière faits en recette | Non rempli : faits sur le poste, plusieurs fois |
| Une restauration complète faite, son temps noté | Rempli sur le poste (4,8 s pour 71 Mo) ; à refaire sur le VPS |
| Le rapport du test de charge écrit, avec la décision sur le temps réel | Rempli ; l'objectif de 500 duels simultanés n'est pas atteint sur le poste |
| La liste de contrôle du lancement remplie | Rempli : `docs/lancement.md` |
| Le compte rendu | Cette section |

Ce qui est testé : la vérification du téléphone et ses plafonds, les cinq attaques de la chasse à la triche, les proxys de confiance, la limite de débit, l'activation de la saison, la mesure de l'audience, la sauvegarde et sa purge, la page « État du système » et son bouton, le nombre de requêtes SQL des deux appels du duel ; l'écran du téléphone dans la PWA.

Ce qui est essayé à la main, sur le poste seulement : la construction des images, la pile de recette derrière Traefik, la bascule sans coupure, le retour arrière automatique (application cassée, PWA cassée) et manuel, la sauvegarde réelle et sa restauration, la charge jusqu'à 1 000 joueurs virtuels, la répétition du lancement.

Ce qui n'est testé nulle part : tout ce qui demande un serveur, un téléphone, un fournisseur de SMS, un stockage extérieur ou GitHub. Les sections de chaque groupe en donnent le détail.

Décisions prises seul pendant le lot, à confirmer ou à défaire :

- FrankenPHP en mode « worker » (Laravel Octane), un domaine par environnement réparti par chemin, Horizon sans adresse publique.
- Bascule conteneur par conteneur dans une seule pile, plutôt que deux piles « bleue » et « verte ».
- Copie des sauvegardes vers un stockage compatible S3 ; pas de restauration depuis l'administration.
- Le temps réel n'est pas branché pour le lancement.
- La date d'usage d'un jeton n'est plus écrite qu'au plus toutes les cinq minutes.

Questions ouvertes, qui sont à Gislain :

- Les sept points bloquants de `docs/lancement.md`, dont le contenu (12 questions sur 500, pas de valideur).
- Que faire si le VPS ne tient pas la charge : plafond de duels par heure, ou serveur plus fort.
- Les trois décisions de produit de la revue de sécurité : classements réservés aux numéros vérifiés, expiration des jetons, seuil des comptes complices.
- Deux écrans à ajouter au plan une fois les textes rédigés : règlement, données personnelles.

Reste à faire côté dépôt avant toute mise en service : fusionner les dix branches du lot 4 dans `main`.

## Définition de terminé

- `php artisan test`, Pint, `npm run build` et `npm run test:e2e` passent.
- Un duel complet a été joué en recette depuis un téléphone, et un numéro y a été vérifié par un vrai SMS.
- Un déploiement et un retour arrière ont été faits en recette.
- Une restauration complète a été faite, et son temps est noté.
- Le rapport du test de charge est écrit, avec la décision sur le temps réel.
- La liste de contrôle du lancement est remplie, avec ce qui n'a pas pu être vérifié.
- Le compte rendu liste ce qui est testé, ce qui ne l'est pas, les décisions prises seul et les questions ouvertes.
