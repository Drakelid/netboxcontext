<?php

declare(strict_types=1);

namespace LibreNMS\Plugins\NetBoxContext\Exceptions;

use RuntimeException;

/**
 * Base for everything this plugin throws.
 *
 * Messages are written to be shown to an operator: they say what failed and
 * against which endpoint, and they never carry the API token or a response
 * body. Redaction happens at the throw site via Support\Redactor.
 */
class NetBoxException extends RuntimeException
{
}
