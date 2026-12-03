<?php declare(strict_types=1);

namespace Hanaboso\PipesFramework\HbPFConfiguratorBundle\Handler;

use Doctrine\ODM\MongoDB\DocumentNotFoundException;
use Doctrine\ODM\MongoDB\MongoDBException;
use Exception;
use Hanaboso\PipesFramework\Configurator\Document\Sdk;
use Hanaboso\PipesFramework\Configurator\Model\ApiTokenManager;
use Hanaboso\PipesFramework\Configurator\Model\SdkManager;
use Hanaboso\Utils\Exception\PipesFrameworkException;
use Hanaboso\Utils\System\ControllerUtils;

/**
 * Class SdkHandler
 *
 * @package Hanaboso\PipesFramework\HbPFConfiguratorBundle\Handler
 */
final class SdkHandler
{

    /**
     * SdkHandler constructor.
     *
     * @param SdkManager      $manager
     * @param ApiTokenManager $apiTokenManager
     * @param string          $instanceId
     * @param string          $instanceUrlPrefix
     */
    public function __construct(
        private SdkManager $manager,
        private ApiTokenManager $apiTokenManager,
        private string $instanceId,
        private string $instanceUrlPrefix = '',
    )
    {
    }

    /**
     * @return mixed[]
     */
    public function getAll(): array
    {
        $sdks = $this->manager->getAll();

        return [
            'filter' => [],
            'items'  => array_map(static fn(Sdk $sdk): array => $sdk->toArray(), $sdks),
            'paging' => [
                'itemsPerPage' => 50,
                'lastPage'     => 1,
                'nextPage'     => 1,
                'page'         => 1,
                'previousPage' => 1,
                'total'        => count($sdks),
            ],
        ];
    }

    /**
     * @param string $id
     *
     * @return mixed[]
     * @throws DocumentNotFoundException
     */
    public function getOne(string $id): array
    {
        return $this->get($id)->toArray();
    }

    /**
     * @param mixed[] $data
     *
     * @return mixed[]
     * @throws MongoDBException
     * @throws PipesFrameworkException
     */
    public function create(array $data): array
    {
        $isTunnel = ($data[Sdk::TYPE] ?? Sdk::TYPE_HTTP) === Sdk::TYPE_TUNNEL;
        $required = $isTunnel ? [Sdk::NAME] : [Sdk::NAME, Sdk::URL];
        ControllerUtils::checkParameters($required, $data);

        return $this->manager->create($data)->toArray();
    }

    /**
     * @param string  $id
     * @param mixed[] $data
     *
     * @return mixed[]
     * @throws DocumentNotFoundException
     * @throws MongoDBException
     * @throws PipesFrameworkException
     */
    public function update(string $id, array $data): array
    {
        return $this->manager->update($this->get($id), $data)->toArray();
    }

    /**
     * @param string $id
     *
     * @return mixed[]
     * @throws DocumentNotFoundException
     * @throws MongoDBException
     */
    public function delete(string $id): array
    {
        $sdk   = $this->get($id);
        $sdkId = $sdk->getId();
        $data  = $this->manager->delete($sdk)->toArray();
        $this->apiTokenManager->deleteSdkTokens($sdkId);

        return $data;
    }

    /**
     * @param string $id
     *
     * @return mixed[]
     * @throws DocumentNotFoundException
     * @throws Exception
     */
    public function getTunnelEnv(string $id): array
    {
        $sdk = $this->get($id);

        if ($sdk->getType() !== Sdk::TYPE_TUNNEL) {
            throw new DocumentNotFoundException(sprintf('SDK "%s" is not a tunnel worker.', $id));
        }

        return $this->getEnv($id);
    }

    /**
     * The worker's connection env. ORCHESTY_API_KEY is the worker's own key with only the scopes a worker needs,
     * never the system key of the instance
     *
     * @param string $id
     *
     * @return mixed[]
     * @throws DocumentNotFoundException
     * @throws Exception
     */
    public function getEnv(string $id): array
    {
        $sdk    = $this->get($id);
        $apiKey = $this->apiTokenManager->getOrCreateSdkToken($sdk)->getKey();

        $lines = [];

        if ($sdk->getType() === Sdk::TYPE_TUNNEL) {
            $lines[] = '# --- Orchesty Tunnel Configuration ---';
            $lines[] = 'TUNNEL_ENABLED=true';
            $lines[] = sprintf('TUNNEL_WORKER_ID="%s"', $sdk->getName());
            $lines[] = '';
        }

        $tenant = $this->instanceUrlPrefix !== ''
            ? sprintf('%s-%s', $this->instanceUrlPrefix, $this->instanceId)
            : $this->instanceId;

        $lines[] = '# --- Orchesty Platform Connection ---';
        $lines[] = sprintf('TENANT_ID=%s', $tenant);
        $lines[] = 'CRYPT_SECRET=_CHANGE_ME_';
        $lines[] = sprintf('ORCHESTY_API_KEY=%s', $apiKey);

        return ['env' => implode("\n", $lines)];
    }

    /**
     * @param string $id
     *
     * @return Sdk
     * @throws DocumentNotFoundException
     */
    private function get(string $id): Sdk
    {
        return $this->manager->getOne($id);
    }

}
