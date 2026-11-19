<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/** Fonctionnalité coupée dans les réglages : 503, code « endpoint_disabled » (voir ApiExceptionRenderer). */
class FeatureDisabled extends ServiceUnavailableHttpException
{
    public function __construct(public readonly string $feature)
    {
        parent::__construct();
    }
}
