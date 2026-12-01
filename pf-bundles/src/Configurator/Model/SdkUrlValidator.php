<?php declare(strict_types=1);

namespace Hanaboso\PipesFramework\Configurator\Model;

use Hanaboso\Utils\Exception\PipesFrameworkException;

/**
 * Class SdkUrlValidator
 *
 * @package Hanaboso\PipesFramework\Configurator\Model
 */
final class SdkUrlValidator
{

    private const array ALLOWED_SCHEMES = ['http', 'https'];

    /**
     * @param string $url
     *
     * @return string
     * @throws PipesFrameworkException
     */
    public static function validate(string $url): string
    {
        $url = trim($url);

        if (str_contains($url, '?') || str_contains($url, '#')) {
            throw new PipesFrameworkException(
                sprintf('SDK URL "%s" must not contain a query string or a fragment.', $url),
                PipesFrameworkException::WRONG_VALUE,
            );
        }

        $normalized = self::withDefaultScheme($url);
        $parts      = $url === '' ? FALSE : parse_url($normalized);
        $scheme     = $parts === FALSE ? '' : strtolower($parts['scheme'] ?? '');
        $host       = $parts === FALSE ? '' : $parts['host'] ?? '';

        if ($host === '' || !in_array($scheme, self::ALLOWED_SCHEMES, TRUE)) {
            throw new PipesFrameworkException(
                sprintf('SDK URL "%s" must be an http or https URL.', $url),
                PipesFrameworkException::WRONG_VALUE,
            );
        }

        return $normalized;
    }

    /**
     * @param string $url
     *
     * @return string
     */
    public static function withDefaultScheme(string $url): string
    {
        if ($url === '' || preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) === 1) {
            return $url;
        }

        return sprintf('http://%s', ltrim($url, '/'));
    }

}
