<?php

namespace App\Sms;

/** Envoi d'un SMS. Deux mises en œuvre : le journal en développement, le fournisseur en production. */
interface SmsSender
{
    /** @param  string  $phone  Numéro au format international (E.164) */
    public function send(string $phone, string $message): void;
}
