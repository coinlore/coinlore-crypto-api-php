<?php

declare(strict_types=1);

namespace Coinlore\CryptoApi\Tests\Unit;

use Coinlore\CryptoApi\Coinlore;
use Coinlore\CryptoApi\Exception\ApiException;
use Coinlore\CryptoApi\Exception\CertificateException;
use Coinlore\CryptoApi\Exception\CoinloreException;
use Coinlore\CryptoApi\Exception\ConnectionException;
use Coinlore\CryptoApi\Exception\DataUnavailableException;
use Coinlore\CryptoApi\Exception\InvalidParameterException;
use Coinlore\CryptoApi\Exception\NotFoundException;
use Coinlore\CryptoApi\Exception\RateLimitException;
use Coinlore\CryptoApi\Exception\ServerException;
use Coinlore\CryptoApi\Http\Response;
use Coinlore\CryptoApi\Tests\Fixtures\FakeTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    /** @var list<float> */
    private array $waits = [];

    /** @param list<Response|\Throwable> $responses */
    private function client(array $responses, ?FakeTransport &$transport = null, mixed ...$options): Coinlore
    {
        $transport = new FakeTransport($responses);
        return new Coinlore(...$options, transport: $transport, sleep: function (float $seconds): void {
            $this->waits[] = $seconds;
        });
    }

    private static function ok(array $body = ['data' => []]): Response
    {
        return FakeTransport::json(200, $body);
    }

    private static function error(int $status, string $code, array $headers = []): Response
    {
        return FakeTransport::json($status, ['error' => ['code' => $code, 'message' => 'Nope.']], $headers);
    }

    // ------------------------------------------------------------ requests

    public function testBuildsTheTickerUrlAndReturnsTheJson(): void
    {
        $body = ['data' => [['id' => '90', 'price_usd' => '48277.551052632']], 'meta' => ['synced_at' => null]];
        $client = $this->client([self::ok($body)], $transport);
        self::assertSame($body, $client->ticker([90, 80], currencies: ['EUR', 'GBP']));
        self::assertSame('https://api.coinlore.net/api/v2/ticker/?id=90,80&currencies=EUR,GBP', $transport->requests[0]['url']);
    }

    public function testLeavesOutNullValues(): void
    {
        $client = $this->client([self::ok()], $transport);
        $client->ohlcv(90);
        self::assertSame('https://api.coinlore.net/api/v2/coin/ohlcv/?coin=90', $transport->requests[0]['url']);
    }

    /** @return iterable<string, array{\Closure(Coinlore): mixed, string, array<string, string>}> */
    public static function routes(): iterable
    {
        yield 'price' => [fn (Coinlore $c) => $c->price('btc,eth', vs: ['usd', 'eur'], include: ['market_cap']), 'price', ['ids' => 'btc,eth', 'vs' => 'usd,eur', 'include' => 'market_cap']];
        yield 'search' => [fn (Coinlore $c) => $c->search('bitcoin', includeMarket: true), 'search', ['q' => 'bitcoin', 'include' => 'market']];
        yield 'assets' => [fn (Coinlore $c) => $c->assets(), 'assets', []];
        yield 'tickers' => [fn (Coinlore $c) => $c->tickers(start: 100, limit: 50, currency: 'EUR'), 'tickers', ['start' => '100', 'limit' => '50', 'currency' => 'EUR']];
        yield 'coinInfo' => [fn (Coinlore $c) => $c->coinInfo(90), 'coin/info', ['id' => '90']];
        yield 'history' => [fn (Coinlore $c) => $c->history(90, interval: '30m', limit: 10), 'coin/history', ['id' => '90', 'interval' => '30m', 'limit' => '10']];
        yield 'sparklines' => [fn (Coinlore $c) => $c->sparklines(['bitcoin', 80], period: '30d'), 'sparklines', ['ids' => 'bitcoin,80', 'period' => '30d']];
        yield 'markets' => [fn (Coinlore $c) => $c->markets(90), 'coin/markets', ['id' => '90']];
        yield 'forecast' => [fn (Coinlore $c) => $c->forecast(90), 'coin/forecast', ['id' => '90']];
        yield 'liquidity' => [fn (Coinlore $c) => $c->liquidity(90), 'coin/liquidity', ['id' => '90']];
        yield 'socialStats' => [fn (Coinlore $c) => $c->socialStats(90), 'coin/social_stats', ['id' => '90']];
        yield 'compare' => [fn (Coinlore $c) => $c->compare([90, 'ethereum'], days: 30), 'compare', ['ids' => '90,ethereum', 'days' => '30']];
        yield 'currencies' => [fn (Coinlore $c) => $c->currencies(), 'currencies', []];
        yield 'convert' => [fn (Coinlore $c) => $c->convert('bitcoin', 'EUR', '0.5'), 'convert', ['from' => 'bitcoin', 'to' => 'EUR', 'amount' => '0.5']];
        yield 'sectors' => [fn (Coinlore $c) => $c->sectors(), 'sectors', []];
        yield 'sector' => [fn (Coinlore $c) => $c->sector('defi', start: 100, limit: 50), 'sector', ['id' => 'defi', 'start' => '100', 'limit' => '50']];
        yield 'exchanges' => [fn (Coinlore $c) => $c->exchanges(), 'exchanges', []];
        yield 'exchange' => [fn (Coinlore $c) => $c->exchange(5), 'exchange', ['id' => '5']];
        yield 'globalMarket' => [fn (Coinlore $c) => $c->globalMarket(), 'global', []];
        yield 'fearAndGreed' => [fn (Coinlore $c) => $c->fearAndGreed(), 'fear-and-greed', []];
        yield 'movers' => [fn (Coinlore $c) => $c->movers(sort: '7d'), 'movers', ['sort' => '7d']];
        yield 'screener' => [fn (Coinlore $c) => $c->screener(maxRsi: 30, rating: 'bullish'), 'screener', ['max_rsi' => '30', 'rating' => 'bullish', 'start' => '0', 'limit' => '20']];
    }

    /** @param \Closure(Coinlore): mixed $call */
    #[DataProvider('routes')]
    public function testUsesTheRightPathAndParameters(\Closure $call, string $path, array $expected): void
    {
        $client = $this->client([self::ok(['data' => (object) []])], $transport);
        $call($client);
        self::assertStringStartsWith("https://api.coinlore.net/api/v2/{$path}/", $transport->requests[0]['url']);
        self::assertSame($expected, $transport->query());
    }

    public function testWrapsTheTwoUnwrappedRoutes(): void
    {
        $client = $this->client([self::ok(['id' => '90', 'rating' => 'sell']), self::ok(['data' => ['id' => '90']])]);
        self::assertSame(['data' => ['id' => '90', 'rating' => 'sell']], $client->technicals(90));
        self::assertSame(['data' => ['id' => '90']], $client->performance(90));
    }

    public function testSendsNumbersWithoutExponents(): void
    {
        $client = $this->client([self::ok(), self::ok(), self::ok(), self::ok()], $transport);
        $client->convert(90, 'usd', 0.0000001);
        $client->screener(minVolume: 1e21);
        $client->convert(90, 'usd', 2.5);
        $client->convert(90, 'usd', 12345678.0);
        self::assertSame('0.0000001', $transport->query(0)['amount']);
        self::assertSame('1000000000000000000000', $transport->query(1)['min_volume']);
        self::assertSame('2.5', $transport->query(2)['amount']);
        self::assertSame('12345678', $transport->query(3)['amount']);
    }

    public function testRejectsValuesTheApiCannotTake(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->client([])->convert(90, 'usd', INF);
    }

    public function testSendsHeaders(): void
    {
        $client = $this->client([self::ok()], $transport, userAgent: 'my-bot/2', apiKey: 'secret', timeout: 3.5);
        $client->globalMarket();
        $request = $transport->requests[0];
        self::assertSame('coinlore-crypto-api-php/' . Coinlore::VERSION . ' my-bot/2', $request['headers']['User-Agent']);
        self::assertSame('secret', $request['headers']['X-API-Key']);
        self::assertSame(3.5, $request['timeout']);
    }

    public function testSupportsACustomBaseUrlAndCsv(): void
    {
        $client = $this->client([new Response(200, [], "time,open\r\n")], $transport, baseUrl: 'http://localhost:8080/');
        self::assertSame("time,open\r\n", $client->getCsv('coin/ohlcv', ['coin' => 90, 'limit' => 2]));
        self::assertSame('http://localhost:8080/api/v2/coin/ohlcv/?coin=90&limit=2&format=csv', $transport->requests[0]['url']);
    }

    public function testDecodesLargeIntegersAsStrings(): void
    {
        $client = $this->client([new Response(200, [], '{"data":{"supply":123456789012345678901234567890}}')]);
        self::assertSame('123456789012345678901234567890', $client->get('x')['data']['supply']);
    }

    // ------------------------------------------------------------ errors

    /** @return iterable<array{int, string, class-string<ApiException>}> */
    public static function errorCodes(): iterable
    {
        yield [400, 'invalid_parameter', InvalidParameterException::class];
        yield [404, 'coin_not_found', NotFoundException::class];
        yield [404, 'forecast_not_available', NotFoundException::class];
        yield [405, 'method_not_allowed', ApiException::class];
        yield [500, 'internal_error', ServerException::class];
    }

    /** @param class-string<ApiException> $class */
    #[DataProvider('errorCodes')]
    public function testMapsErrorCodesToExceptions(int $status, string $code, string $class): void
    {
        try {
            $this->client([self::error($status, $code)])->coinInfo(1);
            self::fail('No exception thrown');
        } catch (ApiException $e) {
            self::assertSame($class, $e::class);
            self::assertInstanceOf(CoinloreException::class, $e);
            self::assertSame($status, $e->status);
            self::assertSame($status, $e->getCode());
            self::assertSame($code, $e->errorCode);
            self::assertSame("{$status} {$code}: Nope.", $e->getMessage());
        }
    }

    public function testHandlesANonJsonErrorBody(): void
    {
        $page = new Response(502, [], '<html>Bad Gateway</html>');
        try {
            $this->client([$page, $page, $page])->globalMarket();
            self::fail('No exception thrown');
        } catch (ServerException $e) {
            self::assertNull($e->errorCode);
            self::assertSame('502: HTTP 502', $e->getMessage());
        }
    }

    public function testRejectsInvalidJsonOnSuccess(): void
    {
        $this->expectException(CoinloreException::class);
        $this->client([new Response(200, [], 'not json')])->globalMarket();
    }

    // ------------------------------------------------------------ retries

    public function testRetriesThenSucceeds(): void
    {
        $client = $this->client([
            self::error(503, 'data_unavailable'),
            new ConnectionException('reset'),
            self::ok(['data' => ['ok' => true]]),
        ], $transport);
        self::assertSame(['data' => ['ok' => true]], $client->globalMarket());
        self::assertCount(3, $transport->requests);
        self::assertCount(2, $this->waits);
    }

    public function testGivesUpAfterMaxRetries(): void
    {
        $client = $this->client(array_fill(0, 3, self::error(503, 'data_unavailable')), $transport);
        try {
            $client->globalMarket();
            self::fail('No exception thrown');
        } catch (DataUnavailableException) {
            self::assertCount(3, $transport->requests);
        }
    }

    public function testFollowsRetryAfter(): void
    {
        $this->client([self::error(429, 'rate_limited', ['Retry-After' => '3']), self::ok()])->globalMarket();
        self::assertSame([3.0], $this->waits);
    }

    public function testThrowsRateLimitWithoutRetries(): void
    {
        $this->expectException(RateLimitException::class);
        $this->client([self::error(429, 'rate_limited')], maxRetries: 0)->globalMarket();
    }

    public function testDoesNotRetryClientErrors(): void
    {
        $client = $this->client([self::error(404, 'coin_not_found')], $transport);
        try {
            $client->ticker(999999);
            self::fail('No exception thrown');
        } catch (NotFoundException) {
            self::assertCount(1, $transport->requests);
        }
    }

    public function testDoesNotRetryCertificateErrors(): void
    {
        $client = $this->client([new CertificateException('bad certificate')], $transport);
        try {
            $client->globalMarket();
            self::fail('No exception thrown');
        } catch (CertificateException $e) {
            self::assertInstanceOf(ConnectionException::class, $e);
            self::assertCount(1, $transport->requests);
        }
    }

    // ------------------------------------------------------------ pagination

    public function testIterTickersFollowsNextStart(): void
    {
        $client = $this->client([
            self::ok(['data' => [['id' => '1'], ['id' => '2']], 'meta' => ['next_start' => 2]]),
            self::ok(['data' => [['id' => '3']], 'meta' => ['next_start' => null]]),
        ], $transport);
        $ids = array_column(iterator_to_array($client->iterTickers(pageSize: 2)), 'id');
        self::assertSame(['1', '2', '3'], $ids);
        self::assertSame(['start' => '2', 'limit' => '2'], $transport->query(1));
    }

    public function testStopsWhenNextStartDoesNotAdvance(): void
    {
        $client = $this->client([self::ok(['data' => [['id' => '1']], 'meta' => ['next_start' => 0]])], $transport);
        self::assertCount(1, iterator_to_array($client->iterScreener(maxRsi: 30)));
        self::assertCount(1, $transport->requests);
    }

    public function testIterSector(): void
    {
        $client = $this->client([self::ok(['data' => [['id' => '5']], 'meta' => ['next_start' => null]])], $transport);
        self::assertSame([['id' => '5']], iterator_to_array($client->iterSector('defi')));
        self::assertSame(['id' => 'defi', 'start' => '0', 'limit' => '100'], $transport->query());
    }

    // ------------------------------------------------------------ helpers

    public function testToFloat(): void
    {
        self::assertSame(48277.551052632, Coinlore::toFloat('48277.551052632'));
        self::assertSame(3.4418712619083136e17, Coinlore::toFloat('3.4418712619083136e+17'));
        self::assertSame(5.0, Coinlore::toFloat(5));
        self::assertNull(Coinlore::toFloat(null));
        self::assertNull(Coinlore::toFloat('n/a'));
        self::assertNull(Coinlore::toFloat(''));
        self::assertNull(Coinlore::toFloat(true));
    }

    public function testVersionMatchesTheChangelog(): void
    {
        $changelog = (string) file_get_contents(__DIR__ . '/../../CHANGELOG.md');
        self::assertSame(1, preg_match('/^## (\S+)/m', $changelog, $m));
        self::assertSame(Coinlore::VERSION, $m[1]);
    }
}
