# Liste de contrôle du lancement

Lancement : lundi 28 décembre 2026. Liste dressée le 28 novembre 2026, à trente jours ; dernière mise à jour **le 25 décembre 2026, à trois jours, le jeu étant en production**, sur l'état de `main` à `b5f555f`.

Chaque ligne dit son état, si elle bloque le lancement, et sur quoi l'état repose. « Vérifié » veut dire lu ou lancé ce jour-là dans le dépôt ou sur GitHub. « Relevé » veut dire lu par Gislain sur le serveur de production, le 24 décembre. Ce qui ne se voit ni d'un côté ni de l'autre est rangé en fin de document.

Les procédures sont dans `infra/README.md` (recette, production, déploiement, sauvegardes, charge) et dans `docs/mise-en-application.md` (VPS, clés des services, questions, juriste) : cette liste ne les répète pas, elle dit où on en est.

## Ce qui a changé du 15 au 24 décembre

- **La recette est en ligne** (`recette.duelbenin.com`) depuis le 20 décembre : quatre déploiements réussis par le flux `deploy`, le dernier le 23 décembre sur `11c94ef`, contrôle de santé vu d'Internet compris.
- **La production est en service, mais revenue à l'ancienne version.** Déployée par GitHub sur `076f2ed` le 24 décembre à 9 h 26 UTC, elle a été ramenée à `11c94ef` à 15 h 34 UTC : le flux `deploy` a été lancé vers `production` avec la cible `--rollback`. Santé « ok », mais **les correctifs des PR #28 et #29 n'y sont plus**, dont les 81 avis de sécurité corrigés. À redéployer : n° 9.
- Relevé en production le 24 décembre : « Rien de bloquant » au contrôle d'environnement ; 200 questions publiées et 49 à valider ; parcours, achats, tournois, tournois dotés et robot WhatsApp fermés ; aucun parcours, aucun paiement. FedaPay est en mode `live`.
- La recette est sur `b5f555f` depuis le 24 décembre à 15 h 42 UTC, santé « ok » : c'est la version à remettre en production.
- Copie des sauvegardes hors du serveur : Cloudflare R2, configuré en recette et en production selon Gislain. L'arrivée d'une copie reste à constater (n° 4).
- Huit demandes de fusion : Traefik 3.6 (PR #24), import du canevas Excel depuis l'administration (PR #25), outil de contrôle du fichier d'environnement (PR #26), mode live de FedaPay (PR #27), cinq correctifs de la revue (PR #28), double paiement (PR #29), cette liste (PR #30), réglage et essai de la copie des sauvegardes (PR #31).
- Vérifié le 24 décembre : 1 647 tests du backend sur le code de la PR #29 et 109 tests Playwright sur celui de la PR #28 ; contrôles GitHub verts sur les deux.
- Revue complète du 24 décembre (jeu et PWA, administration et paiements, infrastructure, paquets) : aucun défaut n'oblige à fermer la production ; les constats sont dans « Revue du 24 décembre ».

## À faire maintenant, dans l'ordre

Seul ce tableau est à suivre au jour le jour ; le reste du document donne le détail et les preuves. « Sans code » : se règle sur le serveur ou dans Réglages.

### Prévu le 24 décembre : à finir en premier, en commençant par le n° 9

| N° | À faire | Comment | Fait quand |
| --- | --- | --- | --- |
| ~~1~~ | ~~Contrôler le fichier d'environnement de production~~ | `env-serveur.sh` | **Fait** : « Rien de bloquant. » À prévoir seulement : `TEAM_ALERT_*` (n° 6) et `POSTHOG_KEY` |
| ~~2~~ | ~~Savoir quelle version tourne~~ | Déploiement par GitHub | **Fait** : `11c94ef` au dernier passage du flux, donc l'ancienne (n° 9) |
| 3 | Garder les ventes fermées | Relevé : FedaPay est en `live`, donc seules les cases « parcours » et « achats » des Réglages ferment les ventes ; elles sont décochées. Ne pas les cocher avant février. Plus sûr : `FEDAPAY_ENVIRONMENT=sandbox` jusque-là, avec les clés de bac à sable | Les deux cases sont décochées (**vrai le 24 décembre**) |
| 4 | Vérifier que les sauvegardes arrivent dans R2 | R2 est configuré, l'arrivée n'est pas constatée. En production puis en recette : `dc exec app php artisan backup:run`. Si la copie échoue : essai et raison dans `infra/README.md`, « Copie hors du serveur » ; ajouter la ligne `AWS_REQUEST_CHECKSUM_CALCULATION=when_required`, R2 ayant refusé en 2025 l'en-tête ajouté par défaut. Le bouton « Tester » d'Intégrations n'essaie pas ce stockage | « …copiée hors du serveur », et le fichier est dans le compartiment, sans accès public |
| 5 | Surveillance extérieure | Un service qui interroge `https://duelbenin.com/api/v1/health` chaque minute | Une alerte d'essai est reçue |
| 6 | Alerte d'équipe Telegram ou Discord | `TEAM_ALERT_*`, puis redéployer | Un message est vu sur le canal |
| 7 | Textes légaux | Compléter les `[à préciser]` (exploitant, contact) dans Réglages. Les faire relire par le juriste ; aucun lot annoncé avant sa réponse | Plus aucun crochet dans `#/reglement` et `#/donnees` |
| 8 | Faire valider les 49 questions restantes | Le valideur culturel publie, pas le rédacteur. 200 sont déjà publiées : confirmer que c'est bien lui qui les a validées (règle 4) | Aucune question « À valider » |
| **9** | **Remettre en production la version corrigée** | Flux `deploy`, « Run workflow », environnement `production`, cible `b5f555f6bd6e4a103ec4ca629a150eb8ea34fddc` (celle de la recette). Pas `--rollback`. Rien à migrer | La dernière ligne du flux dit `Déployé : …b5f555f…` |

Essais du n° 9, en recette : jouer un duel complet ; ouvrir deux liens de défi l'un après l'autre dans le même onglet ; ouvrir Réglages dans deux onglets, changer un réglage différent dans chacun, et vérifier que les deux restent.

### Le 25 et le 26 décembre

| N° | À faire | Comment | Fait quand |
| --- | --- | --- | --- |
| 10 | Duel complet entre deux vrais téléphones, sur réseau mobile | En production, avec le lien WhatsApp et l'installation de la PWA. Marquer ces comptes « équipe » (n° 16) | Résultat affiché des deux côtés |
| 11 | Un vrai SMS de vérification | Formule textbee au-dessus de 50 par jour, ou Twilio / Infobip | Code reçu, numéro vérifié |
| 12 | Budget des campagnes SMS à 0 | Réglages, sans code : 500 par jour aujourd'hui, sur le même quota que les codes de vérification | Le réglage vaut 0 |
| 13 | Adresse réelle des joueurs, et plafond d'inscriptions | S'inscrire depuis deux réseaux et vérifier que l'application voit deux adresses. Puis `DUEL_PLAYER_CREATION_PER_HOUR=3000` dans `production.env` et redéployer | Deux adresses différentes, plafond relevé |
| 14 | Test de charge, **en recette, la nuit** | `infra/README.md`, 200 puis 500 duels. La recette partage la machine de la production | Moins de 1 % d'erreurs, 95 % des réponses sous 500 ms ; sinon plafonner les duels par heure |
| 15 | Restauration et retour arrière | `infra/README.md` : restaurer sur une base à côté ; `--rollback` depuis GitHub, en recette. Le retour arrière a déjà marché en production le 24 décembre (87 s, santé « ok ») : ne pas l'y refaire | Temps noté ; un duel en cours n'est pas coupé |

### Le 27 décembre au soir

| N° | À faire | Comment | Fait quand |
| --- | --- | --- | --- |
| 16 | Marquer les comptes d'essai « équipe » | Module Joueurs, ou `php artisan players:staff <identifiant>` | Ils ne sont plus dans les classements |
| 17 | Remettre les niveaux à 1200 | Sauvegarde d'abord, puis `update players set elo = 1200 where elo <> 1200;` et `php artisan leaderboards:rebuild`. Sans cela, les niveaux d'essai comptent dans la saison Vodun | Aucun joueur à un autre niveau |
| 18 | Vérifier la saison | Vodun est « Programmée » en production, et `scheduler` tourne | Elle s'active seule à 0 h, heure de Cotonou |
| 19 | Part des questions d'événement | Compter les questions Vodun publiées. Réglages, `duel.event_share` à 0 tant qu'il n'y en a pas une quarantaine : aucune des 249 du dépôt n'est liée à Vodun | Le réglage vaut 0 |
| 20 | Décider d'ouvrir ou non | 200 questions publiées le 24 décembre, 249 au mieux après le n° 8. Il en faut 7 pour qu'un duel se tire ; l'objectif était de 300 | Décision écrite |

## Revue du 24 décembre

Lecture du code par deux relectures séparées et une troisième sur l'infrastructure ; les constats « Important » ont été relus dans le code. Tous sont corrigés dans `main` et en recette (PR #28 et #29), **mais plus en production depuis le retour arrière du 24 décembre** (n° 9) ; les autres restent ouverts.

| Gravité | Constat | Où | Correctif | Pour quand |
| --- | --- | --- | --- | --- |
| Important | 82 avis de sécurité sur 22 paquets PHP. Ceux qui touchent un jeu ouvert à tous : corps JSON qui sature Laravel, adresse du joueur falsifiable par un en-tête, envoi de fichier piégé (Symfony) | `backend/composer.lock` | Mise à jour de 23 paquets, sans changer de version majeure. **Essayée le 24 décembre dans une copie : 1 639 tests réussis, 1 avis restant** (lecture d'un fichier Excel piégé, réservée à l'équipe ; pas de version 4 corrigée) | **Corrigé** (PR #28) |
| Important | Deux duels qui finissent au même instant entre les deux mêmes villes, en ordre inverse, peuvent se bloquer : erreur 500 sur la dernière réponse. Seulement saison active. Blocage reproduit en SQL, pas dans l'application | `DuelEngine.php`, `finalize()` | Créditer les deux villes toujours dans le même ordre | **Corrigé** (PR #28) |
| Important | Réglages : enregistrer depuis un onglet ouvert plus tôt réécrit toutes les clés, donc défait le changement d'un autre (maintenance, achats) | `ManageSettings.php`, `save()` | N'écrire que les clés modifiées. | **Corrigé** (PR #28) |
| Important | Un second lien de défi ouvert dans le même onglet ne lance rien | `Duel.vue`, `onMounted` | Suivre le paramètre de l'adresse | **Corrigé** (PR #28) |
| Important | Le défi du jour reste « terminé » le lendemain si l'accueil est resté ouvert ; la série peut se perdre | `Accueil.vue` | Relire au retour au premier plan | **Corrigé** (PR #28) |
| Important | Second paiement encaissé et non livré : simple avertissement, ni alerte ni ligne « À traiter » | `Trails.php`, `Payments.php`, `Dashboard.php` | Alerte d'équipe et ligne « à rembourser » ; avant un nouvel achat, les paiements restés ouverts ou abandonnés sont relus chez FedaPay | **Corrigé** (PR #29) |
| Mineur | Adversaire parti : deux minutes d'attente après la dernière question | `DuelEngine.php`, `settle()` | Sans code : `duel.resume_seconds` à 60 | À décider |
| Mineur | Une mise à jour de la PWA n'apparaît qu'à l'ouverture suivante | `vite.config.ts` | Recharger hors d'un duel ; d'ici là, garder l'API compatible | Après le lancement |
| Mineur | Le tirage ne tient pas compte des questions déjà vues | `QuestionDraw.php` | Préférer les questions non vues | Après le lancement |
| Mineur | Import Excel : une formule, une heure ou un pourcentage est mal lu ; un très gros fichier épuise la mémoire | `QuestionImporter.php` | Refuser ces cellules, arrêter la lecture à 500 lignes. D'ici là : colonnes de réponses au format Texte | Après le lancement |
| Mineur | Webhooks sortants : l'adresse vérifiée n'est pas forcément celle appelée | `DeliverWebhook.php` | Retirer l'option `stream` | Avant le premier partenaire |
| Mineur | Le code accepte `live` hors production ; seul `env-serveur.sh` le signale | `FedaPayGateway.php` | Refuser | Avant février |
| Exploitation | Journaux Docker sans limite de taille, et images d'anciennes versions jamais effacées : le disque se remplit | `infra/` | Surveiller `df -h` ; limite de taille dans `/etc/docker/daemon.json`, hors des heures de jeu (redémarre Docker) | Janvier |

Vérifié et sain, par lecture : la bonne réponse ne part pas avant la réponse du joueur ; doubles réponses refusées ; minuit compté à l'heure de Cotonou ; montants et statuts de paiement relus côté serveur ; rôles, double authentification et journal d'audit ; auteur différent du valideur.

## Ce qui a changé du 9 au 15 décembre

- Trois demandes de fusion entrées dans `main`, toutes issues de revues du code, sans nouvelle fonction :
  - PR #16 (9 décembre au soir) : revue fonctionnelle (`docs/revue-fonctionnelle.md`) et ses quatre correctifs bloquants. Un refus de l'API pendant la recherche d'un duel ramène à l'avant-duel avec son message ; le plafond d'inscriptions par adresse passe de 30 à 300 par heure ; français seul au lancement (une migration retire l'anglais d'une base déjà remplie) ; toute erreur part en alerte à l'équipe.
  - PR #17 (12 décembre) : relecture indépendante de la PR #16. L'alerte part même si Redis est en panne, sans requête SQL ni identifiant de joueur ; une saison non activée n'alerte qu'une fois par jour. FrankenPHP est fixé à 1.14.0 : la 1.14.1 du 12 décembre ne construisait plus l'image.
  - PR #18 (14 décembre) : revue des écrans (7 correctifs) et seconde revue fonctionnelle (18 correctifs). Ce qui touche le lancement : les tournois dotés sont fermés par un interrupteur tant que l'avis juridique n'est pas reçu ; une saison finie et restée active alerte l'équipe chaque jour ; les notifications entrantes de paiement et de SMS passent pendant la maintenance ; une migration (`2026_12_12_000001`) est à passer en recette.
- Vérifié le 15 décembre : sur `93bf3a4`, la tâche `backend / tests` passe 1 626 tests, `frontend / build` 107 tests Playwright, et les deux images sont construites.
- Rien n'a bougé sur les points bloquants : le flux `deploy` échoue toujours (trois exécutions de plus depuis le 9 décembre, aucune réussite) ; aucune question n'est entrée dans `contenu/questions/` ; ni valideur ni avis juridique ne se voient depuis le dépôt.

## Ce qui a changé du 7 au 9 décembre

- Revue complète des écrans (administration et PWA) comparés aux démos : trois défauts sérieux corrigés (PR #11, fusionnée le 8 décembre), puis tous les défauts mineurs (PR #14, fusionnée le 9 décembre). Les écarts gardés et leurs raisons sont dans `docs/plans/lot-2.md` et `docs/plans/lot-3.md`.
- Suppression du compte à la demande du joueur (8 décembre) ; le journal d'audit ne garde plus le pseudo des joueurs, l'écran le lit dans la table des joueurs (9 décembre).
- Deux décisions du 9 décembre (`docs/plans/lot-3.md`) : un lot dont le gagnant a supprimé son compte ne peut plus être marqué remis, il se reprend et repart au suivant ; une traduction anglaise saisie par le valideur reste servie sans seconde relecture, à revoir avant de livrer l'anglais.
- Vérifié le 9 décembre : sur `9cea4e9`, Pest, Pint, Playwright, la PWA et les deux images sont verts sur GitHub. En local, le 8 décembre : 1 586 tests du backend et 103 de la PWA.
- Les tests d'un autre dossier de travail du dépôt partageaient la base `duel_benin_test` et faisaient échouer ceux-ci en plein passage. `backend/phpunit.xml` reste sur `duel_benin_test` ; un second dossier doit lancer ses tests avec la variable `DB_DATABASE=duel_journal_test`.
- Rien n'a bougé sur les huit points bloquants : flux `deploy` toujours en échec, aucune question publiée, aucun valideur désigné, aucun avis juridique.

## Ce qui a changé du 6 au 7 décembre

- Revue complète du code, module par module (duel, joueurs et SMS, paiements, administration, contenu et exploitation, PWA) : 45 bugs corrigés, chacun avec son test (commit `147df4e`, dans `main`). Les plus lourds : un adversaire supprimé bloquait le joueur dans son duel ; le joueur qui avait fini le premier perdait la question décisive ; une alerte anti-triche levée à la clôture d'un tournoi était effacée ; un valideur pouvait publier une question qu'il venait de modifier ; l'écran de duel restait figé si une question ne se chargeait pas.
- Vérifié le 7 décembre : sur `7fe318c`, Pest, Pint, Playwright, la PWA et les deux images sont verts sur GitHub. En local : 1 560 tests du backend et 92 de la PWA.
- Décision du 7 décembre : plafond de codes SMS par adresse porté de 10 à 200 par jour (migration ; un réglage déjà changé n'est pas touché). Une adresse d'opérateur mobile est partagée par des milliers de joueurs.
- Décision du 7 décembre : traduire une question « À valider » note le traducteur comme dernier éditeur (il ne peut plus la valider) ; la question ne repasse pas en brouillon.
- Codes d'événement des saisons suivantes ajoutés (Royaumes, Langues et proverbes, Rentrée, Musique et diaspora).

## Ce qui a changé du 28 novembre au 6 décembre

- Le dépôt GitHub existe (`malcomx2022/Projet-duel`) et `main` contient tout le lot 4 : aucune branche n'a de commit absent de `main` (vérifié le 6 décembre).
- L'intégration continue tourne sur GitHub : le 5 décembre, Pest, Pint, Playwright, la construction de la PWA et des deux images sont verts dans le flux `deploy`.
- **Le flux `deploy` échoue à chaque poussée** : aucune réussite en 21 exécutions sur `main` depuis le 28 novembre ; chaque déploiement tenté s'arrête à l'étape « Fichiers de déploiement » (`ssh` lancé sans adresse). Les secrets `DEPLOY_*` ne sont pas posés : rien n'a encore été déployé par GitHub.
- Décision du 5 décembre : recette et production sur **un seul VPS**, deux piles derrière un Traefik commun.
- Les lots 5 à 8 sont dans `main`, fermés au lancement par le réglage `features` (`trails`, `purchases`, `tournaments` à `false`) ; décision du 1er décembre : parcours et achats ouverts en février.
- Requêtes lentes sous charge corrigées le 5 décembre (verrou d'appariement, compteur des questions).
- Pilote SMS textbee choisi, Twilio et Infobip prêts en relais ; alerte de l'équipe sur Telegram ou Discord quand un SMS ne part pas ou qu'une erreur grave est journalisée.
- Canevas Excel des questions (`contenu/questions/canevas-questions.xlsx`), lu par `questions:import`.
- Sources de Ouidah inventoriées (`contenu/sources/ouidah/`) : elles servent au parcours de février, et peuvent nourrir des questions.
- Cible de questions revue dans `docs/mise-en-application.md` : au moins 300 publiées, dont environ 120 de la saison, au lieu de 500.
- Le 6 décembre, 249 questions sourcées sont entrées dans `contenu/questions/` (dix fichiers Excel, sept thèmes), avec le registre des sources `contenu/sources/registre-sources.md`. Elles sont « À valider » et aucune n'est encore importée ni publiée.

## En une page

Les huit points bloquants du 6 décembre, au 24 décembre :

| N° | Point | Qui | État |
| --- | --- | --- | --- |
| 1 | ~~Dépôt distant~~ | — | **Fait** |
| 2 | ~~Serveur relié au dépôt~~ | — | **Fait** : recette le 20 décembre, production le 24 |
| 3 | Questions publiées, valideur culturel | Gislain et le valideur | **200 publiées** en production, 49 à valider (relevé) ; aucune des 249 n'est liée à Vodun. Nom du valideur non connu d'ici |
| 4 | Avis juridique sur les lots | Gislain et un juriste | Aucun avis dans le dépôt ; tournois dotés refusés par le code |
| 5 | Règlement et données personnelles | Gislain et le juriste | Écrans en place, textes à compléter et à faire valider |
| 6 | Copie des sauvegardes hors du serveur | Gislain | Cloudflare R2 configuré (dit par Gislain) ; une copie reste à voir arriver. **Urgent** : la base contient de vraies données |
| 7 | Être prévenu si le serveur tombe | Gislain | À faire : `TEAM_ALERT_*` absent de la production (relevé) ; surveillance extérieure à confirmer |
| 8 | Volume de SMS | Gislain | À confirmer : 50 par jour au dernier état connu |

Les points 3 à 8 bloquaient la mise en service ; elle a eu lieu, ils bloquent maintenant l'ouverture au public du 28.

## Technique

| Ligne | État | Bloquant | Preuve, ou ce qui reste |
| --- | --- | --- | --- |
| Tests du backend | Fait | — | Vérifié le 24 décembre : 1 647 tests verts sur le code de la PR #29 |
| Tests de la PWA | Fait | — | Vérifié le 24 décembre : 109 tests Playwright verts sur le code de la PR #28 ; la PWA n'a pas changé depuis |
| Copie du code hors du poste | Fait | — | Vérifié : dépôt `malcomx2022/Projet-duel` sur GitHub |
| Lot 4 dans `main` | Fait | — | Vérifié le 15 décembre : toutes les branches `lot-4/*` sont contenues dans `main` |
| Images Docker | Publiées par le flux | — | Au 24 décembre : `b5f555f` en recette, `11c94ef` en production |
| Flux `deploy` | Fait en recette et en production | Non | Production déployée par le flux le 24 décembre, puis ramenée en arrière par `--rollback`. La variable `SITE_URL` de la recette portait un point final en trop (`recette.duelbenin.com.`) : sans effet constaté, à nettoyer |
| VPS, nom de domaine, DNS, certificat | Fait en recette | — | `https://recette.duelbenin.com` répond, certificat accepté par le flux. `duelbenin.com` et `www` : à vérifier dans un navigateur |
| Environnement de recette | En service | — | Santé « ok » (base, cache, file) au déploiement de `b5f555f`, le 24 décembre |
| Environnement de production | En service, **ancienne version** | Oui | Santé « ok » le 24 décembre à 15 h 34 UTC, sur `11c94ef`. Remettre `b5f555f` avant le 28 (n° 9) |
| Lots 5 à 8 fermés au lancement | Fait | — | Relevé en production le 24 décembre : `features` ferme parcours, achats, tournois, tournois dotés (depuis le 12 décembre) et robot WhatsApp. Coupons, commerçants, API partenaires, webhooks et import en lot n'ont pas d'interrupteur : ils restent inertes sans commerçant, sans clé ni webhook déclarés. À contrôler à l'œil : aucun écran de la PWA ne les montre |
| Déploiement sans coupure | Fait sur le poste | Non | Six bascules et 1 421 requêtes sans erreur. À refaire par le flux, sur le VPS |
| Retour arrière, automatique et manuel | Fait | Non | Manuel : fait depuis GitHub, en production, le 24 décembre (87 s). Automatique : essayé sur le poste seulement |
| Règle des migrations | Fait | — | Écrite dans `infra/README.md` |
| Charge : 500 duels simultanés | Non démontré | À décider | Sur le poste, après la correction du 5 décembre : à 200 joueurs, médiane de 93 ms, maximum de 2 s. À mesurer sur le VPS, hors des heures de jeu puisque la production partage la machine. À défaut, plafond de duels par heure dans l'administration |
| Sauvegarde quotidienne | Fait | — | Planifiée à 3 h, heure de Cotonou ; 30 jours de conservation |
| Copie des sauvegardes hors du serveur | Configurée, non constatée | Oui | Cloudflare R2, en recette et en production, selon Gislain. Le contrôle d'environnement dit que les lignes sont remplies, pas que les copies arrivent : n° 4. Un compartiment par environnement |
| Restauration | Faite sur le poste | Non | 71 Mo en 4,8 s. À refaire sur le VPS |
| Surveillance et alerte | En partie | Oui | Fait : toute erreur (`Log::error` et au-dessus, exceptions non rattrapées, sauvegarde ratée, saison non activée) part sur Telegram ou Discord (`TEAM_ALERT_*`), depuis le 9 décembre ; avant, seul `Log::alert` partait. Les refus HTTP (4xx, 503 de maintenance) ne sont pas signalés. Depuis le 12 décembre, une panne de Redis n'empêche plus l'alerte, et ni la requête SQL ni l'identifiant du joueur ne partent chez ces services. Alertent aussi depuis le 12 décembre : une saison finie restée active, un tournoi que la tâche n'a pas pu ouvrir, une campagne refusée. Aucune alerte n'a encore été vue arriver sur un vrai canal. Manque : un service extérieur qui interroge `/api/v1/health`, seul moyen de savoir que le serveur entier est tombé |
| Journaux consultables après coup | À faire | Non | Les journaux restent dans Docker, sans durée de conservation réglée |
| Secrets hors du dépôt | Fait | — | Git ne suit que `backend/.env.example` et `infra/recette.env.example` |
| Revue de sécurité | Faite | Non | Lot 4, groupe C ; relectures indépendantes des lots 5 à 8 ; revue complète par module le 6 décembre (45 corrections) ; revues fonctionnelles du 9 et du 12 décembre, avec relecture indépendante (PR #16 à #18, `docs/revue-fonctionnelle.md`) |
| Revue des écrans contre les démos | Faite | Non | 8 et 9 décembre, administration et PWA : défauts sérieux et mineurs corrigés (PR #11 et #14) ; écarts gardés justifiés dans les plans des lots 2 et 3. Seconde revue le 12 décembre : sept correctifs (PR #18, `docs/revue-ecrans.md`) ; quatre ajouts absents de la démo d'administration, justifiés dans la PR #18 |
| Paiements en production | Fermés | Non | Relevé le 24 décembre : FedaPay en `live`, mais « parcours » et « achats » décochés, aucun parcours, aucun paiement. Seules ces deux cases ferment les ventes (n° 3). Avant de les cocher : remettre la version corrigée (n° 9), poser `TEAM_ALERT_*`, écrire la procédure de remboursement, essayer un petit achat réel |
| Avis de sécurité des paquets | Corrigé, **plus en production** | Oui avant le 28 | 82 avis sur 22 paquets PHP ramenés à 1 (lecture d'un fichier Excel piégé, réservée à l'équipe) ; la production est revenue à la version qui en a 82 (n° 9). Côté PWA : 1 avis modéré sur les paquets livrés, dans un outil de construction |
| Adresse du joueur derrière Traefik | À contrôler | Non | Les limites de débit en dépendent ; jamais contrôlé dans la pile réelle |
| Vérification du téléphone par SMS | Pilote choisi, volume insuffisant | Oui avant le 17 janvier | textbee : 50 SMS par jour avec le compte actuel. Prendre une formule plus haute, ou passer à Twilio ou Infobip (jamais essayés avec un vrai compte) |
| Mesure de l'audience | Code fait, clé à créer | Non | `POSTHOG_KEY` absente de la production (relevé) : aucun événement ne part |
| Activation de la saison le 28 décembre | Fait | — | Automatique, toutes les quinze minutes. Tient à ce que le service `scheduler` tourne en production. La clôture, elle, reste manuelle : après le 17 janvier, l'équipe est alertée chaque jour tant que la saison n'est pas close (décision ouverte, plus bas) |
| Compte d'administration de production | À confirmer | Oui | `admin:create`, puis double authentification |
| Le jeu sur un vrai téléphone | Jamais fait | Oui | Ni l'installation de la PWA ni un réseau mobile lent n'ont été essayés |
| Gel des déploiements | **En vigueur** | — | Aucun déploiement en production jusqu'au 28, sauf correctif qui touche les joueurs |

## Contenu

| Ligne | État | Bloquant | Preuve, ou ce qui reste |
| --- | --- | --- | --- |
| Questions rédigées | 249 sourcées, à valider | Oui | Vérifié le 6 décembre : dix fichiers du canevas (Ouidah, Histoire 2 lots, Géographie 2 lots, Patrimoine, Rites publics, Musique et arts, Gastronomie, Langues), 24 ou 25 questions chacun, colonne `source` remplie partout. Rédigées par une IA à partir des sources citées : chaque réponse reste à vérifier par le valideur. Plus les 12 de la démo (`saison-vodun.json`), sans source. Rien d'ajouté au dépôt depuis (vérifié le 24 décembre) |
| Questions publiées | 200 sur 249 | Non | Relevé en production le 24 décembre ; 49 à valider. Objectif de 300 non atteint (estimation, § 3.1) : décision au n° 20 |
| Questions de la saison Vodun | 0 | Oui | Vérifié : la colonne `evenement` est vide dans les 249 questions. Les 40 % de questions d'événement du duel (`duel.event_share`) n'ont rien à tirer |
| Valideur culturel | À confirmer | Oui | 200 questions sont publiées : dire par qui elles ont été validées, la règle 4 l'exige. Il conditionne aussi le parcours de Ouidah de février |
| Documents de référence | Classés | Non | `contenu/sources/registre-sources.md` (décision du 6 décembre : seules les sources « citables » ou une page publique vont dans la colonne `source`) ; `contenu/sources/ouidah/` pour Ouidah. Aucun accord de guide signé déposé |
| Outil de rédaction | Fait | — | Canevas Excel et `questions:import` : une source exigée, un auteur distinct du valideur, rien n'est publié à l'import. Depuis le 12 décembre, un code d'événement inconnu est refusé, et 300 brouillons se soumettent d'un coup ; la période de validité se saisit dans le formulaire, pas encore dans le canevas |
| Saison Vodun programmée | Fait | — | Du 28 décembre 2026 au 17 janvier 2027 |
| Dates des Vodun Days citées dans une question | À faire valider | Non | « Du 2 au 9 janvier 2027 » : à confirmer à l'annonce officielle |
| 14 cartes | Fait côté données | Non | Dix à gagner en duel, quatre exclusives aux parcours (`DatabaseSeeder`) ; le carnet de la PWA en compte quatorze depuis le 9 décembre. Illustrations non contrôlées |
| Langues | Français seul au lancement | — | Décision du projet |

## Légal

| Ligne | État | Bloquant | Preuve, ou ce qui reste |
| --- | --- | --- | --- |
| Règlement du jeu et des lots | Brouillon en place | Oui | Écran `#/reglement`, lien sur l'arrivée et le carnet. Texte modifiable dans Administration › Réglages, sans déploiement. Les crochets `[à préciser]` (exploitant, contact) et la clause des lots attendent le juriste |
| Avis juridique sur les lots, LNB | À faire | Oui avant d'annoncer un lot | Questions prêtes (§ 3.2). Tant que la réponse n'est pas écrite : aucun lot annoncé, aucun tournoi doté. Le code le garantit depuis le 12 décembre : interrupteur « Tournois dotés » coupé dans Réglages |
| Information sur les données personnelles | Brouillon en place | Oui | Écran `#/donnees`, même circuit. Le brouillon décrit ce que le code garde vraiment (pseudo, ville, empreinte d'appareil, numéro, PostHog sans adresse IP, pseudo du gagnant envoyé au partenaire du lot, journaux effacés après 90 jours) ; durée de conservation et droits à faire valider |
| Déclaration à l'APDP | À faire dire par le juriste | À faire dire | Question de droit |
| Suppression d'un compte à la demande | Codée le 8 décembre | Non | Bouton « Supprimer mon compte » sous le texte sur les données (`DELETE /api/v1/me`) : pseudo remplacé, numéro, empreinte d'appareil, accord aux campagnes, jetons et abonnements effacés ; duels et paiements gardés sous un simple identifiant. Au juriste : dire si cela suffit, et la durée de garde des paiements |
| Entité qui exploite et facture le jeu | Non décidée | Oui pour signer un sponsor | Question ouverte |
| Marque « Vodun Days » | Respectée dans le code | Non | Étiquette d'événement seulement |
| Nom d'expéditeur des SMS | Dépend du fournisseur | Avant le 17 janvier | Impossible avec textbee (numéro affiché). Avec Twilio ou Infobip : démarche de plusieurs jours à quelques semaines |

## Commercial

| Ligne | État | Bloquant | Preuve, ou ce qui reste |
| --- | --- | --- | --- |
| Sponsors signés | Aucun dans les données | À décider | Le jeu se lance sans, mais c'est le sponsor qui le finance |
| Lots de la saison Vodun | Aucun dans les données | Oui avant de les annoncer | Pas de sponsor, pas de lot ; et pas d'annonce avant l'avis juridique |
| Paiements | Fermés au lancement | Non | Ouverture en février. FedaPay est en `live` selon Gislain ; aucun paiement réel n'a été essayé |
| Nom de domaine et comptes sociaux | À vérifier | Oui pour le domaine | Question ouverte |
| Annonce du lancement | Hors du dépôt | — | Rien à constater ici |

## Décisions à prendre

| Décision | Par défaut si rien n'est décidé |
| --- | --- |
| Que faire si le VPS ne tient pas la charge mesurée | Plafonner les duels par heure depuis l'administration |
| ~~Production et recette sur le même VPS, ou deux~~ | **Décidé le 5 décembre : un seul** |
| SMS au lancement : textbee avec une formule plus haute, ou Twilio / Infobip | Aucun défaut : à 50 SMS par jour, la vérification des numéros sature dès les premiers jours |
| Réserver les classements aux numéros vérifiés | Non : tout le monde est classé, seuls les lots exigent un numéro |
| Durée de vie des jetons des joueurs | Sans expiration |
| Seuil d'alerte des comptes complices | 5 duels entre les deux mêmes comptes en une heure |
| ~~Stockage extérieur des sauvegardes~~ | **Décidé : Cloudflare R2** |
| Service de surveillance | Aucun défaut possible : sans choix, la ligne reste bloquante |
| Lancer avec moins de 300 questions | À trancher le 27 décembre au soir ; le jeu se ferme seul (`maintenance`) si la banque est insuffisante |
| Clôture d'une saison finie : automatique le lendemain, ou manuelle | Manuelle ; l'équipe est alertée chaque jour tant que la saison reste active |
| Publication réservée au valideur culturel (règle 4) | Non : l'administrateur peut publier, et `questions:import --author` accepte un nom libre |
| Lot 8 : qui ouvre tournois, scan QR et coupons, et quand | Tout reste fermé ou inerte |
| Signalement d'une question par le joueur : écran à ajouter, ou règle abandonnée | Pas d'écran dans la PWA : aucun joueur ne peut signaler une question |
| ~~Plafond de codes SMS par adresse~~ | **Décidé le 7 décembre : 200 par jour** (au lieu de 10) |
| ~~Question traduite : retour en brouillon ou non~~ | **Décidé le 7 décembre : non**, le traducteur ne peut simplement plus la valider |
| ~~Lot dont le gagnant a supprimé son compte~~ | **Décidé le 9 décembre** : plus de remise possible, l'administrateur reprend le lot et l'attribue au suivant |
| ~~Traduction anglaise sans seconde relecture~~ | **Décidé le 9 décembre** : gardée en l'état jusqu'à la livraison de l'anglais |

Les autres décisions ouvertes par la seconde revue (budgets SMS au-dessus du quota textbee, classement des joueurs, défi du jour et villes, limites d'appareil, bilans des sponsors, traductions) sont dans `docs/revue-fonctionnelle.md`, § 5.3.

## Reste à coder

Le mode « live » de FedaPay est codé depuis le 23 décembre (jamais essayé avec un vrai compte). Les correctifs de la revue du 24 décembre sont plus haut. Restent :

| À coder | Pour quand | Bloquant |
| --- | --- | --- |
| Cadeau de parcours : ne plus révéler si un numéro a un compte | Avant l'ouverture des parcours en février | Non |
| Montants des parcours formatés par la langue (« FCFA » et « € » écrits en dur) | Février | Non |
| Double achat après expiration : le cas est signalé, le remboursement reste manuel (FedaPay ne rembourse que MTN Mobile Money) | Procédure pour Moov et carte à écrire avant l'ouverture des ventes | Non |

## Calendrier

L'ancien calendrier (6 au 28 décembre) est dépassé : la recette, prévue le 8, est en ligne depuis le 20, et la production se déploie par GitHub depuis le 24. Le calendrier à suivre est « À faire maintenant », en tête du document. Repères :

| Date | Repère |
| --- | --- |
| 24 décembre | Gel des déploiements, sauf correctif |
| 27 décembre au soir | Comptes d'essai, niveaux, saison, décision d'ouvrir |
| 28 décembre, 0 h | La saison Vodun s'active seule |
| 17 janvier | Fin de la saison Vodun ; clôture manuelle |

## Ce que je n'ai pas pu vérifier

- La production, à l'écran : le réseau de ma session bloque `duelbenin.com` et `recette.duelbenin.com`. Une version déployée à la main sur le serveur après le 24 décembre à 15 h 34 UTC ne se verrait pas d'ici. Je m'appuie sur le contrôle de santé du flux et sur les relevés de Gislain. Comptes, sauvegardes et réglages autres que les fonctionnalités : à lire sur place.
- Un vrai paiement FedaPay, et son remboursement : jamais essayés.
- Tout ce qui se passe hors du dépôt et de GitHub : l'existence d'un VPS ou d'un domaine, la recette où textbee a été essayé, l'état des démarches (sponsors, lots, juriste, valideur, comptes sociaux, FedaPay).
- Le contenu du registre `ghcr.io` : seule la réussite des tâches de publication est vue.
- La migration `2026_12_12_000001` et les alertes à l'équipe (Telegram, Discord) : vues seulement dans les tests, jamais sur un serveur.
- Les corrections du 6 décembre qui touchent l'exploitation (verrou `flock` autour de Traefik, ref extraite par le flux de production, délai d'arrêt du `scheduler`) ne s'éprouvent que sur le VPS.
- Le jeu sur un vrai téléphone et un réseau mobile béninois ; un vrai SMS en volume ; un événement reçu par PostHog ; une copie reçue par Cloudflare R2.
- Les illustrations des cartes et l'exactitude des 12 questions de démonstration.

## Répétition du lancement

Faite le 28 novembre 2026 sur le poste, d'un bout à l'autre, en suivant `infra/README.md` : mise en service en 36 s, 30 duels sans erreur, bascule en 49 s, retour arrière en 58 s. Le détail est dans `docs/plans/lot-4.md`. À refaire sur le VPS, en recette : n° 14 et 15 de « À faire maintenant ».
