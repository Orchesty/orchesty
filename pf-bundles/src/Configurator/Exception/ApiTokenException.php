<?php declare(strict_types=1);

namespace Hanaboso\PipesFramework\Configurator\Exception;

use Hanaboso\Utils\Exception\PipesFrameworkExceptionAbstract;

/**
 * Class ApiTokenException
 *
 * @package Hanaboso\PipesFramework\Configurator\Exception
 */
final class ApiTokenException extends PipesFrameworkExceptionAbstract
{

    public const int SYSTEM_TOKEN_DELETE = self::OFFSET + 1;
    public const int SDK_TOKEN_DELETE    = self::OFFSET + 2;

    protected const int OFFSET = 3_600;

}
