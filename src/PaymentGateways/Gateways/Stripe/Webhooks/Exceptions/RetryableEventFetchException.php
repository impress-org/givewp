<?php

namespace Give\PaymentGateways\Gateways\Stripe\Webhooks\Exceptions;

use Give\Framework\Exceptions\Primitives\Exception;

/**
 * The webhook event could not be retrieved and delivery should be retried.
 *
 * @since 4.21.0
 * @internal
 */
final class RetryableEventFetchException extends Exception
{
}
