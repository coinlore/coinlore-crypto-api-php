<?php

declare(strict_types=1);

namespace Coinlore\CryptoApi\Exception;

/**
 * HTTP 404: the coin, exchange or sector does not exist, or it has no data for this
 * request (`technicals_not_available`, `forecast_not_available`, `price_not_available`).
 * Check `$errorCode` to tell them apart.
 */
class NotFoundException extends ApiException
{
}
