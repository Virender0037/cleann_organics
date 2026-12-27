<?php

namespace App\Services\Mail;

use RuntimeException;

/** The mail server's name or port is not one this site will connect to. The message is safe to show to an admin. */
class UnsafeMailServer extends RuntimeException {}
