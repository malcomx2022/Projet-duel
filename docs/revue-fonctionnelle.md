# Revue fonctionnelle des modules, des intégrations et des parcours

Faite le 9 décembre 2026, sur `main` après la fusion de la PR #15, en lisant le code (rien n'a été exécuté, sauf la lecture de la CI sur GitHub). Elle complète `docs/lancement.md`, qui fait l'état du lancement : ici, on regarde si chaque parcours va jusqu'au bout, et où il s'arrête.

Repères : **[vérifié]** relu dans le code le 9 décembre ; **[relu]** constaté par une relecture du parcours, avec `fichier:ligne`, sans seconde lecture ; **[supposé]** déduit, pas constaté.

## 1. Modules et fonctionnalités

### 1.1 Le jeu (PWA, 12 écrans)

| Écran | Adresse | Fonctionnalités |
| --- | --- | --- |
| Arrivée | `#/bienvenue` | Inscription sans compte (pseudo, ville) ; un lien de défi ou un QR ouvert sans compte est gardé, puis repris après l'inscription |
| Accueil | `#/` | Défi du jour et série de jours, sponsor de la saison, bloc tournoi, changement de ville, notifications, entrée vers la vérification du téléphone |
| Duel | `#/duel`, `#/defi/:id` | Recherche d'un adversaire (10 s), duel direct ou différé, 7 questions de 8 s, question décisive, résultat, partage du défi par WhatsApp, reprise d'un duel interrompu |
| Ligues | `#/ligues` | Classement des villes de la saison |
| Parcours, étapes | `#/parcours`, `#/parcours/:id` | Catalogue, achat ou cadeau, étapes validées par QR. « Bientôt disponible » tant que `trails` est coupé |
| Carnet | `#/carnet` | 14 cartes, liens vers le règlement et les données (ville et notifications sont sur l'accueil, la suppression du compte sur `#/donnees` : corrigé le 12 décembre) |
| Téléphone | `#/telephone` | Vérification du numéro par SMS |
| Paiement | `#/paiement/:id` | Retour de la page de l'agrégateur, suivi du statut |
| Commerce | `#/qr/:code` | Scan du QR d'un commerçant, coupons |
| Désabonnement | `#/stop` | Arrêt des campagnes, sans compte |
| Règlement, données | `#/reglement`, `#/donnees` | Textes saisis dans Réglages, lus sans compte ; suppression du compte depuis `#/donnees` |

### 1.2 L'API (`/api/v1`, 36 routes)

- **Sans jeton (6)** : santé, création du joueur, webhook de paiement, webhook SMS de textbee, désabonnement, textes légaux.
- **Jeu (26)** : profil (lire, modifier, supprimer), vérification du téléphone (2), abonnement push (2), cartes, classements (villes, joueurs), signalement, défi du jour, duels (4), paiements (2), scan QR, coupon, tournois (2), parcours (4).
- **Partenaires (4)** : classement des villes, parcours, bilan d'un sponsor, déclaration d'un webhook.
- Chaque route se coupe ou se limite depuis « Points d'accès » (sauf `/health`). Le scan QR et le coupon sont fermés par défaut ; tournois, parcours et achats sont coupés par le réglage `features`.

### 1.3 L'administration (27 modules, 4 rôles)

| Groupe | Module | Fonctionnalités |
| --- | --- | --- |
| Pilotage | Tableau de bord | Activité, duels par jour, revenus, choses à faire |
| | Rapports sponsors | Bilan figé de chaque sponsor à la clôture de la saison |
| | Journal | Lecture de `audit_logs` |
| Contenu | Questions | Saisie ; Brouillon → À valider → Publiée → Retirée ; l'auteur et le dernier éditeur ne valident pas |
| | Import en lot | Questions collées ou chargées, créées en brouillons, rapport d'erreurs gardé |
| | Traductions | Ajout d'une traduction anglaise |
| | Saisons | Création, programmation, activation automatique, clôture à la main, sponsor de saison |
| | Tournois | Tournois gratuits, ouverts et clos à l'heure dite |
| | Signalements | Classer sans suite, retirer la question |
| Communauté | Joueurs | Fiche, suspension, numéro vérifié (icône) |
| | Duels et anti-triche | Duels, alertes de comptes complices à trancher |
| | Ligues | Classement des villes, en lecture |
| | Notifications | Campagnes SMS et push, programmées, avec un budget quotidien |
| Revenus | Sponsors | Prospect → Signé → Payé, logo, emplacement |
| | Commerçants et QR | Fiche, activation, QR à imprimer |
| | Coupons | Création ; un usage par numéro vérifié |
| | Lots | À attribuer → Attribué → Remis ; attribution selon le classement figé, reprise |
| | Parcours | Parcours, étapes, créateurs, part du créateur |
| | Paiements | Liste, relecture du statut, remboursement (administrateur) |
| Technique | Clés d'API | Quatre portées, préfixe et empreinte SHA-256, révocation |
| | Points d'accès | Ouvrir, fermer ou limiter chaque route |
| | Webhooks | Huit événements, signature HMAC, cinq tentatives sur 24 h |
| | Intégrations | Mode et test de connexion de cinq services |
| | Journal des appels | Appels des partenaires, purgés après 90 jours |
| | État du système | API, Reverb, PostgreSQL, Redis et files, sauvegarde |
| | Équipe et rôles | Invitation, rôles, double authentification |
| | Réglages | Règles du duel, interrupteurs `features`, textes légaux, plafonds SMS, maintenance |

### 1.4 Commandes et tâches planifiées

- Commandes : `admin:create`, `questions:import`, `players:staff` (et non `players:mark-staff`), `seasons:activate-due`, `backup:run`, `payments:expire`, `webhooks:sweep`, `tournaments:tick`, `notifications:dispatch`, `leaderboards:rebuild`, `api:sync-endpoints`.
- Planifiées : saisons (15 min), sauvegarde (3 h), paiements en attente (5 min), purge à 90 jours (3 h 30), webhooks perdus (15 min), tournois (1 min), campagnes (1 min). Elles ne tournent que si le service `scheduler` tourne.

## 2. Point sur chaque intégration

| Intégration | Ce que fait le code | État au 9 décembre | Pour le lancement |
| --- | --- | --- | --- |
| **Paiement FedaPay** | Création idempotente, page de paiement, webhook signé, relecture du statut avant de livrer, expiration après le délai | Bac à sable seulement ; le mode « live » n'est pas codé ; la forme du webhook n'a jamais été confirmée par un vrai envoi ; pas d'API de remboursement, l'administrateur rembourse dans FedaPay. KKiaPay n'est pas codé | Fermé par trois verrous (réglage `purchases`, catalogue, passerelle). Ouverture en février |
| **SMS** | Quatre pilotes : textbee (choisi), Twilio et Infobip en relais, `log` (refusé en production) ; webhook d'échec de textbee | textbee essayé une fois en vrai, 50 SMS par jour ; Twilio et Infobip jamais essayés avec un vrai compte | **Bloquant** : décision et compte. Le quota est partagé avec les campagnes (§ 3.4) |
| **Notification du navigateur** | Clés VAPID, envoi vers les seuls services de push connus, abonnement depuis le carnet | Inerte : aucune paire de clés créée | Créer une paire par environnement. Sans clé, une campagne push programmée reste « Programmée » sans que personne ne le sache [relu] `Notifications.php:143` |
| **PostHog** | Neuf événements serveur (inscription, duel fini, téléphone vérifié, défi accepté…) | Inerte sans clé | Non bloquant |
| **Temps réel (Reverb)** | Trois événements diffusés (adversaire trouvé, progression, fin) | Déployé et surveillé, mais **la PWA ne l'écoute pas** : elle interroge le serveur toutes les deux secondes [vérifié]. Connu depuis le lot 2 | Rien à faire pour lancer ; Reverb tourne pour rien |
| **Redis et Horizon** | Files des SMS, campagnes, webhooks, mesures | En place dans la pile | Horizon n'est pas exposé ; la file `campaigns` n'est pas mesurée par l'état du système [relu] `SystemHealth.php:79` |
| **Copie des sauvegardes (S3)** | Copie après chaque sauvegarde, 30 jours | Aucun stockage choisi | **Bloquant**. Le bouton « Tester » de l'écran Intégrations teste le disque public, pas le disque des sauvegardes [vérifié] `Integrations.php:106` |
| **Alerte d'équipe (Telegram, Discord)** | Tout `Log::error` et au-dessus part vers l'équipe, une même erreur une fois par dix minutes | **Corrigé le 9 décembre** (branche `lot-4/correctifs-revue`) : avant, seul `Log::alert` partait, soit trois cas. Désormais une sauvegarde ratée, une saison non activée, une exception non rattrapée et une tâche en échec préviennent l'équipe ; un coupon refusé n'est plus journalisé comme une erreur | Reste bloquant pour la surveillance extérieure (ligne suivante) |
| **Surveillance extérieure** | `/api/v1/health` | Aucun service ne l'interroge | **Bloquant** |
| **Courriel** | Aucun courriel n'est envoyé par le code ; `MAIL_MAILER=log` | — | Pas de « mot de passe oublié » pour l'équipe (§ 3.4) |
| **WhatsApp** | Partage du lien de défi depuis le téléphone | Le robot n'est pas construit ; `whatsapp_bot` coupé | Rien |
| **API partenaires et webhooks sortants** | Clés, portées, journal des appels, huit événements émis | Complets, inertes sans clé ni webhook | La documentation remise au partenaire ne décrit ni le corps des webhooks ni la vérification de la signature ; une clé commence par `db_live_` même en recette [relu] |
| **CI et déploiement** | Pest, Pint, Playwright, images vers `ghcr.io`, bascule blue-green | Vérifié le 9 décembre sur la fusion de la PR #15 : tout est vert sauf `deploy`, qui échoue à « Fichiers de déploiement » (secrets absents) | **Bloquant** (point 2 de `lancement.md`) |

## 3. Revue fonctionnelle des parcours

### 3.1 Le joueur

| Parcours | État | Où il s'arrête |
| --- | --- | --- |
| Arrivée et lien de défi | Complet | **Corrigé le 9 décembre** : le plafond passe de 30 à 300 inscriptions par heure et par adresse IP (`config/duel.php`), une adresse d'opérateur mobile étant partagée par des milliers de joueurs. Réglable sans code (`DUEL_PLAYER_CREATION_PER_HOUR`) |
| Duel | Complet en direct, en différé et à la reprise | **Corrigé le 9 décembre** : banque vide ou maintenance pendant la recherche laissaient « Recherche… » sans fin ; un refus expliqué par l'API ramène maintenant à l'avant-duel avec son message (`Duel.vue`, `poll`). L'alerte « banque insuffisante », elle, ne partait déjà qu'une fois par dix minutes (le constat d'une alerte toutes les deux secondes était faux). Sans parties enregistrées par l'équipe, les premiers joueurs jouent seuls, résultat « en attente » |
| Score, points de ville, classements | Partiel | Seul le classement des villes est montré ; celui des joueurs (`/leaderboards/players`) et celui du jour ne le sont pas. Sans saison active, dix villes à 0 sans explication |
| Défi du jour, série, cartes | Complet | — |
| Téléphone, profil, suppression, textes légaux | Complet | Dépend du SMS. Textes encore en brouillon |
| Signalement d'une question | **API seule** | Aucun écran ne l'appelle [vérifié] (absent aussi de la démo) : la règle « trois signalements repassent la question À valider » ne peut pas se déclencher |
| Langue | **Corrigé le 9 décembre** | Le réglage de départ acceptait `fr` et `en`, et `PATCH /me` acceptait `en` : un joueur passé en anglais n'aurait eu aucune question traduite à jouer. Les données de départ ne cochent plus que le français, et une migration retire l'anglais d'une base déjà remplie (sauf réglage changé par l'équipe) |

### 3.2 Le contenu et la modération

| Parcours | État | Où il s'arrête |
| --- | --- | --- |
| Canevas Excel → `questions:import` | Complet | 249 questions prêtes, aucune importée, aucune liée à la saison Vodun. `--author` désigne n'importe quel compte, la colonne `redacteur` est ignorée |
| Import en lot | Complet | Chaque brouillon se soumet un par un |
| Validation et publication | Complet, avec réserves | **L'administrateur peut publier** [vérifié] `QuestionPolicy.php:41` : la règle 4 demande l'accord du valideur culturel. Un valideur qui corrige devient dernier éditeur et ne peut plus valider ; à deux personnes, l'auteur doit réenregistrer la question. Un refus ne porte pas de motif |
| Période de validité | **Manquante** | Le tirage filtre sur `valid_from` et `valid_until`, mais ni le formulaire, ni le canevas, ni l'import ne les remplissent [vérifié pour le formulaire] : la question sur les dates des Vodun Days n'expirera pas |
| Signalements | Complet, avec un piège | Republier une question ne referme pas ses signalements : un seul nouveau la resuspend [relu] `QuestionWorkflow.php:73` |
| Saisons | Partiel | Activation automatique, **clôture à la main seulement**. Une saison n'expire pas à sa date [vérifié] `Season.php:35` : après le 17 janvier, les villes restent créditées, la saison Royaumes ne s'active pas, et rien ne prévient (simple `Log::warning`). La clôture est refusée tant qu'un duel suspect attend une décision |
| Tirage | Complet | Sans question d'événement, la part de 40 % se perd sans message ; `saison-vodun.json` est refusé en entier (sources « À compléter ») |
| Joueurs, duels, ligues, comptes de l'équipe | Complet | — |

### 3.3 Les revenus

| Parcours | État | Où il s'arrête |
| --- | --- | --- |
| Sponsor | Partiel | Le sponsor de la saison s'affiche quel que soit son statut, prospect compris. **Un seul bilan par sponsor, pour toujours** (index unique) : un sponsor reconduit n'a pas de second bilan. Le bilan ne se fige qu'à la clôture manuelle de la saison [relu] |
| Lots | **S'arrête à « Attribué »** | **Personne ne peut joindre le gagnant** [vérifié] : la page des lots ne montre que son pseudo, le numéro n'apparaît nulle part dans l'administration, aucun message ne lui parvient dans le jeu. Le texte sur les données promet pourtant que le partenaire « reçoit votre pseudo » ; aucun code ne l'envoie. `reward.assigned` part à tous les webhooks abonnés, sans filtre par sponsor [vérifié] `Webhooks.php:94`. La règle « aucun tournoi doté » n'est pas codée : un lot se lie à un tournoi et s'affiche dès que les tournois sont ouverts [relu] |
| Commerçants et coupons | Complet, fermé par défaut | Un commerçant ne repasse jamais inactif : une formule non renouvelée garde un QR qui marche [relu] `Merchants.php:35` |
| Paiements | Fermé au lancement | Mode « live », remboursement à la main dans FedaPay, double achat après expiration (déjà dans `lancement.md`) |
| Parcours payants | Fermé au lancement | La part du créateur est un total, sans trace des versements ; un cadeau exige que le proche ait déjà un compte |
| Tournois gratuits | Complet, fermé | `features.tournaments` est à `false` |

### 3.4 L'animation et la technique

| Parcours | État | Où il s'arrête |
| --- | --- | --- |
| API partenaires, webhooks sortants | Complet, inerte | Le partenaire ne peut que créer un webhook, ni lister ni supprimer |
| Notifications | Complet | **Le quota SMS est partagé** : campagnes 500 par jour, codes 2 000, textbee 50. Une campagne vers 50 joueurs épuise la journée de codes de vérification [relu] |
| Équipe et rôles | Complet, sauf la récupération | Pas de « mot de passe oublié », pas de remise à zéro du second facteur hors console |
| Exploitation | Partiel | Alerte élargie aux erreurs le 9 décembre (§ 2) ; un `scheduler` arrêté ne se voit qu'au bout de 26 h, par la sauvegarde trop vieille |
| Tableau de bord | Complet | Le compteur « Traductions » compte chaque question sans anglais : il ne baissera jamais au lancement |

## 4. Reste à faire

### 4.1 Hors code, bloquant (inchangé, voir `docs/lancement.md`)

Serveur relié au dépôt (secrets `DEPLOY_*`) ; valideur culturel et 300 questions publiées, dont celles de la saison Vodun ; règlement et avis juridique ; textes sur les données ; copie des sauvegardes hors du serveur ; surveillance extérieure ; volume de SMS ; entité qui exploite le jeu.

### 4.2 Code, avant le gel du 24 décembre

Les points 1 à 4 sont faits sur la branche `lot-4/correctifs-revue` (9 décembre), chacun avec son test ; pas encore fusionnés.

| N° | À faire | Taille | Bloquant |
| --- | --- | --- | --- |
| 1 | ~~Duel : sortir de la recherche sur une erreur `maintenance`~~ | Fait | — |
| 2 | ~~Relever le plafond d'inscriptions par adresse~~ : 300 par heure (choix fait sans décision du projet, réglable) | Fait | — |
| 3 | ~~Retirer `en` des langues acceptées tant que l'anglais n'est pas livré~~ | Fait | — |
| 4 | ~~Alerte d'équipe : sauvegarde ratée, saison non activée, exceptions~~ | Fait | — |
| 5 | Saison échue : clôture automatique, ou au moins une alerte le jour de fin | Petite | Avant le 17 janvier |
| 6 | Lots : donner au commercial un moyen de joindre le gagnant (numéro vérifié visible sur le lot, journalisé) | Petite | Avant d'annoncer un lot |
| 7 | Saisie de la période de validité des questions (formulaire et canevas) | Petite | Non |
| 8 | Republier une question referme ses signalements | Petite | Non |
| 9 | Écran de signalement dans la PWA (absent de la démo : écart à justifier) | Moyenne | Non |
| 10 | Programmer une campagne push sans clés VAPID : refuser à la programmation | Petite | Non |
| 11 | Budget des campagnes SMS sous le quota du fournisseur | Réglage | Oui si une campagne part |

### 4.3 Décisions à prendre

- L'administrateur peut-il publier une question, ou seulement le valideur culturel (règle 4) ?
- Décision du 1er décembre : le lot 8 entre au lancement. Mais `features.tournaments` est à `false`, et le scan QR et les coupons sont fermés par défaut. Qui les ouvre, et quand ?
- Le signalement d'une question par le joueur : écran à ajouter, ou règle des trois signalements abandonnée ?
- Sponsor reconduit d'une saison à l'autre : un bilan par saison ?
- Durée de la formule d'un commerçant, et désactivation d'un commerçant.

### 4.4 Avant février (parcours et achats)

Mode « live » de FedaPay ; cadeau de parcours sans révéler si un numéro a un compte ; montants formatés par la langue ; double achat après expiration ; trace des versements aux créateurs.
