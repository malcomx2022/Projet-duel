<?php

namespace App\Services;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/**
 * Met un numéro de téléphone au format international (E.164), pour que deux écritures d'un même numéro
 * donnent la même valeur : c'est elle qui se compare (« un lot par numéro ») et qui reçoit le SMS.
 */
class PhoneNumber
{
    /**
     * @param  string  $country  Pays du joueur (ISO 3166-1, deux lettres) : il sert aux numéros écrits sans indicatif
     * @return string|null Le numéro au format E.164, ou nul s'il n'est pas un numéro valide
     */
    public static function normalize(string $raw, string $country): ?string
    {
        $number = preg_replace('/[\s.\-()]/', '', trim($raw)) ?? '';

        // Bénin : les numéros sont passés de huit à dix chiffres le 30 novembre 2024, les huit anciens précédés de 01.
        // L'ancienne écriture reste dans les habitudes : on la ramène à la nouvelle.
        if ($country === 'BJ' && preg_match('/^\d{8}$/', $number)) {
            $number = '01'.$number;
        }
        $number = preg_replace('/^(?:\+|00)229(\d{8})$/', '+22901$1', $number) ?? $number;

        $util = PhoneNumberUtil::getInstance();

        try {
            $parsed = $util->parse($number, $country);
        } catch (NumberParseException) {
            return null;
        }

        return $util->isValidNumber($parsed) ? $util->format($parsed, PhoneNumberFormat::E164) : null;
    }

    /** Pour l'affichage : « +229 •••• ••56 ». Le numéro entier ne revient jamais à l'écran. */
    public static function mask(string $phone): string
    {
        return substr($phone, 0, 4).' •••• ••'.substr($phone, -2);
    }
}
