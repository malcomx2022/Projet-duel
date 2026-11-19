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
| Contenu | Signalements | Ouvert, Traité | Traiter |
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

- Un membre peut modifier la question « À valider » d'un autre, puis la valider : l'auteur d'origine reste l'auteur. À trancher à la relecture.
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

- Saison close : le classement suivi est celui figé dans `season_standings`, puisque les niveaux ont été remis à 1200. Saison encore ouverte : le classement en cours, et la fenêtre de confirmation prévient qu'il peut encore changer.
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

Testé : 25 tests dans `FeaturesAndSettingsTest`, tous verts : enregistrer sans rien changer ne modifie aucun réglage et n'écrit rien au journal ; un test par interrupteur, dans les deux sens. `SettingsTest` et `ApiBaseTest` repassés. Côté PWA : `npm run build` réussi, 17 tests Playwright verts. Pint passe.

Constat : les quatre fonctionnalités (parcours payants, achats, tournois, robot WhatsApp) n'ont aucun point d'accès dans le MVP ; ils arrivent aux lots 5 à 8. Le mécanisme est donc testé sur des routes d'essai posées par les tests. Les vraies routes s'y brancheront par `->middleware('feature:trails')`.

Décidé seul :

- Une fonctionnalité inconnue ou absente des réglages est fermée : rien ne s'ouvre par oubli.
- En maintenance, le code reste `maintenance` : il passe avant `endpoint_disabled`.
- La PWA reçoit `features` mais n'en fait rien encore : aucun écran du MVP n'en dépend.

Écart avec la démo : un sixième bloc, « Moteur du duel », que la démo ne montre pas.

Non vérifié, à savoir :

- Le test de contrat (`ContractTest`) ne tourne que dans la suite complète : son résultat sur le nouveau champ `features` est celui de la suite complète ci-dessous.
- Rien n'a été regardé dans un navigateur.

## Définition de terminé

- `php artisan test`, Pint, `npm run build` et `npm run test:e2e` passent.
- La matrice des droits est vérifiée case par case par les tests.
- Chaque action d'administration du lot écrit au journal.
- Chaque module a sa liste d'écarts avec `demo/admin/index.html`.
- Aucun chiffre du tableau de bord n'est écrit en dur.
- Le compte rendu liste ce qui est testé, ce qui ne l'est pas, les décisions prises seul et les questions ouvertes.
