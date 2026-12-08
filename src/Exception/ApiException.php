<?php

declare(strict_types=1);

namespace Coinlore\CryptoApi\Exception;

/**
 * The API answered with an error status. `$errorCode` is the API's error code, such as
 * `coin_not_found`, or null when the response had no error body.
 */
class ApiException extends CoinloreException
{
    public function __construct(
        public readonly int $status,
        public readonly ?string $errorCode,
        string $message,
        public readonly mixed $body = null,
    ) {
        parent::__construct(
            $errorCode !== null ? "{$status} {$errorCode}: {$message}" : "{$status}: {$message}",
            $status,
        );
    }

    /** The exception class for an HTTP status. */
    public static function fromStatus(int $status, ?string $errorCode, string $message, mixed $body = null): self
    {
        return match (true) {
            $status === 400 => new InvalidParameterException($status, $errorCode, $message, $body),
            $status === 404 => new NotFoundException($status, $errorCode, $message, $body),
            $status === 429 => new RateLimitException($status, $errorCode, $message, $body),
            $status === 503 => new DataUnavailableException($status, $errorCode, $message, $body),
            $status >= 500 => new ServerException($status, $errorCode, $message, $body),
            default => new self($status, $errorCode, $message, $body),
        };
    }
}
