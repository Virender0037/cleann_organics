<?php

namespace App\Services\Shipping\Exceptions;

/**
 * Documented 403 FORBIDDEN: the API key authenticated but its role may not do this (a `viewer` key sent a create,
 * book, cancel or other write). Fixed by using a key with the `admin` role — not by retrying.
 */
class NimbusPostForbidden extends NimbusPostException {}
