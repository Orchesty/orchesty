<?php declare(strict_types=1);

namespace Hanaboso\PipesFramework\HbPFConfiguratorBundle\Command;

use Exception;
use Hanaboso\PipesFramework\Configurator\Document\ApiToken;
use Hanaboso\PipesFramework\Configurator\Enum\ApiTokenScopesEnum;
use Hanaboso\PipesFramework\Configurator\Model\ApiTokenManager;
use Hanaboso\PipesFramework\HbPFApiGatewayBundle\Controller\ApplicationController;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Class CreateApiTokenCommand
 *
 * @package Hanaboso\PipesFramework\HbPFConfiguratorBundle\Command
 */
final class CreateApiTokenCommand extends Command
{

    private const string USER      = 'user';
    private const string EXPIRE_AT = 'expireAt';
    private const string SCOPES    = 'scopes';
    private const string SYSTEM    = 'system';

    /**
     * CreateApiTokenCommand constructor.
     *
     * @param ApiTokenManager $manager
     * @param string|null     $orchestyApiKey
     */
    public function __construct(
        private readonly ApiTokenManager $manager,
        private readonly ?string $orchestyApiKey = NULL,
    )
    {
        parent::__construct();
    }

    /**
     *
     */
    protected function configure(): void
    {
        $this
            ->setName('api-token:create')
            ->addOption(self::EXPIRE_AT, 'ea', InputOption::VALUE_OPTIONAL, 'Expiration date')
            ->addOption(self::USER, 'u', InputOption::VALUE_OPTIONAL, 'User')
            ->addOption(self::SCOPES, 's', InputOption::VALUE_OPTIONAL, 'Scopes')
            ->addOption(ApiToken::KEY, 'k', InputOption::VALUE_OPTIONAL, 'Token')
            ->addOption(
                self::SYSTEM,
                NULL,
                InputOption::VALUE_NONE,
                'Mark the token as the worker key (implied when the key equals ORCHESTY_API_KEY)',
            )
            ->setDescription('Create new ApiToken');
    }

    /**
     * @param InputInterface  $input
     * @param OutputInterface $output
     *
     * @return int
     * @throws Exception
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $user     = $input->getOption(self::USER) ?? ApplicationController::SYSTEM_USER;
        $expireAt = $input->getOption(self::EXPIRE_AT);
        $scopes   = $input->getOption(self::SCOPES) ?? ApiTokenScopesEnum::cases();
        $token    = $input->getOption(ApiToken::KEY);

        $data = [ApiToken::SCOPES => $scopes];
        if ($expireAt) {
            $data[ApiToken::EXPIRE_AT] = $expireAt;
        }

        if ($token) {
            $data[ApiToken::KEY] = $token;
        }

        $result = $this->manager->create($data, $user);
        if ($input->getOption(self::SYSTEM) || ($token && $token === $this->orchestyApiKey)) {
            $this->manager->ensureSystemToken($result[ApiTokenManager::CREATED_TOKEN]->getKey());
        }
        if ($result[ApiTokenManager::CREATED_TOKEN_IS_NEW]) {
            $msg = 'New api token generated: %s';
        } else {
            $msg = 'Api token already exists: %s';
        }
        $output->writeln(sprintf($msg, $result[ApiTokenManager::CREATED_TOKEN]->getKey()));

        return 0;
    }

}
