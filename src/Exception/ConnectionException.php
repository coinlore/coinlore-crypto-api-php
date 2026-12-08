<?php

declare(strict_types=1);

namespace Coinlore\CryptoApi\Exception;

/** The API could not be reached, or it did not answer in time. Network errors are retried first. */
class ConnectionException extends CoinloreException
{
}
