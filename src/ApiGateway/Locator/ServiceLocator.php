<?php declare(strict_types=1);

namespace Hanaboso\PipesFramework\ApiGateway\Locator;

use Doctrine\ODM\MongoDB\DocumentManager;
use Doctrine\Persistence\ObjectRepository;
use GuzzleHttp\Promise\Utils;
use GuzzleHttp\Psr7\Uri;
use Hanaboso\CommonsBundle\Process\ProcessDto;
use Hanaboso\CommonsBundle\Redirect\RedirectInterface;
use Hanaboso\CommonsBundle\Transport\Curl\CurlException;
use Hanaboso\CommonsBundle\Transport\Curl\CurlManager;
use Hanaboso\CommonsBundle\Transport\Curl\Dto\RequestDto;
use Hanaboso\PipesFramework\Configurator\Document\Sdk;
use Hanaboso\PipesFramework\Configurator\Enum\NodeImplementationEnum;
use Hanaboso\PipesFramework\Configurator\Model\SdkUrlValidator;
use Hanaboso\PipesFramework\Configurator\Repository\SdkRepository;
use Hanaboso\Utils\Exception\PipesFrameworkException;
use Hanaboso\Utils\String\Base64;
use Hanaboso\Utils\String\Json;
use Hanaboso\Utils\Traits\LoggerTrait;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Throwable;

/**
 * Class ServiceLocator
 *
 * @package Hanaboso\PipesFramework\ApiGateway\Locator
 */
final class ServiceLocator implements LoggerAwareInterface
{

    use LoggerTrait;

    public const array USER_TASK_LIST = ['user-task'];

    // getApplications(): per SDK, which of its two calls failed (only present when one did)
    public const string FAILED_CALLS        = 'failedCalls';
    public const string FAILED_APPLICATIONS = 'applications';
    public const string FAILED_INSTALLED    = 'installed';
    public const string CUSTOM_ACTION_PATH  = '%sapi/topologies/%s/nodes/%s/run-by-name';

    private const string ITEMS          = 'items';
    private const string KEY            = 'key';
    private const string URL            = 'url';
    private const string NAME           = 'name';
    private const string LOGO           = 'logo';
    private const string DESCRIPTION    = 'description';
    private const string INSTALLABLE    = 'installable';
    private const string INSTALLED      = 'installed';
    private const string ACTIVATED      = 'activated';
    private const string AUTHORIZED     = 'authorized';
    private const string ENABLED        = 'enabled';
    private const string IS_INSTALLABLE = 'isInstallable';
    private const string APPLICATIONS   = 'applications';

    private const int ACTION_LIST_TIMEOUT = 3;

    private const array SDK_REQUEST_OPTIONS = ['allow_redirects' => FALSE];

    /**
     * @var ObjectRepository<Sdk>&SdkRepository
     */
    private SdkRepository $sdkRepository;

    /**
     * ServiceLocator constructor.
     *
     * @param DocumentManager     $dm
     * @param CurlManager         $curlManager
     * @param RedirectInterface   $redirect
     * @param string              $backendHost
     * @param string              $tunnelProxyHost
     * @param CacheInterface|null $cache
     * @param int                 $actionCatalogTtl
     */
    public function __construct(
        DocumentManager $dm,
        private readonly CurlManager $curlManager,
        private readonly RedirectInterface $redirect,
        private readonly string $backendHost,
        private readonly string $tunnelProxyHost = '',
        private readonly ?CacheInterface $cache = NULL,
        private readonly int $actionCatalogTtl = 0,
    )
    {
        $this->sdkRepository = $dm->getRepository(Sdk::class);
        $this->logger        = new NullLogger();
    }

    /*
     * --------------------------------------------- APP Store -----------------------------------------
     */

    /**
     * @param string        $user
     * @param string[]|null $sdkNames Only these SDKs, all when NULL
     *
     * @return mixed[]
     */
    public function getApplications(string $user, ?array $sdkNames = NULL): array
    {
        /** @var array<string, mixed[]> $applications */
        $applications = [];

        foreach ($this->getSdksByNames($sdkNames) as $sdk) {
            $sdkName                = $sdk->getName();
            $applications[$sdkName] = [
                self::APPLICATIONS => [],
                self::NAME         => $sdkName,
                self::URL          => $sdk->getUrl(),
            ];

            // A failed call must not look like "no applications" / "nothing installed": record which one failed
            $failed = [];
            try {
                $availableApplications = $this->doRequest('applications', $sdkName, allowThrowException: TRUE);
            } catch (Throwable) {
                $availableApplications = [];
                $failed[]              = self::FAILED_APPLICATIONS;
            }
            try {
                $installedApplications = $this->doRequest(
                    sprintf('applications/users/%s/sdk/%s', $user, $sdkName),
                    $sdkName,
                    allowThrowException: TRUE,
                );
            } catch (Throwable) {
                $installedApplications = [];
                $failed[]              = self::FAILED_INSTALLED;
            }
            if ($failed !== []) {
                $applications[$sdkName][self::FAILED_CALLS] = $failed;
            }

            foreach ($availableApplications[self::ITEMS] ?? [] as $application) {
                $applications[$sdkName][self::APPLICATIONS][$application[self::KEY]] = [
                    self::ACTIVATED    => FALSE,
                    self::AUTHORIZED   => FALSE,
                    self::DESCRIPTION  => $application[self::DESCRIPTION],
                    self::INSTALLABLE  => $application[self::IS_INSTALLABLE],
                    self::INSTALLED    => FALSE,
                    self::KEY          => $application[self::KEY],
                    self::LOGO         => $application[self::LOGO],
                    self::NAME         => $application[self::NAME],
                ];
            }

            foreach ($installedApplications[self::ITEMS] ?? [] as $application) {
                if (!array_key_exists($application[self::KEY], $applications[$sdkName][self::APPLICATIONS])) {
                    continue;
                }

                $applications[$sdkName][self::APPLICATIONS][$application[self::KEY]][self::INSTALLED]  = TRUE;
                $applications[$sdkName][self::APPLICATIONS][$application[self::KEY]][self::ACTIVATED]  = $application[self::ENABLED];
                $applications[$sdkName][self::APPLICATIONS][$application[self::KEY]][self::AUTHORIZED] = $application[self::AUTHORIZED];
            }

            $applications[$sdkName][self::APPLICATIONS] = array_values($applications[$sdkName][self::APPLICATIONS]);
        }

        return array_values($applications);
    }

    /**
     * @param string $sdk
     * @param string $exclude
     *
     * @return mixed[]
     */
    public function getApps(string $sdk, string $exclude = ''): array
    {
        $res = $this->doRequest('applications', $sdk);
        if ($res === [] || !isset($res['items'])) {
            $res['items'] = [];
        }

        $this->excludeItem($res, $exclude);
        $res['filter'] = [];
        $res['sorter'] = [];
        $res['paging'] = [
            'itemsPerPage' => 50,
            'lastPage'     => 1,
            'nextPage'     => 1,
            'page'         => 1,
            'previousPage' => 1,
            'total'        => count($res['items']),
        ];

        return $res;
    }

    /**
     * @param string $key
     * @param string $sdk
     *
     * @return mixed[]
     */
    public function getApp(string $key, string $sdk): array
    {
        return $this->doRequest(sprintf('applications/%s', $key), $sdk);
    }

    /**
     * @param string $user
     * @param string $sdk
     * @param string $exclude
     *
     * @return mixed[]
     */
    public function getUserApps(string $user, string $sdk, string $exclude = ''): array
    {
        $res = $this->doRequest(sprintf('applications/users/%s/sdk/%s', $user, $sdk), $sdk);
        if ($res === [] || !isset($res['items'])) {
            $res['items'] = [];
        }

        $this->excludeItem($res, $exclude);
        $res['sorter'] = [];
        $res['filter'] = [];
        $res['paging'] = [
            'itemsPerPage' => 50,
            'lastPage'     => 1,
            'nextPage'     => 1,
            'page'         => 1,
            'previousPage' => 1,
            'total'        => count($res['items']),
        ];

        return $res;
    }

    /**
     * @param string $key
     * @param string $user
     * @param string $sdk
     * @param string $customActionPath
     *
     * @return mixed[]
     * @throws Throwable
     */
    public function getAppDetail(
        string $key,
        string $user,
        string $sdk,
        string $customActionPath = self::CUSTOM_ACTION_PATH,
    ): array {
        $res = $this->doRequest(sprintf('applications/%s/users/%s/sdk/%s', $key, $user, $sdk), $sdk);

        if (isset($res['customActions'])) {
            $res['customActions'] = $this->prepareCustomActionsUrls($res['customActions'], $customActionPath);
        } else {
            $res['customActions'] = [];
        }

        return $res;
    }

    /**
     * @param string $key
     * @param string $user
     * @param string $sdk
     *
     * @return mixed[]
     */
    public function installApp(string $key, string $user, string $sdk): array
    {
        try {
            $resp = $this->doRequest(
                sprintf('applications/%s/users/%s/sdk/%s/install', $key, $user, $sdk),
                $sdk,
                CurlManager::METHOD_POST,
                [],
                FALSE,
                [],
                TRUE,
            );

            $this->doRequest(
                sprintf('applications/%s/sync/afterInstallCallback', $key),
                $sdk,
                CurlManager::METHOD_POST,
                ['user' => $user, 'name' => $key, 'sdk' => $sdk],
                FALSE,
                [],
                TRUE,
            );

            return $resp;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param string $key
     * @param string $user
     * @param string $sdk
     *
     * @return mixed[]
     */
    public function uninstallApp(string $key, string $user, string $sdk): array
    {
        try {
            $this->changeState($key, $user, $sdk, ['enabled' => FALSE]);

            $resp = $this->doRequest(
                sprintf('applications/%s/users/%s/sdk/%s/uninstall', $key, $user, $sdk),
                $sdk,
                CurlManager::METHOD_DELETE,
                [],
                FALSE,
                [],
                TRUE,
            );

            $this->doRequest(
                sprintf('applications/%s/sync/afterUninstallCallback', $key),
                $sdk,
                CurlManager::METHOD_POST,
                ['user' => $user, 'name' => $key, 'sdk' => $sdk],
                FALSE,
                [],
                TRUE,
            );

            return $resp;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param string  $key
     * @param string  $user
     * @param string  $sdk
     * @param mixed[] $data
     *
     * @return mixed[]
     */
    public function changeState(string $key, string $user, string $sdk, array $data): array
    {
        $resp = $this->doRequest(
            sprintf('applications/%s/users/%s/sdk/%s/changeState', $key, $user, $sdk),
            $sdk,
            CurlManager::METHOD_PUT,
            $data,
        );

        $action = ($data['enabled'] ?? FALSE) === FALSE ? 'afterDisableCallback' : 'afterEnableCallback';

        $this->doRequest(
            sprintf('applications/%s/sync/%s', $key, $action),
            $sdk,
            CurlManager::METHOD_POST,
            ['user' => $user, 'name' => $key, 'sdk' => $sdk],
            FALSE,
            [],
            TRUE,
        );

        return $resp;
    }

    /**
     * @param string  $key
     * @param string  $user
     * @param string  $sdk
     * @param mixed[] $data
     *
     * @return mixed[]
     */
    public function updateApp(string $key, string $user, string $sdk, array $data): array
    {
        return $this->doRequest(
            sprintf('applications/%s/users/%s/sdk/%s/settings', $key, $user, $sdk),
            $sdk,
            CurlManager::METHOD_PUT,
            $data,
        );
    }

    /**
     * @param string  $key
     * @param string  $user
     * @param string  $sdk
     * @param mixed[] $data
     *
     * @return mixed[]
     */
    public function updateAppPassword(string $key, string $user, string $sdk, array $data): array
    {
        return $this->doRequest(
            sprintf('applications/%s/users/%s/sdk/%s/password', $key, $user, $sdk),
            $sdk,
            CurlManager::METHOD_PUT,
            $data,
        );
    }

    /**
     * @param string  $key
     * @param string  $user
     * @param mixed[] $query
     *
     * @return mixed[]
     */
    public function authorizationToken(string $key, string $user, array $query): array
    {
        $sdk = explode(':', Base64::base64UrlDecode($query['state']))[2];

        return $this->doRequest(
            sprintf(
                'applications/%s/users/%s/sdk/%s/authorize/token%s',
                $key,
                $user,
                $sdk,
                $this->queryToString($query),
            ),
            $sdk,
        );
    }

    /**
     * @param mixed[] $query
     *
     * @return mixed[]
     */
    public function authorizationQueryToken(array $query): array
    {
        $sdk = explode(':', Base64::base64UrlDecode($query['state']))[2];

        return $this->doRequest(
            sprintf('applications/authorize/token%s', $this->queryToString($query)),
            $sdk,
        );
    }

    /**
     * @param string $key
     * @param string $user
     * @param string $sdk
     * @param string $redirect
     */
    public function authorize(string $key, string $user, string $sdk, string $redirect): void
    {
        $url = $this->doRequest(
            sprintf('applications/%s/users/%s/sdk/%s/authorize?redirect_url=%s', $key, $user, $sdk, $redirect),
            $sdk,
        );
        if (!isset($url['authorizeUrl'])) {
            throw new LogicException(sprintf('App %s is not found!', $key));
        }

        $this->redirect->make($url['authorizeUrl']);
    }

    /**
     * @param string $key
     * @param string $sdk
     *
     * @return mixed[]
     */
    public function listSyncActions(string $key, string $sdk): array
    {
        $raw = $this->doRequest(
            sprintf('applications/%s/sync/list', $key),
            $sdk,
        );

        // SDK returns a plain JSON list (e.g. ["trace"]); doRequest however
        // always merges a `host` key into the response, which corrupts list
        // shapes into objects. Strip the artifact and return values only.
        unset($raw['host']);

        return array_values($raw);
    }

    /**
     * @param Request $request
     * @param string  $key
     * @param string  $sdk
     * @param string  $method
     *
     * @return string
     */
    public function runSyncActions(Request $request, string $key, string $sdk, string $method): string
    {
        return $this->doRequest(
            sprintf('applications/%s/sync/%s%s', $key, $method, $this->queryToString($request->query->all())),
            $sdk,
            $request->getMethod(),
            $request->request->all(),
            FALSE,
            [],
            TRUE,
            TRUE,
        )[0];
    }

    /*
     * --------------------------------------------- Nodes -----------------------------------------
     */

    /**
     * @param string[]|null $sdkNames Only these SDKs, all when NULL
     *
     * @return mixed[]
     */
    public function getNodes(?array $sdkNames = NULL): array
    {
        $nodeTypes = [
            NodeImplementationEnum::BATCH->value     => 'batch/list',
            NodeImplementationEnum::CONFIRM->value   => 'confirm/list',
            NodeImplementationEnum::CONNECTOR->value => 'connector/list',
            NodeImplementationEnum::CUSTOM->value    => 'custom-node/list',
            NodeImplementationEnum::QUESTION->value  => 'question/list',
        ];

        $n = [];
        foreach ($this->getSdksByNames($sdkNames) as $sdk) {
            try {
                $name = $sdk->getName();
                foreach ($nodeTypes as $type => $path) {
                    try {
                        $dto             = new RequestDto(
                            new Uri($this->buildSdkUrl($sdk, $path)),
                            CurlManager::METHOD_GET,
                            new ProcessDto(),
                        );
                        $n[$name][$type] = $this->curlManager->send($dto, self::SDK_REQUEST_OPTIONS)->getJsonBody();
                    } catch (Throwable) {
                        $n[$name][$type] = [];
                    }
                }

                $n[$name][NodeImplementationEnum::WEBHOOK->value] = $this->getWebhookCatalogForSdk($sdk);
            } catch (Throwable $t) {
                $this->logger->error($t->getMessage(), ['Exception' => $t, 'Sdk' => $sdk]);
            }
        }
        $n['backend'][NodeImplementationEnum::USER->value] = self::USER_TASK_LIST;

        return $n;
    }

    /*
     * --------------------------------------------- Actions -----------------------------------------
     */

    /**
     * Actions of all SDKs (`action/list`). Each item gets the SDK name and its key `<application>.<name>`.
     *
     * @return mixed[]
     */
    public function getActions(): array
    {
        $sdks = $this->getSdks();
        if ($this->cache === NULL || $this->actionCatalogTtl <= 0) {
            return $this->fetchActions($sdks);
        }

        // Registering / changing an SDK changes the key, so it shows up without waiting for the TTL
        $key = sprintf(
            'hbpf.action_catalog.%s',
            md5(
                implode(
                    '|',
                    array_map(static fn(Sdk $sdk): string => sprintf('%s=%s', $sdk->getName(), $sdk->getUrl()), $sdks),
                ),
            ),
        );

        return $this->cache->get($key, function (ItemInterface $item) use ($sdks): array {
            $item->expiresAfter($this->actionCatalogTtl);

            return $this->fetchActions($sdks);
        });
    }

    /**
     * Runs an action on its SDK worker synchronously (`POST action/{key}/run`).
     * The worker can't know under which SDK name it is registered, so the name is sent along.
     *
     * @param string  $sdkName
     * @param string  $key
     * @param mixed[] $input
     * @param string  $identity
     *
     * @return array{status: int, body: mixed[]}
     * @throws CurlException
     * @throws PipesFrameworkException
     */
    public function runAction(string $sdkName, string $key, array $input, string $identity): array
    {
        $sdk = NULL;
        foreach ($this->getSdks() as $candidate) {
            if ($candidate->getName() === $sdkName) {
                $sdk = $candidate;

                break;
            }
        }

        if ($sdk === NULL) {
            throw new LogicException(sprintf('SDK "%s" of action "%s" not found.', $sdkName, $key));
        }

        $dto = (new RequestDto(
            new Uri($this->buildSdkUrl($sdk, sprintf('action/%s/run', rawurlencode($key)))),
            CurlManager::METHOD_POST,
            new ProcessDto(),
            '',
            ['Content-Type' => 'application/json'],
        ))->setBody(Json::encode(['identity' => $identity, 'sdk' => $sdk->getName(), 'input' => (object) $input]));

        $response = $this->curlManager->send($dto, self::SDK_REQUEST_OPTIONS);

        try {
            $body = $response->getJsonBody();
        } catch (Throwable) {
            $body = ['error' => $response->getBody()];
        }

        return ['status' => $response->getStatusCode(), 'body' => $body];
    }

    /*
     * -------------------------------------------- Webhooks -----------------------------------------
     */

    /**
     * @param string  $key
     * @param string  $user
     * @param string  $sdk
     * @param mixed[] $body
     * @param bool    $throw
     *
     * @return mixed[]
     */
    public function subscribeWebhook(string $key, string $user, string $sdk, array $body, bool $throw = FALSE): array
    {
        return $this->doRequest(
            sprintf('webhook/applications/%s/users/%s/sdk/%s/subscribe', $key, $user, $sdk),
            $sdk,
            CurlManager::METHOD_POST,
            $body,
            FALSE,
            [],
            $throw,
        );
    }

    /**
     * @param string  $key
     * @param string  $user
     * @param string  $sdk
     * @param mixed[] $body
     * @param bool    $throw
     *
     * @return mixed[]
     */
    public function unSubscribeWebhook(string $key, string $user, string $sdk, array $body, bool $throw = FALSE): array
    {
        return $this->doRequest(
            sprintf('webhook/applications/%s/users/%s/sdk/%s/unsubscribe', $key, $user, $sdk),
            $sdk,
            CurlManager::METHOD_POST,
            $body,
            FALSE,
            [],
            $throw,
        );
    }

    /**
     * @param string $key
     * @return string
     */
    public function getSdkNameByInstalledApplication(string $key): string
    {
        foreach ($this->getSdks() as $sdk) {
            if ($this->isApplicationInstalledOnSdk($key, $sdk->getName())) {
                return $sdk->getName();
            }
        }

        return $this->getSdks()[0]->getName();
    }

    /**
     * @param string $key
     * @param string $sdk
     *
     * @return bool
     */
    public function isApplicationInstalledOnSdk(string $key, string $sdk): bool
    {
        return array_find(
            $this->doRequest('applications', $sdk)['items'] ?? [],
            static fn(array $application): bool => $application['key'] === $key,
        ) !== NULL;
    }

    /**
     * @return Sdk[]
     */
    public function getSdks(): array
    {
        return $this->sdkRepository->findAll();
    }

    /**
     * Parses a comma-separated `sdks` query parameter, NULL (all SDKs) when it is missing
     *
     * @param string|null $sdks
     *
     * @return string[]|null
     */
    public static function parseSdkNames(?string $sdks): ?array
    {
        if ($sdks === NULL) {
            return NULL;
        }

        return array_values(
            array_filter(array_map(trim(...), explode(',', $sdks)), static fn(string $name): bool => $name !== ''),
        );
    }

    /**
     * @param string[]|null $sdkNames
     *
     * @return Sdk[]
     */
    private function getSdksByNames(?array $sdkNames): array
    {
        if ($sdkNames === NULL) {
            return $this->getSdks();
        }

        return array_values(
            array_filter($this->getSdks(), static fn(Sdk $sdk): bool => in_array($sdk->getName(), $sdkNames, TRUE)),
        );
    }

    /**
     * @param Sdk[] $sdks
     *
     * @return mixed[]
     */
    private function fetchActions(array $sdks): array
    {
        $promises = [];
        foreach ($sdks as $i => $sdk) {
            try {
                $promises[$i] = $this->curlManager->sendAsync(
                    new RequestDto(
                        new Uri($this->buildSdkUrl($sdk, 'action/list')),
                        CurlManager::METHOD_GET,
                        new ProcessDto(),
                    ),
                    [...self::SDK_REQUEST_OPTIONS, 'timeout' => self::ACTION_LIST_TIMEOUT],
                );
            } catch (Throwable) {
                continue;
            }
        }
        $responses = Utils::settle($promises)->wait();

        $actions = [];
        // In SDK order, so "the first SDK serving a key wins" stays deterministic
        foreach ($sdks as $i => $sdk) {
            $response = $responses[$i]['value'] ?? NULL;
            if (!$response instanceof ResponseInterface || $response->getStatusCode() >= 300) {
                continue;
            }

            try {
                $items = Json::decode((string) $response->getBody());
            } catch (Throwable) {
                continue;
            }

            foreach ($items as $item) {
                if (!is_array($item) || !is_string($item['name'] ?? NULL)) {
                    continue;
                }

                $application = is_string($item['app'] ?? NULL) ? $item['app'] : '';
                $key         = $application !== '' ? sprintf('%s.%s', $application, $item['name']) : $item['name'];
                // The same worker code may be registered as several SDKs (e.g. direct + tunnel):
                // an action key is unique, the first SDK serving it wins.
                if (isset($actions[$key])) {
                    continue;
                }

                $actions[$key] = array_merge($item, ['key' => $key, 'sdk' => $sdk->getName()]);
            }
        }

        return array_values($actions);
    }

    /*
     * --------------------------------------------- HELPERS -----------------------------------------
     */

    /**
     * @param string  $url
     * @param string  $sdkName
     * @param string  $method
     * @param mixed[] $body
     * @param bool    $multiple
     * @param mixed[] $headers
     * @param bool    $allowThrowException
     * @param bool    $allowOriginalResponse
     *
     * @return mixed[]
     * @throws Throwable
     */
    private function doRequest(
        string $url,
        string $sdkName,
        string $method = CurlManager::METHOD_GET,
        array $body = [],
        bool $multiple = FALSE,
        array $headers = [],
        bool $allowThrowException = FALSE,
        bool $allowOriginalResponse = FALSE,
    ): array
    {
        $out  = [];
        $sdks = array_values(array_filter(
            $this->getSdks(),
            static fn(Sdk $sdk): bool => $sdk->getName() === $sdkName,
        ));

        if ($sdks === []) {
            // Surface a useful error instead of letting `[0]` raise
            // "Undefined array key 0" — that warning was previously
            // bubbling up through the API gateway as a 502 with no clue
            // about the actual cause (a stale / misnamed SDK identifier
            // on a Node or WebhookConfig).
            throw new RuntimeException(
                sprintf(
                    'Unknown SDK "%s" — not registered in the Sdk catalogue. Available: %s',
                    $sdkName,
                    implode(', ', array_map(static fn(Sdk $s): string => $s->getName(), $this->getSdks())) ?: '<none>',
                ),
            );
        }

        $sdk = $sdks[0];
        try {
            $requestUrl = $this->buildSdkUrl($sdk, $url);

            $dto = new RequestDto(
                new Uri($requestUrl),
                $method,
                new ProcessDto(),
                '',
                $headers,
            );
            if ($body !== []) {
                $dto->setBody(Json::encode($body));
            }

            $res = $this->curlManager->send($dto, self::SDK_REQUEST_OPTIONS);
            if (in_array($res->getStatusCode(), [200, 201], TRUE)) {
                if($allowOriginalResponse){
                    $out[] = $res->getBody();
                }else if ($res->getJsonBody() !== []) {
                    if (!$multiple) {
                        $out = array_merge($res->getJsonBody(), ['host' => $this->getSdkBaseUrl($sdk)]);
                    } else {
                        $out = array_merge($out, $res->getJsonBody());
                    }
                }
            } else if ($res->getStatusCode() === 404) {
                throw new LogicException(sprintf('Route not found. Message: %s', $res->getBody()));
            } else {
                throw new LogicException(
                    sprintf(
                        'Unknown error. Message: %s, Status: %s, URL: %s, Headers: %s',
                        $res->getBody(),
                        $res->getStatusCode(),
                        $dto->getUri(TRUE),
                        Json::encode($dto->getHeaders()),
                    ),
                );
            }
        } catch (Throwable $t) {
            $this->logger->error($t->getMessage(), ['Exception' => $t, 'Sdk' => $sdk]);

            if ($allowThrowException) {
                throw $t;
            }
        }

        return $out;
    }

    /**
     * @param Sdk $sdk
     *
     * @return string
     */
    private function getSdkBaseUrl(Sdk $sdk): string
    {
        return $sdk->isTunnel() ? $this->tunnelProxyHost : $sdk->getUrl();
    }

    /**
     * @param Sdk    $sdk
     * @param string $path
     *
     * @return string
     * @throws PipesFrameworkException
     */
    private function buildSdkUrl(Sdk $sdk, string $path): string
    {
        $path = ltrim($path, '/');
        $this->assertNoDotSegments($path);

        if ($sdk->isTunnel()) {
            return sprintf(
                '%s/call/%s/%s',
                SdkUrlValidator::withDefaultScheme($this->tunnelProxyHost),
                $sdk->getName(),
                $path,
            );
        }

        return sprintf('%s/%s', SdkUrlValidator::validate($sdk->getUrl()), $path);
    }

    /**
     * @param string $path
     *
     * @throws PipesFrameworkException
     */
    private function assertNoDotSegments(string $path): void
    {
        $pathWithoutQuery = explode('?', $path, 2)[0];

        foreach (explode('/', $pathWithoutQuery) as $segment) {
            if (in_array(rawurldecode($segment), ['.', '..'], TRUE)) {
                throw new PipesFrameworkException(
                    sprintf('SDK request path "%s" must not contain "." or ".." segments.', $path),
                    PipesFrameworkException::WRONG_VALUE,
                );
            }
        }
    }

    /**
     * Builds the per-SDK webhook bucket consumed by the editor's webhook
     * picker — one entry per application that exposes any subscriptions via
     * `AWebhookApplication::syncListWebhookEvents`.
     *
     * Errors per application are swallowed: an app that doesn't implement the
     * sync action simply contributes nothing.
     *
     * @param Sdk $sdk
     *
     * @return array<int, array{application: string, name: string, logo: string, events: mixed[]}>
     */
    private function getWebhookCatalogForSdk(Sdk $sdk): array
    {
        $sdkName = $sdk->getName();
        $catalog = [];

        try {
            $availableApplications = $this->doRequest('applications', $sdkName);
        } catch (Throwable) {
            return [];
        }

        foreach ($availableApplications[self::ITEMS] ?? [] as $application) {
            $key = $application[self::KEY] ?? NULL;
            if ($key === NULL) {
                continue;
            }

            try {
                $events = $this->doRequest(
                    sprintf('applications/%s/sync/listWebhookEvents?user=%s&sdk=%s', $key, 'system', $sdkName),
                    $sdkName,
                );
            } catch (Throwable) {
                continue;
            }

            // doRequest() merges a synthetic `host` key into single-call
            // responses (see `runSyncActions` / non-multiple branch). Drop it
            // before passing through `array_values`, otherwise the SDK base
            // URL leaks into the events list as a stray string item — same
            // pattern as the comment on the list-action path above.
            unset($events['host']);

            // Apps that don't extend AWebhookApplication respond with empty / scalar.
            if ($events === []) {
                continue;
            }

            $catalog[] = [
                'application' => (string) $key,
                'events'      => array_values($events),
                'logo'        => (string) ($application[self::LOGO] ?? ''),
                'name'        => (string) ($application[self::NAME] ?? $key),
            ];
        }

        return $catalog;
    }

    /**
     * @param mixed[] $query
     *
     * @return string
     */
    private function queryToString(array $query): string
    {
        $s     = '?';
        $first = TRUE;
        foreach ($query as $key => $item) {

            if (!$first) {
                $s .= '&';
            } else {
                $first = FALSE;
            }

            if (is_array($item)) {
                $item = reset($item);
            }

            $s = sprintf('%s%s=%s', $s, $key, $item);
        }

        if ($s === '?') {
            $s = '';
        }

        return $s;
    }

    /**
     * @param mixed[] $res
     * @param string  $exclude
     *
     * @return void
     */
    private function excludeItem(array &$res, string $exclude): void
    {
        array_walk($res['items'], static function ($item, $key) use ($res, $exclude): void {
            if ($item['key'] === $exclude) {
                unset($res['items'][$key]);
            }
        });

        $res['items'] = array_values($res['items']);
    }

    /**
     * @param mixed[] $customActions
     * @param string  $path
     *
     * @return mixed[]
     */
    private function prepareCustomActionsUrls(array $customActions, string $path): array
    {
        $actions = [];
        foreach ($customActions as $action) {
            // @phpstan-ignore-next-line
            if (empty($action['url'])) {
                $action['url'] = sprintf($path, $this->backendHost, $action['topologyName'], $action['nodeName']);

            }
            unset($action['topologyName'], $action['nodeName']);

            $actions[] = $action;
        }

        return $actions;
    }

}
