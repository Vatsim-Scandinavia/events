<?php

namespace App\Integrations\Discord;

use RuntimeException;

/**
 * Discord turned a bot call down for good, such as for a reset token or a missing permission:
 * trying again won't help. The code is Discord's error code. The message is shown to staff, so
 * it must never contain the token.
 */
class BotRefused extends RuntimeException {}
