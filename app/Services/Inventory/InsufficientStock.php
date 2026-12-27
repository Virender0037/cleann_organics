<?php

namespace App\Services\Inventory;

use RuntimeException;

/** The change would leave less than nothing. The message is safe to show. */
class InsufficientStock extends RuntimeException {}
