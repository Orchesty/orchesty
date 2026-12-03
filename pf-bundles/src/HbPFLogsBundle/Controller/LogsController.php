<?php declare(strict_types=1);

namespace Hanaboso\PipesFramework\HbPFLogsBundle\Controller;

use Exception;
use Hanaboso\MongoDataGrid\GridRequestDto;
use Hanaboso\PipesFramework\HbPFLogsBundle\Handler\LogsHandler;
use Hanaboso\Utils\String\Json;
use Hanaboso\Utils\Traits\ControllerTrait;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

/**
 * Class LogsController
 *
 * @package Hanaboso\PipesFramework\HbPFLogsBundle\Controller
 */
final class LogsController
{

    use ControllerTrait;

    /**
     * LogsController constructor.
     *
     * @param LogsHandler $handler
     */
    public function __construct(private readonly LogsHandler $handler)
    {
    }

    /**
     * @param Request $request
     *
     * @return Response
     */
    #[Route('/logs-old', methods: ['GET', 'OPTIONS'])]
    public function getDataForTableAction(Request $request): Response
    {
        $filter     = self::decodeFilter($request);
        $newFilter  = [];
        $timeMargin = 0;

        foreach ($filter['filter'] ?? [] as $and) {
            $newAnd = [];
            foreach ($and as $field) {
                if ($field['column'] !== 'time_margin') {
                    $newAnd[] = $field;
                } else {
                    $timeMargin = $field['value'];
                }
            }
            $newFilter[] = $newAnd;
        }
        $filter['filter'] = $newFilter;

        $dto = new GridRequestDto($filter);

        return new JsonResponse($this->handler->getData($dto, $timeMargin));
    }

    /**
     * @param Request $request
     *
     * @return Response
     * @throws Exception
     */
    #[Route('/logs', methods: [Request::METHOD_GET])]
    public function getLogsAction(Request $request): Response
    {
        return $this->getResponse(
            $this->handler->getLogs(
                new GridRequestDto(self::decodeFilter($request)),
            ),
        );
    }

    /**
     * Decodes the grid filter and rejects anything but plain values, so a filter can't smuggle MongoDB operators
     * like `$regex` or `$ne` into the query
     *
     * @param Request $request
     *
     * @return mixed[]
     */
    private static function decodeFilter(Request $request): array
    {
        try {
            $filter = Json::decode($request->query->get('filter', '{}'));
        } catch (Throwable) {
            throw new BadRequestHttpException('Filter is not valid JSON.');
        }

        if (isset($filter['filter']) && !is_array($filter['filter'])) {
            throw new BadRequestHttpException('Filter must be a list of condition groups.');
        }

        if (isset($filter['search']) && !is_scalar($filter['search'])) {
            throw new BadRequestHttpException('Filter search must be a string.');
        }

        foreach ($filter['filter'] ?? [] as $and) {
            if (!is_array($and)) {
                throw new BadRequestHttpException('Filter must be a list of condition groups.');
            }

            foreach ($and as $condition) {
                self::assertCondition($condition);
            }
        }

        return $filter;
    }

    /**
     * @param mixed $condition
     *
     * @return void
     */
    private static function assertCondition(mixed $condition): void
    {
        if (!is_array($condition)) {
            throw new BadRequestHttpException('Filter condition must be an object.');
        }

        foreach (['column', 'operator'] as $key) {
            if (isset($condition[$key]) && !is_string($condition[$key])) {
                throw new BadRequestHttpException(sprintf('Filter %s must be a string.', $key));
            }
        }

        $value = $condition['value'] ?? NULL;
        if ($value === NULL || is_scalar($value)) {
            return;
        }

        if (!is_array($value) || !array_is_list($value)) {
            throw new BadRequestHttpException('Filter value must be a value or a list of values.');
        }

        foreach ($value as $item) {
            if ($item !== NULL && !is_scalar($item)) {
                throw new BadRequestHttpException('Filter value must be a value or a list of values.');
            }
        }
    }

}
