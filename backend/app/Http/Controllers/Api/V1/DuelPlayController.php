<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnswerDuelRequest;
use App\Models\Duel;
use App\Services\DuelEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Jouer un duel : recevoir la question courante, y répondre. Toute la logique est dans DuelEngine. */
class DuelPlayController extends Controller
{
    public function question(Request $request, Duel $duel, DuelEngine $engine): JsonResponse
    {
        Gate::forUser($request->user())->authorize('play', $duel);

        return response()->json(['data' => $engine->question($duel, $request->user())]);
    }

    public function answer(AnswerDuelRequest $request, Duel $duel, DuelEngine $engine): JsonResponse
    {
        return response()->json(['data' => $engine->answer(
            $duel,
            $request->user(),
            $request->integer('position'),
            $request->validated('answer_index') === null ? null : $request->integer('answer_index'),
        )]);
    }
}
