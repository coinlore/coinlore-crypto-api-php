<?php

declare(strict_types=1);

namespace Coinlore\CryptoApi\Exception;

/**
 * The TLS certificate could not be verified. Not retried: it will not fix itself.
 * Usually the system CA bundle is missing; set `curl.cainfo` or `openssl.cafile` in php.ini.
 */
class CertificateException extends ConnectionException
{
}
