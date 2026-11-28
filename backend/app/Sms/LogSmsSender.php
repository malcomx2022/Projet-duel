<?php

namespace App\Sms;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LogicException;

/**
 * Écrit le SMS dans le journal de l'application au lieu de l'envoyer : le développeur y lit son code.
 * Refusé en production : un code de vérification n'a rien à faire dans un journal.
 */
class LogSmsSender implements SmsSender
{
    public function send(string $phone, string $message): void
    {
        if (app()->isProduction()) {
            throw new LogicException('Le pilote SMS « log » est interdit en production : réglez SMS_DRIVER sur le fournisseur.');
        }

        // Le numéro est masqué : la recette peut recevoir de vrais numéros, et un journal se garde longtemps.
        Log::info('SMS (non envoyé, pilote « log »)', ['phone' => Str::mask($phone, '•', 4, -2), 'message' => $message]);
    }
}
