<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The external system couldn't be reached, or refused the settings. The message is shown to
 * Administrators, so it must never contain a secret.
 */
class ConnectionFailed extends RuntimeException {}
