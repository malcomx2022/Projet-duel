<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Settings;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Règlement du jeu et information sur les données personnelles, lus sans compte : on les consulte avant de
 * s'inscrire. Le texte vient de Réglages (legal.rules, legal.privacy), dans la langue demandée ou, à défaut,
 * en français.
 */
class LegalController extends Controller
{
    public const DOCUMENTS = ['rules', 'privacy'];

    public function __invoke(string $document, Settings $settings): JsonResponse
    {
        $texts = (array) $settings->get("legal.{$document}", []);
        $locale = filled($texts[app()->getLocale()] ?? null) ? app()->getLocale() : 'fr';

        if (blank($texts[$locale] ?? null)) {
            throw new NotFoundHttpException;
        }

        return response()->json(['data' => ['document' => $document, 'locale' => $locale, 'body' => $texts[$locale]]]);
    }
}
