<?php

declare(strict_types=1);

namespace Coinlore\CryptoApi\Http;

use Coinlore\CryptoApi\Exception\CertificateException;
use Coinlore\CryptoApi\Exception\ConnectionException;

/** Sends requests with ext-curl, the default when it is installed. */
final class CurlTransport implements TransportInterface
{
    // curl error numbers, as literals because some builds lack the constants.
    private const TIMED_OUT = 28;
    private const CERTIFICATE_ERRORS = [
        58, // CURLE_SSL_CERTPROBLEM
        60, // CURLE_PEER_FAILED_VERIFICATION
        77, // CURLE_SSL_CACERT_BADFILE
    ];

    public function send(string $url, array $headers, float $timeout): Response
    {
        $handle = curl_init($url);
        if ($handle === false) {
            throw new ConnectionException("Could not start a request to {$url}");
        }

        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = "{$name}: {$value}";
        }
        $responseHeaders = [];
        $milliseconds = max(1, (int) ceil($timeout * 1000));

        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT_MS => $milliseconds,
            CURLOPT_TIMEOUT_MS => $milliseconds,
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders): int {
                if (str_starts_with($line, 'HTTP/')) {
                    $responseHeaders = []; // a new response, after a redirect
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $responseHeaders[strtolower(trim($name))] = trim($value);
                }
                return strlen($line);
            },
        ]);

        $body = curl_exec($handle);
        if (!is_string($body)) {
            $errno = curl_errno($handle);
            $reason = $errno === self::TIMED_OUT
                ? sprintf('no response within %s s', $timeout)
                : curl_error($handle);
            $message = "Could not reach {$url}: {$reason}";
            throw in_array($errno, self::CERTIFICATE_ERRORS, true)
                ? new CertificateException($message)
                : new ConnectionException($message);
        }

        /** @var array<string, string> $responseHeaders */
        return new Response((int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $responseHeaders, $body);
    }
}
