<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LeaderboardRequest;
use App\Http\Requests\PartnerQuestionsRequest;
use App\Http\Requests\StorePartnerWebhookRequest;
use App\Http\Resources\PartnerQuestionResource;
use App\Http\Resources\PartnerTrailResource;
use App\Models\Question;
use App\Models\Sponsor;
use App\Models\Trail;
use App\Services\Leaderboards;
use App\Services\SponsorReports;
use App\Services\Webhooks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API des partenaires (lot 7). La clé d'API et sa portée sont contrôlées par l'intergiciel « partner ». */
class PartnerController extends Controller
{
    private const QUESTIONS_PER_PAGE = 50;

    /** Classement des villes de la saison en cours. Sans « kind », le Bénin. */
    public function cities(LeaderboardRequest $request, Leaderboards $leaderboards): JsonResponse
    {
        return response()->json($leaderboards->cities(null, $request->validated('kind') ?? 'home'));
    }

    /** Parcours publiés de l'édition : la vitrine, sans étapes ni récit. */
    public function trails(Request $request): JsonResponse
    {
        $trails = Trail::where('status', Trail::PUBLISHED)->where('country', config('duel.country'))
            ->with('translations')->withCount('steps')->orderBy('id')->get();

        return response()->json(['data' => PartnerTrailResource::collection($trails)->resolve($request)]);
    }

    /** Marque blanche : questions publiées d'un thème, avec leur bonne réponse. Fermé par défaut. */
    public function questions(PartnerQuestionsRequest $request): JsonResponse
    {
        $questions = Question::where('status', 'published')->where('country', config('duel.country'))
            ->where('theme', $request->validated('theme'))
            ->where('id', '>', (int) $request->validated('cursor', 0))
            ->with('translations')->orderBy('id')->limit(self::QUESTIONS_PER_PAGE + 1)->get();

        $page = $questions->take(self::QUESTIONS_PER_PAGE);

        return response()->json([
            'data' => PartnerQuestionResource::collection($page)->resolve($request),
            'meta' => ['next_cursor' => $questions->count() > self::QUESTIONS_PER_PAGE ? (string) $page->last()->id : null],
        ]);
    }

    /**
     * Bilan figé du sponsor auquel la clé est liée. Tout autre cas répond 404, sans dire lequel.
     * L'identifiant arrive brut et le sponsor se cherche ici, après le contrôle de la clé : sans clé, la réponse
     * est 401 que le sponsor existe ou non.
     */
    public function sponsorReport(Request $request, string $sponsor, SponsorReports $reports): JsonResponse
    {
        $found = Sponsor::find((int) $sponsor);
        $report = $found ? $reports->forKey($request->attributes->get('api_key'), $found) : null;
        abort_if($report === null, 404);

        return response()->json(['data' => $report]);
    }

    /** Déclare un webhook. Le secret de signature n'est rendu qu'ici. */
    public function storeWebhook(StorePartnerWebhookRequest $request, Webhooks $webhooks): JsonResponse
    {
        [$webhook, $secret] = $webhooks->register(
            $request->attributes->get('api_key'),
            $request->validated('url'),
            $request->validated('events'),
        );

        return response()->json(['data' => [
            'id' => $webhook->id,
            'url' => $webhook->url,
            'events' => $webhook->events,
            'enabled' => $webhook->enabled,
            'secret' => $secret,
        ]], 201);
    }
}
