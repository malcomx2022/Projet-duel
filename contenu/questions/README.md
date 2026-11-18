# Questions

Une question n'entre dans le jeu qu'avec une source et l'accord du valideur culturel.

## Fichiers

- `saison-vodun.json` : 12 questions bilingues reprises de la démo, au statut `a_valider`. Elles viennent des connaissances d'une IA : chaque réponse et chaque source reste à vérifier avant publication.

## Format JSON

```json
{
  "ref": "vodun-001",
  "statut": "a_valider",
  "bonne_reponse": 2,
  "theme_parcours": null,
  "source": "Lien ou référence vérifiable",
  "fr": { "enonce": "", "reponses": ["", "", "", ""], "explication": "" },
  "en": { "enonce": "", "reponses": ["", "", "", ""], "explication": "" }
}
```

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
