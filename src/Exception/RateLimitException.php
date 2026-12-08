<?php

declare(strict_types=1);

namespace Coinlore\CryptoApi\Exception;

/** HTTP 429: too many requests. */
class RateLimitException extends ApiException
{
}
