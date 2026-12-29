<?php

declare(strict_types=1);

namespace Bluem\BluemPHP\Tests\Unit;

use Bluem\BluemPHP\Extensions\IPAPI;
use Bluem\BluemPHP\Transport\CurlHttpTransport;
use ErrorException;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

final class CurlHandleLifecycleTest extends TestCase
{
    private string $fixture;

    protected function setUp(): void
    {
        $directory = sys_get_temp_dir() . '/bluem-curl-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($directory, 0700));
        $this->fixture = $directory . '/192.0.2.1';
        touch($this->fixture);

        // A PHP 8.5 deprecation must fail the test, not just appear in PHPUnit's output.
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new ErrorException($message, 0, $severity, $file, $line);
        }, E_DEPRECATED);
    }

    protected function tearDown(): void
    {
        restore_error_handler();
        unlink($this->fixture);
        rmdir(dirname($this->fixture));
    }

    public function testTransportReadsResponseWithoutDeprecations(): void
    {
        file_put_contents($this->fixture, '<response/>');

        // Exercise real cURL without contacting a network service.
        $response = (new CurlHttpTransport())->send($this->fixtureUrl(), [], '<request/>');

        self::assertSame(0, $response->statusCode);
        self::assertSame('<response/>', $response->body);
    }

    public function testTransportPreservesCurlFailureWithoutDeprecations(): void
    {
        $this->expectException(RuntimeException::class);

        (new CurlHttpTransport())->send('unsupported-protocol://test', [], '<request/>');
    }

    public function testIpApiDecodesResponseWithoutDeprecations(): void
    {
        file_put_contents($this->fixture, '{"country_code":"NL"}');

        $api = new IPAPI();
        // Keep the production endpoint and credential out of this local-only test.
        (new ReflectionProperty(IPAPI::class, 'baseURL'))->setValue($api, dirname($this->fixtureUrl()) . '/');
        (new ReflectionProperty(IPAPI::class, 'accessKey'))->setValue($api, 'fixture');

        self::assertSame(['country_code' => 'NL'], $api->QueryIP(basename($this->fixture)));
        self::assertTrue($api->CheckIsNetherlands(basename($this->fixture)));
    }

    public function testIpApiRejectsInvalidJsonWithoutDeprecations(): void
    {
        file_put_contents($this->fixture, 'not JSON');

        $api = new IPAPI();
        (new ReflectionProperty(IPAPI::class, 'baseURL'))->setValue($api, dirname($this->fixtureUrl()) . '/');
        (new ReflectionProperty(IPAPI::class, 'accessKey'))->setValue($api, 'fixture');

        self::assertFalse($api->QueryIP(basename($this->fixture)));
    }

    public function testOnlyValidForeignResultsSkipVerification(): void
    {
        $api = new IPAPI();
        (new ReflectionProperty(IPAPI::class, 'baseURL'))->setValue($api, dirname($this->fixtureUrl()) . '/');
        (new ReflectionProperty(IPAPI::class, 'accessKey'))->setValue($api, 'fixture');
        $invalidResponses = [
            'bad', 'null', '{}', '{"country_code":"?"}', '{"country_code":"XX"}', '{"country_code":"ZZ"}',
            '{"success":null,"country_code":"BE"}', '{"success":false,"country_code":"BE"}',
        ];
        foreach ($invalidResponses as $body) {
            file_put_contents($this->fixture, $body);
            self::assertTrue($api->CheckIsNetherlands('192.0.2.1'));
        }
        file_put_contents($this->fixture, '{"country_code":"BE"}');
        self::assertFalse($api->CheckIsNetherlands('192.0.2.1'));
        self::assertTrue($api->CheckIsNetherlands('invalid'));
    }

    public function testStalledGeolocationRequiresVerificationWithinDeadline(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($server);
        try {
            $api = new IPAPI();
            $url = 'http://' . stream_socket_get_name($server, false) . '/';
            (new ReflectionProperty(IPAPI::class, 'baseURL'))->setValue($api, $url);
            (new ReflectionProperty(IPAPI::class, 'accessKey'))->setValue($api, 'fixture');
            $start = microtime(true);
            self::assertTrue($api->CheckIsNetherlands('192.0.2.1'));
            self::assertLessThan(3.0, microtime(true) - $start);
            self::assertIsResource(stream_socket_accept($server, 0));
        } finally {
            fclose($server);
        }
    }

    private function fixtureUrl(): string
    {
        $path = str_replace('\\', '/', $this->fixture);

        return 'file://' . (str_starts_with($path, '/') ? '' : '/') . $path;
    }
}
