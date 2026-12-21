<?php

namespace Give\Framework\PaymentGateways\Exceptions;

use Give\Framework\Exceptions\Primitives\Exception;

/**
 * Another request holds the donation, and it may stop before it saves, so the caller must try again.
 *
 * @since TBD
 */
class DonationBusy extends Exception
{
}
