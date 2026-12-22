# Questions

Une question n'entre dans le jeu qu'avec une source et l'accord du valideur culturel.

## Fichiers

- `saison-vodun.json` : 12 questions bilingues reprises de la démo, au statut `a_valider`. Elles viennent des connaissances d'une IA : chaque réponse et chaque source reste à vérifier avant publication.
- `ouidah-lot-1.xlsx` : 24 questions sur Ouidah (Route des Captifs, Porte du Non-Retour, fort portugais, Temple des Pythons, forêt de Kpassè), rédigées par une IA à partir de `contenu/sources/ouidah/` et des pages qu'il cite. Statut « À valider » ; la colonne `remarques` liste les points à vérifier pour chaque question.

## Canevas Excel (le plus simple)

`canevas-questions.xlsx` : une question par ligne dans la feuille « Questions ». Listes déroulantes pour le thème, la difficulté, l'événement et la bonne réponse ; aide au survol de chaque en-tête ; cases en rouge quand une valeur obligatoire manque, qu'une ref est en double, que deux réponses sont identiques ou que l'explication dépasse 200 caractères. Les colonnes `redacteur` et `remarques` servent au suivi et ne sont pas importées.

Copier le canevas (par exemple `ouidah-lot-1.xlsx`), le remplir, puis :

```
php artisan questions:import ../contenu/questions/ouidah-lot-1.xlsx --author=adresse@exemple.bj
```

Le même fichier s'importe aussi depuis l'administration (Import en lot, « Importer un fichier Excel »), sans accès au serveur : les lignes valides entrent alors en brouillon, les autres sont listées avec leur numéro.

Par la commande, mêmes règles que le format JSON ci-dessous : tout ou rien, statut « À valider », source obligatoire, ref déjà importée ignorée.

## Format JSON

```json
{
  "ref": "vodun-001",
  "statut": "a_valider",
  "bonne_reponse": 2,
  "theme": "Histoire",
  "difficulte": 2,
  "evenement": null,
  "theme_parcours": null,
  "source": "Lien ou référence vérifiable",
  "fr": { "enonce": "", "reponses": ["", "", "", ""], "explication": "" },
  "en": { "enonce": "", "reponses": ["", "", "", ""], "explication": "" }
}
```

Trois champs servent au tirage du duel (ajoutés le 19 novembre 2026) :

- `theme` : Patrimoine, Histoire, Rites publics, Langues, Gastronomie, Musique et arts ou Géographie.
- `difficulte` : 1 facile, 2 moyenne, 3 difficile.
- `evenement` : `null` pour une question permanente, sinon l'identifiant de l'événement de la saison, en minuscules et tirets bas (par exemple `vodun_days`).

`ref` est unique : la commande d'import s'en sert pour ne pas créer de doublon.

## Import en base

```
php artisan questions:import ../contenu/questions/saison-vodun.json --author=adresse@exemple.bj
```

- Les questions entrent au statut « À valider ». La commande ne publie jamais : c'est le rôle du valideur culturel, dans l'administration.
- `--author` désigne le membre de l'équipe inscrit comme auteur. L'auteur d'une question ne peut pas la valider.
- Tout ou rien : une seule question invalide et rien n'est importé. La commande donne le numéro et la référence de chaque question fautive.
- Une source vide, ou qui commence par « À compléter », est refusée.
- Une question déjà importée n'est ni recréée ni modifiée.

`bonne_reponse` va de 1 à 4. `en` est facultatif : une question non traduite n'est pas servie en anglais.

## Format texte de l'import en lot

Une question par ligne, cinq parties séparées par une barre verticale :

```
énoncé | réponse 1; réponse 2; réponse 3; réponse 4 | numéro de la bonne réponse | explication | source
```

## Règles de qualité

- Une seule réponse exacte, sans ambiguïté ; trois distracteurs plausibles.
- Une explication de deux lignes au plus, qui apprend quelque chose.
- Rien sur ce qui est réservé aux initiés ; aucun humour sur les rites.
- Chaque département représenté, pas seulement le Sud.
- Retrait automatique au-dessus de 95 % ou en dessous de 10 % de réussite.
- Répartition visée : 60 % de questions permanentes, 40 % liées à la saison.
