<?php

namespace App\Payments;

use RuntimeException;

/** L'agrégateur ne répond pas, ou répond par une erreur : rien n'a été encaissé ni lu. */
class GatewayUnavailable extends RuntimeException {}
