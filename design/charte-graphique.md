# Charte graphique

L'identité s'inspire des tentures appliquées d'Abomey : un fond de tissu sombre, des aplats de couleurs franches posés dessus et cousus.

## Principes

- **Fond tissu** indigo nuit pour le jeu ; toile claire pour le plan de travail de l'administration.
- **Aplats francs**, sans dégradé ni ombre portée décorative.
- **Pièce cousue** : les blocs importants portent une piqûre en pointillés à l'intérieur du bord (classe `cousu`).
- **Bas en dents** : les bandeaux de saison et de résultat sont découpés en dents (classe `dents`).
- **Bandes de motifs** entre les zones : triangles alternés (`bande-a`), losanges et cauris (`bande-b`).
- **Losange** pour les rangs, les lettres de réponse et les points de progression.

## Couleurs

| Jeton | Valeur | Rôle |
| --- | --- | --- |
| `--nuit` | #12112B | Fond du jeu, texte sur fond clair |
| `--indigo` | #23215C | Surfaces sur fond nuit |
| `--kaolin` | #F5EFE0 | Texte clair, cartes de question |
| `--toile` | #FFFBF1 | Surfaces de l'administration |
| `--mais` | #F4B81C | Action principale |
| `--rouge` | #D7352B | Saison, alerte, mauvaise réponse |
| `--feuille` | #1E9154 | Bonne réponse, validé |
| `--lagune` | #3B7BE0 | Information, défi du jour |

États : réussi en feuille, en attente en maïs, échec en rouge, inactif en gris nuit à 10 %, information en lagune.

## Typographie

- Titres : Bowlby One, avec parcimonie (titres, boutons principaux, chiffres clés).
- Texte : Schibsted Grotesk, graisses 400 à 700.
- Chiffres alignés en colonnes : `font-variant-numeric: tabular-nums`.

## Icônes

`icones.svg` contient 31 icônes dessinées pour le projet, en aplats, sur une grille de 48 par 48 : récades croisées (duel), cauri, case, trône, chemin, carnet, Porte du Non-Retour, Zangbéto (raphia), pirogue, requin, Tata Somba, tambour, masque, calebasse, bouclier, arbre, ananas, soleil, damier, clé, prise, nœud, pouls, corne, ticket, couronne, langue, panier, rouleau, validé, refusé.

Usage : `<svg class="w-6 h-6"><use href="icones.svg#i-cauri"/></svg>`. La couleur suit `currentColor`.

## À ne pas faire

- Pas de bibliothèque d'icônes externe, pas d'emoji.
- Pas de dégradé violet ou bleu, pas de fond crème à accent terre cuite.
- Pas de symbole sacré réservé aux initiés ; les motifs restent ceux de l'espace public.
- Pas de portrait de personne réelle.
