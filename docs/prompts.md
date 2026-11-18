# Prompts du projet Duel Bénin

72 prompts prêts à copier, classés par étape de travail. Ceux des parties 1 à 11 se lancent dans Claude Code, à la racine du projet. Ceux de la partie 12 se lancent dans Claude Desktop.

## Comment s'en servir

- Remplacer ce qui est entre crochets : `[module]`, `[N]`, `[fichier]`.
- Un prompt, un objectif. Enchaîner plusieurs prompts plutôt qu'en écrire un seul très long.
- Chaque prompt dit ce qui doit être vrai à la fin : c'est ce qui permet de vérifier le travail.
- Les agents (`architecte`, `backend`, `frontend`, `contenu`, `qualite`, `deploiement`, `commercial`) et les skills (`lot-duel-benin`, `api-duel-benin`, `charte-duel-benin`, `questions-duel-benin`) sont ceux du dossier `.claude/`.
- Si une réponse sort du périmètre, répondre simplement : « Reste dans le lot [N]. Retire ce qui n'était pas demandé. »

---

## 1. Ouvrir et fermer une session

### 1.1 Reprendre le projet

```
Lis CLAUDE.md et docs/contexte-projet.md. Regarde ensuite l'état réel du dépôt : ce qui existe dans backend/, frontend/, infra/ et docs/plans/. Dis-moi en dix lignes où en est le projet, quel lot est en cours, et quelle est la prochaine tâche utile. Ne modifie rien.
```

### 1.2 Vérifier le poste

```
Vérifie les outils de ce poste Windows avec WampServer : versions de PHP, Composer, Node, Git, Docker, et les extensions PHP pdo_pgsql, pgsql, intl, mbstring, zip, redis. Rends un tableau : outil, version trouvée, version attendue par docs/plans/lot-1.md, verdict. Pour chaque manque, donne la commande ou le réglage qui le corrige. N'installe rien sans mon accord.
```

### 1.3 Faire le point en fin de session

```
Fais le point de cette session : ce qui a été fait, ce qui est testé et passe, ce qui n'est pas testé, les décisions que tu as prises seul, les questions qui m'attendent. Mets à jour docs/plans/lot-[N].md en cochant les tâches réellement terminées. Ne commite rien.
```

### 1.4 Enregistrer une décision

```
Je décide ceci : [décision]. Mets à jour docs/contexte-projet.md (tableau des décisions, avec la date du jour) et CLAUDE.md si une règle change. Dis-moi quels fichiers de code ou de plan cette décision rend faux.
```

---

## 2. Planifier et lancer un lot

### 2.1 Lancer le lot 1

```
/lot-duel-benin 1
Le plan est dans docs/plans/lot-1.md. Commence par le contrôle du poste, puis pose-moi les quatre questions de la section « Risques et questions » avant d'écrire du code. Ensuite exécute les tâches dans l'ordre A, B, C, D, E, F, G. Arrête-toi à la fin de chaque groupe pour me montrer les tests qui passent.
```

### 2.2 Écrire le plan d'un lot

```
Utilise l'agent architecte pour écrire docs/plans/lot-[N].md, sur le modèle de docs/plans/lot-1.md : périmètre, exclusions, tâches avec critère d'acceptation, migrations, contrats d'API, tests, calendrier, risques, questions. Appuie-toi sur docs/contexte-projet.md et sur les écrans de demo/. N'écris aucun code applicatif. Signale toute contradiction entre la documentation et les démos.
```

### 2.3 Découper une tâche trop grosse

```
La tâche [référence] du lot [N] est trop grosse pour une session. Découpe-la en étapes de moins de deux heures, chacune avec un test qui prouve qu'elle est finie. Donne l'ordre et les dépendances. Ne commence pas.
```

### 2.4 Contrôler l'avancement d'un lot

```
Compare docs/plans/lot-[N].md au code réel. Pour chaque tâche : faite et testée, faite sans test, partielle, pas commencée. Exécute les tests pour le vérifier au lieu de te fier aux cases cochées. Donne la date de fin réaliste et ce qu'il faut retirer du lot si elle dépasse l'échéance.
```

---

## 3. Backend : le jeu (lot 2)

### 3.1 Tirage des questions

```
Utilise l'agent backend. Écris le service qui tire les questions d'un duel : 7 questions publiées, dans au moins 4 thèmes, avec 2 faciles, 3 moyennes et 2 difficiles, valides à la date du jour, traduites dans la langue du joueur, en privilégiant l'événement de la saison active (40 % visé). Le tirage est reproductible à partir de la graine du duel. Les nombres viennent de la table settings. Tests Pest : répartition, graine, repli quand la banque est trop petite, aucune question non traduite servie.
```

### 3.2 Demander un duel

```
Utilise l'agent backend et le skill api-duel-benin. Implémente POST /api/v1/duels : recherche d'un adversaire de niveau proche pendant 10 secondes, sinon duel différé contre la partie enregistrée d'un autre joueur sur les mêmes questions. Le joueur ne peut pas s'affronter lui-même. Tests : duel direct, bascule en différé, joueur suspendu refusé, limite de duels par appareil et par heure.
```

### 3.3 Question courante et réponse

```
Utilise l'agent backend. Implémente GET /api/v1/duels/{id}/question et POST /api/v1/duels/{id}/answers. La question part sans la bonne réponse. Le serveur horodate l'envoi de la question et la réception de la réponse : le temps du client est ignoré. Une réponse après 8 secondes compte comme temps écoulé. Une seconde réponse à la même question est refusée (conflict). La bonne réponse et l'explication ne reviennent que dans la réponse à POST answers. Tests pour chaque règle.
```

### 3.4 Score et niveau

```
Utilise l'agent backend. Écris le calcul du score : 100 points par bonne réponse, bonus de rapidité de 0 à 50 proportionnel au temps restant, aucun bonus sous 400 ms. En cas d'égalité, une question décisive. Mets à jour le niveau Elo des deux joueurs et les points de la ville du gagnant dans city_scores. Tout vient de settings. Un test Pest par règle, avec des valeurs calculées à la main dans le test.
```

### 3.5 Résultat du duel

```
Utilise l'agent backend. Implémente GET /api/v1/duels/{id} : issue, scores, variation de niveau, points gagnés pour la ville, carte débloquée s'il y en a une. La forme de la réponse doit permettre d'afficher l'écran de résultat de demo/jeu/index.html sans autre appel. Tests : victoire, défaite, égalité, duel d'un autre joueur refusé.
```

### 3.6 Défi du jour

```
Utilise l'agent backend. Implémente GET /api/v1/daily-challenge : 5 questions identiques pour tous les joueurs d'un même jour (heure de Cotonou), jouables une fois par joueur, avec un classement du jour. Mets à jour la série de jours consécutifs, avec un joker par semaine. Tests : même tirage pour deux joueurs, seconde tentative refusée, série qui continue, série qui casse, joker.
```

### 3.7 Classements

```
Utilise l'agent backend. Implémente GET /api/v1/leaderboards/cities (Bénin et diaspora séparés) et GET /api/v1/leaderboards/players, pour la saison active, avec Redis pour la lecture et PostgreSQL comme source. Pagination par curseur. Tests : ordre, saison, ville du joueur signalée dans la réponse, reconstruction du classement Redis depuis la base.
```

### 3.8 Cartes à collectionner

```
Utilise l'agent backend. Implémente l'attribution d'une carte après une victoire (une carte non exclusive que le joueur n'a pas) et GET /api/v1/cards qui renvoie les 12 cartes avec l'état possédée ou non. Les cartes exclusives ne se gagnent pas en duel. Tests : attribution, pas de doublon, plus de carte disponible, exclusives exclues.
```

### 3.9 Temps réel

```
Utilise l'agent backend. Branche Reverb pour le duel direct : canal privé par duel, événements adversaire trouvé, question suivante, réponse de l'adversaire (sans son contenu avant la mienne), fin du duel. Prévois le repli par requêtes courtes quand la connexion tombe, et la reprise d'un duel interrompu pendant 2 minutes. Tests : autorisation du canal, reprise, abandon après 2 minutes.
```

### 3.10 Signaler une question

```
Utilise l'agent backend. Implémente POST /api/v1/question-reports : un joueur signale une question avec un motif. Trois signalements ouverts sur la même question la suspendent jusqu'à relecture. Un joueur ne signale pas deux fois la même question. Tests pour chaque règle, et une entrée au journal d'audit quand la suspension est automatique.
```

---

## 4. Backend : l'administration (lot 3)

### 4.1 Gabarit pour un module

```
Utilise l'agent backend. Construis le module d'administration « [module] » en prenant demo/admin/index.html comme cahier des charges : mêmes colonnes, mêmes statuts, mêmes actions, mêmes libellés. Ajoute la recherche, le filtre par statut, la Policy par rôle selon docs/contexte-projet.md, et l'écriture au journal d'audit pour chaque action. Tests Pest : chaque rôle (accès ou refus), chaque changement de statut, chaque règle de validation. Termine par la liste des écarts avec la démo.
```

### 4.2 Questions et validation culturelle

```
Utilise l'agent backend. Construis le module Questions : Brouillon, À valider, Publiée, Retirée. L'auteur d'une question ne peut pas la valider. Seuls les rôles validator et admin publient. Une question sans source ne peut pas être soumise. Le taux de réussite se calcule à partir de plays_count et correct_count ; au-dessus de 95 % ou en dessous de 10 %, la question porte l'alerte « À retirer ». L'énoncé anglais se saisit dans le même formulaire. Tests pour chaque règle.
```

### 4.3 Saisons

```
Utilise l'agent backend. Construis le module Saisons : Brouillon, Programmée, Active, Terminée. Une seule saison active à la fois. Clore une saison fige le classement des villes et remet les niveaux à zéro pour la suivante. Deux saisons ne se chevauchent pas. Tests : chevauchement refusé, activation unique, clôture.
```

### 4.4 Joueurs, duels et anti-triche

```
Utilise l'agent backend. Construis les modules Joueurs et Duels et anti-triche. Écris les deux règles de détection : plus de N duels entre les deux mêmes comptes en une heure, et plusieurs réponses en moins de 400 ms dans un duel. Un duel suspect peut être annulé (points et niveau restitués) ou classé normal. Suspendre un joueur le déconnecte. Tests : chaque règle, annulation avec restitution, suspension.
```

### 4.5 Sponsors et lots

```
Utilise l'agent backend. Construis les modules Sponsors (Prospect, Signé, Payé) et Lots (À attribuer, Attribué, Remis). « Attribuer au premier » choisit le joueur actif le mieux classé dont le téléphone est vérifié, un seul lot par numéro et par saison. Tests : attribution, joueur non vérifié écarté, second lot refusé pour le même numéro.
```

### 4.6 Tableau de bord

```
Utilise l'agent backend. Construis le tableau de bord de demo/admin/index.html avec des données réelles : joueurs actifs sur 7 jours, duels de la veille, retour à J+7, liste « À traiter » calculée par rôle, revenus par source, duels par jour sur 14 jours. Chaque chiffre a une requête testée ; aucun chiffre n'est écrit en dur. Mets les requêtes lourdes en cache 5 minutes.
```

### 4.7 Réglages et fonctionnalités

```
Utilise l'agent backend. Complète le module Réglages : règles du duel, seuils de qualité, langues actives, fonctionnalités (parcours, achats, tournois, robot WhatsApp), maintenance. Une fonctionnalité désactivée fait répondre ses points d'accès 503 endpoint_disabled et disparaît de la réponse de GET /me. Tests : chaque interrupteur.
```

---

## 5. Frontend : le jeu

### 5.1 Gabarit pour un écran

```
Utilise l'agent frontend et le skill charte-duel-benin. Construis l'écran « [écran] » en prenant demo/jeu/index.html comme référence visuelle et fonctionnelle. Données par l'API, aucun texte en dur, couleurs par les jetons, icônes de design/icones.svg. États à prévoir : chargement, vide, erreur, hors connexion. Test Playwright du parcours principal. Termine par la liste des écarts avec la démo.
```

### 5.2 Écran de duel

```
Utilise l'agent frontend. Construis l'écran de duel : recherche d'adversaire, scores des deux joueurs, sept losanges de progression, barre de temps, carte de question, quatre réponses, puis explication après la réponse. Le minuteur affiché est indicatif : c'est le serveur qui décide. Le bouton d'une réponse se bloque dès le premier appui. Prévois la perte de connexion en plein duel. Tests Playwright : duel complet, temps écoulé, double appui, reprise.
```

### 5.3 Résultat et partage

```
Utilise l'agent frontend. Construis l'écran de résultat : issue, points, variation de niveau, points pour la ville, carte gagnée, revanche, défi par WhatsApp. Le lien de défi ouvre WhatsApp avec un message prêt et un lien qui amène l'ami sur un duel différé contre moi. Génère une image de score pour les statuts. Test : le lien de défi crée bien le duel attendu.
```

### 5.4 Ligues, carnet, accueil

```
Utilise l'agent frontend. Construis les écrans Accueil, Ligues et Carnet d'après la démo. Accueil : saison en cours, niveau, série, cartes, duel, défi du jour, ville. Ligues : villes et diaspora, ma ville mise en avant. Carnet : 12 cartes, les exclusives marquées « Parcours ». Tests Playwright : changement de ville, bascule entre les deux ligues.
```

### 5.5 PWA et réseau faible

```
Utilise l'agent frontend. Rends l'application installable et légère : manifeste, service worker qui met en cache la coquille et les questions du duel en cours, première page sous 200 Ko, images en WebP. Mesure le poids réel et donne le résultat. Teste avec un réseau bridé en 3G lente et rapporte les temps mesurés.
```

### 5.6 Accessibilité

```
Utilise l'agent frontend. Passe l'application en revue pour l'accessibilité : contraste des jetons sur chaque fond, focus clavier visible, cibles tactiles de 44 px, lecteur d'écran sur l'écran de duel, prefers-reduced-motion. Corrige ce qui est simple, liste ce qui demande une décision de design.
```

---

## 6. Contenu

### 6.1 Questions pour un événement

```
Utilise l'agent contenu et le skill questions-duel-benin. À partir des documents du dossier [chemin], rédige 50 questions pour la saison [saison], au format de contenu/questions/README.md : 20 faciles, 20 moyennes, 10 difficiles, réparties sur au moins 5 thèmes. Chaque question cite sa source précise. Si un fait n'est pas dans les documents, ne l'utilise pas. Enregistre dans contenu/questions/saison-[nom].json au statut a_valider et liste les questions dont la source est fragile.
```

### 6.2 Contrôler un lot de questions

```
Utilise le skill questions-duel-benin. Contrôle contenu/questions/[fichier]. Rends un tableau : référence, verdict, raison. Vérifie le format, l'unicité de la bonne réponse, la présence d'une source, les doublons avec les autres fichiers, et tout contenu réservé aux initiés ou moqueur. Ne corrige rien : propose.
```

### 6.3 Vérifier contre les sources

```
Pour chaque question de contenu/questions/[fichier], recherche la réponse dans une source fiable (institution, UNESCO, musée, publication) et indique : confirmée, contredite ou introuvable, avec le lien. Ne te fie pas à ta mémoire. Remplace « À compléter » par la source trouvée uniquement quand elle confirme la réponse.
```

### 6.4 Traduire en anglais

```
Traduis en anglais les questions de contenu/questions/[fichier] qui n'ont pas de bloc en. Garde les noms propres (Vodun, Zangbéto, Guèlèdè, Danxomè) et explique-les en quelques mots dans l'explication si nécessaire. Signale les questions dont la traduction change le niveau de difficulté.
```

### 6.5 Convertir pour l'import en lot

```
Convertis contenu/questions/[fichier] au format texte de l'import en lot (une ligne par question, cinq parties séparées par une barre verticale) dans contenu/questions/[fichier].txt. Vérifie que chaque ligne passerait le contrôle du module Import en lot.
```

### 6.6 Préparer une saison

```
Prépare la saison [saison] : rappelle les dates et l'événement d'appui d'après docs/contexte-projet.md, vérifie sur le web les dates officielles de l'édition à venir et cite la source, puis donne le rétroplanning de contenu sur huit semaines (collecte, rédaction, contrôle, validation, intégration). Dis ce qui reste à confirmer.
```

---

## 7. Qualité et sécurité

### 7.1 Relecture avant fusion

```
Utilise l'agent qualite pour relire les changements de la branche en cours par rapport à main. Exécute les tests. Rends les défauts par gravité, avec le fichier, la ligne et le scénario qui déclenche le problème. Vérifie en priorité : serveur qui fait foi, droits par rôle, journal d'audit, aucun secret, aucun débordement du lot.
```

### 7.2 Tests de droits

```
Écris les tests Pest de droits manquants : pour chaque module d'administration existant, un test par rôle (admin, validator, sales, support) qui vérifie l'accès ou le refus selon docs/contexte-projet.md. Rends la matrice module par rôle avec le résultat de chaque test.
```

### 7.3 Tests de contrat

```
Compare backend/openapi.yaml aux réponses réelles de chaque point d'accès. Corrige le fichier ou le code selon ce que dit le plan du lot, et ajoute un test qui échoue si une réponse s'écarte du contrat. Exporte la collection Postman.
```

### 7.4 Revue de sécurité

```
Fais une revue de sécurité du backend : injection, droits contournables par changement d'identifiant, fuite de la bonne réponse avant la réponse du joueur, limites de débit, jetons, téléversements, en-têtes, secrets dans le dépôt ou les journaux. Pour chaque point : constat, preuve, correction proposée. Ne modifie rien sans mon accord.
```

### 7.5 Chasse à la triche

```
Mets-toi à la place d'un tricheur. Cherche cinq façons de gagner des points ou un lot sans jouer honnêtement : rejouer une requête, modifier le temps, créer des comptes en série, lire la réponse dans le réseau, s'affronter soi-même. Écris pour chacune un test qui tente l'attaque. Dis lesquelles passent aujourd'hui.
```

### 7.6 Test de charge

```
Utilise l'agent qualite. Écris le scénario k6 de 500 duels simultanés : création du joueur, demande de duel, sept réponses, résultat. Lance-le sur l'environnement de recette, jamais sur la production. Rapporte les temps au 95e centile, le taux d'erreur, et le premier composant qui sature.
```

---

## 8. Déploiement (lot 4)

### 8.1 Environnement de recette

```
Utilise l'agent deploiement. Écris la configuration Docker et Traefik de l'environnement de recette sur le VPS : application, Reverb, Horizon, PostgreSQL, Redis, certificats. Les secrets viennent de l'environnement du serveur. Écris la procédure dans infra/README.md. Ne lance aucune commande sur le serveur : donne-les-moi.
```

### 8.2 Chaîne de déploiement

```
Utilise l'agent deploiement. Écris le flux GitHub Actions de déploiement : tests, construction de l'image, déploiement blue-green, contrôle de santé sur /api/v1/health, bascule, retour arrière automatique si le contrôle échoue. Écris la procédure de retour arrière manuel et teste-la en recette.
```

### 8.3 Sauvegardes

```
Utilise l'agent deploiement. Mets en place la sauvegarde quotidienne de PostgreSQL, conservée 30 jours, et le module État du système de l'administration (services, files d'attente, dernière sauvegarde, sauvegarde manuelle). Fais une restauration complète sur une base vide et rapporte le temps mesuré.
```

### 8.4 Liste de contrôle du lancement

```
Prépare la liste de contrôle du lancement du 28 décembre 2026 : technique (charge, sauvegarde, surveillance, retour arrière), contenu (500 questions validées, saison Vodun programmée), légal (règlement, données personnelles), commercial (sponsors, lots). Pour chaque ligne : fait, à faire, bloquant ou non. Vérifie dans le dépôt ce qui peut l'être et dis ce que tu n'as pas pu vérifier.
```

---

## 9. Paiements (lot 5)

### 9.1 Intégrer l'agrégateur

```
Utilise l'agent backend. Lis d'abord la documentation officielle à jour de [FedaPay ou KKiaPay]. Implémente POST /api/v1/payments avec Idempotency-Key et POST /api/v1/webhooks/payments/{provider} : signature vérifiée, traitement idempotent, vérification du statut auprès de l'agrégateur avant de livrer l'achat. Mode test uniquement. Tests : double clic, webhook rejoué, webhook reçu avant le retour du client, transaction expirée.
```

### 9.2 Module Paiements et remboursement

```
Utilise l'agent backend. Construis le module Paiements d'après la démo : En attente, Réussi, Échoué, Remboursé. « Vérifier » interroge l'agrégateur. Le remboursement exige le rôle admin, retire ce qui a été livré, et écrit au journal. Tests par rôle et par statut.
```

---

## 10. Parcours (lot 6)

### 10.1 Catalogue et achat

```
Utilise l'agent backend. Implémente GET /api/v1/trails, GET /api/v1/trails/{id} et POST /api/v1/trails/{id}/purchases. Prix en XOF ou en EUR selon le joueur. L'acheteur peut désigner un bénéficiaire par son pseudo ou son numéro : c'est le parcours offert depuis la diaspora. La part du créateur est calculée et enregistrée à chaque vente. Tests : achat pour soi, cadeau, bénéficiaire introuvable, fonctionnalité désactivée.
```

### 10.2 Étapes et cartes exclusives

```
Utilise l'agent backend. Implémente POST /api/v1/trail-purchases/{id}/steps/{n}/complete : les étapes se valident dans l'ordre, sur place par le code QR de l'étape, à distance par la réponse à l'énigme. La dernière étape attribue la carte exclusive et propose un duel final. Tests : ordre imposé, mauvais code, étape déjà validée, carte attribuée une seule fois.
```

### 10.3 Vendre le parcours depuis le duel

```
Utilise l'agent frontend. Ajoute sur l'écran de résultat l'offre de parcours de la démo : elle n'apparaît qu'après une victoire ou à un palier de maîtrise d'un thème lié à un lieu, jamais après une défaite, et une seule fois par jour. Mesure dans PostHog : offre vue, offre ouverte, achat, parcours terminé. Construis ensuite l'écran Parcours et l'écran d'étape.
```

### 10.4 Parcours pilote de Ouidah

```
Utilise l'agent contenu. À partir des documents du dossier [chemin], écris le parcours pilote « Ouidah, la Route des Esclaves » en six étapes : pour chacune un récit de 80 mots, une énigme à une seule réponse, et la source. Ton sobre et respectueux : c'est un lieu de mémoire. Rien qui ne soit dans les documents. Livre en français et en anglais.
```

---

## 11. API partenaires et animation (lots 7 et 8)

### 11.1 Clés d'API

```
Utilise l'agent backend. Implémente les clés d'API : création avec portées et quota par minute, clé complète montrée une seule fois, stockage du préfixe et de l'empreinte SHA-256, révocation immédiate, régénération. Intergiciel d'authentification par clé, contrôle de portée, limite de débit, écriture dans api_request_logs. Tests : clé révoquée, portée insuffisante, quota dépassé.
```

### 11.2 Points d'accès pilotables

```
Utilise l'agent backend. Construis le module Points d'accès : chaque route du catalogue a une ligne dans api_endpoint_settings. Un intergiciel fait répondre 503 endpoint_disabled à un point d'accès désactivé et applique sa limite par minute. Une commande artisan synchronise le catalogue avec les routes réelles. Tests : désactivation, limite, route nouvelle détectée.
```

### 11.3 Webhooks sortants

```
Utilise l'agent backend. Implémente les webhooks sortants pour les huit événements de docs/contexte-projet.md : signature HMAC-SHA256 dans X-DuelBenin-Signature avec horodatage, cinq tentatives à intervalles croissants sur 24 heures, désactivation après 20 échecs consécutifs, bouton « Tester ». Tests : signature, reprise, désactivation.
```

### 11.4 Rapport sponsor

```
Utilise l'agent backend. Construis le module Rapports sponsors avec des données réelles : joueurs exposés, parties sur le thème sponsorisé, affichages du logo, défis partagés, lots remis, tournois associés. Le rapport est figé à la clôture de la saison dans sponsor_reports et s'exporte en PDF. Aucun chiffre estimé : ce qui n'est pas mesuré n'apparaît pas.
```

### 11.5 Notifications

```
Utilise l'agent backend. Construis le module Notifications : cible, canal, programmation, envoi par file d'attente. Le plafond de notifications par joueur et par jour vient de settings et s'applique à tous les canaux réunis. Un joueur peut se désabonner. Tests : plafond, désabonnement, cible vide.
```

### 11.6 Tournois, coupons, import en lot

```
Utilise l'agent backend pour construire, l'un après l'autre et d'après la démo, les modules Tournois, Coupons et Import en lot. Tournois : inscription, démarrage à heure fixe, classement final, lot. Coupons : plafond, expiration, un usage par joueur. Import en lot : contrôle ligne par ligne, création en brouillon, rapport d'erreurs conservé. Arrête-toi après chaque module pour la relecture.
```

---

## 12. Commercial, dans Claude Desktop

### 12.1 Dossier sponsor

```
À partir du dossier Duel Bénin (docs/01-dossier-fonctionnel-technique-commercial.pdf), prépare une présentation de 10 diapositives pour un sponsor du secteur [secteur] : le jeu, l'audience visée, les trois formules, ce que la marque obtient, le calendrier de la saison Vodun, la preuve par le bilan d'audience. Les prix sont des hypothèses : garde-les modifiables. Aucun chiffre d'audience présenté comme acquis avant le lancement.
```

### 12.2 Messages de prospection

```
Écris trois versions d'un premier message à [nom de l'entreprise], secteur [secteur], pour proposer la formule [formule] de la saison Vodun : une version courte pour WhatsApp, une pour courriel, une relance à 72 heures. Ton direct, sans superlatif. Propose une démonstration de 15 minutes avec le lien de la démo. Ne dis pas que le jeu est partenaire des Vodun Days.
```

### 12.3 Offre commerçants

```
Rédige une fiche d'une page pour les commerçants de Ouidah : le QR partenaire et le QR vedette, ce que le commerçant affiche, ce que le joueur gagne, le prix, comment le coupon est contrôlé. Langage simple, lisible sur un téléphone. Ajoute les cinq questions qu'un commerçant posera et leurs réponses.
```

### 12.4 Règlement du jeu

```
Prépare un projet de règlement du jeu Duel Bénin à soumettre à un juriste béninois : organisateur, conditions de participation, gratuité, absence de mise, lots offerts par les sponsors et attribués au classement, vérification du téléphone, données personnelles, réclamations. Liste à part les points que seul le juriste peut trancher, dont la question d'une autorisation de la LNB. Ce texte est un brouillon de travail, pas un avis juridique.
```

### 12.5 Bilan d'audience

```
Voici les chiffres de la saison [saison] : [chiffres]. Rédige le bilan pour le sponsor [nom] : ce qui a été promis, ce qui a été mesuré, ce qui a bien marché, ce qui a moins marché, la proposition pour la saison suivante. N'ajoute aucun chiffre que je n'ai pas donné.
```

### 12.6 Diaspora

```
Prépare le plan de lancement auprès de la diaspora béninoise à [ville] : associations et relais à contacter, message pour les groupes WhatsApp familiaux, offre « parcours offert à un proche », calendrier calé sur les retours de décembre. Recherche les associations réelles et cite tes sources ; dis celles que tu n'as pas pu vérifier.
```

### 12.7 Visuels

```
Avec la charte de design/charte-graphique.md (fond indigo nuit, aplats maïs, rouge, feuille et lagune, pièces cousues, bandes de triangles), crée trois visuels pour le lancement : une affiche A3 avec QR code, un visuel carré pour les réseaux, une image de statut WhatsApp. Titre en Bowlby One. Pas de symbole réservé aux initiés, pas de portrait de personne réelle.
```

---

## 13. Entretien du projet

### 13.1 Corriger un défaut

```
Défaut constaté : [description, étapes, résultat attendu, résultat obtenu]. Reproduis-le d'abord par un test qui échoue. Trouve la cause, pas seulement le symptôme. Corrige au plus près, sans réécrire autour. Montre le test qui passe et dis si le même défaut peut exister ailleurs.
```

### 13.2 Comprendre avant de modifier

```
Avant de toucher à [fichier ou fonctionnalité], explique-moi comment cela fonctionne aujourd'hui : qui l'appelle, quelles données il lit et écrit, quels tests le couvrent. Propose ensuite la modification la plus petite qui répond à ceci : [besoin]. Attends mon accord.
```

### 13.3 Garder la documentation à jour

```
Compare docs/contexte-projet.md au code : tables, points d'accès, statuts, rôles, réglages. Liste les écarts dans les deux sens. Corrige le document quand le code est juste, et signale-moi les cas où c'est le code qui s'écarte d'une décision.
```

### 13.4 Ajouter une icône

```
Utilise le skill charte-duel-benin. Dessine une icône pour « [sujet] » dans le style de design/icones.svg : aplats, grille de 48 par 48, currentColor, détails en nuit, peu de formes. Ajoute-la à la planche sous l'identifiant i-[nom] et montre-la à côté de deux icônes existantes pour comparer.
```

### 13.5 Préparer une édition pays

```
Étudie ce qu'il faut pour ouvrir Duel [pays] à partir du code actuel : ce qui dépend déjà du champ pays, ce qui est encore propre au Bénin, la devise et l'agrégateur de paiement, les langues, le cadre légal à faire vérifier. Rends une liste de travaux chiffrée en jours. Ne modifie rien.
```

### 13.6 Mesurer après le lancement

```
Avec les données PostHog des 7 derniers jours, donne : joueurs actifs, duels par joueur, retour à J+1 et J+7, part des duels venus d'un lien de défi, part des joueurs hors Bénin, abandon par écran. Dis les trois endroits où l'on perd le plus de joueurs et une expérience simple pour chacun. Distingue ce qui est mesuré de ce que tu supposes.
```
