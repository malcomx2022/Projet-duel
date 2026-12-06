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
        // En production, rien ne se vend tant que l'agrégateur n'encaisse pas pour de vrai : un parcours payé en
        // bac à sable (numéro de test) serait livré sans argent. Le mode « live » de FedaPay n'est pas encore codé.
        if (app()->isProduction() && (config('payments.driver') !== 'fedapay' || config('payments.fedapay.environment') === 'sandbox')) {
            return null;
        }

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
