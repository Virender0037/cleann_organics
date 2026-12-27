<?php

namespace App\Services\Payment;

use RuntimeException;

/** Razorpay answered clearly that it did not make the refund. The message is safe to show to staff. */
class RefundRefused extends RuntimeException {}
