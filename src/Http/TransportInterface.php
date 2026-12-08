<?php

declare(strict_types=1);

namespace Coinlore\CryptoApi\Http;

use Coinlore\CryptoApi\Exception\CertificateException;
use Coinlore\CryptoApi\Exception\ConnectionException;

/**
 * Sends one GET request. Implement it to use another HTTP client, such as a PSR-18
 * client or a framework's HTTP client.
 */
interface TransportInterface
{
    /**
     * Return the response for any HTTP status, including errors.
     *
     * @param array<string, string> $headers
     * @param float $timeout Seconds to wait for the whole response.
     *
     * @throws CertificateException When the TLS certificate cannot be verified (not retried).
     * @throws ConnectionException When there is no response (retried).
     */
    public function send(string $url, array $headers, float $timeout): Response;
}
