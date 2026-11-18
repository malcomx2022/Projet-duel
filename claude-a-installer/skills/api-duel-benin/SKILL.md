---
name: api-duel-benin
description: "Conventions d'API de Duel Bénin. À utiliser pour créer ou modifier un point d'accès, une Resource, une Form Request, une Policy ou un test d'API."
---

# Conventions d'API

- Préfixe `/api/v1` ; un changement incompatible crée `/api/v2`.
- Authentification : jeton Sanctum pour le jeu, session et double authentification pour l'administration, clé d'API avec portées pour les partenaires.
- Erreurs : `{ "error": { "code": "...", "message": "...", "details": {} } }`. Codes : `unauthenticated`, `forbidden`, `not_found`, `validation_failed`, `rate_limited`, `endpoint_disabled`, `conflict`.
- Pagination par curseur : `cursor`, `limit` (100 au plus).
- `Idempotency-Key` obligatoire sur les créations de paiement et d'achat.
- `Accept-Language` : `fr` ou `en`.
- Dates ISO 8601 en UTC ; montants entiers avec code de devise.
- Chaque point d'accès respecte son réglage dans `api_endpoint_settings` : désactivé, il répond 503 `endpoint_disabled` ; sa limite par minute s'applique.

## Gabarit d'un point d'accès

1. Route dans `routes/api.php`, groupe `v1`.
2. Form Request : règles et messages en français.
3. Policy : droit vérifié côté serveur.
4. Action ou service : la logique métier, testable seule.
5. Resource : forme de la réponse.
6. Tests Pest : succès, validation, droit refusé, limite, et un test par rôle pour l'administration.
7. Mise à jour du contrat OpenAPI.

Le catalogue complet est dans `docs/contexte-projet.md`.
