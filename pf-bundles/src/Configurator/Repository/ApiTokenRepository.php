<?php declare(strict_types=1);

namespace Hanaboso\PipesFramework\Configurator\Repository;

use Doctrine\ODM\MongoDB\Repository\DocumentRepository;
use Hanaboso\PipesFramework\Configurator\Document\ApiToken;
use Hanaboso\PipesFramework\Configurator\Enum\ApiTokenScopesEnum;
use Hanaboso\PipesFramework\HbPFApiGatewayBundle\Controller\ApplicationController;

/**
 * Class ApiTokenRepository
 *
 * @package Hanaboso\PipesFramework\Configurator\Repository
 *
 * @phpstan-extends DocumentRepository<ApiToken>
 */
final class ApiTokenRepository extends DocumentRepository
{

    /**
     * The instance's worker key. Before the migration marks it, it's the oldest system user key with worker:all.
     *
     * @return ApiToken|null
     */
    public function findSystemToken(): ?ApiToken
    {
        return $this->findOneBy([ApiToken::SYSTEM => TRUE]) ?? $this->findOneBy(
            [
                ApiToken::EXPIRE_AT => NULL,
                ApiToken::SCOPES    => ApiTokenScopesEnum::WORKER_ALL->value,
                ApiToken::USER      => ApplicationController::SYSTEM_USER,
            ],
            [ApiToken::CREATED => 'ASC'],
        );
    }

}
