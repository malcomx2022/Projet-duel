# Mise en application : ce qui reste après le code

Écrit le 5 décembre 2026. Le code du lancement est fini et poussé sur `main`. Ce qui reste demande un serveur, des comptes chez des fournisseurs, ou des décisions hors code. Chaque point dit quoi faire, dans quel ordre, et comment vérifier.

Les procédures détaillées existent déjà : `infra/README.md` (recette, déploiement, sauvegardes, test de charge) et `docs/lancement.md` (liste de contrôle). Ce document les ordonne et les complète.

Calendrier : lancement le 28 décembre 2026. Le VPS commande tout le reste : il est à prendre en premier.

---

## 1. Le VPS

### 1.1 Caractéristiques

Décision du 5 décembre : **un seul VPS** pour la recette et la production, côte à côte. Un Traefik commun ; deux piles identiques, chacune avec sa base, son Redis et ses volumes (`infra/docker-compose.traefik.yml` et `infra/docker-compose.jeu.yml`, essayées ensemble sur le poste).

Ce que fait tourner chaque pile :

- Traefik ;
- l'application (FrankenPHP en mode worker) ;
- la PWA ;
- Reverb ;
- Horizon ;
- le planificateur ;
- PostgreSQL 16 ;
- Redis 7.

Pendant une bascule blue-green, deux conteneurs de l'application tournent ensemble quelques secondes. Les deux piles se partagent le processeur, la mémoire et le disque : la recette reste au repos la plupart du temps, mais un test de charge sur elle ralentit la production (à lancer hors des heures de jeu).

Le test de charge du 5 décembre (200 joueurs, poste de 12 cœurs) a mesuré environ 2,7 cœurs pour l'application et 1,1 cœur pour PostgreSQL, à 63 requêtes par seconde.

Il a aussi montré que **le disque compte** : chaque `COMMIT` attend l'écriture sur disque. Un disque NVMe local est donc indispensable. Un disque réseau lent ramènerait les lenteurs corrigées le 5 décembre.

| | Minimum (recette seule) | **Recommandé (lancement)** | Confort (plus de 500 duels simultanés) |
| --- | --- | --- | --- |
| Processeur | 2 vCPU | **4 vCPU dédiés ou de bonne qualité** | 8 vCPU |
| Mémoire | 4 Go | **8 Go** | 16 Go |
| Disque | 40 Go SSD | **80 Go NVMe** | 160 Go NVMe |
| Réseau | 100 Mbit/s | **1 Gbit/s, trafic illimité ou au moins 2 To/mois** | idem |
| Adresse | 1 IPv4 fixe | **1 IPv4 fixe** (+ IPv6) | idem |

- **Système** : Ubuntu Server 24.04 LTS (ou Debian 12), 64 bits. Docker Engine et son greffon Compose (version 2.20 ou plus).
- **Emplacement** : un centre de données en Europe de l'Ouest (Paris, Francfort, Amsterdam), bien relié à Cotonou par les câbles sous-marins. Un hébergeur en Afrique de l'Ouest peut réduire la latence ; à comparer par un `ping` depuis un téléphone béninois avant de choisir.
- **Indispensable chez l'hébergeur** :
  - un accès SSH par clé ;
  - un pare-feu réglable, avec seuls les ports 22, 80 et 443 ouverts ;
  - des instantanés (snapshots) du disque ;
  - une console de secours, pour reprendre la main si SSH tombe.
- **Exemples d'hébergeurs** : Hetzner, OVHcloud, Scaleway, DigitalOcean. Je n'ai pas vérifié leurs offres ni leurs prix du moment : à comparer sur ces critères.

Les chiffres « recommandé » sont une estimation, tirée d'une mesure faite sur le poste, sous Docker Desktop. Le test de charge sur le VPS (§ 1.5) la confirmera. Changer de taille de VPS chez le même hébergeur se fait en général en quelques minutes.

Avec les deux piles sur la même machine, la colonne **« Recommandé » est le minimum** : 4 vCPU, 8 Go, 80 Go NVMe. Chaque pile occupe environ 1 Go de mémoire au repos (estimation), la production en prend davantage sous charge. Si le budget le permet, 8 vCPU et 16 Go donnent de la marge pour les tests de charge et les soirs de tournoi.

### 1.2 Domaine et DNS

1. Acheter le nom de domaine (par exemple `duelbenin.bj`, ou un `.com`).
2. Créer les enregistrements A, vers l'IPv4 du VPS :
   - `recette.<domaine>` pour la recette ;
   - `<domaine>` et `www.<domaine>` pour la production.
3. Vérifier, depuis le poste : `nslookup recette.<domaine>` doit répondre l'adresse du VPS. Sans cela, Let's Encrypt ne délivre pas le certificat.

### 1.3 Préparer le serveur (une fois, en `root`)

```
apt update && apt upgrade -y
adduser deploiement --disabled-password
curl -fsSL https://get.docker.com | sh
usermod -aG docker deploiement
mkdir -p /srv/duel-benin/recette /srv/duel-benin/production && chown -R deploiement: /srv/duel-benin
ufw allow 22 && ufw allow 80 && ufw allow 443 && ufw enable
```

Puis, côté SSH :
- coller dans `/home/deploiement/.ssh/authorized_keys` la clé publique de déploiement (voir § 1.4) ;
- dans `/etc/ssh/sshd_config`, poser `PasswordAuthentication no`, puis `systemctl restart ssh`.

Vérifier : `ssh deploiement@<adresse> docker ps` répond sans demander de mot de passe.

### 1.4 Secrets GitHub

Sur le poste :

```
ssh-keygen -t ed25519 -f deploiement -N ""
ssh-keyscan <adresse du VPS>
```

Dans GitHub, dépôt > Settings > Secrets and variables > Actions > **Repository secrets** (un seul VPS, donc au niveau du dépôt) :

| Nom | Valeur |
| --- | --- |
| `DEPLOY_HOST` | Adresse IP du VPS |
| `DEPLOY_USER` | `deploiement` |
| `DEPLOY_SSH_KEY` | Contenu du fichier `deploiement` (la clé **privée**) |
| `DEPLOY_KNOWN_HOSTS` | Sortie de `ssh-keyscan`, comparée à l'empreinte affichée sur le serveur par `ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub` |

Puis Settings > Environments : créer **`recette`** et **`production`**, chacun avec une variable `SITE_URL` (`https://recette.<domaine>` et `https://<domaine>`).

La clé privée ne va nulle part ailleurs : elle donne les droits de `root` sur le serveur. Une fois collée dans GitHub, l'effacer du poste.

### 1.5 Premier déploiement, certificat, bascule, restauration, charge

Suivre `infra/README.md`, section « Recette », étapes 1 à 5 (dossier `/srv/duel-benin/recette/`, `recette.env`, `docker login ghcr.io`, `deploy.sh`). Puis, dans l'ordre :

| Étape | Commande ou geste | Attendu |
| --- | --- | --- |
| Certificat | Ouvrir `https://recette.<domaine>` | Cadenas valide, émis par Let's Encrypt |
| Santé | `curl -s https://recette.<domaine>/api/v1/health` | `{"data":{"database":"ok","cache":"ok","queue":"ok"}}` |
| Données | `db:seed`, `admin:create`, `DemoQuestionsSeeder` (README, « Données de recette ») | Connexion à `/admin`, double authentification activée |
| Déploiement automatique | Pousser un commit sur `main` | Flux `deploy` entièrement vert, y compris l'étape « deploy » |
| Bascule blue-green | Pendant un duel en cours, relancer le flux `deploy` à la main sur la même étiquette | Le duel continue, pas d'erreur côté joueur |
| Retour arrière | Flux `deploy` à la main, cible `--rollback` | `Déployé : <ancienne étiquette>` |
| Sauvegarde | Bouton « Lancer une sauvegarde » dans « État du système » | Sauvegarde du jour listée, avec sa copie extérieure (§ 2.2) |
| Restauration | `infra/README.md`, section « Restaurer » | Base restaurée à côté, comptes identiques ; noter le temps |
| Test de charge | `infra/README.md`, section « Test de charge », lancé **depuis le poste** vers le domaine | À 200 puis 500 joueurs, 95e centile sous 1 s, aucune erreur serveur. Remettre ensuite la limite et la base |
| Duel réel | Un duel complet depuis deux téléphones, avec un numéro vérifié par un vrai SMS | Critère de fin du lot 4 |

Si le test de charge déçoit, je lis le journal des requêtes lentes de PostgreSQL, comme le 5 décembre. Ce peut aussi être le moment de passer à la taille au-dessus.

**Production**, sur le même VPS : `infra/README.md`, section « Production ». En bref :
- dossier `/srv/duel-benin/production/`, fichier `production.env` copié du même modèle, avec `STACK=production`, le domaine du jeu, `APP_ENV=production`, un vrai pilote SMS et des secrets **différents** de ceux de la recette (`FEDAPAY_ENVIRONMENT` : voir 2.4) ;
- enregistrement DNS du domaine du jeu vers le même VPS ;
- déploiement **à la main seulement** : flux `deploy`, « Run workflow », environnement `production`, avec l'identifiant du commit déjà essayé en recette. Une poussée sur `main` ne touche jamais la production.

---

## 2. Les clés des services

Toutes les clés vont dans le fichier d'environnement **du serveur** (`/srv/duel-benin/recette/recette.env` ou `/srv/duel-benin/production/production.env`, lisible par son propriétaire seul), jamais dans le dépôt ni dans un message.

Après chaque ajout :
1. redéployer la pile (`bash /srv/duel-benin/recette/infra/deploy.sh /srv/duel-benin/recette/recette.env <étiquette en service>`) ;
2. dans l'administration, module **Intégrations**, cliquer sur **« Tester la connexion »** du service. Le résultat va au journal d'audit.

Ordre conseillé : SMS, stockage S3, PostHog, FedaPay, puis SMTP s'il devient utile.

### 2.1 SMS (indispensable au lancement)

Le pilote retenu est **textbee**. Il est déjà essayé en recette : un vrai SMS a été reçu.

```
SMS_DRIVER=textbee
TEXTBEE_API_KEY=...
TEXTBEE_DEVICE_ID=          # vide : l'appareil par défaut
TEXTBEE_WEBHOOK_SECRET=...  # openssl rand -hex 32
```

Dans le tableau de bord de textbee, créer le webhook `MESSAGE_FAILED` vers `https://<domaine>/api/v1/webhooks/sms/textbee`, avec le même secret.

**Limite** : 50 SMS par jour avec le compte actuel. Elle suffit pour la recette, pas pour le lancement. Avant le 28 décembre, prendre une formule plus haute ou préparer le relais :
- **Twilio** : `SMS_DRIVER=twilio`, `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN`, `TWILIO_FROM` ;
- **Infobip** : `SMS_DRIVER=infobip`, `INFOBIP_BASE_URL` (l'adresse propre au compte), `INFOBIP_API_KEY`, `INFOBIP_FROM`.

Les pilotes Twilio et Infobip sont écrits et testés, mais jamais essayés avec un vrai compte. Le bouton « Tester la connexion » fera le premier essai.

### 2.2 Stockage S3 des sauvegardes (bloquant au lancement)

Une sauvegarde qui reste sur le VPS disparaît avec lui. Choisir un stockage compatible S3 chez un **autre** fournisseur que le VPS, avec **un compartiment par environnement** (recette et production), par exemple Backblaze B2, Scaleway Object Storage, Cloudflare R2 ou Wasabi. Le volume est faible : une sauvegarde pèse quelques dizaines de Mo, et 30 sont gardées.

1. Créer un compartiment (bucket) privé, par exemple `duel-benin-sauvegardes`.
2. Créer une clé d'accès limitée à ce seul compartiment, en lecture et en écriture.
3. Dans le fichier d'environnement :

```
BACKUP_OFFSITE_DISK=s3
AWS_ACCESS_KEY_ID=...
AWS_SECRET_ACCESS_KEY=...
AWS_DEFAULT_REGION=...        # celle du fournisseur, par exemple eu-central-003
AWS_BUCKET=duel-benin-sauvegardes
AWS_ENDPOINT=https://...      # adresse S3 du fournisseur
AWS_USE_PATH_STYLE_ENDPOINT=true   # si le fournisseur le demande (MinIO, certains autres)
AWS_REQUEST_CHECKSUM_CALCULATION=when_required   # sans elle, Backblaze B2 refuse l'envoi (d'après sa documentation)
```

Vérifier :
- « Lancer une sauvegarde », puis le fichier apparaît dans le compartiment ;
- « État du système » n'affiche plus la sauvegarde comme dégradée.

« À essayer d'abord » et « en cas d'échec » : `infra/README.md`, « Copie hors du serveur ».

Le 24 décembre, `backup:run` a été essayé contre un serveur S3 simulé qui refuse les sommes de contrôle : envoi refusé sans la dernière ligne, accepté avec elle (14 et 40 Mo, fichier relu identique). Aucun vrai fournisseur n'a encore été essayé.

### 2.3 PostHog (mesure de l'audience)

1. Créer un projet sur PostHog, hébergé en Europe (`eu.posthog.com`).
2. Copier la « Project API key » (elle commence par `phc_`).

```
POSTHOG_KEY=phc_...
POSTHOG_HOST=https://eu.i.posthog.com
```

Vérifier : « Tester la connexion », puis jouer un duel ; les événements apparaissent dans PostHog (« Activity »).

### 2.4 FedaPay, bac à sable (non bloquant : les achats restent fermés jusqu'en février)

1. Créer un compte FedaPay et passer en mode **Sandbox**.
2. Copier la clé secrète de test (elle commence par `sk_sandbox_`).
3. Créer un webhook vers `https://<domaine>/api/v1/webhooks/payments/fedapay`. Noter son secret de signature.

```
PAYMENT_DRIVER=fedapay
FEDAPAY_ENVIRONMENT=sandbox
FEDAPAY_SECRET_KEY=sk_sandbox_...
FEDAPAY_WEBHOOK_SECRET=...
```

Vérifier :
- « Tester la connexion » ;
- puis un achat de l'article d'essai (100 XOF), payé avec un numéro de test de FedaPay ;
- le paiement passe à « Réussi » dans l'administration, par le webhook.

**Passer en `live`** (argent réel), une fois le compte marchand validé par FedaPay et un paiement en bac à sable réussi de bout en bout : dans `production.env` seulement, `FEDAPAY_ENVIRONMENT=live`, la clé `sk_live_…` et le secret d'un webhook créé dans le tableau de bord **live** (il diffère de celui du bac à sable), puis redéployer. Une clé qui n'est pas celle du mode est refusée avant tout appel. Tant que les cases « parcours » et « achats » des réglages sont décochées, rien ne se vend, même en `live`.

### 2.5 SMTP (non nécessaire au lancement)

Vérifié dans le code : **aucune fonction de l'application n'envoie de courriel aujourd'hui**. Le module Intégrations sait tester un serveur SMTP, mais rien ne s'en sert. Le garder à `MAIL_MAILER=log` est sans effet pour les joueurs.

S'il devient utile (bilans aux sponsors, alertes par courriel), il faudra :
- un fournisseur transactionnel (Brevo, Mailjet, Amazon SES…) ;
- les réglages `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT=587`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS=ne-pas-repondre@<domaine>`, `MAIL_FROM_NAME="Duel Bénin"` ;
- les enregistrements SPF et DKIM du domaine, donnés par le fournisseur.

---

## 3. Hors code

### 3.1 Questions sourcées et validées (le plus en retard)

Outil : **`contenu/questions/canevas-questions.xlsx`**. Mode d'emploi dans la feuille « Consignes » et dans `contenu/questions/README.md`.

Circuit d'une question :

1. **Sources.** Le rédacteur rassemble les documents : ouvrages, sites officiels, entretiens avec les guides (voir `contenu/sources/ouidah/`). Règle 4 du projet : une IA peut rédiger, mais à partir de ces documents, jamais de mémoire seule.
2. **Rédaction dans le canevas.** Une copie par lot, par exemple `ouidah-lot-1.xlsx`. Une ligne par question. La colonne `source` est précise : ouvrage et page, ou qui, où et quand pour un entretien. Les cases rouges signalent les oublis avant l'import.
3. **Import.** Avec un compte d'administration au nom du rédacteur :
   ```
   php artisan questions:import ../contenu/questions/ouidah-lot-1.xlsx --author=<adresse du rédacteur>
   ```
   En recette : `dc exec app php artisan questions:import …`, le fichier copié d'abord sur le serveur. Une seule ligne fautive et rien n'entre ; la commande nomme la ref en faute.
4. **Validation.** Le valideur culturel relit chaque question « À valider » dans l'administration. Il publie, ou renvoie avec un commentaire. L'auteur ne peut pas valider ses propres questions.
5. **Suivi.** Les questions trop faciles (plus de 95 % de réussite) ou trop dures (moins de 10 %) se retirent seules : le valideur les reprend.

Volume à viser pour le 28 décembre (lancement, 60 % permanentes et 40 % saison) :
- au moins **300 questions publiées**, réparties sur les sept thèmes, les trois difficultés et tous les départements ;
- environ **120 questions liées à la saison** (`evenement = vodun_days`).

C'est mon estimation pour qu'un joueur assidu ne revoie pas trop vite les mêmes questions ; à ajuster avec le valideur. Elle suppose environ 15 questions validées par jour d'ici là : il faut organiser la relecture dès maintenant.

Rappel : les 12 questions de la démo viennent des connaissances d'une IA et ne sont pas sourcées. Elles ne doivent pas être publiées telles quelles en production : le seeder le refuse.

### 3.2 Avis juridique (avant tout lot doté)

Questions à poser à un avocat béninois, de préférence au fait des jeux et du numérique :

1. Un duel de quiz gratuit, avec des lots offerts par des sponsors, sans mise, sans droit d'entrée et sans tirage au sort, relève-t-il de la Loterie Nationale du Bénin (LNB) ? Un accord ou une déclaration est-il nécessaire ?
2. Les tournois gratuits avec classement et lots (lot 8) changent-ils la réponse ?
3. Faut-il une déclaration auprès de l'Autorité de protection des données personnelles (APDP) ? Le jeu traite des numéros de téléphone, une ville et des scores.
4. Le droit de suppression du compte : le joueur peut supprimer son compte lui-même depuis le 8 décembre (pseudo remplacé, numéro et appareil effacés, duels et paiements gardés sous un simple identifiant). Cela suffit-il ? Combien de temps garder les paiements d'un compte supprimé ?
5. Les conditions générales et la politique de confidentialité : l'avocat les rédige ou les relit.

Tant que la réponse n'est pas écrite : aucun tournoi doté, et aucun lot annoncé publiquement (CLAUDE.md, règle 2).

### 3.3 Nom d'expéditeur des SMS (avant le 17 janvier)

Le nom d'expéditeur (« sender ID ») est le nom qui s'affiche à la place d'un numéro, par exemple `DuelBenin` : 11 caractères au plus, sans espace.

- **Avec textbee**, les SMS partent d'un téléphone Android : l'expéditeur est son numéro, et aucun nom n'est possible.
- **Avec Twilio ou Infobip**, le nom d'expéditeur se demande au fournisseur, qui l'enregistre auprès des opérateurs béninois (MTN, Moov, Celtiis). Les pièces habituelles : registre du commerce, lettre d'autorisation, exemple de message. Délai : plusieurs jours à quelques semaines. C'est pourquoi la démarche se lance tôt.
- Une fois accordé, le nom se pose dans `TWILIO_FROM` ou `INFOBIP_FROM`.

Décision à prendre : rester sur textbee (numéro affiché, limite de volume) ou passer à Twilio ou Infobip (nom affiché, coût par SMS) pour le lancement.

---

## Ce qui n'a pas pu être vérifié ici

- Les tailles de VPS sont une estimation tirée d'une mesure sous Docker Desktop. À confirmer par le test de charge sur le VPS.
- Les deux piles côte à côte ont été essayées sur le poste (routage par domaine, bases séparées, temps réel de chaque pile), pas encore sur le VPS ni avec de vrais certificats.
- Les offres, prix et délais des hébergeurs et des fournisseurs ne sont pas vérifiés.
- Les pilotes Twilio et Infobip, la copie S3, PostHog et FedaPay n'ont jamais été essayés avec un vrai compte.
- Les questions juridiques et les démarches d'expéditeur sont décrites selon la pratique courante, pas selon un texte de loi lu. L'avocat et le fournisseur font foi.
