# Liste de contrôle du lancement

Lancement : lundi 28 décembre 2026. Liste dressée le 28 novembre 2026, à trente jours ; mise à jour le 6, le 7 et le 9 décembre, puis **le 15 décembre 2026, à treize jours** (neuf avant le gel des déploiements du 24 décembre), sur l'état de `main` au 14 décembre.

Chaque ligne dit son état, si elle bloque le lancement, et sur quoi l'état repose. « Vérifié » veut dire lu ou lancé ce jour-là dans le dépôt ou sur GitHub. Ce qui ne se voit pas depuis le dépôt est rangé à part, en fin de document : je ne peux pas le constater, seulement le signaler.

Les procédures sont dans `infra/README.md` (recette, production, déploiement, sauvegardes, charge) et dans `docs/mise-en-application.md` (VPS, clés des services, questions, juriste) : cette liste ne les répète pas, elle dit où on en est.

## Ce qui a changé depuis le 9 décembre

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

Le code est prêt. Le lancement tient aujourd'hui à huit points, dont aucun n'est du code :

| N° | Point bloquant | Qui | Depuis le 28 nov. |
| --- | --- | --- | --- |
| 1 | ~~Aucun dépôt distant~~ | — | **Fait** |
| 2 | Aucun serveur relié au dépôt : flux `deploy` en échec, secrets absents ; VPS et domaine non visibles depuis le dépôt | Gislain | Inchangé au 15 décembre : aucun secret dans le dépôt |
| 3 | 0 question publiée sur au moins 300 ; aucun valideur culturel désigné | Gislain et le valideur | 249 questions sourcées rédigées, à valider ; aucune liée à la saison Vodun ; rien d'ajouté depuis le 6 décembre |
| 4 | Aucun règlement du jeu, aucun avis juridique sur les lots | Gislain et un juriste | Inchangé ; questions au juriste écrites. Depuis le 12 décembre, le code refuse tout tournoi doté |
| 5 | Règlement et texte sur les données personnelles à faire valider | Gislain et le juriste | Écrans livrés le 7 décembre (`#/reglement`, `#/donnees`), avec un brouillon à compléter dans Réglages |
| 6 | Aucune copie des sauvegardes hors du serveur | Gislain, puis réglage | Inchangé ; procédure écrite |
| 7 | Personne n'est prévenu si le serveur tombe | Gislain, puis réglage | En partie : l'équipe est alertée des erreurs de l'application, pas d'une panne du serveur |
| 8 | SMS : 50 par jour avec le compte textbee actuel | Gislain | **Nouveau** |

Le point 3 a avancé côté rédaction, mais tout dépend maintenant du valideur, qui n'est pas désigné : 300 questions publiées avant le 25 décembre, c'est désormais 30 validées par jour à partir de demain, 16 décembre (19 par jour il y a une semaine). Et les questions de la saison (environ 120 visées) restent à écrire. Le point 2 commande tous les essais restants : sans serveur, rien de ce qui suit n'est vérifiable.

## Technique

| Ligne | État | Bloquant | Preuve, ou ce qui reste |
| --- | --- | --- | --- |
| Tests du backend | Fait | — | Vérifié sur GitHub le 15 décembre : tâche `backend / tests` (Pint, Pest sur PostgreSQL 16) verte sur `93bf3a4`, 1 626 tests |
| Tests de la PWA | Fait | — | Vérifié sur GitHub le 15 décembre : tâche `frontend / build` (types, construction, Playwright) verte sur `93bf3a4`, 107 tests |
| Copie du code hors du poste | Fait | — | Vérifié : dépôt `malcomx2022/Projet-duel` sur GitHub |
| Lot 4 dans `main` | Fait | — | Vérifié le 15 décembre : toutes les branches `lot-4/*` sont contenues dans `main` |
| Images Docker | Publiées par le flux | — | Tâches `images` vertes sur `93bf3a4` le 14 décembre (publication sur `ghcr.io`). Le registre lui-même n'a pas été consulté. FrankenPHP fixé à 1.14.0 depuis le 12 décembre : la 1.14.1 cassait la construction |
| Flux `deploy` | En échec | Oui | Vérifié le 15 décembre : aucune des 34 exécutions sur `main` depuis le 28 novembre n'a abouti (29 échecs, 5 annulées) ; la dernière, sur `93bf3a4`, échoue encore à « Fichiers de déploiement », toutes les autres tâches étant vertes. Le dépôt n'a aucun secret ni aucune variable ; l'environnement `recette` existe (créé par le flux le 28 novembre) mais il est vide, et `production` n'existe pas. Il manque les secrets `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_SSH_KEY`, `DEPLOY_KNOWN_HOSTS`, la variable `SITE_URL` et l'environnement `production` (`docs/mise-en-application.md`, § 1.4) |
| VPS, nom de domaine, DNS, certificat | Inconnu vu d'ici | Oui | Rien dans le dépôt ni sur GitHub ne montre un serveur. Caractéristiques : 4 vCPU, 8 Go, 80 Go NVMe au minimum pour les deux piles (§ 1.1) |
| Environnement de recette | Écrit, pas en service | Oui | Procédure dans `infra/README.md`. Le guide de mise en application dit qu'un vrai SMS textbee a été reçu « en recette » : je ne sais pas sur quelle machine |
| Environnement de production | Décrit | Oui | Même VPS que la recette, dossier `/srv/duel-benin/production/`, déploiement à la main seulement. Reste à créer : `production.env` (secrets distincts de la recette), le DNS du domaine, l'environnement GitHub `production` |
| Lots 5 à 8 fermés au lancement | Fait par réglage | Oui à vérifier | Vérifié dans les données de départ : `features` ferme parcours, achats, tournois, tournois dotés (depuis le 12 décembre) et robot WhatsApp. Coupons, commerçants, API partenaires, webhooks et import en lot n'ont pas d'interrupteur : ils restent inertes sans commerçant, sans clé ni webhook déclarés. À contrôler en recette : aucun écran de la PWA ne les montre |
| Déploiement sans coupure | Fait sur le poste | Non | Six bascules et 1 421 requêtes sans erreur. À refaire par le flux, sur le VPS |
| Retour arrière, automatique et manuel | Fait sur le poste | Non | À refaire depuis GitHub, cible `--rollback` |
| Règle des migrations | Fait | — | Écrite dans `infra/README.md` |
| Charge : 500 duels simultanés | Non démontré | À décider | Sur le poste, après la correction du 5 décembre : à 200 joueurs, médiane de 93 ms, maximum de 2 s. À mesurer sur le VPS, hors des heures de jeu puisque la production partage la machine. À défaut, plafond de duels par heure dans l'administration |
| Sauvegarde quotidienne | Fait | — | Planifiée à 3 h, heure de Cotonou ; 30 jours de conservation |
| Copie des sauvegardes hors du serveur | À faire | Oui | Code prêt (S3). Aucun stockage choisi ; un compartiment par environnement, chez un autre fournisseur que le VPS (§ 2.2) |
| Restauration | Faite sur le poste | Non | 71 Mo en 4,8 s. À refaire sur le VPS |
| Surveillance et alerte | En partie | Oui | Fait : toute erreur (`Log::error` et au-dessus, exceptions non rattrapées, sauvegarde ratée, saison non activée) part sur Telegram ou Discord (`TEAM_ALERT_*`), depuis le 9 décembre ; avant, seul `Log::alert` partait. Les refus HTTP (4xx, 503 de maintenance) ne sont pas signalés. Depuis le 12 décembre, une panne de Redis n'empêche plus l'alerte, et ni la requête SQL ni l'identifiant du joueur ne partent chez ces services. Alertent aussi depuis le 12 décembre : une saison finie restée active, un tournoi que la tâche n'a pas pu ouvrir, une campagne refusée. Aucune alerte n'a encore été vue arriver sur un vrai canal. Manque : un service extérieur qui interroge `/api/v1/health`, seul moyen de savoir que le serveur entier est tombé |
| Journaux consultables après coup | À faire | Non | Les journaux restent dans Docker, sans durée de conservation réglée |
| Secrets hors du dépôt | Fait | — | Git ne suit que `backend/.env.example` et `infra/recette.env.example` |
| Revue de sécurité | Faite | Non | Lot 4, groupe C ; relectures indépendantes des lots 5 à 8 ; revue complète par module le 6 décembre (45 corrections) ; revues fonctionnelles du 9 et du 12 décembre, avec relecture indépendante (PR #16 à #18, `docs/revue-fonctionnelle.md`) |
| Revue des écrans contre les démos | Faite | Non | 8 et 9 décembre, administration et PWA : défauts sérieux et mineurs corrigés (PR #11 et #14) ; écarts gardés justifiés dans les plans des lots 2 et 3. Seconde revue le 12 décembre : sept correctifs (PR #18, `docs/revue-ecrans.md`) ; quatre ajouts absents de la démo d'administration, justifiés dans la PR #18 |
| Paiements en production | Fermés par le code | Non | Depuis le 6 décembre, rien ne se vend en production tant que FedaPay est en bac à sable ; le mode « live » est à coder avant février |
| Avis de sécurité des paquets PHP | À suivre | Non | Non revérifié le 6 décembre |
| Adresse du joueur derrière Traefik | À contrôler | Non | Les limites de débit en dépendent ; jamais contrôlé dans la pile réelle |
| Vérification du téléphone par SMS | Pilote choisi, volume insuffisant | Oui avant le 17 janvier | textbee : 50 SMS par jour avec le compte actuel. Prendre une formule plus haute, ou passer à Twilio ou Infobip (jamais essayés avec un vrai compte) |
| Mesure de l'audience | Code fait, clé à créer | Non | Sans clé PostHog, aucun événement ne part |
| Activation de la saison le 28 décembre | Fait | — | Automatique, toutes les quinze minutes. Tient à ce que le service `scheduler` tourne en production. La clôture, elle, reste manuelle : après le 17 janvier, l'équipe est alertée chaque jour tant que la saison n'est pas close (décision ouverte, plus bas) |
| Compte d'administration de production | À faire le jour de la mise en service | Oui | `admin:create`, puis double authentification |
| Le jeu sur un vrai téléphone | Jamais fait | Oui | Ni l'installation de la PWA ni un réseau mobile lent n'ont été essayés |
| Gel des déploiements | Règle | — | Aucun déploiement après le 24 décembre, sauf correctif |

## Contenu

| Ligne | État | Bloquant | Preuve, ou ce qui reste |
| --- | --- | --- | --- |
| Questions rédigées | 249 sourcées, à valider | Oui | Vérifié le 6 décembre : dix fichiers du canevas (Ouidah, Histoire 2 lots, Géographie 2 lots, Patrimoine, Rites publics, Musique et arts, Gastronomie, Langues), 24 ou 25 questions chacun, colonne `source` remplie partout. Rédigées par une IA à partir des sources citées : chaque réponse reste à vérifier par le valideur. Plus les 12 de la démo (`saison-vodun.json`), sans source. Rien d'ajouté au dépôt depuis (vérifié le 15 décembre) |
| Questions publiées | 0 sur au moins 300 | Oui | Rien n'est importé ni validé. Cible : 300 publiées, dont environ 120 de la saison (estimation, § 3.1) |
| Questions de la saison Vodun | 0 | Oui | Vérifié : la colonne `evenement` est vide dans les 249 questions. Les 40 % de questions d'événement du duel (`duel.event_share`) n'ont rien à tirer |
| Valideur culturel | Non désigné | Oui | Sans lui, la règle 4 interdit de publier. Il conditionne aussi le parcours de Ouidah de février |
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
| Paiements | Fermés au lancement | Non | Ouverture en février. Compte FedaPay en bac à sable à ouvrir maintenant : le contrat de production prend du temps |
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
| Stockage extérieur des sauvegardes, service de surveillance | Aucun défaut possible : sans choix, la ligne reste bloquante |
| Lancer avec moins de 300 questions | À trancher vers le 18 décembre selon l'avancement ; le jeu se ferme seul (`maintenance`) si la banque est insuffisante |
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

Peu de choses, et rien ne bloque le lancement :

| À coder | Pour quand | Bloquant |
| --- | --- | --- |
| Mode « live » de FedaPay | Avant l'ouverture des achats en février | Non |
| Cadeau de parcours : ne plus révéler si un numéro a un compte | Avant l'ouverture des parcours en février | Non |
| Montants des parcours formatés par la langue (« FCFA » et « € » écrits en dur) | Février | Non |
| Double achat après expiration d'un paiement (second paiement à rembourser à la main) | Février, avec le mode live | Non |

## Calendrier, du 6 au 28 décembre

L'ancien calendrier plaçait la recette en service au 7 décembre ; elle ne l'est pas. Ce qui suit rattrape le retard sans toucher au gel du 24.

Au 15 décembre, vu du dépôt et de GitHub, rien des étapes du 8, du 11 et du 14 décembre n'est constaté : le flux `deploy` échoue toujours faute de secrets, et aucune question n'est entrée dans `contenu/questions/` depuis le 6 décembre. Le valideur et le juriste ne se voient pas d'ici. Il reste neuf jours avant le gel du 24 : les étapes du 18 et du 21 décembre en dépendent entièrement.

| Avant le | À faire |
| --- | --- |
| 8 décembre | VPS et domaine commandés ; secrets et environnements GitHub posés ; flux `deploy` vert jusqu'au contrôle de santé de la recette. Valideur désigné ; premier lot de questions de la saison Vodun rédigé. Juriste contacté |
| 11 décembre | Les 249 questions importées en recette et en cours de validation ; recette jouée sur deux vrais téléphones ; bascule et retour arrière depuis GitHub ; stockage S3 et surveillance extérieure branchés ; décision SMS prise et compte ouvert |
| 14 décembre | Test de charge sur le VPS (200 puis 500 joueurs) ; restauration mesurée ; règlement et texte sur les données rédigés ; 100 questions publiées en recette |
| 18 décembre | Textes du règlement et des données personnelles validés et saisis dans Réglages (écrans et suppression du compte livrés le 7 et le 8) ; 200 questions publiées ; point sur le seuil de questions |
| 21 décembre | Production en service sur le même VPS ; questions importées en production ; répétition du lancement sur le VPS, de bout en bout |
| 24 décembre | Gel des déploiements |
| 28 décembre | Lancement ; la saison Vodun s'active seule |

## Ce que je n'ai pas pu vérifier

- Tout ce qui se passe hors du dépôt et de GitHub : l'existence d'un VPS ou d'un domaine, la recette où textbee a été essayé, l'état des démarches (sponsors, lots, juriste, valideur, comptes sociaux, FedaPay).
- Le contenu du registre `ghcr.io` : seule la réussite des tâches de publication est vue.
- La migration `2026_12_12_000001` et les alertes à l'équipe (Telegram, Discord) : vues seulement dans les tests, jamais sur un serveur.
- Les corrections du 6 décembre qui touchent l'exploitation (verrou `flock` autour de Traefik, ref extraite par le flux de production, délai d'arrêt du `scheduler`) ne s'éprouvent que sur le VPS.
- Le jeu sur un vrai téléphone et un réseau mobile béninois ; un vrai SMS en volume ; un événement reçu par PostHog ; une copie vers un vrai stockage S3.
- Les illustrations des cartes et l'exactitude des 12 questions de démonstration.

## Répétition du lancement

Faite le 28 novembre 2026 sur le poste, d'un bout à l'autre, en suivant `infra/README.md` : mise en service en 36 s, 30 duels sans erreur, bascule en 49 s, retour arrière en 58 s. Le détail est dans `docs/plans/lot-4.md`. **À refaire sur le VPS avant le 21 décembre**, avec les deux piles côte à côte.
