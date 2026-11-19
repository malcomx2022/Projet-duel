<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    // Le client de test de Symfony envoie « Accept-Language: en-us » par défaut.
    // Les tests parlent la langue du lancement, sauf s'ils en demandent une autre.
    protected $defaultHeaders = ['Accept-Language' => 'fr'];
}
