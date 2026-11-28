<?php

namespace App\Payments;

/** Lecture du catalogue de config/payments.php. */
class Catalog
{
    /**
     * @return array{amount: int, currency: string, production: bool}|null Nul : article inconnu, ou fermé en production
     */
    public static function find(string $code): ?array
    {
        $product = config("payments.products.{$code}");

        if (! is_array($product) || (app()->isProduction() && ! $product['production'])) {
            return null;
        }

        return $product;
    }
}
