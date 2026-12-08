<?php

declare(strict_types=1);

namespace Coinlore\CryptoApi\Tests\Fixtures;

use Coinlore\CryptoApi\Http\Response;
use Coinlore\CryptoApi\Http\TransportInterface;

/** Answers from a queue and records each request. */
final class FakeTransport implements TransportInterface
{
    /** @var list<array{url: string, headers: array<string, string>, timeout: float}> */
    public array $requests = [];

    /** @param list<Response|\Throwable> $responses */
    public function __construct(private array $responses)
    {
    }

    /** @param array<string, mixed>|string $body */
    public static function json(int $status, array|string $body, array $headers = []): Response
    {
        return new Response($status, array_change_key_case($headers), is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR));
    }

    public function send(string $url, array $headers, float $timeout): Response
    {
        $this->requests[] = ['url' => $url, 'headers' => $headers, 'timeout' => $timeout];
        $next = array_shift($this->responses);
        if ($next === null) {
            throw new \LogicException("Unexpected request to {$url}");
        }
        if ($next instanceof \Throwable) {
            throw $next;
        }
        return $next;
    }

    /** @return array<string, string> */
    public function query(int $index = 0): array
    {
        parse_str((string) parse_url($this->requests[$index]['url'], PHP_URL_QUERY), $query);
        /** @var array<string, string> $query */
        return $query;
    }
}
