<?php

namespace App\Domain\Billing\Gateways;

use RuntimeException;

/** The provider could not be reached or refused a request. The message never holds a key. */
class BillingProviderException extends RuntimeException {}
