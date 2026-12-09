# Plan du lot 3 : administration de base

Échéance : lundi 14 décembre 2026. Statut : validé par Gislain le 19 novembre 2026, avec les neuf recommandations et les valeurs proposées (voir « Décisions »). Écrit le 19 novembre 2026, à partir de `docs/contexte-projet.md`, de `demo/admin/index.html` (lignes 237 à 317), du schéma livré aux lots 1 et 2 et des prompts 4.1 à 4.7 de `docs/prompts.md`.

À la fin du lot 3, l'équipe fait vivre le jeu sans toucher à la base : le valideur publie et retire les questions, traite les signalements ; le commercial tient les saisons, les sponsors et les lots ; le support suspend un joueur et annule un duel suspect ; l'administrateur règle le jeu et suit le tableau de bord. Chaque action est au journal.

## Périmètre

Dans le lot, neuf modules Filament, chacun fidèle à la démo (colonnes, statuts, actions, libellés) :

| Groupe | Module | Statuts | Actions de la démo |
| --- | --- | --- | --- |
| Pilotage | Tableau de bord | | |
| Contenu | Questions | Brouillon, À valider, Publiée, Retirée | Soumettre, Valider, Rejeter, Retirer, Resoumettre |
| Contenu | Saisons | Brouillon, Programmée, Active, Terminée | Programmer, Activer, Clore |
| Contenu | Signalements | Ouvert, Traité | Retirer la question, Classer sans suite |
| Communauté | Joueurs | Actif, Suspendu | Suspendre, Réactiver |
| Communauté | Duels et anti-triche | Terminé, Suspect, Annulé | Annuler le duel, Classer normal |
| Revenus | Sponsors | Prospect, Signé, Payé | Marquer signé, Marquer payé |
| Revenus | Lots | À attribuer, Attribué, Remis | Attribuer au 1er, Marquer remis |
| Technique | Réglages (complété) | | Enregistrer |

Hors du lot (ne pas commencer) :

- Les dix-huit autres modules de la démo. En particulier Ligues, Traductions, Import en lot, Rapports sponsors, Notifications, Tournois, Coupons : lots 7 et 8. Commerçants, Parcours, Paiements : lots 5 et 6. Clés d'API, Points d'accès, Webhooks, Intégrations, Journal des appels : lot 7. État du système : lot 4.
- Vérification du téléphone, SMS, mesure PostHog, test de charge, sauvegardes : lot 4.
- Tout changement des écrans du jeu, sauf ce que la tâche I2 impose à `GET /me`.

## Constats à trancher

Chaque ligne porte une recommandation ; le reste du plan est écrit en la supposant acceptée.

| N° | Constat | Recommandation |
| --- | --- | --- |
| 1 | La démo laisse modifier le pseudo, la ville et le **niveau** d'un joueur. Changer un niveau à la main contredit « le serveur fait foi » et fausse un classement qui donne des lots. | Fiche du joueur en lecture seule. Seules actions : Suspendre, Réactiver, et marquer un compte de l'équipe. |
| 2 | Clore une saison « remet les niveaux à zéro », mais rien ne garde le classement final. Or les lots s'attribuent d'après lui, et un joueur voudra revoir sa saison. | Nouvelle table `season_standings` : à la clôture, on y fige le rang et le niveau de chaque joueur classé, puis on remet les niveaux à 1200. |
| 3 | « Attribuer au 1er » exige un téléphone vérifié, et la vérification du téléphone est au lot 4. Au lot 3, aucun joueur n'est donc éligible. | Écrire et tester la règle au lot 3, avec des joueurs de test vérifiés. L'attribution réelle attendra le lot 4. À défaut de joueur éligible, l'action le dit sans rien attribuer. |
| 4 | Le prompt 4.4 place les deux règles de détection de triche au lot 3 ; le plan du lot 1 et le contexte placent l'anti-triche au lot 4. | Tout faire au lot 3 : les deux règles sont courtes, et un module « Duels et anti-triche » sans alerte ne servirait à rien. Le lot 4 garde le SMS et le test de charge. |
| 5 | Le tableau de bord demande des « revenus par source », mais seuls les montants des sponsors existent avant le lot 5. | Une seule source au lot 3 : les sponsors au statut Payé. Les autres sources s'ajouteront avec les paiements. |
| 6 | Le tableau de bord est ouvert au valideur et au commercial, pas au support, alors que sa liste « À traiter » se calcule « par rôle » et que le support a des duels suspects à traiter. | Ouvrir le tableau de bord aux quatre rôles. Chacun n'y voit que les chiffres de ses modules. |
| 7 | La table `sponsors` n'a pas de logo. L'emplacement sponsor de l'accueil du jeu, écarté au lot 2, ne peut donc pas s'afficher. | Hors du lot 3 : le logo viendra avec les Rapports sponsors (lot 8). Le nom du sponsor principal de la saison suffit d'ici là. |
| 8 | « Suspendre un joueur le déconnecte ». Aujourd'hui un joueur suspendu est refusé à chaque requête, mais garde son jeton. | Révoquer ses jetons à la suspension. Réactivé, il se réinscrit : c'est un joueur invité, sans mot de passe. À confirmer, car il perd alors son compte. |
| 9 | Le mot de passe provisoire d'un membre de l'équipe n'a toujours ni changement forcé ni expiration (relecture du lot 1). Le lot 3 ouvre l'administration à plusieurs personnes. | Le traiter en tête du lot : changement obligatoire à la première connexion. |

## Droits par rôle

D'après `docs/contexte-projet.md`. Un test par case.

| Module | Administrateur | Valideur | Commercial | Support |
| --- | --- | --- | --- | --- |
| Tableau de bord | oui | oui | oui | oui (constat 6) |
| Questions | oui | oui | non | non |
| Signalements | oui | oui | non | oui |
| Saisons | oui | non | oui | non |
| Joueurs | oui | non | non | oui |
| Duels et anti-triche | oui | non | non | oui |
| Sponsors | oui | non | oui | non |
| Lots | oui | non | oui | non |
| Réglages | oui | non | non | non |

Règles propres :

- L'auteur d'une question ne peut pas la valider. Seuls le valideur et l'administrateur publient.
- Une question sans source ne peut pas être soumise.
- Activer et clore une saison : administrateur seulement (cela touche tous les joueurs).

## Migrations

| Table | Changement | Pourquoi |
| --- | --- | --- |
| `season_standings` (nouvelle) | `season_id`, `player_id`, `rank`, `elo`, `city` ; unique sur (`season_id`, `player_id`) | Classement figé à la clôture (constat 2) |
| `admin_users` | `password_changed_at` (nul) | Changement forcé du mot de passe provisoire (constat 9) |
| `question_reports` | `handled_at` (nul) | Date de traitement, pour le tableau de bord |
| `duel_questions`, `duel_answers` | index sur `question_id` et sur `player_id` | Relecture du lot 2 : signalements et recherche d'une partie enregistrée |

| `seasons` | index unique partiel : une seule saison active par pays (migration `…000006`, groupe D) | Garantie de la base, en plus du contrôle de l'administration |
| `seasons` | `closed_at` (nul) (migration `…000007`, relecture) | Savoir si les niveaux ont été remis à zéro depuis un duel |
| `settings` | trois réglages créés s'ils manquent (migration `…000007`, relecture) | Le moteur les lit à chaque clôture de duel : ils ne doivent pas dépendre du seeder |

Aucune table existante n'est recréée. Pas de logo de sponsor (constat 7).

## Tâches

Chaque tâche se termine par ses tests Pest : chaque rôle (accès ou refus), chaque changement de statut, chaque règle de validation, et une ligne au journal par action. Chaque module se clôt par la liste de ses écarts avec la démo.

### A. Socle du lot

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| A1 | Migrations ci-dessus | `migrate` réussit sur la base du lot 2 |
| A2 | Changement obligatoire du mot de passe provisoire | Un membre activé ne peut rien ouvrir avant d'avoir changé son mot de passe |
| A3 | Groupes de navigation de la démo ; un test générique de la matrice des droits | La matrice ci-dessus est vérifiée case par case |
| A4 | Modèles et trait `Auditable` sur `Question`, `Season`, `Sponsor`, `Reward` | Toute modification écrit au journal |

### B. Questions (prompt 4.2)

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| B1 | Liste : énoncé, thème, événement, difficulté, réussite, anglais, statut ; recherche et filtre par statut | Colonnes et libellés de la démo |
| B2 | Formulaire : énoncé, quatre réponses, bonne réponse, explication, thème, événement, difficulté, source, énoncé anglais | Une question créée est au statut Brouillon |
| B3 | Soumettre, Valider, Rejeter, Retirer, Resoumettre | Tests : sans source, pas de soumission ; l'auteur ne valide pas sa question ; le commercial et le support n'y accèdent pas |
| B4 | Taux de réussite et alerte « À retirer » au-dessus de 95 % ou en dessous de 10 % | Seuils lus dans les réglages ; aucun taux affiché sous un nombre minimal de parties |
| B5 | Une question publiée ne se modifie pas : il faut la retirer d'abord | Test : modification refusée |

### C. Signalements

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| C1 | Liste : date, question, motif, signalé par, statut | Les signalements d'une même question sont regroupés |
| C2 | Traiter : marque les signalements de la question comme traités, avec l'auteur et la date | Test : une question remise « À valider » par trois signalements se republie par le module Questions |

### D. Saisons (prompt 4.3)

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| D1 | Liste et formulaire de la démo | Test : deux saisons ne se chevauchent pas |
| D2 | Programmer, Activer | Test : une seule saison active à la fois |
| D3 | Clore : fige `season_standings`, remet les niveaux à 1200 | Tests : classement figé exact ; niveaux remis ; comptes de l'équipe absents ; classements du jeu vidés du cache |
| D4 | Confirmation explicite avant de clore, avec le nombre de joueurs touchés | L'action ne se lance pas d'un seul clic |

### E. Joueurs (prompt 4.4)

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| E1 | Liste : pseudo, ville, niveau, duels, téléphone vérifié, inscrit le, statut ; fiche en lecture seule | Aucun champ du joueur n'est modifiable (constat 1) |
| E2 | Suspendre, Réactiver | Tests : ses jetons sont révoqués ; il sort des classements ; ses parties ne sont plus servies |
| E3 | Marquer un compte de l'équipe | Même effet que la commande `players:staff` |

### F. Duels et anti-triche (prompt 4.4)

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| F1 | Règle « comptes en boucle » : plus de N duels entre les deux mêmes comptes en une heure | Test ; N lu dans les réglages |
| F2 | Règle « réponses trop rapides » : plusieurs réponses sous 400 ms dans un duel | Test ; seuils lus dans les réglages |
| F3 | Liste : date, joueur A, joueur B, mode, score, alerte, statut | Lecture seule, comme la démo |
| F4 | Annuler le duel : niveau et points de ville restitués, carte retirée | Test : les valeurs d'avant le duel sont retrouvées exactement |
| F5 | Classer normal | L'alerte disparaît de la liste « À traiter » |

### G. Sponsors et H. Lots (prompt 4.5)

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| G1 | Sponsors : liste, formulaire, Marquer signé, Marquer payé | Montant entier en FCFA ; formule Bronze, Argent ou Or |
| H1 | Lots : liste, formulaire, Marquer remis | Statuts de la démo |
| H2 | « Attribuer au 1er » | Tests : meilleur joueur actif au téléphone vérifié ; joueur non vérifié écarté ; un seul lot par numéro et par saison ; comptes de l'équipe exclus ; aucun joueur éligible, rien n'est attribué |

### I. Réglages et fonctionnalités (prompt 4.7)

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| I1 | Les treize réglages du moteur (`Settings::ENGINE_KEYS`) entrent dans la page Réglages | Test : aucun n'est remis à zéro à l'enregistrement |
| I2 | Fonctionnalités : désactivée, ses points d'accès répondent `503 endpoint_disabled` et elle disparaît de `GET /me` | Un test par interrupteur ; `openapi.yaml` et le test de contrat mis à jour |

### J. Tableau de bord (prompt 4.6)

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| J1 | Joueurs actifs sur 7 jours, duels de la veille, retour à J+7, duels par jour sur 14 jours | Chaque chiffre a sa requête testée ; aucun n'est écrit en dur |
| J2 | Liste « À traiter » par rôle : questions à valider, signalements ouverts, duels suspects, lots à attribuer | Chaque rôle ne voit que ses lignes |
| J3 | Revenus : sponsors payés de la saison (constat 5) | Requêtes lourdes en cache 5 minutes |

### K. Clôture

Relecture par un agent indépendant, corrections, compte rendu.

## Calendrier proposé

| Jour | Travail |
| --- | --- |
| Vendredi 20 novembre | Validation du plan et des neuf constats ; A |
| Samedi 21 au lundi 23 | B, C |
| Mardi 24 et mercredi 25 | D |
| Jeudi 26 et vendredi 27 | E, F |
| Samedi 28 et dimanche 29 | G, H |
| Lundi 30 novembre | I |
| Mardi 1er et mercredi 2 décembre | J |
| Jeudi 3 et vendredi 4 | K |

Cela laisse dix jours avant l'échéance du 14 décembre. Ligne de coupe, reprise du contexte : si le lot a plus de trois jours de retard au 10 décembre, Sponsors et Lots se gèrent dans un tableur jusqu'en janvier.

## Risques

| Risque | Parade |
| --- | --- |
| Clore une saison touche tous les joueurs et ne se défait pas | Confirmation explicite, réservée à l'administrateur ; classement figé avant la remise à zéro ; essai sur une copie de la base avant le 17 janvier |
| Annuler un duel : restituer exactement niveau, points de ville et carte | Les valeurs sont stockées sur le duel depuis le lot 2 ; un test compare l'état avant et après |
| Révoquer les jetons d'un joueur invité lui fait perdre son compte | Constat 8, à confirmer ; à défaut, garder le jeton et s'en tenir au refus déjà en place |
| Filament 5 : écarts avec la démo (regroupement, actions en masse) | Liste des écarts à la fin de chaque module, plutôt qu'un contournement coûteux |
| Le tableau de bord ralentit sur une grosse base | Cache de 5 minutes ; à mesurer au test de charge du lot 4 |
| Les modules arrivent avant le contenu : 12 questions seulement | Le module Questions est le premier livré ; il sert aussitôt à valider les questions importées |

## Questions pour Gislain avant de coder

1. **Les neuf constats** : accord sur chaque recommandation ?
2. **Suspension d'un joueur** (constat 8) : révoquer ses jetons, au prix de son compte s'il est réactivé, ou seulement le bloquer ?
3. **Seuils de l'anti-triche** : combien de duels entre deux mêmes comptes en une heure, et combien de réponses sous 400 ms dans un duel, déclenchent une alerte ? Je propose 5 et 3 pour commencer.
4. **Taux de réussite** : sous combien de parties une question n'affiche-t-elle pas encore son taux ? Je propose 30.
5. **Qui valide ?** L'identité du valideur culturel est toujours une question ouverte du projet ; le module Questions suppose qu'un second compte que le vôtre existe.

## Décisions (19 novembre 2026)

Gislain a validé le plan sans remarque. Sont donc retenus :

- Les neuf recommandations du tableau des constats.
- Suspension : les jetons du joueur sont révoqués (constat 8).
- Anti-triche : alerte à partir de 5 duels entre deux mêmes comptes en une heure, et de 3 réponses sous 400 ms dans un duel. Les deux seuils restent des réglages.
- Taux de réussite : affiché à partir de 30 parties.
- Valideur culturel : toujours à désigner ; un second compte est nécessaire pour publier.

## Avancement

### Groupe A, socle du lot (19 novembre 2026, branche `lot-3/socle`)

Fait :

- A1 : migration `2026_11_19_000005_add_admin_base_columns` (table `season_standings`, `admin_users.password_changed_at`, `question_reports.handled_at`, deux index).
- A2 : un membre au mot de passe provisoire est renvoyé vers son profil tant qu'il ne l'a pas changé lui-même (`EnsurePasswordChanged`). Restent ouverts le profil, l'activation du second facteur et la déconnexion.
- A3 : les cinq groupes de navigation de la démo, dans l'ordre ; la matrice des droits est portée par `AdminRole::allows()`, que les politiques des modules suivants appelleront.
- A4 : `Question`, `QuestionTranslation`, `Season`, `Sponsor` et `Reward` écrivent au journal ; modèles `Sponsor` et `Reward` créés.

Testé : 59 tests dans `Lot3FoundationTest` (dont les 36 cases de la matrice). Suite complète : 485 tests, 484 verts au premier passage ; l'échec venait du test lui-même, corrigé et repassé seul. Pint passe.

Décidé seul :

- Les comptes déjà en base à la migration sont réputés avoir choisi leur mot de passe : seuls les comptes activés ensuite sont forcés.
- `QuestionTranslation` est tracée aussi, bien qu'absente de la tâche A4 : modifier un énoncé est une action d'administration.
- L'import et la suspension par signalements gardent leur ligne unique au journal (pas de ligne « question créée » ou « modifiée » en double).

Non vérifié, à savoir :

- La garde du mot de passe s'applique aux pages, pas aux appels Livewire d'une page déjà ouverte. Un membre renvoyé vers son profil n'a aucune page ouverte, mais ce n'est pas testé de bout en bout dans un navigateur.
- La matrice est testée sur `AdminRole::allows()` ; l'accès réel par rôle à chaque module se testera sur ses pages, groupe par groupe.
- La suite complète n'a pas été relancée après la correction du dernier test.

### Groupe B, Questions (19 novembre 2026, branche `lot-3/socle`)

Fait :

- B1 : liste aux colonnes de la démo (Énoncé, Thème, Événement, Diff., Réussite, Anglais, Statut), recherche dans l'énoncé, filtre par statut.
- B2 : formulaire de création et de modification, anglais compris ; une question créée est au statut Brouillon, au nom du membre connecté.
- B3 : Soumettre, Valider, Rejeter, Retirer, Resoumettre (`QuestionWorkflow`, droits dans `QuestionPolicy`). Sans source, ni soumission ni publication ; l'auteur ne valide pas sa question.
- B4 : taux de réussite et alerte « À retirer », seuils lus dans les réglages ; nouveau réglage `quality.min_plays` (30), ajouté à la page Réglages.
- B5 : une question publiée ne se modifie pas, il faut la retirer d'abord.

Testé : 44 tests dans `QuestionAdminTest`, tous verts (droits par rôle, saisies invalides, chaque changement de statut, actions proposées par statut, taux et alerte, journal). Pint passe.

Écarts avec la démo :

- Quatre champs « Réponse 1 » à « Réponse 4 » au lieu d'un champ à points-virgules : une réponse peut contenir un point-virgule.
- L'anglais demande son énoncé, ses quatre réponses et son explication, pas le seul énoncé : la table `question_translations` exige les réponses.
- Valider et Retirer demandent une confirmation, car ils changent le tirage des duels.
- La liste des événements de la démo entre dans `config/duel.php` (`events`) ; un code inconnu venu d'un import s'affiche tel quel.

Non vérifié, à savoir :

- Un membre pouvait modifier la question « À valider » d'un autre, puis la valider. Tranché à la relecture : une question « À valider » que l'on modifie repart en Brouillon (groupe K).
- Le réglage `quality.min_plays` n'existe sur une base déjà installée qu'après `php artisan db:seed`.
- Rien n'a été regardé dans un navigateur.

### Groupe C, Signalements (19 novembre 2026, branche `lot-3/socle`)

Fait :

- C1 : liste aux colonnes de la démo (Date, Question, Motif, Signalé par, Statut), une ligne par question signalée, filtre par statut, recherche dans l'énoncé.
- C2 : les deux actions de la démo, « Retirer la question » et « Classer sans suite » (`QuestionReports::handle`). Elles traitent d'un coup tous les signalements ouverts de la question, avec l'auteur et la date, et écrivent une ligne au journal.

Correction du plan : le tableau du périmètre annonçait une action « Traiter ». La démo en donne deux ; c'est elle qui fait foi.

Testé : 13 tests dans `ReportAdminTest`. Suite complète relancée après les groupes A, B et C : 542 tests verts, aucun échec (495 s). Pint passe.

Décidé seul :

- Le support classe sans suite, mais ne retire pas une question : retirer est une décision de contenu, réservée au valideur et à l'administrateur.
- Une question déjà traitée puis signalée à nouveau repasse « Ouvert » ; sa ligne ne montre alors que les nouveaux signalements.
- Classer sans suite ne republie pas une question suspendue par le seuil : elle reste « À valider » et se republie dans le module Questions.

Non vérifié, à savoir :

- Rien n'a été regardé dans un navigateur.
- Avec beaucoup de signalements, la ligne charge tous ceux de la question pour afficher motifs et nombre : à revoir si une question en reçoit des centaines.

### Groupe D, Saisons (19 novembre 2026, branche `lot-3/socle`)

Fait :

- D1 : liste aux colonnes de la démo (Saison, Début, Fin, Événement, Sponsor principal, Statut) et formulaire ; une saison naît au statut Brouillon ; deux saisons ne se chevauchent pas.
- D2 : Programmer et Activer (`Seasons`). Une seule saison active : l'administration le vérifie, et un index unique partiel de la base le garantit (migration `…000006`).
- D3 : Clore fige le classement dans `season_standings`, dans l'ordre du classement du jeu, puis remet tous les niveaux à 1200 et vide les classements en cache. Les comptes de l'équipe et les joueurs suspendus ne sont pas classés.
- D4 : avant de clore, la fenêtre annonce le nombre de joueurs touchés et fait retaper le nom de la saison.

Droits : module ouvert au commercial et à l'administrateur ; Activer et Clore à l'administrateur seul. Une saison terminée ne se modifie plus. Aucune saison ne se supprime.

Testé : 26 tests dans `SeasonAdminTest`, tous verts (droits, saisies invalides, six cas de dates, actions par statut, classement figé ligne par ligne, cache du classement, journal). Pint passe.

Écarts avec la démo :

- L'événement d'appui se choisit dans la liste de `config/duel.php`, au lieu d'un texte libre : c'est son code qui relie la saison à ses questions. Les précisions de la démo (« Ouidah », « date à confirmer ») n'ont donc pas de champ.
- Le sponsor principal se choisit parmi les sponsors enregistrés, au lieu d'un texte libre.
- Programmer, Activer et Clore demandent une confirmation.

Non vérifié, à savoir :

- La saison ne passe pas seule à « Active » à sa date de début : quelqu'un doit cliquer sur Activer le 28 décembre. Ce point, relevé à la relecture du lot 2, n'est pas dans le plan validé ; à décider.
- Clore pendant que des duels sont en cours : un duel qui se termine juste après applique son gain de niveau au niveau remis à 1200. Non testé.
- La clôture n'a été essayée qu'avec six joueurs ; l'essai sur une copie de la base reste à faire avant le 17 janvier (voir « Risques »).
- Rien n'a été regardé dans un navigateur.

Suite complète relancée après le groupe D : 568 tests verts, aucun échec.

### Groupe E, Joueurs (19 novembre 2026, branche `lot-3/socle`)

Fait :

- E1 : liste aux colonnes de la démo (Pseudo, Ville, Niveau, Duels, Tél. vérifié, Inscrit le, Statut), recherche par pseudo ou ville, filtre par statut, fiche en lecture seule.
- E2 : Suspendre et Réactiver (`Players`). Suspendre révoque les jetons du joueur, le sort des classements (cache vidé aussitôt) et écrit au journal.
- E3 : marquer ou démarquer un compte de l'équipe ; la commande `players:staff` passe désormais par le même service.

Testé : 14 tests dans `PlayerAdminTest`, tous verts, et `GameFoundationTest` (commande `players:staff`) repassé. « Ses parties ne sont plus servies » était déjà testé au lot 2 (`DuelMatchTest`). Pint passe.

Décidé seul :

- La marque d'équipe est réservée à l'administrateur : elle écarte des classements et des lots, ce n'est pas un geste de support.
- La colonne Duels compte les duels finis que le joueur a lancés et les duels directs où il était l'adversaire. Le défi du jour n'y entre pas, ni les fois où sa partie enregistrée a été rejouée par un autre.

Écart avec la démo : la fiche ne se modifie pas (constat 1, validé).

Non vérifié, à savoir :

- Réactiver ne rend pas son compte au joueur : ses jetons sont révoqués et il n'a pas de mot de passe (constat 8, validé). Tant que la vérification du téléphone n'existe pas (lot 4), « Réactiver » ne sert qu'à remettre ses parties et son rang en circulation. À revoir au lot 4, qui pourrait rendre le compte par le téléphone.
- Suspendre un joueur au milieu d'un duel en direct : son adversaire attend l'abandon (120 s). Non testé ici.
- Rien n'a été regardé dans un navigateur.

Suite complète relancée après le groupe E : 582 tests verts, aucun échec.

### Groupe F, Duels et anti-triche (19 novembre 2026, branche `lot-3/socle`)

Fait :

- F1 : règle « comptes en boucle ». Alerte quand les deux mêmes comptes finissent, dans un sens ou dans l'autre, au moins `anticheat.pair_per_hour` duels classés en une heure (5).
- F2 : règle « réponses trop rapides ». Alerte quand un joueur présent répond au moins `anticheat.fast_answers` fois (3) sous `duel.min_ms` (400 ms) dans un duel.
- Le moteur inspecte chaque duel à sa clôture (`AntiCheat::inspect`, appelé par `DuelEngine`) et écrit les alertes dans `cheat_flags`. Une alerte ne bloque rien et ne punit personne.
- F3 : liste aux colonnes de la démo (Date, Joueur A, Joueur B, Mode, Score, Alerte, Statut), en lecture seule, duels clos seulement, filtre par statut.
- F4 : « Annuler le duel » rend les niveaux et les points de ville, retire la carte gagnée, clôt les alertes, écrit au journal.
- F5 : « Classer normal » clôt les alertes sans rien changer d'autre.

Les deux seuils sont des réglages, ajoutés à la page Réglages.

Testé : 22 tests dans `DuelAdminTest`, tous verts. Le test principal fait clore un duel par le moteur, vérifie l'alerte, annule, et compare l'état d'après à l'état d'avant (niveaux, villes, cartes) : identiques. Pint passe.

Décidé seul :

- Un défi par lien ne compte pas dans les comptes en boucle : il ne rapporte rien (décision du lot 2).
- Un temps écoulé n'est pas une réponse rapide.
- Si une saison a été close depuis le duel, l'annulation ne touche pas aux niveaux, déjà remis à 1200 ; elle rend quand même les points de ville de la saison close.
- La liste ne montre pas les duels en cours.

Non vérifié, à savoir :

- Les points de ville sont rendus à la ville actuelle du joueur : la ville créditée n'est pas notée sur le duel. Si le joueur a changé de ville depuis, la mauvaise ville est débitée. À corriger en notant la ville sur le duel si le cas se présente.
- Annuler un défi du jour ne défait pas la série du joueur.
- Annuler un duel ne touche pas aux duels différés que d'autres ont déjà joués contre sa partie enregistrée.
- Les seuils (5 et 3) sont des valeurs de départ, jamais confrontées à de vraies parties : à ajuster après le lancement.
- Sur une base déjà installée, les deux nouveaux réglages n'existent qu'après `php artisan db:seed` ; sans eux, la clôture d'un duel échoue.
- Rien n'a été regardé dans un navigateur.

### Groupe G, Sponsors (19 novembre 2026, branche `lot-3/socle`)

Fait :

- G1 : liste aux colonnes de la démo (Sponsor, Secteur, Formule, Montant, Saison, Statut), formulaire, filtre par statut, « Marquer signé » et « Marquer payé ». Un sponsor naît au statut Prospect ; le montant est un entier en FCFA ; la formule est Bronze, Argent ou Or.

Droits : commercial et administrateur. Aucun sponsor ne se supprime. Chaque changement passe au journal.

Testé : 19 tests dans `SponsorAdminTest`, tous verts (droits, sept saisies invalides, statuts, actions par statut, journal). Pint passe.

Écarts avec la démo :

- La saison se choisit dans les saisons enregistrées, au lieu d'un texte libre.
- Marquer signé et Marquer payé demandent une confirmation.

Non vérifié, à savoir :

- « Marquer payé » constate un virement reçu ; rien ne le rapproche d'un relevé. Le montant reste modifiable après paiement, la modification est tracée.
- Un sponsor porte une saison (`sponsors.season_id`) et une saison porte un sponsor principal (`seasons.sponsor_id`) : les deux liens sont indépendants, rien ne les accorde.
- Rien n'a été regardé dans un navigateur.

Suite complète relancée après les groupes F et G : 623 tests verts, aucun échec. (Un passage précédent avait échoué parce que des fichiers du groupe G ont été écrits pendant qu'il tournait ; il a été refait sans toucher au code.)

### Groupe H, Lots (19 novembre 2026, branche `lot-3/socle`)

Fait :

- H1 : liste aux colonnes de la démo (Lot, Saison, Offert par, Condition, Gagnant, Statut), formulaire, filtre par statut, « Marquer remis ». Un lot naît au statut « À attribuer » ; sans sponsor, il est « offert par Duel Bénin », comme dans la démo.
- H2 : « Attribuer au 1er » (`Rewards::assignToFirst`). Le lot va au joueur actif le mieux classé dont le téléphone est vérifié, qui n'est pas un compte de l'équipe et dont le numéro n'a encore gagné aucun lot de la saison. Aucun joueur éligible : l'action le dit et n'attribue rien.

Droits : commercial et administrateur. Un lot attribué ne se modifie plus. Aucun lot ne se supprime.

Testé : 20 tests dans `RewardAdminTest`, tous verts. Sont écartés, un par un : joueur sans téléphone, téléphone non vérifié, suspendu, compte de l'équipe, compte supprimé, second compte sur un numéro déjà gagnant. Pint passe.

Décidé seul :

- Saison close : le classement suivi est celui figé dans `season_standings`, puisque les niveaux ont été remis à 1200. (À l'origine, une saison encore ouverte suivait le classement en cours ; la relecture a retiré ce cas : voir le groupe K.)
- « Un lot par numéro » se compare sur le numéro, pas sur le compte : deux comptes au même téléphone ne gagnent pas deux lots dans la saison.

Écarts avec la démo : la saison et le sponsor se choisissent dans des listes au lieu de textes libres ; les deux actions demandent une confirmation.

Non vérifié, à savoir :

- Aucun joueur réel n'a de téléphone vérifié avant le lot 4 (constat 3) : jusque-là, « Attribuer au 1er » répondra « Aucun joueur actif au téléphone vérifié ».
- La seule action d'attribution est « au 1er ». Les conditions de la démo comme « 2e au 5e », « Tournoi du samedi » ou « Défi du jour » ne sont qu'un texte : rien ne les applique. Attribuer quatre lots « 2e au 5e » demande aujourd'hui d'attribuer d'abord le lot du premier, puis de cliquer quatre fois.
- Les numéros se comparent tels qu'ils sont enregistrés : deux écritures d'un même numéro (avec ou sans indicatif) passeraient pour deux numéros. À régler avec la vérification du téléphone, au lot 4.
- Rien n'a été regardé dans un navigateur.

Suite complète relancée après le groupe H : 643 tests verts, aucun échec.

### Groupe I, Réglages et fonctionnalités (19 novembre 2026, branche `lot-3/socle`)

Fait :

- I1 : les treize réglages du moteur (`Settings::ENGINE_KEYS`) entrent dans la page Réglages, dans un bloc « Moteur du duel » placé après ceux de la démo. La répartition faciles, moyennes, difficiles doit faire le total des questions par duel ; le diviseur des points de ville ne peut pas valoir zéro.
- I2 : une fonctionnalité coupée dans les réglages ferme ses points d'accès (`503`, code `endpoint_disabled`, middleware `feature:<nom>`) et disparaît de `GET /me`, qui renvoie désormais `features`, la liste des fonctionnalités actives. `openapi.yaml` est à jour, ainsi que le type et les réponses simulées de la PWA.

Testé : 20 tests dans `FeaturesAndSettingsTest` (et non 25, chiffre écrit sans compter et corrigé à la relecture), tous verts : enregistrer sans rien changer ne modifie aucun réglage et n'écrit rien au journal ; un test par interrupteur, dans les deux sens. `SettingsTest` et `ApiBaseTest` repassés. Côté PWA : `npm run build` réussi, 17 tests Playwright verts. Pint passe.

Constat : les quatre fonctionnalités (parcours payants, achats, tournois, robot WhatsApp) n'ont aucun point d'accès dans le MVP ; ils arrivent aux lots 5 à 8. Le mécanisme est donc testé sur des routes d'essai posées par les tests. Les vraies routes s'y brancheront par `->middleware('feature:trails')`.

Décidé seul :

- Une fonctionnalité inconnue ou absente des réglages est fermée : rien ne s'ouvre par oubli.
- En maintenance, le code reste `maintenance` : il passe avant `endpoint_disabled`.
- La PWA reçoit `features` mais n'en fait rien encore : aucun écran du MVP n'en dépend.

Écart avec la démo : un sixième bloc, « Moteur du duel », que la démo ne montre pas.

Non vérifié, à savoir :

- Le test de contrat (`ContractTest`) ne tourne que dans la suite complète : son résultat sur le nouveau champ `features` est celui de la suite complète ci-dessous.
- Rien n'a été regardé dans un navigateur.

Suite complète relancée après le groupe I : 661 tests verts et 2 échecs, dans deux tests existants (`PlayerApiTest`, `ProfileUpdateTest`) qui vérifiaient la forme exacte de `GET /me` sans le nouveau champ `features`. Les deux tests ont été mis à jour ; le test de contrat passait.

### Groupe J, Tableau de bord (19 novembre 2026, branche `lot-3/socle`)

Fait :

- J1 : quatre chiffres d'activité (joueurs actifs sur 7 jours, duels hier, retour à J+7, défis par lien relevés sur 7 jours) et le graphique des duels par jour sur 14 jours. Les jours se comptent à l'heure de Cotonou. Ces chiffres sont gardés cinq minutes en cache.
- J2 : liste « À traiter », un compteur par module que le rôle peut ouvrir, avec le lien vers le module : questions à valider, signalements ouverts, duels suspects, lots à attribuer, sponsors signés non payés. Sans cache : un compteur baisse dès que la ligne est traitée.
- J3 : « Revenus de la saison », somme des sponsors payés de la saison en cours, pour les rôles qui ouvrent le module Sponsors.
- Le tableau de bord est rangé dans « Pilotage » et ouvert aux quatre rôles (constat 6).

Aucun chiffre n'est écrit en dur : tout vient de `App\Services\Dashboard`.

Testé : 22 tests dans `DashboardTest` (et non 24, même erreur), tous verts : base vide, chaque chiffre sur des données construites, bornes de jour à l'heure de Cotonou, cache de cinq minutes, compteurs par rôle, revenus. Pint passe.

Définitions retenues, décidées seul :

- Joueur actif : il a reçu au moins une question dans les sept derniers jours.
- Duels : duels finis, hors défi du jour.
- Retour à J+7 : parmi les joueurs inscrits sept jours avant hier (hors comptes de l'équipe), la part de ceux qui ont joué hier. Sans inscrit ce jour-là, le chiffre affiche « — ».
- Duels par jour : les quatorze derniers jours complets, jusqu'à hier.
- Les chiffres d'activité sont montrés à tous les rôles ; seuls « À traiter » et les revenus dépendent du rôle.

Écarts avec la démo :

- « Défis envoyés par WhatsApp » ne se mesure pas : le partage se fait dans le téléphone du joueur, le serveur n'en voit rien. Le quatrième chiffre compte à la place les défis par lien effectivement relevés.
- Les revenus n'ont qu'une ligne, les sponsors (constat 5) ; pas de barres comparant quatre sources.
- « À traiter » ne compte ni les paiements en attente, ni les intégrations en erreur, ni les questions à traduire : ces modules sont des lots 5 à 8.
- La présentation est celle des widgets de Filament (cartes de chiffres, graphique en barres), pas la mise en page de la démo.

Non vérifié, à savoir :

- Aucun rendu n'a été regardé dans un navigateur : le graphique, en particulier, n'est testé que sur ses données et son titre.
- Le coût des requêtes d'activité sur une grosse base : à mesurer au test de charge du lot 4 (`duel_answers.served_at` n'est pas indexé).

Suite complète relancée après le groupe J : 685 tests verts, aucun échec.

### Groupe K, relecture et corrections (19 novembre 2026, branche `lot-3/socle`)

Deux relecteurs indépendants ont lu tout le lot, sans rien modifier ni lancer : l'un sur les droits, la sécurité et les règles métier, l'autre sur la fidélité à la démo, le respect du plan et la qualité des tests. Verdict commun : aucun constat bloquant. Aucun chemin où un rôle fait ou voit ce que la matrice lui interdit ; une action masquée ne peut pas être appelée (vérifié dans le code de Filament 5.11).

Constats majeurs, tous corrigés avec l'accord de Gislain :

| N° | Constat | Correction |
| --- | --- | --- |
| 1 | La détection de triche tournait dans la transaction de la dernière réponse : un réglage manquant faisait échouer la clôture de chaque duel classé. | La détection tourne dans son propre point de sauvegarde ; une erreur est notée, le duel se clôt. Les trois réglages du lot sont créés par la migration `…000007`. |
| 2 | « Attribuer au 1er » marchait sur une saison non close ; juste après une clôture, le lot partait au compte le plus ancien. | Un lot ne s'attribue que sur une saison close, d'après le classement figé. « Retirer l'attribution » est ajouté, réservé à l'administrateur et tracé. |
| 3 | Un duel annulé après la clôture ne corrigeait pas le classement figé. | La clôture est refusée tant qu'un duel suspect attend une décision. |
| 4 | Un membre pouvait réécrire la question « À valider » d'un autre, puis la publier lui-même. | Toute modification d'une question « À valider » la renvoie en Brouillon. |
| 5 | Les changements de statut ne revérifiaient pas le statut de départ. | Chaque étape (questions, saisons, sponsors, lots) relit le statut sous verrou et refuse en clair ; un test par transition interdite. |
| 6 | La liste des écarts avec la démo était incomplète. | Complétée ci-dessous ; « Pas encore jouée », le filtre des saisons et l'ordre des modules dans le menu sont corrigés. |
| 7 | Deux nombres de tests étaient faux dans ce plan (groupes I et J). | Corrigés : 20 et 22. |

Corrections mineures faites dans la foulée :

- Le nouveau mot de passe doit différer de l'actuel : le mot de passe provisoire ne se « change » plus pour lui-même.
- Le contact d'un sponsor n'est plus écrit en clair au journal.
- Deux lots de la même saison s'attribuent l'un après l'autre (verrou sur la saison).
- L'attribution d'un lot écrit une ligne propre au journal, avec le rang et le niveau du gagnant au classement figé.
- L'annulation d'un duel ne note des points de ville « rendus » que si une ville a été débitée.
- « Saison close depuis le duel » se lit dans `seasons.closed_at`, plus dans une date de modification.
- Une alerte anti-triche écrit une ligne au journal, au nom du système, comme dans la démo.
- Modifier une saison active est réservé à l'administrateur, comme l'activer ou la clore.
- L'autorisation stricte de Filament est activée : un droit oublié lève une erreur au lieu d'être accordé.
- Les statuts d'un sponsor passent par un service (`Sponsors`) ; « FCFA » et le tiret des valeurs absentes viennent de `lang/`.
- Le widget de compte de Filament quitte le tableau de bord.

Écarts avec la démo, liste complétée :

- Aucune suppression sur Questions, Saisons, Sponsors et Lots, là où la démo affiche « Supprimer » : une question se retire, une saison se clôt, rien ne disparaît du journal.
- Confirmations ajoutées sur Suspendre, Réactiver, Annuler le duel, Classer normal et Retirer la question (en plus de celles déjà notées).
- Les colonnes « Anglais » et « Tél. vérifié » montrent une icône, pas « Oui » ou « Non ».
- La colonne « Réussite » est un texte, sans barre ; sous le nombre minimal de parties elle montre un tiret.
- Joueurs : action « Marquer compte de l'équipe », mention sous le pseudo, et deux champs de plus dans la fiche (série, identifiant).
- Réglages : trois champs ajoutés au bloc « Qualité et anti-triche » (nombre minimal de parties, deux seuils d'alerte), en plus du sixième bloc.
- Lots : « Attribuer au 1er » ne marche que sur une saison close ; action « Retirer l'attribution ».
- Couleurs des statuts : ce sont celles de Filament, pas la palette de la démo.
- Icônes : celles de Filament, pas la planche `design/icones.svg` ; aucun module n'a l'icône de la démo dans le menu.

Laissé en l'état, à savoir :

- Seuls les duels à partir du cinquième d'une boucle portent une alerte, donc sont annulables.
- La clôture d'une saison classe et remet à zéro tous les joueurs, sans distinguer les pays (Bénin seul au lancement).
- À égalité de niveau, le compte le plus ancien passe devant : à écrire dans le règlement des lots.
- La garde du mot de passe provisoire ne s'applique pas aux appels Livewire d'une page déjà ouverte ; les relecteurs confirment qu'il n'y a pas de contournement pratique.
- Le test de la matrice des droits compare `AdminRole::allows()` à sa propre copie ; la preuve réelle est le test d'accès par rôle de chaque module.
- La requête des duels joués reste dans `PlayerResource`, et quatre droits restent hors des politiques (accès aux modules Signalements, Duels, Réglages, et au widget des revenus), avec leur raison en commentaire.
- « Joueurs actifs » compte aussi les comptes de l'équipe.
- Le montant d'un sponsor n'est affiché qu'en FCFA, sans lire sa colonne de devise.

Suite complète après les corrections : 722 tests, 721 verts et 1 échec. L'échec était un test du lot 2 (`GameFoundationTest`) qui supposait la table des réglages vide au départ ; la migration `…000007` y crée désormais trois réglages. Le test a été adapté et repasse avec son fichier (14 tests). La suite complète n'a pas été relancée après ce dernier changement, qui ne touche qu'une assertion de test. Pint passe ; côté PWA, `npm run build` et les 17 tests Playwright sont passés au groupe I et la PWA n'a pas changé depuis.

Vu dans un navigateur, après la fusion (compte de test administrateur, base jetable `duel_benin_e2e` avec des données de démonstration) :

- La connexion avec le second facteur, le tableau de bord (quatre chiffres, « À traiter », revenus, graphique sur 14 jours), Questions, Saisons, Signalements, Joueurs, Duels et anti-triche, Sponsors, Lots, Journal, Réglages, Équipe et rôles. Aucune erreur dans la console du navigateur.
- Le formulaire d'une question, avec son bloc « Anglais (facultatif) ».
- La fenêtre de clôture d'une saison : elle annonce le nombre de joueurs, demande le nom de la saison, puis refuse en clair tant que des duels suspects attendent (« 2 duels suspects attendent une décision… »).
- Trois défauts que les tests ne voyaient pas, corrigés : les titres « Duels Et Anti-triche » et « Équipe Et Rôles » (une majuscule à chaque mot) ; dans Joueurs, des libellés d'action coupés qui faisaient défiler le tableau de côté ; « Réglages » placé avant « Équipe et rôles » dans le menu, à l'inverse de la démo.

Toujours non vérifié :

- Seul le rôle administrateur a été regardé dans un navigateur : le menu réduit du valideur, du commercial et du support n'est connu que par les tests. Les autres fenêtres (attribuer un lot, annuler un duel, suspendre un joueur) n'ont pas été ouvertes à l'écran, ni l'affichage sur téléphone.
- Le comportement sous concurrence (clôture pendant des duels, clics simultanés) repose sur les verrous lus dans le code, sans essai.
- La migration sur une vraie base du lot 2.

## Définition de terminé

- `php artisan test`, Pint, `npm run build` et `npm run test:e2e` passent.
- La matrice des droits est vérifiée case par case par les tests.
- Chaque action d'administration du lot écrit au journal.
- Chaque module a sa liste d'écarts avec `demo/admin/index.html`.
- Aucun chiffre du tableau de bord n'est écrit en dur.
- Le compte rendu liste ce qui est testé, ce qui ne l'est pas, les décisions prises seul et les questions ouvertes.

## Revue des écrans du 8 décembre 2026 : écarts de l'administration

Revue point par point des 27 modules contre `demo/admin/index.html`. Ce qui était un défaut est corrigé (branche `revue/ecrans-defauts`). Ce qui suit reste volontairement différent de la démo.

**Corrigé**
- Menu : rangs distincts, dans l'ordre exact de `GROUPS`. Le lot 8 avait placé Import en lot, Tournois, Commerçants et Coupons ailleurs « pour ne pas renuméroter » ; c'est rattrapé.
- Couleurs des statuts : la correspondance de `ST` est tenue (ok vert, warn jaune, bad rouge, info bleu, idle gris).
- Tableau de bord : les trois compteurs « À traiter » manquants, et les revenus en total plus quatre sources (sponsors, parcours, commerçants, achats dans le jeu).
- Libellés et formats : mode « Tournoi », titre « Journal des appels », détail du Journal en français, séparateurs de milliers, listes vides « Aucune ligne ne correspond. », moyen de paiement en clair, devise lue.
- Comportements : coupon expiré sans action et bascule relue sous verrou, gagnant d'un compte supprimé affiché, recherche des Parcours, recherche du Journal sur le libellé et l'auteur, « Dernier usage » remis à zéro par Régénérer, message d'échec de la copie du bilan, ordre des champs de Saisons et de Questions.
- Langue par défaut du serveur : `fr` (il n'y a pas de `lang/en/admin.php`).

**Écarts gardés, propres à Filament ou voulus**
- Filtres : un filtre déroulant par statut, sans les pastilles « Statut · N », et une recherche sur une ou deux colonnes au lieu de toute la ligne.
- Descriptions allongées d'une phrase : Import en lot (l'auteur ne valide pas ses questions), Tournois (ouverture et clôture automatiques), Notifications (seulement les joueurs qui ont donné leur accord). Elles disent une règle du jeu.
- Tournois : champ Saison obligatoire, pour rattacher le classement.
- Ligues : « Clore la saison » mène au module Saisons, seul à clore ; « Part du premier » en pourcentage, sans barre ; colonne « Joueurs ».
- Parcours : pas de suppression (un parcours vendu reste lisible) ; champs Résumé, Thème, Icône et bloc anglais en plus. Le module reste visible alors que les ventes ouvrent en février : il sert à préparer les parcours avant.
- Intégrations : pas de bascule test/production ni de ligne WhatsApp Business (la bascule se fait par les clés du serveur) ; mode vide pour la mesure d'audience et le stockage, qui n'en ont pas ; état « Jamais testé » ; ni Modifier, ni filtre, ni recherche ; résultat du dernier test gardé en cache, pas en table.
- État du système : états « En panne » et « Inactif » en plus d'« Opérationnel » et « Dégradé ».
- Équipe et rôles : pas de « Supprimer », un membre se suspend pour garder la trace de ses actions ; on ne se suspend pas soi-même.
- Réglages : le bloc Qualité intercale trois réglages du moteur entre ceux de la démo.
- Journal : une ligne de détail sous l'action, et une recherche que la démo n'a pas.

**Tranché le 9 décembre 2026**
- Traduction anglaise d'une question publiée : servie dès sa saisie, sans seconde relecture. Seuls le valideur culturel et l'administrateur ont le module Traductions, et la saisie est signée (`reviewed_by`) : l'accord du valideur exigé par la règle 4 est déjà là. Une relecture à deux (statut « à relire » sur `question_translations`) se décidera avant de livrer l'anglais, pas avant.
- Lot attribué dont le gagnant a supprimé son compte : il ne peut plus être marqué remis (le numéro est effacé, le lot ne peut plus lui parvenir). « Marquer remis » disparaît et `Rewards::deliver` refuse ; l'administrateur retire l'attribution, et « Attribuer au 1er » donne le lot au suivant du classement figé.
