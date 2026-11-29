<?php

namespace App\Payments;

use App\Models\Trail;

/** Ce qu'un joueur peut payer : les articles de config/payments.php et les parcours publiés. */
class Catalog
{
    /**
     * @return array{amount: int, currency: string, production: bool}|null Nul : article inconnu, ou fermé en production
     */
    public static function find(string $code): ?array
    {
        // « trail:{id} » : le prix est celui du parcours, en XOF (docs/plans/lot-6.md, constat 2).
        if (preg_match('/^trail:(\d+)$/', $code, $match)) {
            $trail = Trail::where('status', Trail::PUBLISHED)->whereIn('type', Trail::SELLABLE_TYPES)->where('country', config('duel.country'))
                ->where('price_xof', '>', 0)->find((int) $match[1]);

            return $trail ? ['amount' => $trail->price_xof, 'currency' => 'XOF', 'production' => true] : null;
        }

        $product = config("payments.products.{$code}");

        if (! is_array($product) || (app()->isProduction() && ! $product['production'])) {
            return null;
        }

        return $product;
    }
}
