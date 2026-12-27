<?php

namespace App\Services\Payment;

use RuntimeException;

/** Razorpay may or may not have made the refund: no answer, or one that proves nothing. It must never be sent again on a guess. */
class RefundOutcomeUnknown extends RuntimeException {}
