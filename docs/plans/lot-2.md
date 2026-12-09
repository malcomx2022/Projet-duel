# Plan du lot 2 : le jeu

Échéance : lundi 7 décembre 2026. Statut : validé par Gislain le 19 novembre 2026, avec les huit recommandations et les décisions notées en fin de document ; le code peut commencer. Écrit le 19 novembre 2026, à partir de `docs/contexte-projet.md`, de `demo/jeu/index.html`, du schéma livré au lot 1 et des prompts 3.1 à 3.10 et 5.1 à 5.6 de `docs/prompts.md`.

À la fin du lot 2, un joueur lance un duel de sept questions depuis la PWA, joue contre un adversaire en direct ou contre une partie enregistrée, voit son résultat, fait gagner des points à sa ville, gagne une carte, joue le défi du jour et consulte les ligues et son carnet. Le serveur décide de tout : tirage, temps, score, niveau.

## Périmètre

Dans le lot :

- Tirage des questions, moteur de duel (question, réponse, temps, score), question décisive.
- Duel direct, duel différé, défi par lien, résultat, niveau Elo, points de ville.
- Défi du jour et série de jours.
- Classements des villes et des joueurs.
- Cartes à collectionner.
- Signalement d'une question par un joueur.
- Temps réel du duel direct, repli par requêtes courtes, reprise après coupure.
- Écrans du jeu : duel, résultat et partage, accueil complet, ligues, carnet.
- PWA installable et légère, passe d'accessibilité (voir la ligne de coupe au calendrier).

Hors du lot (ne pas commencer) :

- Modules d'administration Questions, Saisons, Joueurs, Duels, Signalements, Sponsors, Lots, Tableau de bord ; page Réglages complète : lot 3.
- Vérification du téléphone (`POST /players/verify-phone`), SMS, règles de détection de triche, mesure PostHog, test de charge, sauvegardes : lot 4.
- Paiements, parcours, API partenaires, tournois, coupons, import en lot, notifications : lots 5 à 8. L'onglet Parcours reste une route vide.
- Emplacement sponsor de l'accueil : il dépend du module Sponsors (lot 3) et d'un logo que le schéma ne stocke pas.

## Contradictions et trous relevés

Chaque ligne porte une recommandation. Gislain les a toutes acceptées le 19 novembre 2026 : elles font foi.

| N° | Constat | Sources | Recommandation |
| --- | --- | --- | --- |
| 1 | Points de ville : « chaque duel rapporte des points à la ville du joueur » d'un côté, « les points de la ville du gagnant » de l'autre. La démo crédite la ville à chaque duel, même perdu (score divisé par 10). | `contexte-projet.md`, démo du jeu ; prompt 3.4 | Suivre le contexte et la démo : chaque joueur crédite sa ville de son score divisé par 10, victoire ou défaite. |
| 2 | Égalité : « question décisive », mais la démo affiche un résultat « Égalité ». Et une partie enregistrée n'a pas de huitième réponse. | `contexte-projet.md` ; démo du jeu | Question décisive en duel direct seulement ; si les deux se trompent, ou en duel différé, le résultat est « Égalité ». |
| 3 | « Trois signalements suspendent la question », mais aucun statut « Suspendue » n'existe. | Démo d'administration ; statuts de référence | La question repasse au statut « À valider » : elle sort du tirage et attend le valideur. |
| 4 | Changer de ville depuis l'accueil (démo, prompt 5.4) : aucun point d'accès ne le permet. | Démo du jeu ; catalogue d'API | Ajouter `PATCH /me` (ville, langue). Les points déjà donnés restent à l'ancienne ville. |
| 5 | Le format de `contenu/questions/` ne porte ni thème, ni difficulté, ni événement, que le tirage exige. Les 12 questions existantes sont « à valider ». | `contenu/questions/README.md` ; table `questions` | Ajouter `theme`, `difficulte`, `evenement` au format. Voir aussi la question 2 en fin de document. |
| 6 | Le lot 1 annonçait un schéma que le lot 2 ne toucherait plus. Cinq manques sont apparus en écrivant les contrats (voir « Migrations »). | `lot-1.md`, tâche B | Une migration d'ajout, sans rien réécrire. |
| 7 | La saison Vodun est « Programmée » jusqu'au 28 décembre : aucune saison active d'ici là, donc aucun point de ville possible en recette. Le passage à « Active » appartient au lot 3. | Seeder ; `city_scores.season_id` obligatoire | Hors saison active, le duel se joue et le niveau bouge, sans point de ville. Une saison « Pré-saison » est créée à la main en recette. |
| 8 | Rien ne dit qui affronter quand la base est vide : au lancement, aucune partie enregistrée n'existe. La démo utilise un adversaire simulé. | Démo du jeu ; règles du duel | Voir la question 1 en fin de document. Jamais d'adversaire simulé présenté comme un joueur. |

## Règles retenues

Toutes les valeurs chiffrées viennent de `settings`.

- **Tirage** : 7 questions publiées, valides à la date du jour, traduites dans la langue de chaque joueur du duel, dans au moins 4 des 7 thèmes (Patrimoine, Histoire, Rites publics, Langues, Gastronomie, Musique et arts, Géographie), avec 2 faciles, 3 moyennes, 2 difficiles, en visant 40 % de questions de l'événement de la saison active. Reproductible depuis la graine du duel.
- **Repli du tirage** quand la banque est trop petite : on relâche dans l'ordre la part d'événement, puis le nombre de thèmes, puis la répartition des difficultés. Moins de 7 questions servables : `503 maintenance` et une alerte au journal applicatif.
- **Rythme** : chaque joueur avance à son rythme sur les mêmes questions. Un duel direct, ce sont deux parties jouées en parallèle ; l'écran montre le score de l'adversaire à mesure. Le moteur est donc le même en direct et en différé.
- **Temps** : le serveur note l'heure d'envoi de chaque question et l'heure de réception de la réponse. Au-delà de 8 secondes, plus une tolérance de réseau, la réponse compte comme temps écoulé.
- **Score** : 100 points par bonne réponse ; bonus de 0 à 50, proportionnel au temps restant, arrondi à l'entier inférieur ; aucun bonus sous 400 ms.
- **Niveau** : Elo classique, facteur K en réglage. En duel différé, seul le joueur présent voit son niveau bouger : la partie enregistrée ne rapporte et ne coûte rien à son auteur.
- **Abandon** : 2 minutes sans réponse closent la partie du joueur ; ses questions restantes comptent comme temps écoulé.
- **Carte** : une victoire donne une carte non exclusive que le joueur n'a pas, choisie d'après la graine du duel. Rien à acheter, rien à miser.
- **Joueur suspendu** : refusé sur tous les points d'accès du jeu (`403 forbidden`). Défaut relevé à la relecture du lot 1.

## Migrations

Un fichier d'ajout, `…_add_game_engine_columns.php`. Aucune table existante n'est recréée.

| Table | Changement | Pourquoi |
| --- | --- | --- |
| `duel_answers` | `served_at` (horodatage à la milliseconde), `answered_at` (nul), `elapsed_ms` devient nul | La ligne se crée à l'envoi de la question : c'est elle qui horodate. L'unicité (`duel_id`, `player_id`, `position`) interdit déjà la seconde réponse. |
| `duels` | `source_duel_id` (nul, vers `duels`) | Duel différé et défi par lien : la partie enregistrée rejouée. |
| `duels` | `daily_challenge_id` (nul) ; unique sur (`daily_challenge_id`, `player_a_id`) | Défi du jour : une tentative par joueur. |
| `duels` | `elo_delta_a`, `elo_delta_b`, `city_points_a`, `city_points_b` (entiers, nuls) | Écran de résultat, et restitution quand un duel suspect est annulé (lot 3). |
| `duels` | index sur `player_a_id` et sur `player_b_id` | Mes duels, limite par heure, paires en boucle (lot 4). PostgreSQL n'indexe pas les clés étrangères. |
| `daily_challenges` (nouvelle) | `played_on` (date de Cotonou), `country`, `question_ids` (JSON de 5 identifiants) ; unique sur (`played_on`, `country`) | Fige le tirage du jour : une question publiée ou retirée à midi ne doit pas changer le défi. |
| `players` | `streak_joker_used_on` (date, nul) | Un joker par semaine. |
| `player_cards` | `duel_id` (nul) | Carte débloquée à afficher sur le résultat. |
| `players` | `is_staff` (booléen, faux par défaut) | Comptes de l'équipe qui enregistrent des parties avant le lancement : exclus des classements et, au lot 3, des lots. |

| `questions` | `ref` (nul, unique) | Référence du fichier de contenu : la commande d'import s'en sert pour ne pas créer de doublon. Ajouté au groupe A. |

Réglages ajoutés par le seeder, sans écraser l'existant : `duel.search_seconds` 10, `duel.resume_seconds` 120, `duel.grace_ms` 1000, `duel.elo_k` 32, `duel.elo_window` 200, `duel.per_hour` 20, `duel.min_themes` 4, `duel.mix` [2, 3, 2], `duel.event_share` 40, `duel.city_divisor` 10, `daily.questions` 5, `streak.jokers_per_week` 1, `reports.suspend_after` 3. Ils sont dans `Settings::ENGINE_KEYS`, à part de `Settings::KEYS` : la page Réglages enregistre toutes les clés de `KEYS` et aurait remis ces valeurs à zéro. Leur saisie dans la page est au lot 3.

## Tâches

Chaque tâche se termine par un test qui passe. Les valeurs attendues des tests de score sont calculées à la main dans le test.

### A. Schéma et garde

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| A1 | Migration d'ajout et réglages | `migrate` réussit sur la base du lot 1 ; test des nouvelles contraintes d'unicité |
| A2 | Modèles `Duel`, `Question`, `Card`, `DailyChallenge` et leurs fabriques | Une fabrique produit une banque jouable (thèmes, difficultés, traductions) |
| A3 | Intergiciel « joueur actif » sur les routes du jeu | Test : jeton d'un joueur suspendu, 403 partout sauf `/health` |
| A4 | Seeder local des 12 questions de la démo, publiées en environnement `local` seulement | Refuse de tourner hors `local` |
| A5 | Commande `questions:import {fichier}` : lit un fichier de `contenu/questions/`, crée les questions au statut « À valider » avec leurs traductions, sans jamais publier | Tests : statut « À valider » ; relance sans doublon (clé `ref`) ; ligne invalide refusée avec son numéro ; question sans source refusée ; une entrée au journal d'audit par import |
| A6 | Commande `players:staff {pseudo}` : marque ou démarque un compte de l'équipe | Test : un compte marqué n'apparaît dans aucun classement |

### B. Tirage (prompt 3.1)

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| B1 | Service de tirage | Tests : 7 questions, 4 thèmes au moins, répartition 2/3/2, dates de validité, part d'événement |
| B2 | Reproductibilité | Test : même graine, même tirage, même ordre |
| B3 | Langues | Test : aucune question non traduite servie ; duel entre un joueur `fr` et un joueur `en` |
| B4 | Repli | Tests : chaque niveau de repli ; `503` sous 7 questions |

### C. Moteur (prompts 3.3 et 3.4)

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| C1 | `GET /duels/{id}/question` | Test : la réponse ne contient ni `correct_index` ni explication ; un second appel renvoie la même question et un temps restant plus court |
| C2 | `POST /duels/{id}/answers` | Tests : bonne et mauvaise réponse ; temps du client ignoré ; après 8 s, temps écoulé ; seconde réponse `409 conflict` ; mauvaise position `409` |
| C3 | Calcul du score | Un test par règle : 100 points, bonus à 0 s, à 4 s, à 8 s, aucun bonus sous 400 ms |
| C4 | Clôture | Tests : fin quand les deux ont fini ; abandon après 2 minutes |
| C5 | Question décisive | Tests : égalité en direct, huitième question ; le plus rapide des deux justes gagne ; deux erreurs, égalité |
| C6 | Niveau Elo et points de ville | Tests : victoire, défaite, égalité, valeurs calculées à la main ; duel différé, l'auteur de la partie enregistrée n'est pas touché ; hors saison active, aucun point de ville |

### D. Appariement et résultat (prompts 3.2 et 3.5)

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| D1 | `POST /duels`, duel direct | Test : deux joueurs de niveau proche se retrouvent dans le même duel |
| D2 | Bascule en différé après 10 s | Test : sans adversaire, le duel devient différé à la première requête passé le délai ; aucune tâche de fond requise |
| D3 | Choix de la partie enregistrée | Tests : jamais soi-même ; niveau proche ; questions que le joueur n'a pas déjà vues |
| D4 | Défi par lien | Test : `POST /duels` avec `challenge` crée un duel différé contre la partie désignée |
| D5 | Limites | Tests : un seul duel en cours par joueur (`409`) ; limite par heure, par joueur et par appareil (`429`) |
| D7 | Aucune partie enregistrée disponible | Test : le joueur joue seul, son résultat reste « en attente d'adversaire » (`outcome` nul) et sa partie devient une partie enregistrée pour le suivant |
| D6 | `GET /duels/{id}` | Tests : victoire, défaite, égalité, en attente de l'adversaire ; duel d'un autre joueur `403` ; la réponse suffit à l'écran de résultat sans autre appel |

### E. Défi du jour (prompt 3.6)

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| E1 | Tirage figé du jour, heure de Cotonou | Test : deux joueurs reçoivent les 5 mêmes questions ; une question retirée dans la journée ne change rien |
| E2 | Une tentative par joueur | Test : seconde tentative `409 conflict` |
| E3 | `GET /daily-challenge` et classement du jour | Test : rang, score, état « déjà joué » |
| E4 | Série et joker | Tests : série qui continue, série qui casse, joker utilisé, un seul joker par semaine |

### F. Classements, cartes, signalements (prompts 3.7, 3.8, 3.10)

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| F1 | `GET /leaderboards/cities` | Tests : Bénin et diaspora séparés ; ordre ; saison active ; ville du joueur signalée ; curseur |
| F2 | `GET /leaderboards/players` | Tests : ordre par niveau ; rang du joueur ; curseur |
| F3 | Lecture par Redis, PostgreSQL comme source | Test : le classement Redis se reconstruit depuis la base par une commande |
| F4 | Attribution d'une carte | Tests : après victoire ; pas de doublon ; plus de carte disponible ; exclusives exclues |
| F5 | `GET /cards` | Test : 12 cartes, état possédée ou non, nom dans la langue du joueur |
| F6 | `POST /question-reports` | Tests : question jouée par le joueur seulement ; pas de doublon ; au troisième signalement ouvert, statut « À valider » et entrée au journal d'audit, auteur « Système » |
| F7 | `PATCH /me` (si le constat 4 est accepté) | Tests : ville hors liste refusée ; pays et ligue recalculés |

### G. Temps réel (prompt 3.9)

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| G1 | Canal privé `duel.{id}` | Tests : un participant est autorisé, un autre joueur refusé |
| G2 | Événements : adversaire trouvé, progression de l'adversaire, fin du duel | Test : l'événement de progression porte le score, jamais la réponse choisie ni la bonne réponse |
| G3 | Repli par requêtes courtes | Test : tout le duel se joue sans WebSocket |
| G4 | Reprise | Tests : reprise dans les 2 minutes, le temps de la question a continué de courir ; abandon au-delà |

### H. Écrans du jeu (prompts 5.1 à 5.4)

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| H1 | Écran de duel : recherche, scores, losanges, barre de temps, question, quatre réponses, explication | Playwright : duel complet ; temps écoulé ; double appui ; reprise après coupure |
| H2 | Résultat et partage : issue, points, niveau, ville, carte, revanche, défi WhatsApp | Playwright : le lien de défi crée le duel attendu |
| H3 | Accueil complet : défi du jour, série, changement de ville | Playwright : changement de ville |
| H4 | Ligues et Carnet | Playwright : bascule entre les deux ligues ; exclusives marquées « Parcours » |
| H5 | États de chargement, vide, erreur, hors connexion sur chaque écran | Liste des écarts avec la démo |
| H6 | `device_hash` envoyé à la création du joueur ; détail des erreurs par champ à l'arrivée | Test Playwright mis à jour |

### I. Finition (prompts 5.5, 5.6, 7.3, 7.5)

| N° | Tâche | Critère d'acceptation |
| --- | --- | --- |
| I1 | PWA : manifeste, icônes, service worker, polices hébergées localement | Première page sous 200 Ko, mesurée ; temps rapportés en 3G lente |
| I2 | Accessibilité : contraste, focus, cibles de 44 px, lecteur d'écran sur le duel, mouvement réduit | Corrections simples faites ; liste de ce qui demande une décision |
| I3 | Test de contrat : forme des réponses face à `openapi.yaml` | Un test échoue si une réponse s'écarte du fichier |
| I4 | Chasse à la triche | Cinq tests d'attaque : requête rejouée, temps modifié, lecture de la réponse dans le réseau, duel contre soi-même, comptes en série |

## Avancement

### Groupe A, terminé le 19 novembre 2026

| Tâche | État | Preuve |
| --- | --- | --- |
| A1 | [x] | `GameFoundationTest` : unicités, horodatage, réglages du moteur |
| A2 | [x] en partie | Modèles `Question` et `QuestionTranslation`, fabrique de banque jouable (21 questions). `Duel`, `Card` et `DailyChallenge` seront créés avec le groupe qui s'en sert |
| A3 | [x] | Jeton d'un joueur suspendu : 403 sur `/me`, `/health` ouvert |
| A4 | [x] | `DemoQuestionsSeeder` : refuse hors `local`, publie les 12 questions en `local` |
| A5 | [x] | `QuestionImportTest` : statut « À valider », pas de doublon, fichier refusé en entier avec le numéro de la question fautive, une ligne au journal |
| A6 | [x] en partie | Commande `players:staff` et journal. L'exclusion des classements se teste au groupe F, quand ils existeront |

Écarts avec le plan :

- `players:staff` prend l'identifiant du joueur, ou son pseudo s'il est seul à le porter : les pseudos ne sont pas uniques.
- `questions:import` exige `--author` : la table impose un auteur, et l'auteur d'une question ne peut pas la valider. Il faut donc que le valideur soit un autre membre de l'équipe.
- Le champ `evenement` du fichier porte l'identifiant de l'événement de la saison (`vodun_days`), pas un libellé.
- Les 12 questions de `saison-vodun.json` ont reçu thème, difficulté et événement. Leurs sources restent « À compléter » : l'import normal les refuse, seul le seeder local les accepte.

### Groupe B, terminé le 19 novembre 2026

| Tâche | État | Preuve |
| --- | --- | --- |
| B1 | [x] | `QuestionDrawTest` : 7 questions, 4 thèmes, répartition 2/3/2, validité au jour de Cotonou, part d'événement, valeurs lues dans les réglages |
| B2 | [x] | Même graine, même tirage, même ordre ; graines différentes, tirages différents |
| B3 | [x] | Aucune question non traduite servie ; duel `fr` contre `en` : les deux langues exigées |
| B4 | [x] | Un test par niveau de repli ; 503 sous 7 questions servables |

À savoir :

- Le service `QuestionDraw` n'est encore appelé par aucun point d'accès : il le sera au groupe D.
- La part d'événement est visée, pas garantie : 3 questions sur 7 quand la banque le permet.
- Le choix se fait case par case, sans retour arrière. Il peut manquer un tirage à 4 thèmes qui existait ; le repli suivant le rattrape avec moins de thèmes, et l'écrit au journal applicatif.
- Deux réglages de configuration ajoutés à `config/duel.php` : le pays de l'édition (`BJ`) et le fuseau de Cotonou.

### Groupe C, terminé le 19 novembre 2026

| Tâche | État | Preuve |
| --- | --- | --- |
| C1 | [x] | `DuelEngineTest` : question sans réponse ni explication ; second appel, même question et temps restant plus court ; langue du joueur ; 401, 403, 404, 409 |
| C2 | [x] | Bonne et mauvaise réponse ; temps et score du client ignorés ; temps écoulé après 8 s ; tolérance de réseau ; seconde réponse `409` ; question non envoyée `409` ; `422` |
| C3 | [x] | `ScoringTest` : dix cas de points et sept cas d'Elo, calculés à la main |
| C4 | [x] | Clôture quand les deux ont fini ; abandon après 2 minutes ; reprise avant 2 minutes |
| C5 | [x] | Huitième question en duel direct à égalité ; six issues de la question décisive ; pas de question décisive en différé |
| C6 | [x] | Elo à niveaux égaux, favori, outsider ; partie enregistrée intacte ; points de ville avec et sans saison active, compte de l'équipe, défi du jour |

À savoir :

- Les deux points d'accès existent, mais aucun ne crée encore de duel : `POST /duels` est au groupe D. Les tests fabriquent leurs duels.
- Une migration de plus : `duel_questions.decisive`. La question décisive se reconnaît à cette marque, pas à sa position.
- `theme` est renvoyé sous forme de code (`history`), pas de libellé : la PWA le traduit. Le contrat ci-dessous est corrigé.
- Rien ne tourne en tâche de fond : une échéance dépassée ou un abandon se constate à la requête suivante sur le duel. Un duel que personne ne rouvre reste donc « en cours » ; `GET /duels/{id}` (groupe D) le clôturera à la lecture.
- La clôture ne distribue pas encore de carte (groupe F) et ne touche pas à la série de jours (groupe E).
- Le défi du jour crédite la ville, comme un duel : c'est mon choix, à confirmer.

### Groupe D, terminé le 19 novembre 2026

| Tâche | État | Preuve |
| --- | --- | --- |
| D1 | [x] | `DuelMatchTest` : deux joueurs de niveau proche dans le même duel ; écart de niveau, même appareil, joueur suspendu, recherche périmée : pas d'appariement |
| D2 | [x] | Bascule en différé à la première lecture passé 10 s ; aucune tâche de fond |
| D3 | [x] | Niveau le plus proche ; questions jamais vues préférées ; jamais sa propre partie, ni celle de son appareil, d'un joueur suspendu, aux questions retirées ou non traduites |
| D4 | [x] | Défi relevé sur les mêmes questions ; six refus ; pas deux fois le même défi ; refusé à qui a joué le duel |
| D5 | [x] | Duel en cours : `409` avec son identifiant ; recherche abandonnée annulée ; limite par heure, par joueur et par appareil |
| D6 | [x] | Vainqueur, vaincu, égalité, en attente de l'adversaire ; abandon constaté à la lecture ; `403`, `404` ; jamais de bonne réponse |
| D7 | [x] | Le premier joueur joue seul, sans résultat ni niveau en jeu ; sa partie sert au suivant |

À savoir :

- Le jeu est jouable de bout en bout côté serveur : créer un duel, y répondre, lire le résultat.
- Le lien de défi désigne aussi le côté du joueur : `{duel}-a` ou `{duel}-b`. Sans cela, un duel direct ne dirait pas lequel des deux défie. Le contrat ci-dessous est corrigé.
- Les questions ne sont tirées qu'au début du jeu, pas à la création du duel : c'est à ce moment que les langues des deux joueurs sont connues. Un duel en recherche n'a donc aucune question.
- Deux comptes du même appareil ne s'affrontent jamais, ni en direct ni en différé.
- Une recherche que le joueur a quittée est annulée à son retour : on ne lui lance pas un duel sans qu'il le sache.
- Une partie jouée seul reste sans résultat, même quand un autre joueur l'affronte plus tard.
- La création de duel passe par un verrou unique pour tout le jeu. À revoir si le test de charge du lot 4 montre une file d'attente.
- Nouveau réglage d'environnement : `DUEL_FRONTEND_URL`, l'adresse de la PWA, pour construire le lien de défi.
- La carte gagnée est toujours nulle dans la réponse : groupe F.

### Groupe E, terminé le 19 novembre 2026

| Tâche | État | Preuve |
| --- | --- | --- |
| E1 | [x] | `DailyChallengeTest` : mêmes questions et même ordre pour deux joueurs ; question retirée dans la journée, défi inchangé ; changement à minuit, heure de Cotonou |
| E2 | [x] | Seconde tentative `409` ; défi commencé : `409` avec l'identifiant du duel à reprendre |
| E3 | [x] | État avant, pendant et après ; classement par score puis par ordre d'arrivée ; dix premiers ; rang de chacun |
| E4 | [x] | `StreakTest` : huit cas de série, joker rendu le lundi ; série d'un jour à l'autre, joker, remise à zéro |

À savoir :

- Le défi du jour se lance par `POST /duels` avec `mode: daily`, puis se joue par les points d'accès du duel.
- Il est tiré dans toutes les langues actives, pour que tous aient les mêmes questions. Si la banque n'y suffit pas, il est tiré en français seulement ; un joueur d'une autre langue lit alors le texte français.
- `streak_days`, dans `GET /me` comme dans `GET /daily-challenge`, est la série en cours : zéro dès qu'elle est cassée. La base garde l'ancien compte jusqu'au prochain défi.
- Le joker vaut pour une semaine civile, du lundi au dimanche. Il rattrape un seul jour manqué ; deux jours manqués de suite cassent la série.
- Un défi lancé à 23 h 59 et fini après minuit compte pour le jour où il a été lancé.
- Les comptes de l'équipe et les joueurs suspendus sont hors du classement du jour.
- Le défi du jour ne compte ni comme duel en cours, ni dans la limite de duels par heure.
- Le défi du jour crédite la ville du joueur, comme un duel.

### Groupe F, terminé le 19 novembre 2026

| Tâche | État | Preuve |
| --- | --- | --- |
| F1 | [x] | `LeaderboardTest` : Bénin et diaspora séparés ; ordre ; saison active seulement ; ville du joueur signalée ; points visibles dès la fin d'un duel |
| F2 | [x] | Ordre par niveau ; rang du joueur ; curseur sur deux pages ; comptes de l'équipe et joueurs suspendus absents |
| F3 | [x] | Commande `leaderboards:rebuild` : après une modification directe de la base, les classements se recalculent |
| F4 | [x] | `CardTest` : carte au vainqueur, en direct et en différé ; rien pour une défaite, une égalité, une partie seul ou le défi du jour ; pas de doublon ; exclusives exclues |
| F5 | [x] | Douze cartes, état possédée ou non, nom dans la langue du joueur |
| F6 | [x] | `QuestionReportTest` : question jouée seulement ; pas de doublon ; troisième signalement ouvert, statut « À valider » et ligne au journal |
| F7 | [x] | `ProfileUpdateTest` : ville et pays, langue ; rien d'autre ne se modifie |
| A6 | [x] | L'exclusion des comptes de l'équipe des classements, laissée en attente au groupe A, est testée ici |

À savoir :

- « Redis en lecture, PostgreSQL comme source » passe par le cache de l'application, qui est Redis en production. Il n'y a pas de classement tenu à part dans Redis : rien ne peut dériver de la base. Le classement des villes est vidé du cache à chaque duel fini ; une page du classement des joueurs vit trente secondes ; le rang du joueur connecté est toujours calculé à neuf.
- Le classement des villes tient en une page : `next_cursor` y est toujours nul. Le curseur ne sert qu'au classement des joueurs.
- Le classement des joueurs liste tous les joueurs actifs, y compris ceux qui n'ont jamais joué (niveau 1200).
- Changer de ville n'est pas limité en fréquence : un joueur peut rejoindre la ville en tête. Ses points passés restent à l'ancienne ville.
- Une migration de plus : un index sur `players.elo`.
- La suite de tests dure maintenant quatre minutes sur le poste.

### Groupe G, terminé le 19 novembre 2026

| Tâche | État | Preuve |
| --- | --- | --- |
| G1 | [x] | `DuelRealtimeTest` : canal ouvert aux deux joueurs ; fermé à un autre joueur, à l'auteur d'une partie enregistrée, à un visiteur, à un joueur suspendu |
| G2 | [x] | Adversaire trouvé, progression, fin du duel : contenu exact de chaque événement ; aucun ne porte de réponse ; rien n'est diffusé pour une réponse refusée ni pour un joueur seul |
| G3 | [x] | Diffusion en échec à chaque tentative (16 sur un duel) : le duel se joue en entier et le résultat se lit par requête |
| G4 | [x] | Reprise après une coupure d'une minute ; l'abandon au-delà de deux minutes est testé avec le moteur (C4) |

À savoir :

- Aucune connexion WebSocket réelle n'a été établie : les tests vérifient l'autorisation du canal et le contenu des événements, pas leur arrivée dans un navigateur. À vérifier avec l'écran de duel (groupe H), serveur Reverb lancé.
- L'autorisation d'un canal passe par `POST /api/v1/broadcasting/auth`, avec le jeton du joueur.
- Les événements sont diffusés tout de suite, sans file d'attente : le temps réel ne dépend pas d'un processus de plus. Un échec de diffusion est noté au journal et n'empêche pas la requête du joueur d'aboutir.
- L'ajout de la question décisive n'a pas d'événement à lui : le joueur qui attend son adversaire le voit en relisant le duel (`questions_count` passe à 8).
- `GET /duels/{id}` renvoie le côté du joueur (`side`), pour qu'il ignore ses propres événements de progression.
- En production, `BROADCAST_CONNECTION` doit valoir `reverb` et le serveur Reverb doit tourner ; sinon le jeu fonctionne, sans temps réel.

### Groupe H, terminé le 19 novembre 2026

| Tâche | État | Preuve |
| --- | --- | --- |
| H1 | [x] | Playwright : duel complet, temps écoulé, double appui, coupure de réseau puis reprise, reprise d'un duel déjà en cours |
| H2 | [x] en partie | Résultat et lien WhatsApp ; le lien de défi lance le duel attendu, y compris pour un ami sans compte. L'image de score n'est pas faite |
| H3 | [x] | Accueil : série, défi du jour, changement de ville |
| H4 | [x] | Ligues : ville du joueur mise en avant, bascule vers la diaspora ; carnet : douze cartes, exclusives marquées « Parcours » |
| H5 | [x] | Chargement et erreur avec « Réessayer » sur chaque écran ; test hors connexion |
| H6 | [x] | Identifiant d'appareil envoyé à l'inscription ; erreur de validation affichée sous le champ |

Essai réel du 19 novembre : deux joueurs, de la PWA à la base, contre le vrai serveur sur une base jetable. Le premier a joué seul (653 points, partie enregistrée) ; le second a affronté sa partie et gagné 690 à 653, avec variation de niveau et carte. Carnet et ligues relus ensuite avec de vraies données.

À savoir :

- Les 17 tests Playwright tournent contre une API simulée (`frontend/e2e/mock.ts`). Seul l'essai réel ci-dessus a touché le serveur ; il n'est pas rejoué automatiquement.
- La PWA suit le duel par requêtes courtes, toutes les deux secondes pendant la recherche et l'attente. Elle n'a pas de client WebSocket : le temps réel du groupe G n'est pas branché côté écran, et aucune connexion WebSocket n'a encore été établie.
- L'image de score pour les statuts WhatsApp n'est pas faite (ligne de coupe du plan). Le partage envoie un texte et le lien de défi.
- Aucun écran ne permet encore de signaler une question, bien que le serveur le permette.
- Le duel direct entre deux joueurs présents n'a pas été joué dans deux navigateurs ; l'essai réel couvre le duel seul et le duel différé.
- L'accueil n'a pas d'emplacement sponsor (lot 3). L'onglet Parcours reste « Bientôt disponible ».
- Le serveur de développement met environ quatre secondes par requête sur ce poste (PHP en ligne de commande, sans cache de code) : jouer en local est lent. Ce n'est pas le cas d'un serveur de production.
- JavaScript de la première page : 190 Ko, 69 Ko compressé. La cible de 200 Ko se mesure à la tâche I1.

### Relecture indépendante et corrections, 19 novembre 2026

Relecture par un agent indépendant : un défaut bloquant, cinq majeurs, neuf mineurs. Corrigés sur `lot-2/review-fixes`, un test par défaut dans `ReviewFixesLot2Test` :

| Défaut | Correction |
| --- | --- |
| Victoires à volonté par le lien de défi, avec un second compte qui perd exprès | Décision de Gislain : un défi relevé par lien ne rapporte ni niveau, ni carte, ni points de ville. Nouveau mode `challenge` |
| Ordre des réponses figé (dans `saison-vodun.json`, 7 bonnes réponses sur 12 sont la première) | Réponses mélangées par le serveur à chaque question, d'après la graine du duel |
| Banque vidable par signalements | Plafond de 5 signalements par joueur et par jour ; une question close d'office après un abandon n'est pas signalable |
| Erreur 500 sur une position démesurée | Position bornée à la validation |
| Duel direct tenu « en cours » par un joueur qui laisse filer chaque question | Durée maximale d'une partie ; pas de question décisive après un abandon |
| Question décisive ajoutée au score | Elle départage sans s'ajouter au score |
| Série qui recule quand un défi d'hier se clôt en retard | Ignoré |
| Cache des villes vidé avant la validation de la transaction | Vidé après |
| Lien de défi en majuscules | Accepté, pour le bon joueur |

Non corrigé, à reprendre :

- Rejouer des questions déjà vues par une chaîne de défis : sans objet depuis que le défi par lien ne rapporte plus rien ; le bloquer empêcherait un joueur assidu de relever le défi d'un ami.
- Index manquants sur `duel_questions.question_id` et `duel_answers.player_id` ; relecture du cache des réglages à chaque lecture ; aucune limite de débit générale sur les routes du jeu : à traiter avec le test de charge (lot 4).
- Cinq cas limites de `Duel.vue` (minuterie après démontage, question décisive après rechargement, losanges décalés après une réponse perdue, lien de défi ouvert pendant un duel, même composant pour `/duel` et `/defi`).
- L'API simulée des tests Playwright ne rend jamais l'attente de l'adversaire, la question décisive ni la reprise en milieu de duel.
- Une partie enregistrée peut resservir une question dont la date de validité est passée.
- `PATCH /me` sans schéma de réponse dans `openapi.yaml` ; le test de contrat est au groupe I.
- Aucun test de requêtes réellement simultanées.

### Groupe I, terminé le 19 novembre 2026

| Tâche | État | Preuve |
| --- | --- | --- |
| I1 | [x] en partie | Manifeste complet, trois icônes, polices hébergées avec l'application, service worker qui met la coquille en cache. Mesuré : 145 Ko transférés pour la première page, écran d'arrivée visible en 4,8 s en 3G lente (400 kbit/s, 400 ms de latence) |
| I2 | [x] en partie | Corrections simples faites ; décisions de design listées ci-dessous |
| I3 | [x] | `ContractTest` : la forme de chaque réponse est comparée à `openapi.yaml`, dans les deux sens |
| I4 | [x] | Les attaques sont gardées en tests (tableau ci-dessous) |

Le test de contrat a trouvé un défaut dès son premier passage : à la création d'un duel, `me.score` valait `null` au lieu de 0. Corrigé.

I1, ce qui n'est pas fait :

- Le service worker ne met pas en cache « les questions du duel en cours », comme le demandait le prompt 5.5 : une question ne quitte le serveur qu'au moment d'être jouée. Les garder d'avance dans le navigateur contredirait la règle « le serveur fait foi ». Hors connexion, l'application s'ouvre ; le duel, lui, a besoin du réseau.
- Aucune image du jeu n'est en WebP : il n'y a pas d'image, seulement des icônes vectorielles.
- L'installation réelle sur un téléphone n'a pas été essayée.
- Les polices ne couvrent que le jeu de caractères latin : les lettres à point souscrit du yoruba ou du fon retombent sur la police du système.

I2, corrigé :

- Bouton de langue et onglets des ligues portés à 44 px de côté.
- La carte de question est annoncée par les lecteurs d'écran à chaque nouvelle question.
- Les messages d'erreur en rouge sur fond indigo, illisibles, passent en texte clair sur fond rouge.

I2, décisions de design à prendre (contraste du texte clair « kaolin », calculé d'après les jetons) :

| Fond | Rapport | Verdict pour un petit texte (4,5 attendu) |
| --- | --- | --- |
| Rouge (bandeau de saison, défaite, erreurs) | environ 4,2 | Insuffisant de peu |
| Feuille (victoire) | environ 3,9 | Insuffisant |
| Lagune (défi du jour, égalité) | environ 3,7 | Insuffisant |

Les titres, plus gros, passent (3 attendu). Pour les petits textes sur ces fonds, il faut soit foncer les trois jetons, soit y écrire en « nuit ». C'est un choix de charte : je n'ai pas touché à `design/tokens.css`.

Non vérifié en I2 : aucun passage réel avec un lecteur d'écran ; la navigation au clavier n'a pas été parcourue écran par écran.

I4, attaques gardées en tests :

| Attaque | Test |
| --- | --- |
| Rejouer une requête, répondre deux fois | `DuelEngineTest` : seconde réponse `409`, score inchangé |
| Modifier le temps | `DuelEngineTest` : temps et score du client ignorés ; temps écoulé après 8 s |
| Lire la réponse dans le réseau | `DuelEngineTest`, `DuelMatchTest`, `DuelRealtimeTest` : jamais dans une réponse, la ressource du duel ni un événement |
| S'affronter soi-même | `DuelMatchTest` : même appareil non apparié, propre défi refusé ; `ReviewFixesLot2Test` : un défi par lien ne rapporte rien |
| Créer des comptes en série | `PlayerApiTest` : limite par adresse ; `DuelMatchTest` : limite de duels par appareil |
| Deviner sans savoir | `ReviewFixesLot2Test` : réponses mélangées, « toujours la première » ne gagne pas |

Reste connu et accepté : deux joueurs complices, sur deux appareils, peuvent se souffler une correction. La détection des paires en boucle est au lot 4.

## Contrats d'API du lot

Jeton Sanctum du joueur sur tous. Erreurs communes : `401 unauthenticated`, `403 forbidden` (joueur suspendu), `503 maintenance`.

### POST /api/v1/duels

Corps, tous les champs facultatifs : `{ "mode": "daily" }` (groupe E) ou `{ "challenge": "01J…-a" }` : l'identifiant du duel terminé, un tiret, puis le côté (`a` ou `b`) du joueur qui défie.

Réponse 201 :

```json
{ "data": { "duel": {
  "id": "01J…", "mode": "live", "state": "searching",
  "questions_count": 7, "seconds": 8, "channel": "duel.01J…",
  "opponent": null
} } }
```

`mode` vaut `live`, `async` ou `daily` ; `state` vaut `searching` ou `playing`. `opponent`, une fois connu : `{ "nickname": "Adjoa.B", "city": "Porto-Novo" }`.

Erreurs : `409 conflict` (un duel en cours, avec `details.duel_id` ; défi du jour déjà joué), `429 rate_limited`, `404 not_found` (partie défiée introuvable), `422 validation_failed`.

### GET /api/v1/duels/{id}/question

Réponse 200 :

```json
{ "data": {
  "position": 3, "total": 7, "decisive": false,
  "question_id": 412, "theme": "history",
  "prompt": "Quel roi d'Abomey a pour emblème le requin ?",
  "answers": ["Béhanzin", "Glèlè", "Guézo", "Houégbadja"],
  "seconds": 8, "remaining_ms": 7420
} }
```

Jamais de `correct_index` ni d'explication. Erreurs : `403 forbidden` (pas mon duel), `409 conflict` (duel en recherche ou terminé).

### POST /api/v1/duels/{id}/answers

Corps : `{ "position": 3, "answer_index": 0 }` ; `answer_index` nul pour un temps écoulé constaté par le client.

Réponse 200 :

```json
{ "data": {
  "position": 3, "is_correct": true, "timed_out": false,
  "correct_index": 0, "explanation": "Le requin est l'emblème de Béhanzin…",
  "points": 131, "elapsed_ms": 3040,
  "score": 362, "opponent_score": 250, "finished": false
} }
```

Erreurs : `409 conflict` (déjà répondu, mauvaise position), `422 validation_failed`, `403 forbidden`.

### GET /api/v1/duels/{id}

Réponse 200 :

```json
{ "data": { "duel": {
  "id": "01J…", "mode": "async", "state": "finished", "outcome": "win",
  "me": { "score": 812, "elo_delta": 18, "elo": 1218, "city": "Ouidah", "city_points": 81, "answers": [true, true, false, true, true, true, false] },
  "opponent": { "nickname": "Adjoa.B", "city": "Porto-Novo", "score": 640 },
  "card": { "code": "requin", "icon": "requin", "name": "Requin de Béhanzin" },
  "challenge_url": "https://…/#/defi/01J…-a"
} } }
```

`outcome` vaut `win`, `lose`, `draw`, ou `null` tant que l'adversaire n'a pas fini. `card` est nul sans carte gagnée.

### GET /api/v1/daily-challenge

```json
{ "data": {
  "date": "2026-12-28", "questions_count": 5, "played": false, "duel_id": null,
  "streak_days": 3, "joker_available": true,
  "me": null,
  "leaderboard": [ { "rank": 1, "nickname": "Sèna_Calavi", "city": "Abomey-Calavi", "score": 702 } ]
} }
```

Le défi se joue par `POST /duels` avec `mode: daily`, puis par les deux points d'accès du moteur.

### GET /api/v1/leaderboards/cities et /players

Paramètres : `kind=home|diaspora` (villes), `cursor`.

```json
{ "data": [ { "rank": 1, "city": "Cotonou", "country": "BJ", "points": 48200, "mine": false } ],
  "meta": { "season": { "name": "Vodun" }, "next_cursor": null } }
```

Joueurs : `{ "rank", "nickname", "city", "elo", "me" }`, et `meta.me` avec le rang du joueur.

### GET /api/v1/cards

`{ "data": [ { "code": "cauri", "icon": "cauri", "name": "Cauri", "exclusive": false, "owned": true, "earned_at": "2026-12-28T10:02:11Z" } ] }`

### POST /api/v1/question-reports

Corps : `{ "question_id": 412, "reason": "Orthographe contestée" }`, motif libre de 5 à 200 caractères. Réponse 201. Erreurs : `409 conflict` (déjà signalée), `403 forbidden` (question jamais jouée par ce joueur), `422`.

### PATCH /api/v1/me (proposé)

Corps : `{ "city": "Paris", "locale": "en" }`. Réponse 200, au format de `GET /me`.

## Tests attendus

- Un test Pest par règle de score et par règle anti-triche du lot.
- Chaque point d'accès : succès, chaque code d'erreur, joueur suspendu, duel d'un autre joueur.
- Aucune réponse de l'API ne contient la bonne réponse avant celle du joueur : test dédié, sur les réponses et sur les événements.
- Playwright : duel complet, temps écoulé, double appui, reprise, lien de défi, changement de ville, ligues.
- `openapi.yaml` mis à jour avec chaque point d'accès ; test de contrat sur la forme des réponses.

## Calendrier proposé

| Jour | Travail |
| --- | --- |
| Vendredi 20 novembre | Validation du plan et des huit constats ; A |
| Samedi 21 et dimanche 22 | B, puis C1 à C3 |
| Lundi 23 et mardi 24 | C4 à C6, D |
| Mercredi 25 | E |
| Jeudi 26 | F |
| Vendredi 27 | G |
| Samedi 28 au lundi 30 | H1, H2 |
| Mardi 1er et mercredi 2 décembre | H3 à H6 |
| Jeudi 3 et vendredi 4 | I1, I2 |
| Samedi 5 | I3, I4 |
| Dimanche 6 | Relecture par l'agent `qualite`, corrections |
| Lundi 7 | Compte rendu |

Ligne de coupe : si H n'est pas fini le mercredi 2 décembre au soir, I1 et I2 passent au lot 4, et l'image de score du partage est retirée. Le duel, le résultat, les ligues et le carnet ne se coupent pas.

## Risques

| Risque | Parade |
| --- | --- |
| Banque de questions vide ou trop petite : 12 questions aujourd'hui, toutes « à valider » | Fabriques pour les tests, seeder local pour le développement, commande `questions:import` pour la recette et le lancement. La validation de 500 questions reste le chemin critique du lancement |
| Aucun adversaire au lancement | Parties enregistrées par l'équipe ; repli « en attente d'adversaire » (D7) |
| Réseau lent : le temps mesuré par le serveur compte l'aller-retour, ce qui ampute les 8 secondes et le bonus | Tolérance `duel.grace_ms` sur l'échéance, pas sur le bonus ; mesure en 3G lente à la tâche I1 |
| Deux comptes complices : le premier lit la correction et la souffle au second | Accepté au lot 2 ; les paires en boucle se détectent au lot 4 |
| `device_hash` est fourni par le client, donc falsifiable | La limite par heure s'applique aussi par joueur ; la limite de création par adresse reste en place |
| Horizon ne tourne pas sous Windows | La bascule en différé se fait à la requête, sans tâche de fond ; les événements passent par `queue:listen` en développement |
| Reverb indisponible ou coupé | Tout le duel se joue par requêtes courtes (G3) |
| Les parties de l'équipe ne sont pas jouées à temps | À inscrire à la liste de contrôle du lancement (prompt 8.4) |

## Décisions de Gislain, 19 novembre 2026

1. **Adversaire au lancement** : l'équipe joue une cinquantaine de duels avant le 28 décembre avec des comptes marqués (`is_staff`). En dernier recours, le joueur joue seul et son résultat reste « en attente d'adversaire ». Jamais d'adversaire simulé présenté comme un joueur.
2. **Entrée des questions en base** : une commande `questions:import` crée les questions au statut « À valider », sans jamais publier. La publication reste l'affaire du valideur. Ce n'est pas le module « Import en lot » du lot 8, qui reste exclu du MVP.
3. **Série de jours** : seul le défi du jour la fait avancer.
4. **Onglet Parcours** : il reste visible, « Bientôt disponible », jusqu'au lot 6.
5. **Les huit constats** : toutes les recommandations sont acceptées.

Reste ouvert : le facteur K de l'Elo (32) et la fenêtre d'appariement (200 points) partent sur ces valeurs, modifiables dans `settings` ; à revoir après les premières parties réelles.

## Définition de terminé

- `php artisan test`, Pint, `npm run build` et `npm run test:e2e` passent.
- Un duel complet se joue de la PWA à la base, en direct et en différé, sans WebSocket aussi.
- Aucune réponse du serveur ne contient la bonne réponse avant celle du joueur ; le test dédié passe.
- Chaque valeur de règle vient de `settings` ; aucune n'est écrite dans le code.
- `backend/openapi.yaml` décrit tous les points d'accès du lot ; le test de contrat passe.
- La liste des écarts avec `demo/jeu/index.html` est écrite.
- Le compte rendu liste ce qui est testé, ce qui ne l'est pas, les décisions prises seul et les questions ouvertes.

## Écarts avec `demo/jeu/index.html`

Liste exigée par la définition de terminé, écrite le 8 décembre 2026 après la revue des écrans du joueur. Elle couvre les six écrans de la démo tels que la PWA les montre au lancement (lots 1 à 4 et 8), pas seulement ceux du lot 2. La démo reste le cahier des charges : tout ce qui n'est pas listé ici est voulu identique (ordre, libellés, couleurs, icônes).

### Écarts voulus, déjà décidés ailleurs

- **Coquille** : pas de panneau de présentation ni de badge « Démo » (lot 1). Le bouton de langue n'apparaît que si la construction propose plusieurs langues (`VITE_LOCALES`) : au lancement, le français seul. Son nom pour les lecteurs d'écran commence par le code affiché (« EN, changer de langue »), là où la démo ne disait que « Changer de langue ». La navigation basse est cachée sur l'arrivée, le règlement, les données personnelles et l'écran « Stop ».
- **Accueil, saison** : « Saison {nom} » et ses dates, sans la mention de l'événement « Vodun Days, Ouidah » (lot 1, règle 8 du projet).
- **Accueil, ajouts** : bloc Tournoi sous le défi du jour (lot 8, groupe F), vérification du numéro sous « Ma ville » (lot 4, constat 2), réglages des notifications (lot 8, groupe J). Le défi commencé et pas fini propose « reprends-le ».
- **Accueil, sponsor** : « Saison offerte par » avec le logo et le nom, seulement quand la saison a un sponsor (lot 8, constat 24) ; la démo montrait un emplacement vide.
- **Duel** : pas de mention « adversaire simulé » ; sans adversaire, la partie est enregistrée pour le prochain joueur (décision 1 ci-dessus, constat 8). Question décisive en cas d'égalité (constat 2). Les deux premières règles de l'avant-duel n'ont plus de chiffres (voir plus bas).
- **Résultat** : « Partie enregistrée » sans adversaire et « Partie jouée » en tournoi (décision 1, lot 8). Les tuiles Niveau et Ville se masquent quand le serveur ne les donne pas (défi du jour, défi par lien, tournoi). L'offre de parcours, décidée par le serveur, remplace l'offre fixe de la démo (lot 6, constat 8). Le lien WhatsApp n'apparaît que si le serveur donne un lien de défi.
- **Ligues** : ouverture sur la ligue du joueur ; sponsor compact sous le classement (lot 8, groupe G).
- **Parcours** : « Bientôt disponible » tant que la fonction est coupée (décision 4) ; parcours possédé avec son avancement et « Continuer » vers les étapes (lot 6, groupe E) ; cadeau par champ de pseudo (lot 6, constat 3) ; prix en euros indicatif et « Paiement en francs CFA » (lot 6, constat 2).
- **Carnet** : liens « Règlement du jeu » et « Données personnelles » en bas (lancement, volet légal). Quatorze cartes au lieu des douze de la démo : les parcours « Retour à Ouidah » et « Racines » ajoutent « Arbre du Retour » et « Récade royale ».
- **Écrans sans équivalent dans la démo** : arrivée, téléphone, étapes d'un parcours, paiement, commerce (QR), « Stop ». Ils reprennent les composants de la démo (`cousu`, `btn`, fonds indigo, titres maïs).

### Écarts relevés par la revue, gardés

- **Sous-titre de « Lancer un duel »** : la démo écrit « 7 questions · 8 secondes chacune ». Le nombre de questions et la durée sont des réglages (`settings`) que `/me` ne donne pas ; un texte figé mentirait dès qu'ils changent. À rétablir si `/me` les sert un jour.
- **Règles de l'avant-duel** : « 100 points par bonne réponse » et « Jusqu'à 50 points de bonus de rapidité » deviennent « Des points pour chaque bonne réponse » et « Un bonus pour les réponses rapides », pour la même raison (barème réglable). La troisième règle dit « Chaque duel fait gagner des points à ta ville » : le serveur crédite la ville à chaque duel, victoire ou défaite (constat 1).
- **Phrase sous le classement des Ligues** : « Classement d'exemple… » devient « Chaque duel ajoute des points à ta ville, victoire ou défaite » : le classement est réel (constat 1).
- **Thème dans l'en-tête de question** : « Question 3/7 · Histoire ». Ajout mineur, utile au joueur et à l'offre de parcours, qui porte sur un thème.
- **Formats** : nombres, dates et prix suivent la langue de l'interface (`Intl` avec la langue courante), là où la démo écrivait tout en `fr-FR`.

### Écarts corrigés par la revue du 8 décembre 2026

- « Lancer un duel » de l'accueil lance le duel en un appui, comme la démo ; l'avant-duel reste l'écran de l'onglet Duel.
- Total des cartes de l'accueil porté à 14, le nombre semé par le serveur (la démo comptait ses propres cartes).
- En-tête du défi du jour en titre maïs, comme la démo, au lieu d'un petit texte gris.
- `aria-current="page"` sur l'onglet actif aussi en `/defi` et `/parcours/:id`, comme la démo le posait sur chaque onglet actif.

### Non vérifié

- Le rendu au pixel, les animations et les contrastes réels : la comparaison s'est faite sur le code et les libellés, pas sur des captures côte à côte.
- Le texte clair sur fonds rouge, feuille et lagune, hérité de la démo, n'a pas un contraste suffisant ; la décision de charte est en attente (groupe I).
