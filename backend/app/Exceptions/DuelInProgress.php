<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** 409 : le joueur a déjà un duel en cours. La réponse porte son identifiant, pour que la PWA le reprenne. */
class DuelInProgress extends ConflictHttpException
{
    public function __construct(public readonly string $duelId)
    {
        parent::__construct();
    }
}
