<?php

declare(strict_types=1);

namespace Coinlore\CryptoApi\Tests\Unit;

use Coinlore\CryptoApi\Coinlore;
use Coinlore\CryptoApi\Exception\CertificateException;
use Coinlore\CryptoApi\Exception\ConnectionException;
use Coinlore\CryptoApi\Exception\NotFoundException;
use Coinlore\CryptoApi\Http\CurlTransport;
use Coinlore\CryptoApi\Http\StreamTransport;
use Coinlore\CryptoApi\Http\TransportInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Both transports against PHP's built-in web server: real HTTP, no internet. */
final class TransportTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;
    private static string $base = '';

    public static function setUpBeforeClass(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($socket);
        $port = (int) substr(strrchr((string) stream_socket_get_name($socket, false), ':') ?: ':0', 1);
        fclose($socket);

        $command = [PHP_BINARY, '-S', "127.0.0.1:{$port}", __DIR__ . '/../Fixtures/router.php'];
        // One process, no workers, so stopping it stops the whole server.
        $process = proc_open($command, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        self::assertIsResource($process);
        self::$server = $process;
        self::$base = "http://127.0.0.1:{$port}";

        for ($i = 0; $i < 100; $i++) {
            $connection = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($connection !== false) {
                fclose($connection);
                return;
            }
            usleep(50_000);
        }
        self::fail('The test web server did not start');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server !== null) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
    }

    /** @return iterable<string, array{TransportInterface}> */
    public static function transports(): iterable
    {
        if (extension_loaded('curl')) {
            yield 'curl' => [new CurlTransport()];
        }
        yield 'stream' => [new StreamTransport()];
    }

    #[DataProvider('transports')]
    public function testSendsHeadersAndReadsTheResponse(TransportInterface $transport): void
    {
        $response = $transport->send(self::$base . '/echo?a=1,2', ['User-Agent' => 'test-agent', 'X-API-Key' => 'k'], 5);
        self::assertSame(200, $response->status);
        self::assertSame('Yes', $response->header('X-Test-Header'));
        self::assertSame('Yes', $response->headers['x-test-header']);
        $body = json_decode($response->body, true);
        self::assertSame(['a' => '1,2'], $body['query']);
        self::assertSame('test-agent', $body['user_agent']);
        self::assertSame('k', $body['api_key']);
    }

    #[DataProvider('transports')]
    public function testReturnsErrorResponses(TransportInterface $transport): void
    {
        $response = $transport->send(self::$base . '/status/404', [], 5);
        self::assertSame(404, $response->status);
        self::assertSame('2', $response->header('Retry-After'));
        self::assertStringContainsString('test_error', $response->body);
    }

    #[DataProvider('transports')]
    public function testFollowsRedirects(TransportInterface $transport): void
    {
        $response = $transport->send(self::$base . '/redirect', [], 5);
        self::assertSame(200, $response->status);
        self::assertSame(['redirected' => '1'], json_decode($response->body, true)['query']);
        self::assertSame('Yes', $response->header('X-Test-Header'));
    }

    #[DataProvider('transports')]
    public function testTimesOut(TransportInterface $transport): void
    {
        try {
            $transport->send(self::$base . '/slow', [], 0.5);
            self::fail('No exception thrown');
        } catch (ConnectionException $e) {
            self::assertNotInstanceOf(CertificateException::class, $e);
            self::assertStringContainsString('0.5 s', $e->getMessage());
        }
    }

    #[DataProvider('transports')]
    public function testReportsAConnectionFailure(TransportInterface $transport): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($socket);
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket); // nothing listens there now

        $this->expectException(ConnectionException::class);
        $transport->send("http://{$address}/", [], 2);
    }

    #[DataProvider('transports')]
    public function testWorksThroughTheClient(TransportInterface $transport): void
    {
        $client = new Coinlore(baseUrl: self::$base, transport: $transport, userAgent: 'suite');
        $body = $client->get('coin/info', ['id' => 90]);
        self::assertSame('/api/v2/coin/info/', $body['path']);
        self::assertSame('coinlore-crypto-api-php/' . Coinlore::VERSION . ' suite', $body['user_agent']);

        $this->expectException(NotFoundException::class);
        $client->get('status/404');
    }
}
