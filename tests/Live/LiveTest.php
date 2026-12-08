<?php

declare(strict_types=1);

namespace Coinlore\CryptoApi\Tests\Live;

use Coinlore\CryptoApi\Coinlore;
use Coinlore\CryptoApi\Exception\InvalidParameterException;
use Coinlore\CryptoApi\Exception\NotFoundException;
use Coinlore\CryptoApi\Http\StreamTransport;
use PHPUnit\Framework\TestCase;

/** Calls every method against the real API. Run with `composer test:live`. */
final class LiveTest extends TestCase
{
    private Coinlore $client;

    protected function setUp(): void
    {
        if (getenv('COINLORE_LIVE') !== '1') {
            self::markTestSkipped('Set COINLORE_LIVE=1 to call the real API');
        }
        $this->client = new Coinlore(baseUrl: getenv('COINLORE_BASE_URL') ?: null);
    }

    public function testReturnsQuotes(): void
    {
        $quote = $this->client->ticker(90)['data'][0];
        self::assertSame('BTC', $quote['symbol']);
        self::assertGreaterThan(0, Coinlore::toFloat($quote['price_usd']));
        $page = $this->client->tickers(limit: 2);
        self::assertCount(2, $page['data']);
        self::assertSame(2, $page['meta']['next_start']);
        self::assertArrayHasKey('btc', $this->client->price(['btc'], vs: ['usd', 'eur'])['data']);
    }

    public function testAnswersOnEveryRoute(): void
    {
        $calls = [
            'search' => fn (Coinlore $c) => $c->search('bitcoin'),
            'assets' => fn (Coinlore $c) => $c->assets(),
            'coinInfo' => fn (Coinlore $c) => $c->coinInfo(90),
            'ohlcv' => fn (Coinlore $c) => $c->ohlcv(90, limit: 2),
            'history' => fn (Coinlore $c) => $c->history(90, limit: 2),
            'sparklines' => fn (Coinlore $c) => $c->sparklines(['bitcoin'], period: '24h'),
            'markets' => fn (Coinlore $c) => $c->markets(90),
            'technicals' => fn (Coinlore $c) => $c->technicals(90),
            'forecast' => fn (Coinlore $c) => $c->forecast(90),
            'liquidity' => fn (Coinlore $c) => $c->liquidity(90),
            'performance' => fn (Coinlore $c) => $c->performance(90),
            'socialStats' => fn (Coinlore $c) => $c->socialStats(90),
            'compare' => fn (Coinlore $c) => $c->compare([90, 80], days: 30),
            'currencies' => fn (Coinlore $c) => $c->currencies(),
            'convert' => fn (Coinlore $c) => $c->convert('bitcoin', 'EUR', '0.5'),
            'sectors' => fn (Coinlore $c) => $c->sectors(),
            'exchanges' => fn (Coinlore $c) => $c->exchanges(),
            'globalMarket' => fn (Coinlore $c) => $c->globalMarket(),
            'fearAndGreed' => fn (Coinlore $c) => $c->fearAndGreed(),
            'movers' => fn (Coinlore $c) => $c->movers(),
            'screener' => fn (Coinlore $c) => $c->screener(minMarketCap: 1e9, limit: 5),
        ];
        foreach ($calls as $name => $call) {
            self::assertArrayHasKey('data', $call($this->client), $name);
        }
    }

    public function testReadsASectorAndAnExchange(): void
    {
        $sector = $this->client->sectors()['data'][0]['id'];
        self::assertArrayHasKey('data', $this->client->sector($sector, limit: 2));
        $exchange = $this->client->exchanges()['data'][0]['id'];
        self::assertArrayHasKey('data', $this->client->exchange($exchange));
    }

    public function testReturnsCsv(): void
    {
        $csv = $this->client->getCsv('coin/ohlcv', ['coin' => 90, 'limit' => 2]);
        self::assertStringStartsWith('time,', $csv);
        self::assertCount(3, preg_split('/\r?\n/', trim($csv)));
    }

    public function testWorksWithTheStreamTransport(): void
    {
        $client = new Coinlore(baseUrl: getenv('COINLORE_BASE_URL') ?: null, transport: new StreamTransport());
        self::assertSame('BTC', $client->ticker(90)['data'][0]['symbol']);
    }

    public function testThrowsTypedErrors(): void
    {
        try {
            $this->client->coinInfo(999999999);
            self::fail('No exception thrown');
        } catch (NotFoundException $e) {
            self::assertSame('coin_not_found', $e->errorCode);
        }
        $this->expectException(InvalidParameterException::class);
        $this->client->tickers(limit: 0);
    }
}
