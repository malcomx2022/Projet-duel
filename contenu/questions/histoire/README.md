# Histoire

Questions du thème « Histoire », par lots de 25 au format du canevas (`../canevas-questions.xlsx`).
Objectif du thème : 100 questions sur les 500 (30 faciles, 40 moyennes, 30 difficiles).

| Lot | Questions | Faciles / moyennes / difficiles | Statut |
| --- | --- | --- | --- |
| `histoire-lot-1.xlsx` | 25 (`histoire-001` à `histoire-025`) | 8 / 10 / 7 | À valider |

## Méthode

1. Les faits sont repérés dans les documents du dossier `contenu/sources/général/` (sur le poste, hors dépôt).
2. Chaque fait est confirmé par une source publique en ligne. C'est elle, et elle seule, qui figure dans la colonne `source`. Les documents aux droits incertains (z-lib, Numilog, Cairn, copies de livres) servent de pistes et ne sont jamais cités.
3. Tout ce qui n'a pas pu être vérifié est signalé dans la colonne `remarques`.
4. Import : `php artisan questions:import ../contenu/questions/histoire/histoire-lot-1.xlsx --author=adresse@exemple.bj`. Rien n'est publié : chaque question attend le valideur culturel.

## Sources du lot 1

- UNESCO, « Palais royaux d'Abomey » : https://whc.unesco.org/en/list/323/
- Élysée, retour des 26 œuvres des trésors royaux d'Abomey (14/11/2021)
- Gouvernement du Bénin (gouv.bj) : loi n° 2025-09 sur la chefferie traditionnelle, Nikki, Kétou
- Encyclopædia Universalis, « Bénin : le renouveau démocratique »
- Wikipédia : « Republic of Dahomey », « History of the Kingdom of Dahomey », « Béhanzin », « 1972 Dahomeyan coup d'état », « Royaume du Dahomey »

## Points à relire par le valideur

- `histoire-005` : le nom Agojie vient de l'article français ; l'article anglais parle des « Dahomey Amazons ».
- `histoire-006` : le rôle de Cotonou dans l'explication est de connaissance courante.
- `histoire-010` : la date de fondation du Danhomè varie selon les sources ; la question l'évite.
- `histoire-018` : Tado vérifié sur la copie de l'article « Royaume du Dahomey » du dossier général ; la page en ligne reste à relire.
- Le Nord n'est présent qu'avec Nikki : les lots suivants doivent l'équilibrer (Djougou, Kouandé, Kandi…).
