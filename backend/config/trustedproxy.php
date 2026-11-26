<?php

return [

    /*
     * Proxys dont on croit l'en-tête X-Forwarded-For : Traefik, en recette et en production.
     * Liste d'adresses ou de plages séparées par des virgules, par exemple « 172.18.0.0/16 ».
     * Vide par défaut : sans proxy déclaré, l'en-tête est ignoré et un client ne peut pas se faire
     * passer pour une autre adresse afin d'échapper aux limites de débit.
     * Ne pas mettre « * » si le port de l'application est joignable sans passer par Traefik.
     */
    'proxies' => env('TRUSTED_PROXIES'),

];
