<?php declare(strict_types=1);

namespace PipesFrameworkTests\Unit\Configurator\Model;

use Hanaboso\PipesFramework\Configurator\Model\SdkUrlValidator;
use Hanaboso\Utils\Exception\PipesFrameworkException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Class SdkUrlValidatorTest
 *
 * @package PipesFrameworkTests\Unit\Configurator\Model
 */
#[CoversClass(SdkUrlValidator::class)]
final class SdkUrlValidatorTest extends TestCase
{

    /**
     * @return void
     * @throws PipesFrameworkException
     */
    public function testValidate(): void
    {
        self::assertSame('http://worker-sys-worker:80', SdkUrlValidator::validate('worker-sys-worker:80'));
        self::assertSame('http://worker-demo', SdkUrlValidator::validate('http://worker-demo'));
        self::assertSame('https://w.example.com/base', SdkUrlValidator::validate(' https://w.example.com/base '));
        self::assertSame('HTTPS://w.example.com', SdkUrlValidator::validate('HTTPS://w.example.com'));
        self::assertSame('http://url', SdkUrlValidator::validate('url'));
    }

    /**
     * @return void
     */
    public function testValidateRejected(): void
    {
        $urls = [
            '',
            'http://topology-api.instance-x.svc.cluster.local:8080/v1/api/topologies/abc?',
            'http://worker-sys-worker:80/document/Node#',
            'http://worker-demo?a=b',
            'file:///etc/passwd',
            'gopher://127.0.0.1:6379',
            'ftp://worker-demo',
            'javascript:alert(1)',
            'data:text/html,<script>alert(1)</script>',
        ];

        foreach ($urls as $url) {
            try {
                SdkUrlValidator::validate($url);
                self::fail(sprintf('URL "%s" should be rejected.', $url));
            } catch (PipesFrameworkException $e) {
                self::assertSame(PipesFrameworkException::WRONG_VALUE, $e->getCode());
            }
        }
    }

    /**
     * @return void
     */
    public function testWithDefaultScheme(): void
    {
        self::assertSame('', SdkUrlValidator::withDefaultScheme(''));
        self::assertSame('http://tunnel-proxy:8080', SdkUrlValidator::withDefaultScheme('//tunnel-proxy:8080'));
        self::assertSame('https://tunnel-proxy', SdkUrlValidator::withDefaultScheme('https://tunnel-proxy'));
    }

}
