<?php declare(strict_types=1);

namespace PipesFrameworkTests\Controller\HbPFConfiguratorBundle\Controller;

use Exception;
use Hanaboso\PipesFramework\ApiGateway\Action\ActionManager;
use Hanaboso\PipesFramework\Configurator\Document\ApiToken;
use Hanaboso\PipesFramework\Configurator\Document\Sdk;
use Hanaboso\PipesFramework\Configurator\Model\ApiTokenManager;
use Hanaboso\PipesFramework\Configurator\Model\SdkManager;
use Hanaboso\PipesFramework\HbPFApiGatewayBundle\Controller\ApplicationController;
use Hanaboso\PipesFramework\HbPFConfiguratorBundle\Controller\SdkController;
use Hanaboso\PipesFramework\HbPFConfiguratorBundle\Handler\SdkHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PipesFrameworkTests\ControllerTestCaseAbstract;

/**
 * Class SdkControllerTest
 *
 * @package PipesFrameworkTests\Controller\HbPFConfiguratorBundle\Controller
 */
#[CoversClass(SdkController::class)]
#[CoversClass(SdkHandler::class)]
#[CoversClass(SdkManager::class)]
#[CoversClass(ApiTokenManager::class)]
final class SdkControllerTest extends ControllerTestCaseAbstract
{

    /**
     * @throws Exception
     */
    public function testGetAll(): void
    {
        $this->createSdk('One');
        $this->createSdk('Two');

        $this->assertResponseLogged(
            $this->jwt,
            __DIR__ . '/data/Sdk/getAllRequest.json',
            ['id' => '5e32a7a41ffeab2445696983'],
        );
    }

    /**
     * @throws Exception
     */
    public function testGetOne(): void
    {
        $this->assertResponseLogged(
            $this->jwt,
            __DIR__ . '/data/Sdk/getOneRequest.json',
            ['id' => '5e32a9b8a1b2a70fef6fa273'],
            [':id' => $this->createSdk('One')->getId()],
        );
    }

    /**
     * @throws Exception
     */
    public function testGetOneNotFound(): void
    {
        $this->assertResponseLogged($this->jwt, __DIR__ . '/data/Sdk/getOneNotFoundRequest.json');
    }

    /**
     * @throws Exception
     */
    public function testCreate(): void
    {
        $this->assertResponseLogged(
            $this->jwt,
            __DIR__ . '/data/Sdk/createRequest.json',
            ['id' => '5e32aab74c2bd32924205303'],
        );
    }

    /**
     * @throws Exception
     */
    public function testCreateErr(): void
    {
        $this->assertResponseLogged($this->jwt, __DIR__ . '/data/Sdk/createErrRequest.json');
    }

    /**
     * @throws Exception
     */
    public function testCreateInvalidUrl(): void
    {
        $this->assertResponseLogged($this->jwt, __DIR__ . '/data/Sdk/createInvalidUrlRequest.json');
    }

    /**
     * @throws Exception
     */
    public function testUpdateInvalidUrl(): void
    {
        $this->assertResponseLogged(
            $this->jwt,
            __DIR__ . '/data/Sdk/updateInvalidUrlRequest.json',
            [],
            [':id' => $this->createSdk('One')->getId()],
        );
    }

    /**
     * @throws Exception
     */
    public function testUpdate(): void
    {
        $this->assertResponseLogged(
            $this->jwt,
            __DIR__ . '/data/Sdk/updateRequest.json',
            ['id' => '5e32ac41505d6e1b5047eb43'],
            [':id' => $this->createSdk('One')->getId()],
        );
    }

    /**
     * @throws Exception
     */
    public function testUpdateNotFound(): void
    {
        $this->assertResponseLogged($this->jwt, __DIR__ . '/data/Sdk/updateNotFoundRequest.json');
    }

    /**
     * @throws Exception
     */
    public function testDelete(): void
    {
        $this->assertResponseLogged(
            $this->jwt,
            __DIR__ . '/data/Sdk/deleteRequest.json',
            ['id' => '5e32ae5cb04e0b3566176113'],
            [':id' => $this->createSdk('One')->getId()],
        );
    }

    /**
     * @throws Exception
     */
    public function testDeleteErr(): void
    {
        $this->assertResponseLogged($this->jwt, __DIR__ . '/data/Sdk/deleteErrRequest.json');
    }

    /**
     * @throws Exception
     */
    public function testGetEnvUsesWorkerKey(): void
    {
        // Several requests in one test: keep the kernel, so they use the per-process test database
        $this->client->disableReboot();
        $this->createSystemToken();
        $sdk = $this->createSdk('One');

        $first  = $this->getEnvApiKey(sprintf('/api/sdks/%s/env', $sdk->getId()));
        $second = $this->getEnvApiKey(sprintf('/api/sdks/%s/env', $sdk->getId()));

        self::assertNotSame('system-key-9876', $first);
        self::assertSame(64, strlen($first));
        self::assertSame($first, $second);

        $this->dm->clear();
        /** @var ApiToken[] $tokens */
        $tokens = $this->dm->getRepository(ApiToken::class)->findBy([ApiToken::SDK => $sdk->getId()]);
        self::assertCount(1, $tokens);
        self::assertSame($first, $tokens[0]->getKey());
        self::assertSame(sprintf('sdk:%s', $sdk->getId()), $tokens[0]->getUser());
        self::assertSame(ApiTokenManager::SDK_TOKEN_SCOPES, $tokens[0]->getScopes());
        self::assertFalse($tokens[0]->isSystem());
        self::assertNull($tokens[0]->getExpireAt());

        /** @var ActionManager $actionManager */
        $actionManager = self::getContainer()->get('hbpf.action.manager');
        $actionManager->assertApiKey($first);
    }

    /**
     * @throws Exception
     */
    public function testGetEnvGivesEachWorkerItsOwnKey(): void
    {
        // Several requests in one test: keep the kernel, so they use the per-process test database
        $this->client->disableReboot();
        $one = $this->createSdk('One');
        $two = $this->createSdk('Two')->setType(Sdk::TYPE_TUNNEL);
        $this->dm->flush();

        self::assertNotSame(
            $this->getEnvApiKey(sprintf('/api/sdks/%s/env', $one->getId())),
            $this->getEnvApiKey(sprintf('/api/sdks/%s/tunnel-env', $two->getId())),
        );
    }

    /**
     * @throws Exception
     */
    public function testDeleteRemovesWorkerKey(): void
    {
        // Several requests in one test: keep the kernel, so they use the per-process test database
        $this->client->disableReboot();
        $one = $this->createSdk('One');
        $two = $this->createSdk('Two');
        $this->getEnvApiKey(sprintf('/api/sdks/%s/env', $one->getId()));
        $twoKey = $this->getEnvApiKey(sprintf('/api/sdks/%s/env', $two->getId()));

        self::assertSame(200, $this->sendDelete(sprintf('/api/sdks/%s', $one->getId()))->status);

        $this->dm->clear();
        $repository = $this->dm->getRepository(ApiToken::class);
        self::assertCount(0, $repository->findBy([ApiToken::SDK => $one->getId()]));
        self::assertNotNull($repository->findOneBy([ApiToken::KEY => $twoKey]));
    }

    /**
     * @param string $url
     *
     * @return string
     * @throws Exception
     */
    private function getEnvApiKey(string $url): string
    {
        $res = $this->sendGet($url, TRUE);
        self::assertSame(200, $res->status);

        $env = (string) ((array) $res->content)['env'];
        self::assertSame(1, preg_match('/^ORCHESTY_API_KEY=(.*)$/m', $env, $matches));

        return $matches[1];
    }

    /**
     * @return void
     * @throws Exception
     */
    private function createSystemToken(): void
    {
        $this->dm->persist(
            (new ApiToken())
                ->setKey('system-key-9876')
                ->setScopes(['worker:all'])
                ->setSystem(TRUE)
                ->setUser(ApplicationController::SYSTEM_USER),
        );
        $this->dm->flush();
    }

    /**
     * @param string $string
     *
     * @return Sdk
     * @throws Exception
     */
    private function createSdk(string $string): Sdk
    {
        $sdk = (new Sdk())
            ->setUrl($string)
            ->setHeaders([])
            ->setName($string);

        $this->dm->persist($sdk);
        $this->dm->flush();

        return $sdk;
    }

}
