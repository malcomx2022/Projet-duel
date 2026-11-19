<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Cards;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Le carnet : les douze cartes, possédées ou non. */
class CardController extends Controller
{
    public function __invoke(Request $request, Cards $cards): JsonResponse
    {
        return response()->json(['data' => $cards->all($request->user())]);
    }
}
