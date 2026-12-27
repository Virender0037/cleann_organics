<?php

namespace App\Services\Orders;

use RuntimeException;

/** A cancellation, return or refund step that the rules do not allow right now. The message is safe to show. */
class NotAllowed extends RuntimeException {}
