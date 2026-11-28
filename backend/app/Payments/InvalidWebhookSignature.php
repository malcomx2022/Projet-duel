<?php

namespace App\Payments;

use RuntimeException;

/** Webhook sans signature, ou dont la signature ne correspond pas au corps reçu : il est ignoré. */
class InvalidWebhookSignature extends RuntimeException {}
