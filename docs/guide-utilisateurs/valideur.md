# Guide du valideur culturel

Le valideur culturel garantit que chaque question publiée est **juste, sourcée et respectueuse**. Il relit les questions des autres, les valide ou les rejette, suit les traductions et traite les signalements des joueurs.

[Retour à l'index](README.md)

Modules visibles : **Tableau de bord**, **Questions**, **Import en lot**, **Traductions**, **Signalements**. Les autres modules n'apparaissent pas dans son menu et restent fermés.

## 1. Se connecter

| Adresse et mot de passe | Code de double authentification |
| --- | --- |
| ![Connexion](captures/valideur/01-connexion.png) | ![Double authentification](captures/valideur/02-double-authentification.png) |

1. Ouvrir l'administration (`/admin`), saisir son adresse électronique et son mot de passe.
2. Saisir le code à 6 chiffres de l'application d'authentification du téléphone. Le formulaire part seul au sixième chiffre.

À la toute première connexion, l'administrateur a fourni un mot de passe provisoire : il faut le changer et activer la double authentification dans son profil (avatar en haut à droite) avant d'accéder aux modules.

## 2. Tableau de bord

![Tableau de bord du valideur](captures/valideur/03-tableau-de-bord.png)

Le bloc **À traiter** donne le travail du jour : questions à valider, signalements ouverts, questions à traduire. Chaque ligne mène au module concerné.

## 3. Relire et valider les questions

![Liste des questions](captures/valideur/04-questions.png)

La liste montre chaque question avec son thème, sa difficulté, son taux de réussite et son statut. Les questions **À valider** portent les boutons **Valider** et **Rejeter**.

![Relire une question](captures/valideur/05-valider-une-question.png)

Pour relire une question, **Modifier** l'ouvre en entier : énoncé, quatre réponses, numéro de la bonne réponse, explication, thème, événement, difficulté, période jouable, source.

Points à contrôler :

- la **source** existe et confirme la bonne réponse ;
- les quatre réponses sont différentes, et une seule est juste ;
- l'énoncé est clair et sans faute ;
- l'explication est exacte et courte ;
- rien de ce qui est **réservé aux initiés** n'est révélé ; le **sacré** est respecté ;
- la difficulté (1 facile, 3 difficile) est plausible.

Puis, sur la ligne de la question :

- **Valider** : la question est publiée et entre tout de suite dans le tirage des duels ;
- **Rejeter** : elle revient en brouillon, pour que son auteur la reprenne.

Règles :

- **l'auteur d'une question ne peut pas la valider.** C'est aussi vrai de celui qui l'a **modifiée** : si le valideur corrige une question et enregistre, sa validation revient à une autre personne. Pour une correction importante, mieux vaut rejeter et laisser l'auteur reprendre ;
- une question sans source ne peut être ni soumise ni publiée ;
- une question rédigée avec une IA doit partir de documents fournis, jamais de la mémoire seule.

Une question **Publiée** ne se modifie pas. Pour la corriger : **Retirer** (elle sort du tirage, les duels en cours la gardent), corriger, puis **Resoumettre** ; un autre membre la valide. Une question réussie à plus de 95 % ou à moins de 10 % est marquée « À retirer » : trop facile ou trop difficile, elle est à revoir.

Le valideur peut aussi rédiger : **Nouvelle question**, puis **Soumettre**. Un autre membre la validera.

## 4. Import en lot

![Import en lot](captures/valideur/06-import-en-lot.png)

Pour ajouter beaucoup de questions d'un coup, deux façons :

- **Importer un fichier Excel** : choisir le canevas rempli (`contenu/questions/canevas-questions.xlsx`, 500 lignes au plus). Le thème, la difficulté et l'événement se lisent sur chaque ligne ; la source est obligatoire ;
- **Contrôler et importer en brouillon** : coller **une question par ligne** et choisir le thème, l'événement et la difficulté pour tout le lot.

Ensuite :

- Les lignes valides entrent **en brouillon** : elles ne sont pas publiées.
- Les lignes refusées sont listées avec leur numéro et la raison du rejet : les corriger et les réimporter. Dans un fichier Excel, le numéro est celui de la ligne d'Excel, et les questions déjà entrées sont refusées sans être touchées.
- Pour les soumettre d'un coup : **Voir les brouillons**, tout cocher, puis **Soumettre la sélection**.
- Le format attendu est décrit dans `contenu/questions/`.
- **L'auteur d'un import ne valide pas ses propres questions** : un autre membre les relit.

## 5. Traductions

![Traductions](captures/valideur/07-traductions.png)

Le tableau montre, par langue, combien de questions publiées ou en validation sont traduites. **Une question non traduite n'est pas servie** dans la langue concernée. Seul le français est livré au lancement : l'anglais se prépare, sans être servi.

## 6. Signalements

![Signalements](captures/valideur/08-signalements.png)

Chaque ligne donne la date, la question, le motif écrit par le joueur, le nombre de joueurs qui l'ont signalée et le statut (Ouvert, Traité). **Trois signalements suspendent la question** jusqu'à sa relecture.

- **Retirer la question** : le signalement est fondé (erreur, ambiguïté, deux réponses possibles). La question sort du tirage ; elle peut être corrigée puis resoumise.
- **Classer sans suite** : la question est juste.

Le jeu n'a pas encore d'écran pour qu'un joueur signale une question (point ouvert dans `docs/lancement.md`) : seuls les signalements envoyés directement au serveur apparaissent ici.

## Rappels

- Chaque validation, rejet ou retrait est écrit dans le Journal, avec le nom du membre.
- Le valideur ne voit ni les joueurs, ni les paiements, ni les sponsors.
