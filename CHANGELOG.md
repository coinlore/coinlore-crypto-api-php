# Changelog

## 1.0.0

First release, for the CoinLore API v2. Install with `composer require coinlore/coinlore-crypto-api`. The v1 SDK (`coinlore/cruptocurrency-prices`) is a separate package for the v1 API, and both can be installed side by side.

- `Coinlore` client for every v2 route, including forecasts, liquidity, technicals, screener, compare, sectors and fear and greed, with named arguments for options.
- No runtime dependencies: uses ext-curl when installed and PHP streams otherwise. PHP 8.1+.
- Typed exceptions for API error codes, retries for temporary failures, and generators for paginated routes.
- `Coinlore::toFloat()` for decimal strings, and `getCsv()` for CSV output. Custom HTTP clients plug in through `TransportInterface`.
