<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompleteTrailStepRequest;
use App\Http\Requests\StoreTrailPurchaseRequest;
use App\Http\Resources\TrailPurchaseResource;
use App\Http\Resources\TrailResource;
use App\Models\Trail;
use App\Models\TrailPurchase;
use App\Payments\Catalog;
use App\Services\Analytics;
use App\Services\Trails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrailController extends Controller
{
    /** Catalogue des parcours publiés. */
    public function index(Request $request, Trails $trails): JsonResponse
    {
        return response()->json(['data' => TrailResource::collection($trails->catalogue($request->user()))->resolve($request)]);
    }

    /** Un parcours et ses étapes ; le récit n'est rendu qu'à celui qui possède le parcours. */
    public function show(Request $request, Trail $trail, Trails $trails, Analytics $analytics): JsonResponse
    {
        $trail = $trails->detail($trail, $request->user());
        // Dépublié : il n'existe plus que pour ceux qui le possèdent.
        abort_unless($trail->status === Trail::PUBLISHED || $trail->ownedPurchase, 404);

        // La PWA ouvre le parcours avec « ?source=offer » quand le joueur suit l'offre de l'écran de résultat.
        if ($request->query('source') === 'offer') {
            $analytics->track('trail_offer_opened', $request->user()->id, ['trail_id' => $trail->id, 'type' => $trail->type]);
        }

        return response()->json(['data' => (new TrailResource($trail))->resolve($request)]);
    }

    /** Achète le parcours, pour soi ou pour un proche : 201, ou 200 quand la même clé rejoue la même demande. */
    public function purchase(StoreTrailPurchaseRequest $request, Trail $trail, Trails $trails): JsonResponse
    {
        // Publié et d'un type qui se vend : c'est le catalogue qui le dit, comme pour le prix.
        abort_if(Catalog::find("trail:{$trail->id}") === null, 404);

        [$purchase, $created] = $trails->purchase(
            $request->user(),
            $trail,
            $request->validated('idempotency_key'),
            $request->validated('beneficiary'),
        );

        return response()->json(['data' => (new TrailPurchaseResource($purchase))->resolve($request)], $created ? 201 : 200);
    }

    /** Valide une étape. Réservé au bénéficiaire : celui qui a offert le parcours ne le joue pas. */
    public function completeStep(CompleteTrailStepRequest $request, TrailPurchase $purchase, int $n, Trails $trails): JsonResponse
    {
        abort_unless($purchase->beneficiary_id === $request->user()->id, 404);

        return response()->json(['data' => $trails->completeStep($purchase, $n, $request->validated('code'), $request->validated('answer'))]);
    }
}
