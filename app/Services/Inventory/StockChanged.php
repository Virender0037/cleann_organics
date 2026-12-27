<?php

namespace App\Services\Inventory;

use RuntimeException;

/** Someone else changed the stock first. The message is safe to show. */
class StockChanged extends RuntimeException {}
