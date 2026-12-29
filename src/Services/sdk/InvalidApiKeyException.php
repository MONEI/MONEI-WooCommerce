<?php

namespace Monei\Services\sdk;

use Monei\ApiException;

/**
 * The API key of the shop has a wrong format, so the plugin sent nothing to MONEI.
 */
class InvalidApiKeyException extends ApiException {
}
