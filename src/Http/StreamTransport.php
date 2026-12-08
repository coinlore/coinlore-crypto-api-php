<?php

declare(strict_types=1);

namespace Coinlore\CryptoApi\Http;

use Coinlore\CryptoApi\Exception\CertificateException;
use Coinlore\CryptoApi\Exception\ConnectionException;

/**
 * Sends requests with PHP's built-in HTTP stream wrapper. Used when ext-curl is not
 * installed. Needs `allow_url_fopen` and, for HTTPS, ext-openssl.
 */
final class StreamTransport implements TransportInterface
{
    public function send(string $url, array $headers, float $timeout): Response
    {
        $lines = ['Connection: close'];
        foreach ($headers as $name => $value) {
            $lines[] = "{$name}: {$value}";
        }
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => $lines,
                'timeout' => $timeout,
                'ignore_errors' => true, // return error responses instead of failing
                'follow_location' => 1,
                'max_redirects' => 4,
                'protocol_version' => 1.1,
            ],
        ]);

        error_clear_last();
        $started = microtime(true);
        $stream = @fopen($url, 'rb', false, $context);
        if ($stream === false) {
            $error = error_get_last()['message'] ?? 'unknown error';
            // The stream wrapper reports a timeout only as "HTTP request failed!".
            $reason = microtime(true) - $started >= $timeout
                ? sprintf('no response within %s s', $timeout)
                : (preg_replace('/^fopen\(.*?\): /', '', $error) ?? $error);
            $message = "Could not reach {$url}: {$reason}";
            throw preg_match('/certificate|SSL operation failed/i', $error) === 1
                ? new CertificateException($message)
                : new ConnectionException($message);
        }

        try {
            $body = stream_get_contents($stream);
            $meta = stream_get_meta_data($stream);
        } finally {
            fclose($stream);
        }
        if ($body === false || $meta['timed_out']) {
            throw new ConnectionException(sprintf('Could not reach %s: no response within %s s', $url, $timeout));
        }

        $status = 0;
        $responseHeaders = [];
        /** @var list<string> $raw */
        $raw = $meta['wrapper_data'] ?? [];
        foreach ($raw as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $match) === 1) {
                $status = (int) $match[1]; // a new response, after a redirect
                $responseHeaders = [];
            } elseif (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $responseHeaders[strtolower(trim($name))] = trim($value);
            }
        }
        return new Response($status, $responseHeaders, $body);
    }
}
