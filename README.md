# Free Crypto API for PHP – CoinLore SDK

[![Latest version](https://img.shields.io/packagist/v/coinlore/coinlore-crypto-api.svg)](https://packagist.org/packages/coinlore/coinlore-crypto-api)
[![PHP 8.1+](https://img.shields.io/badge/php-8.1%2B-777bb4.svg)](https://packagist.org/packages/coinlore/coinlore-crypto-api)
[![Tests](https://github.com/coinlore/coinlore-crypto-api-php/actions/workflows/tests.yml/badge.svg)](https://github.com/coinlore/coinlore-crypto-api-php/actions/workflows/tests.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](https://github.com/coinlore/coinlore-crypto-api-php/blob/main/LICENSE)
[![API v2](https://img.shields.io/badge/API-v2-orange.svg)](https://www.coinlore.com/cryptocurrency-data-api)
[![API key: not required](https://img.shields.io/badge/API%20key-not%20required-brightgreen.svg)](https://www.coinlore.com/cryptocurrency-data-api)

**Free Crypto API for PHP. 15,000+ cryptocurrencies. 26 endpoints. No API key or registration required for public API access.**

The official PHP SDK for the free [CoinLore Cryptocurrency API](https://www.coinlore.com/cryptocurrency-data-api) (v2). Access live cryptocurrency prices, historical market data, market capitalization, trading volume and advanced crypto analytics for 15,000+ cryptocurrencies, from plain PHP, Laravel, Symfony or WordPress.

[API documentation](https://www.coinlore.com/cryptocurrency-data-api) · [MCP server for AI assistants](https://www.coinlore.com/crypto-mcp-server) · [CoinLore website](https://www.coinlore.com) · [Changelog](https://github.com/coinlore/coinlore-crypto-api-php/blob/main/CHANGELOG.md) · [Report an issue](https://github.com/coinlore/coinlore-crypto-api-php/issues)

## Installation

```bash
composer require coinlore/coinlore-crypto-api
```

Requires PHP 8.1 or later. Tested on PHP 8.1 to 8.6.

## Quick start

```php
<?php

require 'vendor/autoload.php';

use Coinlore\CryptoApi\Coinlore;

$client = new Coinlore();

// Get Bitcoin and Ethereum prices
$prices = $client->price(['bitcoin', 'ethereum']);
echo $prices['data']['bitcoin']['prices']['USD'];   // 48277.551052632

// Get historical Bitcoin prices: the last 30 daily candles
print_r($client->ohlcv(90, limit: 30));

// Get technical analysis
print_r($client->technicals(90));
```

No API key or configuration required.

Every method returns the API's JSON as an array with `data` and, for most routes, `meta`, which holds sync times, pagination and sources. Options are named arguments. Coins can be named by slug or symbol in `price()`, `search()`, `compare()` and `convert()`. Other methods take CoinLore's numeric coin ID (Bitcoin is `90`, Ethereum `80`), which `price()` and `search()` return.

Prices, market caps, volumes, supplies and percentage changes arrive as decimal strings, exactly as the API reports them. Counts, ranks, scores and analytics such as returns, volatility and indicator values are numbers. Use `Coinlore::toFloat()` for calculations where about 15 significant digits are enough, or bcmath when you need exact arithmetic:

```php
$quote = $client->ticker(90)['data'][0];
Coinlore::toFloat($quote['price_usd']);           // 48277.551052632
bcmul($quote['price_usd'], '0.25', 8);           // "12069.38776315"
```

> This SDK supports CoinLore API v2. The existing [v1 SDK](https://github.com/coinlore/CoinLore-Cryptocurrency-API-for-PHP) (`coinlore/cruptocurrency-prices`) remains available, and both packages can be installed side by side.

## Features

- **Live cryptocurrency prices**: Bitcoin, Ethereum, Solana and thousands of altcoins, in USD, BTC and 10+ fiat currencies.
- **Historical market data**: daily OHLCV candles, price history and sparklines.
- **Technical analysis**: RSI, indicators and daily technical ratings.
- **Price predictions**: short-term and long-term model-based forecasts.
- **Exchange data**: trading pairs, volumes, liquidity ratings and market information.
- **Crypto market analytics**: market dominance, the Fear & Greed Index, sectors, performance comparisons and cryptocurrency screening.
- **Zero runtime dependencies**: uses ext-curl when installed and PHP's built-in HTTP streams otherwise. Works in any framework.
- **Decimal precision**: prices arrive as decimal strings, and large integers are decoded as strings, so no precision is lost before you choose how to handle them.
- **Reliable requests**: automatic retries, typed exceptions and generators for pagination.
- **Static analysis**: checked with PHPStan at its strictest level, with documented array types.

## Endpoint coverage

| Category | Features |
| --- | --- |
| Cryptocurrency prices | Live quotes, market caps, trading volumes, prices in 10+ fiat currencies, conversion |
| Historical data | Daily OHLCV candles, intraday prices for the last 24 hours, sparklines |
| Technical analysis | RSI, MACD, moving averages and daily technical ratings |
| Price predictions | Short-term and long-term forecasts |
| Market analytics | Fear & Greed Index, market dominance, top gainers and losers |
| Research tools | Screener, coin comparisons, performance and volatility |
| Exchange data | Trading pairs, liquidity ratings, exchange information |
| Asset discovery | Search by name, symbol or contract address, sectors, asset directory |

## Use cases

- Cryptocurrency portfolio trackers and dashboards
- Crypto price widgets and tickers for websites
- WordPress plugins and themes with live crypto prices
- Laravel and Symfony applications
- Cryptocurrency price alerts and market monitoring
- Telegram and Discord crypto bots
- Cryptocurrency screeners and market research tools
- Scheduled jobs that store market data in your own database

## AI assistants (MCP)

Working with an AI assistant or agent instead of code? The free [CoinLore MCP server](https://www.coinlore.com/crypto-mcp-server) connects Claude, Cursor, VS Code and other Model Context Protocol clients to the same market data, with 27 read-only tools and no API key. Add this server URL to your client:

```
https://mcp.coinlore.com/mcp
```

See the [MCP server documentation](https://www.coinlore.com/crypto-mcp-server) for setup in each client.

## Examples

```php
// Prices by slug, symbol or ID, in several currencies
$client->price(['bitcoin', 'eth', 90], vs: ['usd', 'eur'], include: ['change_24h']);

// Full quotes: price, market cap, volume, supply and 1h/24h/7d changes
$client->ticker([90, 80]);

// Find a coin by name or token contract address
$client->search('solana');
$client->search('0xdac17f958d2ee523a2206206994597c13d831ec7');

// Every coin's quote, 100 per request
foreach ($client->iterTickers() as $quote) {
    echo $quote['rank'], ' ', $quote['symbol'], ' ', $quote['price_usd'], PHP_EOL;
}

// Daily candles, newest first, and the last 24 hours of prices
$client->ohlcv(90, limit: 30);
$client->history(90, interval: '30m');

// Coin details, markets, technicals, forecast and liquidity
$client->coinInfo(90);
$client->markets(90);
$client->technicals(90);    // daily rating: strong_buy ... strong_sell
$client->forecast(90);      // model projections, not guaranteed prices
$client->liquidity(90);     // rating and data quality

// Compare coins and convert amounts
$client->compare([90, 'ethereum'], days: 90);
$client->convert('bitcoin', 'EUR', '0.25');

// Market overview
$client->globalMarket();
$client->fearAndGreed();
$client->movers(sort: '24h');

// Oversold large caps with a bullish rating
foreach ($client->iterScreener(maxRsi: 30, minMarketCap: 1e9, rating: 'bullish') as $coin) {
    echo $coin['symbol'], ' ', $coin['rsi_14'], PHP_EOL;
}
```

## Methods

| Method | Route |
| --- | --- |
| `price($ids, vs:, include:)` | `/api/v2/price/` |
| `search($query, includeMarket:)` | `/api/v2/search/` |
| `assets()` | `/api/v2/assets/` |
| `ticker($ids, currency:, currencies:)` | `/api/v2/ticker/` |
| `tickers(start:, limit:, currency:, currencies:)`, `iterTickers(pageSize:, ...)` | `/api/v2/tickers/` |
| `coinInfo($coinId)` | `/api/v2/coin/info/` |
| `ohlcv($coinId, limit:)` | `/api/v2/coin/ohlcv/` |
| `history($coinId, interval:, limit:)` | `/api/v2/coin/history/` |
| `sparklines($ids, period:)` | `/api/v2/sparklines/` |
| `markets($coinId)` | `/api/v2/coin/markets/` |
| `technicals($coinId, interval:)` | `/api/v2/coin/technicals/` |
| `forecast($coinId)` | `/api/v2/coin/forecast/` |
| `liquidity($coinId)` | `/api/v2/coin/liquidity/` |
| `performance($coinId)` | `/api/v2/performance/` |
| `socialStats($coinId)` | `/api/v2/coin/social_stats/` |
| `compare($ids, days:)` | `/api/v2/compare/` |
| `currencies()` | `/api/v2/currencies/` |
| `convert($from, $to, $amount)` | `/api/v2/convert/` |
| `sectors()` | `/api/v2/sectors/` |
| `sector($sectorId, start:, limit:)`, `iterSector($sectorId, pageSize:)` | `/api/v2/sector/` |
| `exchanges()` | `/api/v2/exchanges/` |
| `exchange($exchangeId)` | `/api/v2/exchange/` |
| `globalMarket()` | `/api/v2/global/` |
| `fearAndGreed()` | `/api/v2/fear-and-greed/` |
| `movers(sort:)` | `/api/v2/movers/` |
| `screener(minRsi:, maxRsi:, minVolume:, minMarketCap:, category:, rating:, sort:, order:, start:, limit:)`, `iterScreener(..., pageSize:)` | `/api/v2/screener/` |

Lists can be given as arrays or comma-separated strings. Numbers can be ints, floats or strings. Pass strings for exact amounts.

`get($path, $params)` calls any v2 route, including ones added after this release. `getCsv($path, $params)` returns CSV text from routes that support it (`price`, `tickers`, `coin/ohlcv`, `coin/history`):

```php
$client->get('coin/info', ['id' => 90]);
$csv = $client->getCsv('coin/ohlcv', ['coin' => 90, 'limit' => 365]);
```

## Errors

```php
use Coinlore\CryptoApi\Exception\CoinloreException;
use Coinlore\CryptoApi\Exception\NotFoundException;

try {
    $client->forecast(12345);
} catch (NotFoundException $e) {
    echo $e->errorCode;   // coin_not_found or forecast_not_available
} catch (CoinloreException $e) {
    echo 'Request failed: ', $e->getMessage();
}
```

All exceptions are in the `Coinlore\CryptoApi\Exception` namespace.

| Exception | When |
| --- | --- |
| `InvalidParameterException` | HTTP 400, a missing or invalid parameter |
| `NotFoundException` | HTTP 404: unknown coin, exchange or sector, or no data such as `technicals_not_available` |
| `RateLimitException` | HTTP 429 |
| `DataUnavailableException` | HTTP 503, data temporarily unavailable |
| `ServerException` | Other HTTP 5xx |
| `ApiException` | Base of the above; has `status`, `errorCode` and `body` |
| `ConnectionException` | The API could not be reached or did not answer in time |
| `CertificateException` | The TLS certificate could not be verified, usually a missing CA bundle |
| `CoinloreException` | Base of every exception here |

Network errors and HTTP 429, 502, 503 and 504 responses are retried twice with backoff, following `Retry-After` when sent. Other errors are thrown at once.

## Data freshness and fair use

Prices are refreshed every few minutes, not tick by tick, and responses can be cached briefly on the way to you. Quote responses include `meta.synced_at`, the time of the price snapshot they come from. Daily data such as OHLCV candles, technical ratings and forecasts update once a day.

The public API has no monthly request quotas. Fair-use and rate limits may apply: keep to around one request per second, cache results you reuse, and avoid polling the same route more often than the data changes. Requests that hit a rate limit throw `RateLimitException` after the client's automatic retries.

## Options

```php
$client = new Coinlore(
    baseUrl: 'https://api.coinlore.net',  // the default
    timeout: 10.0,           // seconds per request
    maxRetries: 2,           // 0 disables retries
    userAgent: 'my-app/1.0',
);
```

Requests go to the official API host, `https://api.coinlore.net`. Change `baseUrl` only to route requests through your own proxy or mirror.

Requests go through ext-curl when it is installed, and through PHP's HTTP streams otherwise, which need `allow_url_fopen` and ext-openssl. To use another HTTP client, such as a framework's client or a PSR-18 client, pass `transport:` an implementation of `Coinlore\CryptoApi\Http\TransportInterface`.

## Development

```bash
composer install
composer test           # unit tests, offline
composer test:live      # calls the real API
composer analyse        # PHPStan
```

## License

MIT
