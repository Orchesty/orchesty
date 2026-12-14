<?php declare(strict_types=1);

namespace PipesFrameworkTests\Controller\HbPFConfiguratorBundle\Controller;

use DateTime;
use Exception;
use Hanaboso\PipesFramework\Configurator\Document\ApiToken;
use Hanaboso\PipesFramework\Configurator\Model\ApiTokenManager;
use Hanaboso\PipesFramework\Configurator\Model\SdkManager;
use Hanaboso\PipesFramework\HbPFApiGatewayBundle\Controller\ApplicationController;
use Hanaboso\PipesFramework\HbPFConfiguratorBundle\Controller\ApiTokenController;
use Hanaboso\PipesFramework\HbPFConfiguratorBundle\Controller\SdkController;
use Hanaboso\PipesFramework\HbPFConfiguratorBundle\Handler\ApiTokenHandler;
use Hanaboso\PipesFramework\HbPFConfiguratorBundle\Handler\SdkHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PipesFrameworkTests\ControllerTestCaseAbstract;

/**
 * Class ApiTokenControllerTest
 *
 * @package PipesFrameworkTests\Controller\HbPFConfiguratorBundle\Controller
 */
#[CoversClass(SdkController::class)]
#[CoversClass(SdkHandler::class)]
#[CoversClass(SdkManager::class)]
#[CoversClass(ApiTokenController::class)]
#[CoversClass(ApiTokenHandler::class)]
#[CoversClass(ApiTokenManager::class)]
final class ApiTokenControllerTest extends ControllerTestCaseAbstract
{

    /**
     * @throws Exception
     */
    public function testGetApiTokensActions(): void
    {
        $this->createApiToken('Two');
        $this->createApiToken('One');

        $this->assertResponseLogged(
            $this->jwt,
            __DIR__ . '/data/ApiToken/getAllRequest.json',
            [
                'created'  => '2010-10-10 10:10:10',
                'expireAt' => '2022-11-03 05:43:31.000Z',
                'id'       => '5e32a9b8a1b2a70fef6fa273',
            ],
        );
    }

    /**
     * @throws Exception
     */
    public function testGetOne(): void
    {
        $this->createApiToken('One');
        $this->createApiToken('Two');

        $this->assertResponseLogged(
            $this->jwt,
            __DIR__ . '/data/ApiToken/getAllFilterRequest.json',
            [
                'created'  => '2010-10-10 10:10:10',
                'expireAt' => '2022-11-03 05:43:31.000Z',
                'id'       => '5e32a9b8a1b2a70fef6fa273',
            ],
        );
    }

    /**
     * @throws Exception
     */
    public function testGetOneNotFound(): void
    {
        $this->assertResponseLogged($this->jwt, __DIR__ . '/data/ApiToken/getAllNotFoundRequest.json');
    }

    /**
     * @throws Exception
     */
    public function testCreate(): void
    {
        $this->assertResponseLogged(
            $this->jwt,
            __DIR__ . '/data/ApiToken/createRequest.json',
            [
                'created'  => '2010-10-10 10:10:10',
                'expireAt' => '2022-11-03 05:43:31.000Z',
                'id'       => '5e32aab74c2bd32924205303',
                'key'      => '0a21a5c5253aa04eff802f4454810f5357d5f70c68af87233b9a45506cf84273',
            ],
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
    public function testDelete(): void
    {
        $this->assertResponseLogged(
            $this->jwt,
            __DIR__ . '/data/ApiToken/deleteRequest.json',
            [
                'created'  => '2010-10-10 10:10:10',
                'expireAt' => '2022-11-03 05:43:31.000Z',
                'id'       => '5e32ae5cb04e0b3566176113',
            ],
            [':id' => $this->createApiToken('1')->getId()],
        );
    }

    /**
     * @throws Exception
     */
    public function testGetApiTokensMasksSystemToken(): void
    {
        $this->createSystemToken();

        $this->assertResponseLogged(
            $this->jwt,
            __DIR__ . '/data/ApiToken/getAllSystemRequest.json',
            [
                'created' => '2010-10-10 10:10:10',
                'id'      => '5e32a9b8a1b2a70fef6fa273',
            ],
        );
    }

    /**
     * @throws Exception
     */
    public function testDeleteSystemToken(): void
    {
        $apiToken = $this->createSystemToken();

        $this->assertResponseLogged(
            $this->jwt,
            __DIR__ . '/data/ApiToken/deleteSystemRequest.json',
            [],
            [':id' => $apiToken->getId()],
        );

        $this->dm->clear();
        self::assertNotNull($this->dm->getRepository(ApiToken::class)->find($apiToken->getId()));
    }

    /**
     * @throws Exception
     */
    public function testGetApiTokensHidesWorkerTokens(): void
    {
        $this->createApiToken('Visible');
        $this->createWorkerToken();

        $res = $this->sendGet('/api/apiTokens', TRUE);

        self::assertSame(200, $res->status);
        $items = ((array) $res->content)['items'];
        self::assertCount(1, $items);
        self::assertSame('Visible', ((array) $items[0])['key']);
    }

    /**
     * @throws Exception
     */
    public function testDeleteWorkerToken(): void
    {
        $apiToken = $this->createWorkerToken();

        $res = $this->sendDelete(sprintf('/api/apiTokens/%s', $apiToken->getId()));

        self::assertSame(409, $res->status);
        self::assertSame(3_602, ((array) $res->content)['errorCode']);
        $this->dm->clear();
        self::assertNotNull($this->dm->getRepository(ApiToken::class)->find($apiToken->getId()));
    }

    /**
     * @return ApiToken
     * @throws Exception
     */
    private function createWorkerToken(): ApiToken
    {
        $apiToken = (new ApiToken())
            ->setKey('worker-key-1234')
            ->setScopes(ApiTokenManager::SDK_TOKEN_SCOPES)
            ->setSdk('5e32a9b8a1b2a70fef6fa273')
            ->setUser('sdk:5e32a9b8a1b2a70fef6fa273');

        $this->dm->persist($apiToken);
        $this->dm->flush();

        return $apiToken;
    }

    /**
     * @return ApiToken
     * @throws Exception
     */
    private function createSystemToken(): ApiToken
    {
        $apiToken = (new ApiToken())
            ->setKey('system-key-9876')
            ->setScopes(['worker:all'])
            ->setSystem(TRUE)
            ->setUser(ApplicationController::SYSTEM_USER);

        $this->dm->persist($apiToken);
        $this->dm->flush();

        return $apiToken;
    }

    /**
     * @param string $string
     *
     * @return ApiToken
     * @throws Exception
     */
    private function createApiToken(string $string): ApiToken
    {
        $apiToken = (new ApiToken())
            ->setKey($string)
            ->setScopes([$string])
            ->setExpireAt(new DateTime('2022-11-03 05:43:31.000Z'))
            ->setUser(ApplicationController::SYSTEM_USER);

        $this->dm->persist($apiToken);
        $this->dm->flush();

        return $apiToken;
    }

}
