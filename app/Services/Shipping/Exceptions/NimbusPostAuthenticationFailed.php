<?php

namespace App\Services\Shipping\Exceptions;

/** Documented 401 UNAUTHORIZED: a key header is missing or wrong, the IP is not allowlisted, or the key expired. */
class NimbusPostAuthenticationFailed extends NimbusPostException {}
