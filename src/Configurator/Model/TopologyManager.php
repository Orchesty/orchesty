<?php declare(strict_types=1);

namespace Hanaboso\PipesFramework\Configurator\Model;

use Doctrine\ODM\MongoDB\DocumentManager;
use Doctrine\ODM\MongoDB\Iterator\Iterator;
use Doctrine\ODM\MongoDB\MongoDBException;
use Doctrine\Persistence\ObjectRepository;
use Exception;
use GuzzleHttp\Psr7\Uri;
use Hanaboso\CommonsBundle\Database\Locator\DatabaseManagerLocator;
use Hanaboso\CommonsBundle\Enum\HandlerEnum;
use Hanaboso\CommonsBundle\Enum\TopologyStatusEnum;
use Hanaboso\CommonsBundle\Enum\TypeEnum;
use Hanaboso\CommonsBundle\Exception\CronException;
use Hanaboso\CommonsBundle\Exception\NodeException;
use Hanaboso\CommonsBundle\Process\ProcessDto;
use Hanaboso\CommonsBundle\Transport\Curl\CurlException;
use Hanaboso\CommonsBundle\Transport\Curl\CurlManager;
use Hanaboso\CommonsBundle\Transport\Curl\Dto\RequestDto;
use Hanaboso\CommonsBundle\Transport\CurlManagerInterface;
use Hanaboso\PipesFramework\Application\Manager\WebhookConfigManager;
use Hanaboso\PipesFramework\Configurator\Cron\CronManager;
use Hanaboso\PipesFramework\Configurator\Document\ApiToken;
use Hanaboso\PipesFramework\Configurator\Document\Sdk;
use Hanaboso\PipesFramework\Configurator\Exception\TopologyException;
use Hanaboso\PipesFramework\Database\Document\Embed\EmbedNode;
use Hanaboso\PipesFramework\Database\Document\Node;
use Hanaboso\PipesFramework\Database\Document\Topology;
use Hanaboso\PipesFramework\Database\Document\TopologyApplication;
use Hanaboso\PipesFramework\Database\Repository\NodeRepository;
use Hanaboso\PipesFramework\Database\Repository\TopologyRepository;
use Hanaboso\PipesFramework\HbPFApiGatewayBundle\Controller\ApplicationController;
use Hanaboso\PipesFramework\UserTask\Document\UserTask;
use Hanaboso\PipesFramework\UserTask\Enum\UserTaskEnum;
use Hanaboso\PipesFramework\Utils\Dto\NodeSchemaDto;
use Hanaboso\PipesFramework\Utils\Dto\Schema;
use Hanaboso\PipesFramework\Utils\TopologySchemaUtils;
use Hanaboso\Utils\Cron\CronParser;
use Hanaboso\Utils\Exception\EnumException;
use Hanaboso\Utils\Exception\PipesFrameworkException;
use Hanaboso\Utils\String\Strings;
use Hanaboso\Utils\Traits\UrlBuilderTrait;
use JsonException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

/**
 * Class TopologyManager
 *
 * @package Hanaboso\PipesFramework\Configurator\Model
 */
class TopologyManager
{

    use UrlBuilderTrait;

    public const string DEFAULT_SCHEME = '<?xml version="1.0" encoding="UTF-8"?><bpmn:definitions xmlns:bpmn="http://www.omg.org/spec/BPMN/20100524/MODEL" xmlns:bpmndi="http://www.omg.org/spec/BPMN/20100524/DI" id="Definitions_1" targetNamespace="http://bpmn.io/schema/bpmn"><bpmn:process id="%s" isExecutable="false" /><bpmndi:BPMNDiagram id="BPMNDiagram_1"><bpmndi:BPMNPlane id="BPMNPlane_1" bpmnElement="Process_1" /></bpmndi:BPMNDiagram></bpmn:definitions>';

    public const string PULSE_KEY_HEADER = 'pulse-key';

    private const string RUN_ENDPOINT                   = 'topologies/%s/nodes/%s/run?uiRun=true';
    private const string RUN_ENDPOINT_BY_NAME_WITH_USER = 'topologies/%s/nodes/%s/user/%s/run-by-name';

    private const string MESSAGE        = 'message';
    private const string STARTED        = 'started';
    private const string STARTING_POINT = 'startingPoint';
    private const string CORRELATION_ID = 'correlationId';

    /**
     * @var DocumentManager
     */
    private DocumentManager $dm;

    /**
     * @var ObjectRepository<Topology>&TopologyRepository
     */
    private TopologyRepository $topologyRepository;

    /**
     * @var ObjectRepository<Node>&NodeRepository
     */
    private NodeRepository $nodeRepository;

    /**
     * Optional WebhookConfigManager (set via DI). Kept as a separate setter
     * so older service wiring without webhook support keeps booting.
     */
    private ?WebhookConfigManager $webhookConfigManager = NULL;

    private LoggerInterface $logger;

    /**
     * TopologyManager constructor.
     *
     * @param DatabaseManagerLocator $dml
     * @param CronManager            $cronManager
     * @param bool                   $checkInfiniteLoop
     * @param CurlManagerInterface   $curl
     * @param string                 $startingPointHost
     * @param string                 $tunnelProxyHost
     * @param class-string<Topology> $topologyClass
     */
    function __construct(
        DatabaseManagerLocator $dml,
        private CronManager $cronManager,
        private bool $checkInfiniteLoop,
        private CurlManagerInterface $curl,
        string $startingPointHost,
        private string $tunnelProxyHost = '',
        protected string $topologyClass = Topology::class,
    )
    {
        /** @var DocumentManager $dm */
        $dm       = $dml->getDm();
        $this->dm = $dm;

        $this->topologyRepository = $this->dm->getRepository($this->topologyClass);
        $this->nodeRepository     = $this->dm->getRepository(Node::class);

        $this->host   = rtrim($startingPointHost, '/');
        $this->logger = new NullLogger();
    }

    /**
     * Inject the WebhookConfigManager so each schema save can keep
     * {@see WebhookConfig} documents in sync with the topology graph.
     *
     * Wired via DI's `calls:` so the manager remains optional from a typing
     * standpoint and old test fixtures that build TopologyManager directly do
     * not need to know about it.
     *
     * @param WebhookConfigManager $manager
     *
     * @return self
     */
    public function setWebhookConfigManager(WebhookConfigManager $manager): self
    {
        $this->webhookConfigManager = $manager;

        return $this;
    }

    /**
     * Optional logger so we can surface swallowed cascade failures (the schema
     * save must not abort if a webhook upsert fails, but we still want to know).
     *
     * @param LoggerInterface $logger
     *
     * @return self
     */
    public function setLogger(LoggerInterface $logger): self
    {
        $this->logger = $logger;

        return $this;
    }

    /**
     * @param string                $topologyId
     * @param string                $startingPoint
     * @param string                $data
     * @param bool                  $runTopologyByName
     * @param string                $user
     * @param array<string, string> $extraHeaders
     *
     * @return mixed[]
     * @throws CurlException
     */
    public function runTopology(
        string $topologyId,
        string $startingPoint,
        string $data,
        bool $runTopologyByName = FALSE,
        string $user = ApplicationController::SYSTEM_USER,
        array $extraHeaders = [],
    ): array
    {
        if ($runTopologyByName) {
            $url = new Uri($this->getUrl(self::RUN_ENDPOINT_BY_NAME_WITH_USER, $topologyId, $startingPoint, $user));
        } else {
            $url = new Uri($this->getUrl(self::RUN_ENDPOINT, $topologyId, $startingPoint));
        }

        // Extra headers (e.g. Pulse reply-to / reply-id) are forwarded to the
        // starting-point so they propagate through the topology to a response
        // node. They never override the system run headers.
        $headers = array_merge($extraHeaders, $this->getHeadersForTopologyRunRequest());

        $request = new RequestDto(
            $url,
            CurlManager::METHOD_POST,
            new ProcessDto(),
            $data,
            $headers,
        );

        try {
            $response = $this->curl->send($request);
            if ($response->getStatusCode() === 200) {
                $correlationId = $response->getJsonBody()['correlation_id'] ?? '';

                return self::formatTopologyRunMessage($startingPoint, TRUE, '', $correlationId);
            }

            return self::formatTopologyRunMessage($startingPoint, FALSE, $response->getJsonBody()[self::MESSAGE]);
        } catch (Exception $e) {
            return self::formatTopologyRunMessage($startingPoint, FALSE, $e->getMessage());
        }
    }

    /**
     * @param mixed[] $data
     *
     * @return Topology
     * @throws MongoDBException
     * @throws TopologyException
     */
    public function createTopology(array $data): Topology
    {
        $this->normalizeName($data);
        if ($this->topologyRepository->getTopologiesCountByName($data['name']) > 0) {
            throw new TopologyException(
                sprintf('Topology with name \'%s\' already exists', $data['name']),
                TopologyException::TOPOLOGY_NAME_ALREADY_EXISTS,
            );
        }

        $topology = $this->setTopologyData(new $this->topologyClass(), $data);
        $topology->setVersion($this->topologyRepository->getMaxVersion($data['name']) + 1);
        $topology->setRawBpmn(sprintf(self::DEFAULT_SCHEME, $topology->getName()));
        $topology->setJson(['connections' => [], 'nodes' => []]);

        $this->dm->persist($topology);
        $this->dm->flush();

        return $topology;
    }

    /**
     * @param Topology $topology
     * @param mixed[]  $data
     *
     * @return Topology
     * @throws MongoDBException
     * @throws TopologyException
     */
    public function updateTopology(Topology $topology, array $data): Topology
    {
        $this->normalizeName($data);
        $topology = $this->checkTopologyName($topology, $data);
        $topology = $this->setTopologyData($topology, $data);
        $this->dm->flush();

        if (isset($data['enabled']) && $data['enabled']
            && $topology->getVisibility() === TopologyStatusEnum::PUBLIC->value) {
            $this->topologyRepository->disableOtherVersions($topology->getName(), $topology->getId());
        }

        return $topology;
    }

    /**
     * @param Topology $topology
     * @param string   $content
     * @param mixed[]  $data
     *
     * @return Topology
     * @throws CronException
     * @throws CurlException
     * @throws JsonException
     * @throws MongoDBException
     * @throws NodeException
     * @throws TopologyException
     */
    public function saveTopologySchema(Topology $topology, string $content, array $data): Topology
    {
        $newSchemaObject = TopologySchemaUtils::getSchemaObject($data);
        $newSchemaSha256 = TopologySchemaUtils::getIndexHash($newSchemaObject, $this->checkInfiniteLoop);

        $cloned              = FALSE;
        $originalContentHash = $topology->getContentHash();

        if ($originalContentHash !== $newSchemaSha256) {
            if ($originalContentHash !== '' && $topology->getVisibility() === TopologyStatusEnum::PUBLIC->value) {
                $topology = $this->cloneTopologyShallow($topology, $newSchemaSha256);
                $cloned   = TRUE;
            } else {
                $topology->setContentHash($newSchemaSha256);
            }
        }

        try {
            if ($cloned || $originalContentHash === '') {
                $this->generateNodes($topology, $newSchemaObject); // first save of topology or after topology is cloned
            } else {
                $this->updateNodes($topology, $newSchemaObject);
            }
        } catch (TopologyException $e) {
            $topology->setContentHash('');
            $this->removeNodesByTopology($topology);

            throw $e;
        }

        $topology
            ->setApplications($this->patchTunnelApplicationHosts($newSchemaObject->getApplicationList()))
            ->setBpmn($data)
            ->setRawBpmn($content);
        $this->dm->flush();

        return $topology;
    }

    /**
     * @param Topology $topology
     * @param mixed[]  $data
     *
     * @return bool
     * @throws TopologyException
     */
    public function checkTopologySchemaIsSame(Topology $topology, array $data): bool
    {
        $oldSchemaObject = TopologySchemaUtils::getSchemaObject($topology->getBpmn());
        $newSchemaObject = TopologySchemaUtils::getSchemaObject($data);

        $oldSchemaSha256 = TopologySchemaUtils::getSchemaFullIndexHash($oldSchemaObject);
        $newSchemaSha256 = TopologySchemaUtils::getSchemaFullIndexHash($newSchemaObject);

        return $oldSchemaSha256 === $newSchemaSha256;
    }

    /**
     * @param Topology    $topology
     * @param mixed[]     $data
     * @param string|null $forceHost
     *
     * @return Topology
     * @throws JsonException
     * @throws MongoDBException
     * @throws TopologyException
     */
    public function saveTopologyJsonSchema(Topology $topology, array $data, ?string $forceHost = NULL): Topology
    {
        $sdkUrlMap       = $forceHost !== NULL
            ? $this->getForcedSdkUrlMap($data, $forceHost)
            : $this->getSdkUrlMap($data);
        $newSchemaObject = TopologySchemaUtils::getSchemaObjectFromJson($data, $sdkUrlMap);
        $newSchemaSha256 = TopologySchemaUtils::getIndexHash($newSchemaObject, $this->checkInfiniteLoop);

        $cloned              = FALSE;
        $originalContentHash = $topology->getContentHash();

        if ($originalContentHash !== $newSchemaSha256) {
            if ($originalContentHash !== '' && $topology->getVisibility() === TopologyStatusEnum::PUBLIC->value) {
                $topology = $this->cloneTopologyShallow($topology, $newSchemaSha256);
                $cloned   = TRUE;
            } else {
                $topology->setContentHash($newSchemaSha256);
            }
        }

        try {
            if ($cloned || $originalContentHash === '') {
                $this->generateNodes($topology, $newSchemaObject);
            } else {
                $this->updateNodes($topology, $newSchemaObject);
            }
        } catch (TopologyException $e) {
            $topology->setContentHash('');
            $this->removeNodesByTopology($topology);

            throw $e;
        }

        $topology
            ->setApplications($this->patchTunnelApplicationHosts($newSchemaObject->getApplicationList()))
            ->setJson($data);
        $this->dm->flush();

        return $topology;
    }

    /**
     * @param Topology $topology
     * @param mixed[]  $data
     *
     * @return bool
     * @throws TopologyException
     */
    public function checkTopologyJsonSchemaIsSame(Topology $topology, array $data): bool
    {
        $sdkUrlMap = $this->getSdkUrlMap($data);

        $oldSchemaObject = TopologySchemaUtils::getSchemaObjectFromJson($topology->getJson(), $sdkUrlMap);
        $newSchemaObject = TopologySchemaUtils::getSchemaObjectFromJson($data, $sdkUrlMap);

        $oldSchemaSha256 = TopologySchemaUtils::getSchemaFullIndexHash($oldSchemaObject);
        $newSchemaSha256 = TopologySchemaUtils::getSchemaFullIndexHash($newSchemaObject);

        return $oldSchemaSha256 === $newSchemaSha256;
    }

    /**
     * @param Topology $topology
     *
     * @return Topology
     * @throws EnumException
     * @throws MongoDBException
     * @throws TopologyException
     */
    public function publishTopology(Topology $topology): Topology
    {
        $nodes = $this->nodeRepository->findBy(['topology' => $topology->getId()]);
        if ($nodes === []) {
            throw new TopologyException(
                'Topology has no nodes. Please save your topology before publish it.',
                TopologyException::TOPOLOGY_HAS_NO_NODES,
            );
        }

        $topology->setVisibility(TopologyStatusEnum::PUBLIC->value);
        $this->dm->flush();

        return $topology;
    }

    /**
     * @param Topology $topology
     *
     * @return Topology
     * @throws EnumException
     * @throws MongoDBException
     */
    public function unPublishTopology(Topology $topology): Topology
    {
        $this->trashLiveUserTasks($topology, 'Topology unpublished');
        $topology->setVisibility(TopologyStatusEnum::DRAFT->value);
        $this->dm->flush();

        return $topology;
    }

    /**
     * @param Topology $topology
     *
     * @return Topology
     * @throws JsonException
     * @throws MongoDBException
     * @throws NodeException
     * @throws TopologyException
     */
    public function cloneTopology(Topology $topology): Topology
    {
        $res = $this->cloneTopologyShallow($topology, $topology->getContentHash());

        /** @var Node[] $topologyNodes */
        $topologyNodes = $this->nodeRepository->findBy(['topology' => $topology->getId()]);
        $nodesMap      = [];

        foreach ($topologyNodes as $topologyNode) {
            $nodeCopy = (new Node())
                ->setSchemaId($topologyNode->getSchemaId())
                ->setName($topologyNode->getName())
                ->setType($topologyNode->getType())
                ->setTopology($res->getId())
                ->setHandler($topologyNode->getHandler())
                ->setEnabled($topologyNode->isEnabled())
                ->setCron($topologyNode->getCron())
                ->setCronParams($topologyNode->getCronParams())
                ->setSdk($topologyNode->getSdk())
                ->setApplication($topologyNode->getApplication() ?? '');
            $this->dm->persist($nodeCopy);

            $settings = $topologyNode->getSystemConfigs();
            if ($settings) {
                $nodeCopy->setSystemConfigs($settings);
            }

            $this->dm->flush();

            $this->makePatchRequestForCron($nodeCopy, $nodeCopy->getType(), $res->getId());

            $nodesMap[$topologyNode->getId()] = ['orig' => $topologyNode, 'copy' => $nodeCopy];
        }

        foreach ($nodesMap as $node) {
            /** @var Node $orig */
            $orig = $node['orig'];
            /** @var Node $copy */
            $copy = $node['copy'];

            // @phpstan-ignore-next-line
            if (!empty($orig->getNext())) {
                $nexts = $orig->getNext();
                foreach ($nexts as $next) {
                    $embed = EmbedNode::from($nodesMap[$next->getId()]['copy']);
                    $embed->setOutput($next->getOutput());
                    $copy->addNext($embed);
                }
            }
        }

        $this->dm->flush();

        return $res;
    }

    /**
     * @param Topology $topology
     *
     * @return void
     * @throws CronException
     * @throws CurlException
     * @throws MongoDBException
     */
    public function deleteTopology(Topology $topology): void
    {
        $this->trashLiveUserTasks($topology, 'Topology deleted');
        $this->removeNodesByTopology($topology);
        $topology->setDeleted(TRUE);
        $this->dm->flush();
    }

    /**
     * @return mixed[]
     */
    public function getCronTopologies(): array
    {
        /** @var Node[] $cronNodes */
        $cronNodes = $this->nodeRepository->findBy([
            'deleted' => FALSE,
            'type'    => TypeEnum::CRON->value,
        ]);

        $ids = array_values(array_unique(array_map(
            static fn(Node $node): string => $node->getTopology(),
            $cronNodes,
        )));

        $topologies = [];

        if ($ids) {
            /** @var Topology $topology */
            foreach ($this->topologyRepository->findBy(['id' => ['$in' => $ids], 'deleted' => FALSE]) as $topology) {
                $topologies[$topology->getId()] = $topology;
            }
        }

        $result = [];

        foreach ($cronNodes as $node) {
            $topology = $topologies[$node->getTopology()] ?? NULL;

            if (!$topology) {
                continue;
            }

            $result[] = [
                'node'     => [
                    'id'         => $node->getId(),
                    'name'       => $node->getName(),
                    'parameters' => $node->getCronParams(),
                    'status'     => $node->isEnabled(),
                ],
                'time'     => $node->getCron() ?? '',
                'topology' => [
                    'id'      => $topology->getId(),
                    'name'    => $topology->getName(),
                    'status'  => $topology->isEnabled(),
                    'version' => $topology->getVersion(),
                ],
            ];
        }

        usort(
            $result,
            static function (array $one, array $two): int {
                $result = strcasecmp($one['topology']['name'], $two['topology']['name']);

                if (!$result) {
                    $result = $one['topology']['version'] <=> $two['topology']['version'];
                }

                return $result;
            },
        );

        return $result;
    }

    /**
     * @param string $topologyId
     *
     * @return mixed[]
     * @throws Exception
     */
    public function getTopologiesById(string $topologyId): array
    {
        return array_map(
            static fn($value): array => [
                'id'      => (string) $value['_id'],
                'name'    => $value['name'],
                'version' => $value['version'],
            ],
            $this->topologyRepository->getActiveTopologiesVersions($topologyId),
        );
    }

    /**
     * @return mixed[]
     */
    public function getHeadersForTopologyRunRequest(): array
    {
        $apiToken = $this->dm->getRepository(ApiToken::class)->findSystemToken();

        if ($apiToken) {
            return [
                'orchesty-api-key' => $apiToken->getKey(),
            ];
        }

        return [];
    }

    /**
     * @return string
     * @throws Exception
     * @throws MongoDBException
     */
    public function getPulseRunKey(): string
    {
        /** @var ApiToken|null $apiToken */
        $apiToken = $this->dm->getRepository(ApiToken::class)->findOneBy(
            [
                ApiToken::SCOPES => ApiToken::PULSE_INTERNAL_SCOPE,
                ApiToken::USER   => ApplicationController::SYSTEM_USER,
            ],
        );

        if (!$apiToken) {
            $apiToken = (new ApiToken())
                ->setUser(ApplicationController::SYSTEM_USER)
                ->setKey(bin2hex(random_bytes(32)))
                ->setScopes([ApiToken::PULSE_INTERNAL_SCOPE]);
            $this->dm->persist($apiToken);
            $this->dm->flush();
        }

        return $apiToken->getKey();
    }

    /**
     * @param Topology $topology
     * @param string   $hash
     *
     * @return Topology
     */
    protected function cloneTopologyShallow(Topology $topology, string $hash): Topology
    {
        $version        = $this->topologyRepository->getMaxVersion($topology->getName());
        $clonedTopology = (new $this->topologyClass())
            ->setName($topology->getName())
            ->setVersion($version + 1)
            ->setDescr($topology->getDescr())
            ->setCategory($topology->getCategory())
            ->setEnabled(FALSE)
            ->setContentHash($hash)
            ->setBpmn($topology->getBpmn())
            ->setJson($topology->getJson())
            ->setRawBpmn($topology->getRawBpmn())
            // The starting point reads the application limits of a run from this list
            ->setApplications(
                array_map(
                    static fn(TopologyApplication $app): TopologyApplication => new TopologyApplication(
                        $app->getKey(),
                        $app->getHost(),
                        $app->getSdk(),
                    ),
                    $topology->getApplications(),
                ),
            );

        $this->dm->persist($clonedTopology);

        return $clonedTopology;
    }

    /**
     * @param Topology $topology
     * @param mixed[]  $data
     *
     * @return Topology
     */
    protected function setTopologyData(Topology $topology, array $data): Topology
    {
        if (isset($data['name'])) {
            $topology->setName($data['name']);
        }

        if (isset($data['description'])) {
            $topology->setDescr($data['description']);
        }

        if (isset($data['enabled'])) {
            $topology->setEnabled($data['enabled']);
        }

        if (array_key_exists('category', $data)) {
            $topology->setCategory($data['category']);
        }

        return $topology;
    }




    /**
     * Flip live Pulse tasks (confirm / question) into trash without republishing: they would otherwise keep
     * blocking the user's Pulse after the topology is gone. Breakpoint tasks keep their previous behaviour.
     * A later Trash retry asks the user again (the bridge tells a retry from a decision by `pulse-decision`).
     *
     * @param Topology $topology
     * @param string   $reason
     */
    private function trashLiveUserTasks(Topology $topology, string $reason): void
    {
        /** @var UserTask[] $tasks */
        $tasks = $this->dm->getRepository(UserTask::class)->findBy([
            'topologyId' => $topology->getId(),
            'type'       => ['$in' => [UserTaskEnum::CONFIRM->value, UserTaskEnum::QUESTION->value]],
        ]);

        foreach ($tasks as $task) {
            try {
                $task->setType(UserTaskEnum::TRASH->value);
            } catch (EnumException) {
                continue;
            }
            $headers                   = $task->getMessage()->getHeaders();
            $headers['result-message'] = $reason;
            $task->getMessage()->setHeaders($headers);
        }
    }

    /*
     * ----------------------------------------------- HELPERS -----------------------------------------------
     */

    /**
     * @return string
     */
    private function getTunnelProxyHostWithoutScheme(): string
    {
        return (string) preg_replace('#^https?://#', '', $this->tunnelProxyHost);
    }

    /**
     * @return array<string, bool> worker name => TRUE for tunnel SDKs
     */
    private function getTunnelSdkNames(): array
    {
        $tunnelSdks = [];
        foreach ($this->dm->getRepository(Sdk::class)->findAll() as $sdk) {
            if ($sdk->isTunnel()) {
                $tunnelSdks[$sdk->getName()] = TRUE;
            }
        }

        return $tunnelSdks;
    }

    /**
     * @param mixed[] $data
     *
     * @return mixed[] worker name => SDK URL
     * @throws TopologyException
     */
    private function getSdkUrlMap(array $data): array
    {
        $map         = [];
        $proxyHost   = $this->getTunnelProxyHostWithoutScheme();
        $usedWorkers = $this->getUsedWorkers($data);

        foreach ($this->dm->getRepository(Sdk::class)->findAll() as $sdk) {
            if ($sdk->isTunnel()) {
                $map[$sdk->getName()] = $proxyHost;

                continue;
            }

            try {
                SdkUrlValidator::validate($sdk->getUrl());
            } catch (PipesFrameworkException $e) {
                if (isset($usedWorkers[$sdk->getName()])) {
                    throw new TopologyException(
                        sprintf(
                            'SDK "%s" used by the topology has an invalid URL. %s',
                            $sdk->getName(),
                            $e->getMessage(),
                        ),
                        TopologyException::INVALID_SDK_URL,
                        $e,
                    );
                }

                $this->logger->error($e->getMessage(), ['sdk' => $sdk->getName()]);

                continue;
            }

            $map[$sdk->getName()] = $sdk->getUrl();
        }

        return $map;
    }

    /**
     * @param mixed[] $data
     *
     * @return array<string, bool>
     */
    private function getUsedWorkers(array $data): array
    {
        $workers = [];
        $nodes   = is_array($data['nodes'] ?? NULL) ? $data['nodes'] : [];

        foreach ($nodes as $node) {
            $worker = is_array($node) && is_array($node['action'] ?? NULL) ? $node['action']['worker'] ?? NULL : NULL;
            if (is_string($worker) && $worker !== '') {
                $workers[$worker] = TRUE;
            }
        }

        return $workers;
    }

    /**
     * @param TopologyApplication[] $apps
     *
     * @return TopologyApplication[]
     */
    private function patchTunnelApplicationHosts(array $apps): array
    {
        $tunnelSdks = $this->getTunnelSdkNames();
        if ($tunnelSdks === []) {
            return $apps;
        }

        $proxyHost = rtrim($this->getTunnelProxyHostWithoutScheme(), '/');
        $patched   = [];
        foreach ($apps as $app) {
            if (isset($tunnelSdks[$app->getSdk()])) {
                $patched[] = new TopologyApplication(
                    $app->getKey(),
                    sprintf('%s/call/%s', $proxyHost, $app->getSdk()),
                    $app->getSdk(),
                );
            } else {
                $patched[] = $app;
            }
        }

        return $patched;
    }

    /**
     * @param mixed[] $data
     * @param string  $forceHost
     *
     * @return mixed[]
     */
    private function getForcedSdkUrlMap(array $data, string $forceHost): array
    {
        $map = [];

        foreach ($data['nodes'] ?? [] as $node) {
            $worker = $node['action']['worker'] ?? '';

            if ($worker !== '') {
                $map[$worker] = $forceHost;
            }
        }

        return $map;
    }

    /**
     * @param Topology $topology
     *
     * @throws CronException
     * @throws CurlException
     * @throws MongoDBException
     */
    private function removeNodesByTopology(Topology $topology): void
    {
        /** @var Node $node */
        foreach ($this->nodeRepository->findBy(['topology' => $topology->getId()]) as $node) {
            $node->setDeleted(TRUE);
            if ($node->getType() === TypeEnum::CRON->value) {
                $this->cronManager->delete($node);
            }
            $this->cascadeWebhookConfigDelete($topology, $node);
        }

        $this->dm->flush();
    }

    /**
     * @param Topology $topology
     * @param Schema   $dto
     *
     * @throws MongoDBException
     * @throws NodeException
     * @throws TopologyException
     */
    private function generateNodes(Topology $topology, Schema $dto): void
    {
        /** @var Node[] $nodes */
        $nodes = [];

        foreach ($dto->getNodes() as $nodeSchemaDto) {
            $this->createNode($topology, $nodes, $nodeSchemaDto);
        }

        foreach ($dto->getSequences() as $source => $targets) {
            foreach ($targets as $target) {
                if (isset($nodes[$source]) && isset($nodes[$target])) {
                    $next = EmbedNode::from($nodes[$target]);
                    $next->setOutput($dto->getSequenceOutput((string) $source, (string) $target));
                    $nodes[$source]->addNext($next);
                }
            }
        }
    }

    /**
     * @param Topology $topology
     * @param Schema   $dto
     *
     * @throws MongoDBException
     * @throws NodeException
     * @throws TopologyException
     */
    private function updateNodes(Topology $topology, Schema $dto): void
    {
        /** @var Node[] $nodes */
        $nodes = [];

        foreach ($dto->getNodes() as $nodeSchemaDto) {
            try {
                $this->updateNode($topology, $nodes, $nodeSchemaDto);
            } catch (NodeException $e) {
                if ($e->getCode() === NodeException::NODE_NOT_FOUND) {
                    $this->createNode($topology, $nodes, $nodeSchemaDto);
                }
            }
        }

        foreach ($dto->getSequences() as $source => $targets) {
            $nodes[$source]->setNext([]);
            foreach ($targets as $target) {
                if (isset($nodes[$source]) && $nodes[$target]) {
                    $next = EmbedNode::from($nodes[$target]);
                    $next->setOutput($dto->getSequenceOutput((string) $source, (string) $target));
                    $nodes[$source]->addNext($next);
                }
            }
        }

        $nodeIds = [];
        foreach ($nodes as $node) {
            $nodeIds[] = $node->getId();
        }

        /** @var Iterator<Node> $orphanedWebhookNodes */
        $orphanedWebhookNodes = $this->nodeRepository->createQueryBuilder()
            ->field('topology')->equals($topology->getId())
            ->field('_id')->notIn($nodeIds)
            ->field('type')->equals(TypeEnum::WEBHOOK->value)
            ->getQuery()->execute();

        foreach ($orphanedWebhookNodes as $orphan) {
            $this->cascadeWebhookConfigDelete($topology, $orphan);
        }

        $this->nodeRepository->createQueryBuilder()->remove()
            ->field('topology')->equals($topology->getId())
            ->field('_id')->notIn($nodeIds)
            ->getQuery()->execute();
    }

    /**
     * @param Topology      $topology
     * @param mixed[]       $nodes
     * @param NodeSchemaDto $dto
     *
     * @throws MongoDBException
     * @throws NodeException
     * @throws TopologyException
     */
    private function createNode(Topology $topology, array &$nodes, NodeSchemaDto $dto): void
    {
        $this->checkNodeAttributes($dto);
        $node = $this->setNodeAttributes($topology, new Node(), $dto);

        $this->dm->persist($node);
        $this->dm->flush();

        $nodes[$dto->getId()] = $node;

        $this->makePatchRequestForCron($node, $dto->getPipesType(), $dto->getId());
    }

    /**
     * @param Topology      $topology
     * @param mixed[]       $nodes
     * @param NodeSchemaDto $dto
     *
     * @throws NodeException
     * @throws TopologyException
     */
    private function updateNode(Topology $topology, array &$nodes, NodeSchemaDto $dto): void
    {
        $this->checkNodeAttributes($dto);
        $node = $this->getNodeBySchemaId($topology, $dto->getId());
        $node = $this->setNodeAttributes($topology, $node, $dto);

        $nodes[$dto->getId()] = $node;

        $this->makePatchRequestForCron($node, $dto->getPipesType(), $dto->getId());
    }

    /**
     * @param Topology      $topology
     * @param Node          $node
     * @param NodeSchemaDto $dto
     *
     * @return Node
     * @throws NodeException
     */
    private function setNodeAttributes(Topology $topology, Node $node, NodeSchemaDto $dto): Node
    {
        // Preserve API-managed prefetch when the schema would otherwise reset
        // it. The Rete editor builds its DTO with the SystemConfigDto default
        // prefetch=1, so saving a layout without going through the BPMN
        // editor would clobber values the user set via the Prefetch settings
        // modal. Treat any DTO prefetch >1 as an explicit BPMN override (the
        // legacy editor still pushes `@pipes:rabbitPrefetch` from the
        // schema), and fall back to the existing DB value otherwise.
        $configs       = $dto->getSystemConfigs();
        $existing      = $node->getSystemConfigs();
        $existingValue = $existing?->getPrefetch() ?? 1;
        if ($configs->getPrefetch() <= 1 && $existingValue > 1) {
            $configs->setPrefetch($existingValue);
        }
        // Clamp the merged value into the supported range (1..20) so legacy
        // BPMN schemas with absurd values can't bypass NodeManager's bounds.
        $clamped = max(1, min(20, $configs->getPrefetch()));
        if ($clamped !== $configs->getPrefetch()) {
            $configs->setPrefetch($clamped);
        }

        $node
            ->setName($dto->getName())
            ->setType($dto->getPipesType())
            ->setSchemaId($dto->getId())
            ->setSystemConfigs($configs)
            ->setTopology($topology->getId())
            ->setHandler(
                Strings::endsWith($dto->getHandler(), 'vent') ? HandlerEnum::EVENT->value : HandlerEnum::ACTION->value,
            )
            ->setApplication($dto->getApplication())
            ->setSdk($dto->getWorker())
            ->setEventName($dto->getEventName());

        if ($dto->getCronTime() !== '') {
            $node
                ->setCronParams(urldecode($dto->getCronParams()))
                ->setCron($dto->getCronTime());
        }

        return $node;
    }

    /**
     * Best-effort cascade delete of WebhookConfig (and live registration)
     * when a webhook node is removed from the schema.
     *
     * Note: there is no symmetrical `cascadeWebhookConfigUpsert` — webhook
     * configs are now created lazily on the *first subscribe* in the UI
     * (`WebhookConfigManager::subscribeForNode`). Persisting an "intent"
     * config at schema-save time turned out to be a leaky abstraction
     * (orphan banners on unrelated saves, modal showing "Not configured" for
     * nodes the user just dropped in, etc.) and added no functional value.
     *
     * @param Topology $topology
     * @param Node     $node
     *
     * @return void
     */
    private function cascadeWebhookConfigDelete(Topology $topology, Node $node): void
    {
        if ($this->webhookConfigManager === NULL) {
            return;
        }

        if ($node->getType() !== TypeEnum::WEBHOOK->value) {
            return;
        }

        try {
            $this->webhookConfigManager->deleteForNode($topology, $node);
        } catch (Throwable $t) {
            $this->logger->error(
                sprintf(
                    'Webhook config delete failed for topology=%s node=%s: %s',
                    $topology->getName(),
                    $node->getName(),
                    $t->getMessage(),
                ),
                ['exception' => $t],
            );
        }
    }

    /**
     * @param NodeSchemaDto $dto
     *
     * @throws TopologyException
     */
    private function checkNodeAttributes(NodeSchemaDto $dto): void
    {
        if (!$dto->getName()) {
            throw new TopologyException(
                sprintf('Node [%s] name not found', $dto->getId()),
                TopologyException::TOPOLOGY_NODE_NAME_NOT_FOUND,
            );
        }

        if (!$dto->getPipesType()) {
            throw new TopologyException(
                sprintf('Node [%s] type not found', $dto->getId()),
                TopologyException::TOPOLOGY_NODE_TYPE_NOT_FOUND,
            );
        }

        // `response`, `confirm` and `question` are node types handled by dedicated bridge
        // workers. They are intentionally not part of the vendored TypeEnum, so
        // they are accepted explicitly here in addition to the enum values.
        $nativeTypes = [
            TopologyConfigFactory::TYPE_RESPONSE,
            TopologyConfigFactory::TYPE_CONFIRM,
            TopologyConfigFactory::TYPE_QUESTION,
        ];
        if (!TypeEnum::tryFrom($dto->getPipesType()) && !in_array($dto->getPipesType(), $nativeTypes, TRUE)) {
            throw new TopologyException(
                sprintf('Node [%s] type [%s] not exist', $dto->getId(), $dto->getPipesType()),
                TopologyException::TOPOLOGY_NODE_TYPE_NOT_EXIST,
            );
        }

        if ($dto->getCronTime() && !CronParser::isValidExpression($dto->getCronTime())) {
            throw new TopologyException(
                sprintf('Node [%s] cron [%s] not valid', $dto->getId(), $dto->getPipesType()),
                TopologyException::TOPOLOGY_NODE_CRON_NOT_VALID,
            );
        }
    }

    /**
     * @param Topology $topology
     * @param string   $schemaId
     *
     * @return Node
     * @throws NodeException
     */
    private function getNodeBySchemaId(Topology $topology, string $schemaId): Node
    {
        /** @var Node|null $node */
        $node = $this->nodeRepository->findOneBy(
            [
                'deleted'  => FALSE,
                'schemaId' => $schemaId,
                'topology' => $topology->getId(),
            ],
        );

        if (!$node) {
            throw new NodeException(
                sprintf('Node [schema id: %s] for topology %s not found.', $schemaId, $topology->getId()),
                NodeException::NODE_NOT_FOUND,
            );
        }

        return $node;
    }

    /**
     * @param Node   $node
     * @param string $type
     * @param string $schemaId
     *
     * @throws TopologyException
     */
    private function makePatchRequestForCron(Node $node, string $type, string $schemaId): void
    {
        if ($type === TypeEnum::CRON->value) {
            try {
                $node->getCron() !== NULL && $node->getCron() !== ''
                    ? $this->cronManager->upsert($node)
                    : $this->cronManager->delete($node);
            } catch (CronException|CurlException $e) {
                throw new TopologyException(
                    sprintf('Saving of Node [%s] & cron [%s] failed.', $schemaId, $type),
                    TopologyException::TOPOLOGY_NODE_CRON_NOT_AVAILABLE,
                    $e,
                );
            }
        }
    }

    /**
     * @param Topology $topology
     * @param mixed[]  $data
     *
     * @return Topology
     * @throws MongoDBException
     * @throws TopologyException
     */
    private function checkTopologyName(Topology $topology, array $data): Topology
    {
        if (isset($data['name']) && $topology->getVisibility() === TopologyStatusEnum::PUBLIC->value) {
            throw new TopologyException(
                'Cannot change name of published topology',
                TopologyException::TOPOLOGY_CANNOT_CHANGE_NAME,
            );
        }

        if (isset($data['name']) && $topology->getName() !== $data['name']) {
            if ($this->topologyRepository->getTopologiesCountByName($data['name']) > 0) {
                throw new TopologyException(
                    sprintf('Topology with name \'%s\' already exists', $data['name']),
                    TopologyException::TOPOLOGY_NAME_ALREADY_EXISTS,
                );
            }
        }

        return $topology;
    }

    /**
     * @param mixed[] $data
     */
    private function normalizeName(array &$data): void
    {
        if (isset($data['name'])) {
            $data['name'] = Strings::webalize($data['name']);
        }
    }

    /**
     * @param string $startingPointId
     * @param bool   $started
     * @param string $message
     * @param string $correlationId
     *
     * @return mixed[]
     */
    private function formatTopologyRunMessage(
        string $startingPointId,
        bool $started,
        string $message = '',
        string $correlationId = '',
    ): array
    {
        return [
            self::CORRELATION_ID => $correlationId,
            self::MESSAGE        => $message,
            self::STARTED        => $started,
            self::STARTING_POINT => $startingPointId,
        ];
    }

}
