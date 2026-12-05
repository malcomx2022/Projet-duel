# Liste de contrôle du lancement

Lancement : lundi 28 décembre 2026. Liste dressée le 28 novembre 2026, à trente jours, sur la branche `lot-4/lancement`.

Chaque ligne dit son état, si elle bloque le lancement, et sur quoi l'état repose. « Vérifié » veut dire lu ou lancé ce jour-là dans le dépôt. Ce qui ne se voit pas depuis le dépôt est rangé à part, en fin de document : je ne peux pas le constater, seulement le signaler.

## En une page

Le code est prêt, ou presque. Le lancement tient aujourd'hui à sept points, dont aucun n'est du code :

| N° | Point bloquant | Qui |
| --- | --- | --- |
| 1 | Le projet n'existe que sur un disque : aucun dépôt distant | Gislain |
| 2 | Ni VPS ni nom de domaine : rien n'a tourné ailleurs que sur le poste | Gislain |
| 3 | 12 questions sur 500, aucune sourcée, aucun valideur culturel désigné | Gislain et le valideur |
| 4 | Aucun règlement du jeu, aucun avis juridique sur les lots | Gislain et un juriste |
| 5 | Aucune information sur les données personnelles dans le jeu | Gislain, puis code |
| 6 | Aucune copie des sauvegardes hors du serveur | Gislain, puis réglage |
| 7 | Personne n'est prévenu si le jeu tombe | Gislain, puis réglage |

Le point 3 est le plus en retard : il demande des semaines de rédaction et de validation, et il reste trente jours.

## Technique

| Ligne | État | Bloquant | Preuve, ou ce qui reste |
| --- | --- | --- | --- |
| Tests du backend | Fait | — | Vérifié : 829 tests Pest passent, Pint passe |
| Tests de la PWA | Fait | — | Vérifié : 27 parcours Playwright passent, la PWA se construit |
| Copie du code hors du poste | À faire | Oui | Vérifié : aucun dépôt distant. Une panne du disque emporte tout le projet |
| Lot 4 dans `main` | À faire | Oui | Vérifié : 10 branches du lot 4 non fusionnées. Le flux de déploiement ne part que de `main` |
| VPS, nom de domaine, DNS, certificat | À faire | Oui | Rien n'existe. Le certificat Let's Encrypt n'a jamais été obtenu |
| Environnement de recette | Écrit, pas en service | Oui | Procédure dans `infra/README.md`, suivie sur le poste seulement |
| Environnement de production | Décrit | Oui | Décision du 5 décembre : même VPS que la recette, deux piles derrière un Traefik commun. Compose, script et flux prêts, essayés côte à côte sur le poste ; déploiement de la production à la main seulement. Reste à créer sur le VPS : `production.env`, le DNS du domaine, l'environnement GitHub `production` (voir `infra/README.md`, « Production ») |
| Intégration continue et flux de déploiement | Écrits, jamais exécutés | Oui | Faute de dépôt GitHub. Seule la syntaxe des quatre flux est contrôlée |
| Déploiement sans coupure | Fait sur le poste | Non | Répété ce jour : bascule en 49 s. Une requête sur 287 avait reçu une erreur 504 ; corrigé au groupe K, puis six bascules et 1 421 requêtes sans erreur |
| Retour arrière, automatique et manuel | Fait sur le poste | Non | Automatique : essayé au groupe F avec une version cassée. Manuel : répété ce jour en 58 s, duels joués ensuite sans erreur |
| Règle des migrations | Fait | — | Écrite dans `infra/README.md` |
| Charge : 500 duels simultanés | Non démontré | À décider | Sur le poste : 100 duels tiennent sous 500 ms, 150 non. À mesurer sur le VPS. À défaut, un plafond de duels par heure se règle depuis l'administration |
| Requêtes isolées très lentes sous charge | Fait | Non | Cause : le verrou de l'appariement et le compteur des questions, tenus jusqu'à l'écriture du `COMMIT`. Corrigé le 5 décembre : à 200 joueurs, maximum de 7,3 s à 2 s, médiane de 1,26 s à 93 ms (voir `docs/plans/lot-4.md`). À remesurer sur le VPS |
| Sauvegarde quotidienne | Fait | — | Vérifié : planifiée à 3 h, heure de Cotonou ; 30 jours de conservation ; répétée ce jour |
| Copie des sauvegardes hors du serveur | À faire | Oui | Le code est prêt (stockage compatible S3). Aucun stockage n'est choisi ; testé sur un disque simulé seulement |
| Restauration | Faite sur le poste | Non | 71 Mo restaurés en 4,8 s au groupe G. À refaire sur le VPS |
| Surveillance et alerte | À faire | Oui | Vérifié : rien dans le dépôt. « État du système » se consulte, il ne prévient personne. Le minimum : un service extérieur qui interroge `/api/v1/health` et alerte par SMS ou courriel |
| Journaux consultables après coup | À faire | Non | Les journaux restent dans Docker, sans durée de conservation réglée |
| Secrets hors du dépôt | Fait | — | Vérifié : Git ne suit que `backend/.env.example` et `infra/recette.env.example` |
| Revue de sécurité | Faite | Non | Groupe C : aucun constat critique ou élevé ; quatre corrigés. Trois décisions de produit restent ouvertes (voir « Décisions ») |
| Avis de sécurité des paquets PHP | À suivre | Non | Vérifié : 7 avis sur 3 paquets Symfony, dont un de gravité élevée sur `symfony/yaml`, tiré par un outil de développement. Mise à jour tentée ce jour : aucune version corrigée installable |
| Limites de débit, adresse du joueur derrière Traefik | Fait | — | Tests du groupe C. L'adresse lue derrière Traefik n'a pas été contrôlée dans la pile |
| Vérification du téléphone par SMS | Code fait, fournisseur à choisir | Avant le 17 janvier | Le pilote d'essai est refusé en production (vérifié dans le code). Aucun lot ne s'attribue avant la clôture de la saison |
| Mesure de l'audience | Code fait, clé à créer | Non | Sans clé PostHog, aucun événement ne part |
| Activation de la saison le 28 décembre | Fait | — | Automatique, toutes les quinze minutes ; testée. Tient à ce que le service `scheduler` tourne en production |
| Mode maintenance | Fait | — | Réglage de l'administration, testé |
| Administration : 9 modules, tableau de bord, réglages, État du système | Fait | — | Tests des lots 3 et 4 |
| Compte d'administration de production | À faire le jour de la mise en service | Oui | `php artisan admin:create`, puis double authentification à la première connexion |
| Temps réel | Décidé : pas pour le lancement | — | Il ne retirerait que 8 % des requêtes (groupe H) |
| Le jeu sur un vrai téléphone | Jamais fait | Oui | Tout a été joué par l'API ou par des navigateurs de test. Ni l'installation de la PWA, ni un réseau mobile lent n'ont été essayés |
| Gel des déploiements | Règle | — | Aucun déploiement après le 24 décembre, sauf correctif |

## Contenu

| Ligne | État | Bloquant | Preuve, ou ce qui reste |
| --- | --- | --- | --- |
| 500 questions validées | 12 sur 500 | Oui | Vérifié : `contenu/questions/saison-vodun.json` contient 12 questions, aucune avec une source, aucune validée |
| Valideur culturel | Non désigné | Oui | Question ouverte du contexte. Sans lui, la règle 4 du projet interdit de publier |
| Documents de référence pour la rédaction | Aucun dans le dépôt | Oui | Une IA rédige à partir de documents fournis, jamais de mémoire seule (règle 4) |
| Import des questions | Fait | — | `questions:import` exige une source et un auteur distinct du valideur ; il ne publie jamais |
| Saison Vodun programmée | Fait | — | Vérifié : du 28 décembre 2026 au 17 janvier 2027, statut « programmée » |
| Dates des Vodun Days citées dans une question | À faire valider | Non | Une question affirme « du 2 au 9 janvier 2027 » : à confirmer à l'annonce officielle |
| 12 cartes | Fait côté données | Non | Vérifié : 12 cartes en base. Leurs illustrations n'ont pas été contrôlées |
| Villes et ligues | Fait | — | Liste de la démo |
| Langues | Français seul au lancement | — | Décision du projet ; l'anglais est prêt dans le schéma |

## Légal

| Ligne | État | Bloquant | Preuve, ou ce qui reste |
| --- | --- | --- | --- |
| Règlement du jeu et des lots | Absent | Oui | Vérifié : aucun texte dans la PWA ni dans le dépôt. À rédiger, puis à afficher dans le jeu (un écran à ajouter) |
| Avis juridique sur les lots, contact avec la LNB | À faire | Oui avant d'annoncer un lot | Question ouverte. Le jeu respecte la règle 2 : ni mise, ni droit d'entrée, ni tirage payant |
| Information sur les données personnelles | Absente | Oui | Vérifié : aucun texte dans la PWA. Le jeu garde un pseudo, une ville, une empreinte d'appareil, puis un numéro de téléphone ; la mesure d'audience part chez PostHog, en Europe |
| Formalités auprès de l'autorité béninoise de protection des données | À vérifier | À faire dire par le juriste | Je ne peux pas dire si une déclaration est due : c'est une question de droit |
| Suppression d'un compte à la demande | À vérifier | À faire dire par le juriste | Vérifié dans les routes : aucun point d'accès ne le permet au joueur |
| Entité qui exploite et facture le jeu | Non décidée | Oui pour signer un sponsor | Question ouverte |
| Marque « Vodun Days » | Respectée dans le code | Non | Vérifié : le nom n'apparaît que comme étiquette d'événement dans l'administration et dans une question, jamais comme un partenariat |
| Nom d'expéditeur des SMS | À faire valider | Avant le 17 janvier | Démarche auprès du fournisseur, à lancer tôt |

## Commercial

| Ligne | État | Bloquant | Preuve, ou ce qui reste |
| --- | --- | --- | --- |
| Modules Sponsors et Lots | Fait | — | Lot 3 |
| Sponsors signés | Aucun dans les données | À décider | Vérifié : 0 sponsor en base. Le jeu se lance sans, mais c'est le sponsor qui le finance |
| Lots de la saison Vodun | Aucun dans les données | Oui avant de les annoncer | Vérifié : 0 lot en base. Les lots sont offerts par les sponsors : pas de sponsor, pas de lot |
| Bilan d'audience pour les sponsors | Lot 8 | Non | Les chiffres se lisent déjà au tableau de bord |
| Paiements | Lot 5 | Non | Rien de payant au lancement. Le compte marchand demande une à trois semaines : à ouvrir sans attendre |
| Nom de domaine et comptes sociaux | À vérifier | Oui pour le domaine | Question ouverte |
| Annonce du lancement | Hors du dépôt | — | Rien à constater ici |

## Décisions à prendre

| Décision | Par défaut si rien n'est décidé |
| --- | --- |
| Que faire si le VPS ne tient pas la charge mesurée | Plafonner les duels par heure depuis l'administration |
| Production et recette sur le même VPS, ou deux | Un seul, par économie ; la recette s'arrête pendant les heures de pointe |
| Réserver les classements aux numéros vérifiés | Non : tout le monde est classé, seuls les lots exigent un numéro |
| Durée de vie des jetons des joueurs | Sans expiration |
| Seuil d'alerte des comptes complices | 5 duels entre les deux mêmes comptes en une heure |
| Stockage extérieur des sauvegardes, fournisseur de SMS, service de surveillance | Aucun défaut possible : sans choix, la ligne reste bloquante |

## Calendrier conseillé

| Avant le | À faire |
| --- | --- |
| 1er décembre | Dépôt GitHub, fusion du lot 4 ; commande du VPS et du domaine ; désignation du valideur ; prise de contact avec un juriste |
| 7 décembre | Recette en service ; premier déploiement par le flux ; jeu essayé sur des téléphones |
| 14 décembre | Test de charge sur le VPS ; copie des sauvegardes et surveillance en place ; règlement et texte sur les données rédigés |
| 21 décembre | 500 questions validées ; production en service ; répétition du lancement sur le VPS |
| 24 décembre | Gel des déploiements |
| 28 décembre | Lancement ; la saison Vodun s'active seule |

## Ce que je n'ai pas pu vérifier

- Tout ce qui se passe sur un serveur : il n'y en a pas. Recette, production, certificat, DNS, flux GitHub, téléchargement des images, temps de restauration réel, charge réelle.
- Le jeu sur un vrai téléphone, sur un réseau mobile béninois.
- L'envoi d'un vrai SMS et la réception d'un événement par PostHog.
- La copie d'une sauvegarde vers un vrai stockage extérieur.
- L'administration dans un navigateur depuis le passage au mode « worker » : seule sa page de connexion a été ouverte.
- L'état des démarches hors du dépôt : sponsors, lots, juriste, valideur, domaine, comptes sociaux, compte marchand. Les lignes correspondantes disent ce que montrent les données, pas ce qui a pu avancer ailleurs.
- Les illustrations des cartes et l'exactitude des 12 questions de démonstration.

## Répétition du lancement

Faite le 28 novembre 2026 sur le poste, d'un bout à l'autre, en suivant `infra/README.md`. À refaire sur le VPS avant le 21 décembre.

| Étape | Résultat |
| --- | --- |
| Mise en service sur une pile vide | 36 s ; `/api/v1/health` répond, le jeu et l'administration s'affichent, HTTP renvoie vers HTTPS |
| Données de départ | 32 réglages, 12 cartes, saison Vodun programmée, compte d'administration, 12 questions de démonstration |
| Premiers duels | 30 duels finis par 20 joueurs, aucune erreur, 95e centile à 83 ms |
| Sauvegarde | Fichier écrit ; « État du système » la montre, « Dégradée » faute de copie extérieure |
| Bascule vers une nouvelle version | 49 s |
| Retour arrière | 58 s ; la version précédente est de nouveau en service |
| Pendant les deux bascules | 287 requêtes : 286 réponses 200, une erreur 504 |
| Duels après le retour arrière | 18 duels finis, aucune erreur |
