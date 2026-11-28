<?php

namespace App\Payments;

/**
 * L'agrégateur répond, mais ne connaît pas (ou plus) cette transaction : réponse définitive, à ne pas confondre
 * avec une panne. Réessayer ne sert à rien. Hérite de GatewayUnavailable : qui ne distingue pas traite une panne.
 */
class TransactionNotFound extends GatewayUnavailable {}
