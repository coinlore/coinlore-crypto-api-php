<?php

declare(strict_types=1);

namespace Coinlore\CryptoApi;

use Coinlore\CryptoApi\Exception\ApiException;
use Coinlore\CryptoApi\Exception\CertificateException;
use Coinlore\CryptoApi\Exception\CoinloreException;
use Coinlore\CryptoApi\Exception\ConnectionException;
use Coinlore\CryptoApi\Http\CurlTransport;
use Coinlore\CryptoApi\Http\StreamTransport;
use Coinlore\CryptoApi\Http\TransportInterface;

/**
 * Client for the CoinLore cryptocurrency API v2.
 *
 * Every method returns the API's JSON as an array with `data` and, for most routes,
 * `meta`. Prices, volumes, supplies and percentage changes are decimal strings,
 * exactly as the API sends them.
 *
 *     $client = new Coinlore();
 *     $ticker = $client->ticker(90);
 *     echo $ticker['data'][0]['price_usd'];
 *
 * Lists can be given as arrays or comma-separated strings. Coin IDs can be ints or strings.
 *
 * @phpstan-type Json array<string, mixed>
 * @phpstan-type Ids int|string|list<int|string>
 * @phpstan-type Codes string|list<string>
 */
class Coinlore
{
    public const VERSION = '1.0.0';
    public const DEFAULT_BASE_URL = 'https://api.coinlore.net';

    // Statuses worth retrying: the request is safe to repeat and the cause is usually brief.
    private const RETRY_STATUSES = [429, 502, 503, 504];

    public readonly string $baseUrl;
    public readonly string $userAgent;
    private readonly TransportInterface $transport;
    private readonly \Closure $sleep;

    /**
     * @param string|null $baseUrl API host, without `/api/v2`. Default `https://api.coinlore.net`.
     * @param float $timeout Seconds to wait for each response.
     * @param int $maxRetries Extra attempts after a network error or an HTTP 429, 502, 503 or
     *                        504 response. 0 disables retries.
     * @param string|null $apiKey Optional key, sent as `X-API-Key`. The public API needs none.
     * @param string|null $userAgent Text added to the `User-Agent` header, such as your app's name.
     * @param TransportInterface|null $transport How requests are sent. Default: curl if
     *                                           installed, else PHP streams.
     * @param (\Closure(float): void)|null $sleep Waits between retries, given seconds. Default `usleep`.
     */
    public function __construct(
        ?string $baseUrl = null,
        public readonly float $timeout = 10.0,
        public readonly int $maxRetries = 2,
        private readonly ?string $apiKey = null,
        ?string $userAgent = null,
        ?TransportInterface $transport = null,
        ?\Closure $sleep = null,
    ) {
        if ($maxRetries < 0) {
            throw new \InvalidArgumentException('maxRetries must be 0 or more');
        }
        $this->baseUrl = rtrim($baseUrl ?? self::DEFAULT_BASE_URL, '/');
        $agent = 'coinlore-crypto-api-php/' . self::VERSION;
        $this->userAgent = $userAgent !== null && $userAgent !== '' ? "{$agent} {$userAgent}" : $agent;
        $this->transport = $transport ?? (extension_loaded('curl') ? new CurlTransport() : new StreamTransport());
        $this->sleep = $sleep ?? static function (float $seconds): void {
            usleep((int) round($seconds * 1_000_000));
        };
    }

    // ---------------------------------------------------------------- coins and quotes

    /**
     * Prices for up to 100 coins by ID, slug or symbol. `data` is keyed by each identifier
     * as given. Unknown identifiers are listed in `meta.not_found`.
     *
     * @param Ids $ids
     * @param Codes|null $vs Up to 10 currency codes, default USD. `btc` is supported.
     * @param Codes|null $include Any of `market_cap`, `volume_24h` and `change_24h`.
     * @return Json
     */
    public function price(int|string|array $ids, string|array|null $vs = null, string|array|null $include = null): array
    {
        return $this->get('price', ['ids' => $ids, 'vs' => $vs, 'include' => $include]);
    }

    /**
     * Coins matching a name, symbol, slug or token contract address, best match first (up to 20).
     *
     * @param bool $includeMarket Add `price_usd` and `percent_change_24h`.
     * @return Json
     */
    public function search(string $query, bool $includeMarket = false): array
    {
        return $this->get('search', ['q' => $query, 'include' => $includeMarket ? 'market' : null]);
    }

    /**
     * The asset directory.
     *
     * @return Json
     */
    public function assets(): array
    {
        return $this->get('assets');
    }

    /**
     * Quotes for up to 100 coin IDs, in request order.
     *
     * @param Ids $ids
     * @param string|null $currency Add `price`, `market_cap` and `volume_24h` in this currency, such as `EUR`.
     * @param Codes|null $currencies Add a `prices` object for up to 10 currencies. Use one or the other.
     * @return Json
     */
    public function ticker(int|string|array $ids, ?string $currency = null, string|array|null $currencies = null): array
    {
        return $this->get('ticker', ['id' => $ids, 'currency' => $currency, 'currencies' => $currencies]);
    }

    /**
     * One page of quotes for all coins, by rank. `limit` is 1-100.
     * `meta.next_start` is the next page's `start`, or null at the end.
     *
     * @param Codes|null $currencies
     * @return Json
     */
    public function tickers(int $start = 0, int $limit = 100, ?string $currency = null, string|array|null $currencies = null): array
    {
        return $this->get('tickers', [
            'start' => $start,
            'limit' => $limit,
            'currency' => $currency,
            'currencies' => $currencies,
        ]);
    }

    /**
     * Every coin's quote, fetching pages as needed.
     *
     * @param Codes|null $currencies
     * @return \Generator<int, array<mixed>>
     */
    public function iterTickers(int $pageSize = 100, ?string $currency = null, string|array|null $currencies = null): \Generator
    {
        return $this->paginate(fn (int $start): array => $this->tickers($start, $pageSize, $currency, $currencies));
    }

    /**
     * Coin details, links, supply, price milestones, sectors and contracts.
     *
     * @return Json
     */
    public function coinInfo(int|string $coinId): array
    {
        return $this->get('coin/info', ['id' => $coinId]);
    }

    /**
     * Daily USD candles, newest first. `limit` is 1-365 (default 365).
     *
     * @return Json
     */
    public function ohlcv(int|string $coinId, ?int $limit = null): array
    {
        return $this->get('coin/ohlcv', ['coin' => $coinId, 'limit' => $limit]);
    }

    /**
     * USD prices over the last 24 hours, oldest first.
     *
     * @param string|null $interval `1h` (default, up to 24 points) or `30m` (up to 48).
     * @return Json
     */
    public function history(int|string $coinId, ?string $interval = null, ?int $limit = null): array
    {
        return $this->get('coin/history', ['id' => $coinId, 'interval' => $interval, 'limit' => $limit]);
    }

    /**
     * Chart-ready USD price series for up to 20 coins.
     *
     * @param Ids $ids
     * @param string|null $period `24h`, `7d` (default), `30d`, `90d` or `1y`.
     * @return Json
     */
    public function sparklines(int|string|array $ids, ?string $period = null): array
    {
        return $this->get('sparklines', ['ids' => $ids, 'period' => $period]);
    }

    /**
     * Up to 50 markets for a coin, highest USD volume first.
     *
     * @return Json
     */
    public function markets(int|string $coinId): array
    {
        return $this->get('coin/markets', ['id' => $coinId]);
    }

    /**
     * The daily technical rating, signal counts and indicators. Throws `NotFoundException`
     * with code `technicals_not_available` when the coin has no current snapshot.
     *
     * @return Json
     */
    public function technicals(int|string $coinId, ?string $interval = null): array
    {
        return self::wrapped($this->get('coin/technicals', ['id' => $coinId, 'interval' => $interval]));
    }

    /**
     * Model price projections: tomorrow, 7 days and coming years. Forecasts are model
     * output, not guaranteed prices. Throws `NotFoundException` with code
     * `forecast_not_available` when the coin has none.
     *
     * @return Json
     */
    public function forecast(int|string $coinId): array
    {
        return $this->get('coin/forecast', ['id' => $coinId]);
    }

    /**
     * Liquidity rating, active exchange and market counts, and data quality.
     *
     * @return Json
     */
    public function liquidity(int|string $coinId): array
    {
        return $this->get('coin/liquidity', ['id' => $coinId]);
    }

    /**
     * 7d, 30d, 90d, 1y and YTD returns, ATH drawdown and 30-day volatility.
     *
     * @return Json
     */
    public function performance(int|string $coinId): array
    {
        return self::wrapped($this->get('performance', ['id' => $coinId]));
    }

    /**
     * Reddit and Twitter statistics.
     *
     * @return Json
     */
    public function socialStats(int|string $coinId): array
    {
        return $this->get('coin/social_stats', ['id' => $coinId]);
    }

    /**
     * Compare 2 to 5 coins: returns, volatility, drawdown, correlation and a normalized
     * chart. `days` is 7-365 (default 90).
     *
     * @param Ids $ids
     * @return Json
     */
    public function compare(int|string|array $ids, ?int $days = null): array
    {
        return $this->get('compare', ['ids' => $ids, 'days' => $days]);
    }

    // ---------------------------------------------------------------- currencies

    /**
     * Supported currency codes and their rates per USD.
     *
     * @return Json
     */
    public function currencies(): array
    {
        return $this->get('currencies');
    }

    /**
     * Convert an amount of a coin to another coin or a fiat currency.
     *
     * @param int|string $from Coin ID or slug.
     * @param int|string $to Coin ID, slug, or a currency code from `currencies()`.
     * @param int|float|string|null $amount Positive amount, default 1. Pass a string to keep exact precision.
     * @return Json
     */
    public function convert(int|string $from, int|string $to, int|float|string|null $amount = null): array
    {
        return $this->get('convert', ['from' => $from, 'to' => $to, 'amount' => $amount]);
    }

    // ---------------------------------------------------------------- sectors

    /**
     * Every sector with its member count, market cap, volume and change.
     *
     * @return Json
     */
    public function sectors(): array
    {
        return $this->get('sectors');
    }

    /**
     * One page of a sector's member quotes, by market cap. `limit` is 1-100.
     *
     * @return Json
     */
    public function sector(string $sectorId, int $start = 0, int $limit = 100): array
    {
        return $this->get('sector', ['id' => $sectorId, 'start' => $start, 'limit' => $limit]);
    }

    /**
     * Every member quote of a sector, fetching pages as needed.
     *
     * @return \Generator<int, array<mixed>>
     */
    public function iterSector(string $sectorId, int $pageSize = 100): \Generator
    {
        return $this->paginate(fn (int $start): array => $this->sector($sectorId, $start, $pageSize));
    }

    // ---------------------------------------------------------------- exchanges

    /**
     * The exchange directory.
     *
     * @return Json
     */
    public function exchanges(): array
    {
        return $this->get('exchanges');
    }

    /**
     * Exchange details and up to 100 trading pairs.
     *
     * @return Json
     */
    public function exchange(int|string $exchangeId): array
    {
        return $this->get('exchange', ['id' => $exchangeId]);
    }

    // ---------------------------------------------------------------- market overview

    /**
     * Total market cap and volume, dominance and 24-hour changes.
     *
     * @return Json
     */
    public function globalMarket(): array
    {
        return $this->get('global');
    }

    /**
     * The Crypto Fear & Greed Index (0-100) from alternative.me.
     *
     * @return Json
     */
    public function fearAndGreed(): array
    {
        return $this->get('fear-and-greed');
    }

    /**
     * Up to 20 biggest winners and losers.
     *
     * @param string|null $sort `1h`, `24h` (default) or `7d`.
     * @return Json
     */
    public function movers(?string $sort = null): array
    {
        return $this->get('movers', ['sort' => $sort]);
    }

    /**
     * Coins matching every given filter. Bounds are inclusive.
     *
     * @param string|null $category Sector slug from `sectors()`.
     * @param string|null $rating `bullish`, `bearish`, or an exact daily rating such as `neutral` or `strong_buy`.
     * @param string|null $sort `market_cap` (default), `volume`, `volume_change` or `rsi`.
     * @param string|null $order `desc` (default) or `asc`.
     * @return Json
     */
    public function screener(
        int|float|string|null $minRsi = null,
        int|float|string|null $maxRsi = null,
        int|float|string|null $minVolume = null,
        int|float|string|null $minMarketCap = null,
        ?string $category = null,
        ?string $rating = null,
        ?string $sort = null,
        ?string $order = null,
        int $start = 0,
        int $limit = 20,
    ): array {
        return $this->get('screener', [
            'min_rsi' => $minRsi,
            'max_rsi' => $maxRsi,
            'min_volume' => $minVolume,
            'min_market_cap' => $minMarketCap,
            'category' => $category,
            'rating' => $rating,
            'sort' => $sort,
            'order' => $order,
            'start' => $start,
            'limit' => $limit,
        ]);
    }

    /**
     * Every coin matching the filters of `screener()`, fetching pages as needed.
     *
     * @return \Generator<int, array<mixed>>
     */
    public function iterScreener(
        int|float|string|null $minRsi = null,
        int|float|string|null $maxRsi = null,
        int|float|string|null $minVolume = null,
        int|float|string|null $minMarketCap = null,
        ?string $category = null,
        ?string $rating = null,
        ?string $sort = null,
        ?string $order = null,
        int $pageSize = 100,
    ): \Generator {
        return $this->paginate(fn (int $start): array => $this->screener(
            $minRsi, $maxRsi, $minVolume, $minMarketCap, $category, $rating, $sort, $order, $start, $pageSize,
        ));
    }

    // ---------------------------------------------------------------- raw access

    /**
     * GET any v2 route and return its JSON. `$path` is relative to `/api/v2/`, such as
     * `coin/info`. Arrays are sent comma-separated and null values are left out, so this
     * also works for routes added after this release.
     *
     * @param array<string, mixed> $params
     * @return Json
     */
    public function get(string $path, array $params = []): array
    {
        $body = $this->request($path, $params);
        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException $e) {
            throw new CoinloreException("The API returned invalid JSON for {$path}", 0, $e);
        }
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new CoinloreException("The API returned unexpected JSON for {$path}");
        }
        /** @var Json $data */
        return $data;
    }

    /**
     * GET a route as CSV text. Supported by `price`, `tickers`, `coin/ohlcv` and `coin/history`.
     *
     *     $csv = $client->getCsv('coin/ohlcv', ['coin' => 90, 'limit' => 30]);
     *
     * @param array<string, mixed> $params
     */
    public function getCsv(string $path, array $params = []): string
    {
        return $this->request($path, array_merge($params, ['format' => 'csv']));
    }

    /**
     * The full URL for a route and parameters.
     *
     * @param array<string, mixed> $params
     */
    public function url(string $path, array $params = []): string
    {
        $pairs = [];
        foreach ($params as $key => $value) {
            $encoded = self::encodeParam($value);
            if ($encoded !== null) {
                $pairs[] = rawurlencode($key) . '=' . str_replace('%2C', ',', rawurlencode($encoded));
            }
        }
        $query = $pairs === [] ? '' : '?' . implode('&', $pairs);
        return "{$this->baseUrl}/api/v2/" . trim($path, '/') . "/{$query}";
    }

    /**
     * A decimal string as a float, or null when empty or not a number. Floats carry about
     * 15 significant digits, so keep the string, or use bcmath, when exact values matter.
     */
    public static function toFloat(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return is_finite((float) $value) ? (float) $value : null;
        }
        if (is_string($value) && is_numeric(trim($value))) {
            $number = (float) trim($value);
            return is_finite($number) ? $number : null;
        }
        return null;
    }

    // ---------------------------------------------------------------- internals

    /**
     * @param \Closure(int): Json $fetchPage
     * @return \Generator<int, array<mixed>>
     */
    private function paginate(\Closure $fetchPage): \Generator
    {
        $start = 0;
        while ($start !== null) {
            $page = $fetchPage($start);
            $rows = $page['data'] ?? [];
            foreach (is_array($rows) ? $rows : [] as $row) {
                if (is_array($row)) {
                    yield $row;
                }
            }
            $meta = $page['meta'] ?? [];
            $next = is_array($meta) ? ($meta['next_start'] ?? null) : null;
            // Guard against a page that would not move forward.
            $start = is_int($next) && $next > $start ? $next : null;
        }
    }

    /** @param array<string, mixed> $params */
    private function request(string $path, array $params): string
    {
        $url = $this->url($path, $params);
        $headers = ['Accept' => 'application/json, text/csv', 'User-Agent' => $this->userAgent];
        if ($this->apiKey !== null && $this->apiKey !== '') {
            $headers['X-API-Key'] = $this->apiKey;
        }

        for ($attempt = 0; ; $attempt++) {
            try {
                $response = $this->transport->send($url, $headers, $this->timeout);
            } catch (CertificateException $e) {
                throw $e;
            } catch (ConnectionException $e) {
                if ($attempt >= $this->maxRetries) {
                    throw $e;
                }
                ($this->sleep)(self::retryDelay($attempt, null));
                continue;
            }

            if ($response->status >= 200 && $response->status < 300) {
                return $response->body;
            }
            if (in_array($response->status, self::RETRY_STATUSES, true) && $attempt < $this->maxRetries) {
                ($this->sleep)(self::retryDelay($attempt, $response->header('Retry-After')));
                continue;
            }
            throw self::apiError($response->status, $response->body);
        }
    }

    /**
     * /coin/technicals/ and /performance/ return their fields at the top level, unlike every
     * other v2 route. Wrap them so every method returns the same shape, and keep working if
     * the API starts wrapping them itself.
     *
     * @param Json $body
     * @return Json
     */
    private static function wrapped(array $body): array
    {
        return array_key_exists('data', $body) ? $body : ['data' => $body];
    }

    private static function encodeParam(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            is_bool($value) => $value ? '1' : '0',
            is_int($value) => (string) $value,
            is_float($value) => self::plainNumber($value),
            is_string($value) => $value,
            $value instanceof \Stringable => (string) $value,
            is_array($value) => implode(',', array_filter(
                array_map(self::encodeParam(...), $value),
                static fn (?string $item): bool => $item !== null,
            )),
            default => throw new \InvalidArgumentException('Cannot send a ' . get_debug_type($value) . ' to the API'),
        };
    }

    /** A float as a plain decimal: the API does not accept exponents such as 1.0E-7. */
    private static function plainNumber(float $value): string
    {
        if (!is_finite($value)) {
            throw new \InvalidArgumentException("Cannot send {$value} to the API");
        }
        $text = var_export($value, true); // the shortest form that reads back as the same float
        if (preg_match('/^(-?)(\d+)(?:\.(\d+))?E([+-]?\d+)$/i', $text, $m) !== 1) {
            return str_ends_with($text, '.0') ? substr($text, 0, -2) : $text;
        }
        [, $sign, $whole, $fraction, $exponent] = $m;
        $digits = $whole . $fraction;
        $point = strlen($whole) + (int) $exponent;
        if ($point <= 0) {
            $plain = '0.' . str_repeat('0', -$point) . $digits;
        } elseif ($point >= strlen($digits)) {
            $plain = $digits . str_repeat('0', $point - strlen($digits));
        } else {
            $plain = substr($digits, 0, $point) . '.' . substr($digits, $point);
        }
        if (str_contains($plain, '.')) {
            $plain = rtrim(rtrim($plain, '0'), '.');
        }
        $plain = ltrim($plain, '0');
        if ($plain === '' || $plain[0] === '.') {
            $plain = '0' . $plain;
        }
        return $sign . $plain;
    }

    private static function apiError(int $status, string $body): ApiException
    {
        $decoded = json_decode($body, true); // null for a non-JSON body, such as a proxy error page
        $error = is_array($decoded) && is_array($decoded['error'] ?? null) ? $decoded['error'] : [];
        $code = is_string($error['code'] ?? null) ? $error['code'] : null;
        $message = is_string($error['message'] ?? null) ? $error['message'] : "HTTP {$status}";
        return ApiException::fromStatus($status, $code, $message, $decoded ?? $body);
    }

    private static function retryDelay(int $attempt, ?string $retryAfter): float
    {
        if ($retryAfter !== null && is_numeric($retryAfter)) {
            return min(30.0, max(0.0, (float) $retryAfter));
        }
        return min(8.0, 0.5 * 2 ** $attempt) * (0.5 + mt_rand() / mt_getrandmax() / 2);
    }
}
