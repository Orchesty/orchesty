<?php declare(strict_types=1);

namespace Hanaboso\PipesFramework\ApiGateway\Listener;

use Doctrine\ODM\MongoDB\MongoDBException;
use Exception;
use Hanaboso\CommonsBundle\Crypt\Exceptions\CryptException;
use Hanaboso\CommonsBundle\Exception\FileStorageException;
use Hanaboso\CommonsBundle\Transport\Ftp\Exception\FtpException;
use Hanaboso\CommonsBundle\Transport\Soap\SoapException;
use Hanaboso\PipesFramework\ApiGateway\Exception\LicenseException;
use Hanaboso\UserBundle\Model\Security\SecurityManagerException;
use Hanaboso\UserBundle\Model\User\UserManagerException;
use Hanaboso\Utils\Exception\EnumException;
use Hanaboso\Utils\Exception\PipesFrameworkException;
use Hanaboso\Utils\Exception\PipesFrameworkExceptionAbstract;
use Hanaboso\Utils\String\Json;
use Hanaboso\Utils\System\ControllerUtils;
use Hanaboso\Utils\System\PipesHeaders;
use Hanaboso\Utils\Traits\ControllerTrait;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Throwable;

/**
 * Class ControllerExceptionListener
 *
 * @package Hanaboso\PipesFramework\ApiGateway\Listener
 */
final class ControllerExceptionListener implements EventSubscriberInterface, LoggerAwareInterface
{

    use ControllerTrait;

    /**
     * @var mixed[]
     */
    protected array $exceptionClasses = [
        CryptException::class,
        EnumException::class,
        FileStorageException::class,
        FtpException::class,
        LicenseException::class,
        MongoDBException::class,
        PipesFrameworkException::class,
        PipesFrameworkException::class,
        SecurityManagerException::class,
        SoapException::class,
        UserManagerException::class,
        Exception::class,
    ];

    /**
     * ControllerExceptionListener constructor.
     */
    public function __construct()
    {
        $this->logger = new NullLogger();
    }

    /**
     * @param ExceptionEvent $event
     *
     * @return void
     */
    public function onKernelException(ExceptionEvent $event): void
    {
        $e = $event->getThrowable();

        $this->logger->error('Controller exception.', ['exception' => $e]);

        if ($e instanceof HttpExceptionInterface) {
            $this->setJsonHttpError($event, $e);

            return;
        }

        if (!$e instanceof PipesFrameworkExceptionAbstract) {
            if (!in_array($e::class, $this->exceptionClasses, TRUE)) {
                return;
            }
        }
        if (!in_array($e::class, $this->exceptionClasses, TRUE)) {
            return;
        }

        $response = $this->getResponseByError($e);

        $response->headers->add($this->echoedRequestHeaders($event));
        $response->headers->set(PipesHeaders::RESULT_CODE, '1006');

        $event->setResponse($response);
        $event->allowCustomResponseCode();
    }

    /**
     * @param mixed[] $exceptionClasses
     *
     * @return ControllerExceptionListener
     */
    public function setExceptionClasses(array $exceptionClasses): self
    {
        $this->exceptionClasses = $exceptionClasses;

        return $this;
    }

    /**
     * @return array<string, string>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::EXCEPTION => 'onKernelException',
        ];
    }

    /**
     * Routing, method and access errors (404, 405, 403, 401) as JSON with their own status code instead of the
     * framework's HTML error page. The message is the generic status text, never internal details.
     *
     * @param ExceptionEvent         $event
     * @param HttpExceptionInterface $e
     */
    private function setJsonHttpError(ExceptionEvent $event, HttpExceptionInterface $e): void
    {
        $code   = $e->getStatusCode();
        $status = match ($code) {
            Response::HTTP_UNAUTHORIZED => ControllerUtils::UNAUTHORIZED,
            Response::HTTP_FORBIDDEN, Response::HTTP_METHOD_NOT_ALLOWED => ControllerUtils::NOT_ALLOWED,
            Response::HTTP_NOT_FOUND => ControllerUtils::NOT_FOUND,
            default => $code >= 500 ? ControllerUtils::INTERNAL_SERVER_ERROR : ControllerUtils::INVALID_REQUEST,
        };

        $response = $this->getResponse(
            Json::encode(
                [
                    'error_code' => $code,
                    'message'    => Response::$statusTexts[$code] ?? 'Error',
                    'status'     => $status,
                ],
            ),
            $code,
            array_merge($e->getHeaders(), ['Content-Type' => 'application/json']),
        );

        $event->setResponse($response);
        $event->allowCustomResponseCode();
    }

    /**
     * Request headers copied to the error response, without credentials.
     *
     * @param ExceptionEvent $event
     *
     * @return mixed[]
     */
    private function echoedRequestHeaders(ExceptionEvent $event): array
    {
        $headers = $event->getRequest()->headers->all();

        foreach (['authorization', 'cookie', 'proxy-authorization', 'x-auth'] as $name) {
            unset($headers[$name]);
        }

        return $headers;
    }

    /**
     * @param Throwable $e
     *
     * @return Response
     */
    private function getResponseByError(Throwable $e): Response {
        return match ($e::class) {
            LicenseException::class => $this->getErrorResponse($e, 401, ControllerUtils::UNAUTHORIZED),
            SecurityManagerException::class => $this->getErrorResponse($e, 400),
            PipesFrameworkException::class,
            MongoDBException::class,
            UserManagerException::class => $this->getErrorResponse($e),
            default => $this->getErrorResponse($e, 200),
        };
    }

}
