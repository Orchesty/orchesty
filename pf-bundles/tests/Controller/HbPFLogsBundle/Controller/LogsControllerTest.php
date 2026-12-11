<?php declare(strict_types=1);

namespace PipesFrameworkTests\Controller\HbPFLogsBundle\Controller;

use Exception;
use Hanaboso\PipesFramework\HbPFLogsBundle\Controller\LogsController;
use Hanaboso\PipesFramework\HbPFLogsBundle\Handler\LogsHandler;
use Hanaboso\Utils\String\Json;
use PHPUnit\Framework\Attributes\CoversClass;
use PipesFrameworkTests\ControllerTestCaseAbstract;

/**
 * Class LogsControllerTest
 *
 * @package PipesFrameworkTests\Controller\HbPFLogsBundle\Controller
 */
#[CoversClass(LogsController::class)]
#[CoversClass(LogsHandler::class)]
final class LogsControllerTest extends ControllerTestCaseAbstract
{

    /**
     * @throws Exception
     */
    public function testGetDataForTableAction(): void
    {
        $this->assertResponseLogged($this->jwt,__DIR__ . '/data/getDataForTableRequest.json');
    }

    /**
     * @throws Exception
     */
    public function testGetLogsActionAcceptsUiFilter(): void
    {
        $filter = [
            'filter' => [
                [['column' => 'severity', 'operator' => 'EQ', 'value' => ['error']]],
                [['column' => 'nodeId', 'operator' => 'EQ', 'value' => ['a', 'b']]],
                [['column' => 'created', 'operator' => 'GTE', 'value' => ['2026-11-22T00:00:00Z']]],
            ],
            'paging' => ['itemsPerPage' => 10, 'page' => 1],
            'search' => 'order',
            'sorter' => [['column' => 'created', 'direction' => 'DESC']],
        ];

        $res = $this->sendGet(sprintf('/logs?filter=%s', rawurlencode(Json::encode($filter))), TRUE);

        self::assertSame(200, $res->status);
    }

    /**
     * @throws Exception
     */
    public function testGetLogsActionRejectsMongoOperators(): void
    {
        $this->client->disableReboot();
        $filters = [
            ['filter' => [[['column' => 'message', 'operator' => 'EQ', 'value' => [['$regex' => 'sk-']]]]]],
            ['filter' => [[['column' => 'message', 'operator' => 'EQ', 'value' => ['$ne' => NULL]]]]],
            ['filter' => [[['column' => 'message', 'operator' => 'EQ', 'value' => ['$regex' => 'a', '$options' => 'i']]]]],
            ['filter' => [[['column' => ['$ne' => 1], 'operator' => 'EQ', 'value' => ['x']]]]],
            ['filter' => 'message'],
            ['search' => ['$regex' => 'password']],
        ];

        foreach ($filters as $filter) {
            foreach (['/logs', '/logs-old'] as $url) {
                $res = $this->sendGet(sprintf('%s?filter=%s', $url, rawurlencode(Json::encode($filter))), TRUE);

                self::assertSame(400, $res->status, sprintf('%s %s', $url, Json::encode($filter)));
            }
        }
    }

}
