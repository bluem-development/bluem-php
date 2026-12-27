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
        $fixture = tempnam(sys_get_temp_dir(), 'bluem-curl-');
        self::assertNotFalse($fixture);
        $this->fixture = $fixture;

        // A PHP 8.5 deprecation must fail the test, not just appear in PHPUnit's output.
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new ErrorException($message, 0, $severity, $file, $line);
        }, E_DEPRECATED);
    }

    protected function tearDown(): void
    {
        restore_error_handler();
        unlink($this->fixture);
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

    private function fixtureUrl(): string
    {
        $path = str_replace('\\', '/', $this->fixture);

        return 'file://' . (str_starts_with($path, '/') ? '' : '/') . $path;
    }
}
