<?php declare(strict_types=1);

namespace PipesFrameworkTests\Integration\Command;

use Exception;
use Hanaboso\PipesFramework\Configurator\Document\ApiToken;
use Hanaboso\PipesFramework\HbPFConfiguratorBundle\Command\CreateApiTokenCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PipesFrameworkTests\DatabaseTestCaseAbstract;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Class CreateApiTokenCommandTest
 *
 * @package PipesFrameworkTests\Integration\Command
 */
#[CoversClass(CreateApiTokenCommand::class)]
final class CreateApiTokenCommandTest extends DatabaseTestCaseAbstract
{

    /**
     * @return void
     * @throws Exception
     */
    public function testExecute(): void
    {
        /** @var KernelInterface $kernel */
        $kernel      = self::$kernel;
        $application = new Application($kernel);
        $command     = $application->get('api-token:create');

        $commandTester = new CommandTester($command);

        $repository = self::getContainer()->get('hbpf.database_manager_locator')->getDm()?->getRepository(
            ApiToken::class,
        );

        $commandTester->execute(
            [
                '--expireAt' => '2010-10-10',
                '--user'  => '1',
                'command' => $command->getName(),
            ],
        );

        /** @var ApiToken $apiToken */
        $apiToken = $repository?->findOneBy(['user' => '1']);
        self::assertStringContainsString(
            sprintf('New api token generated: %s', $apiToken->getKey()),
            $commandTester->getDisplay(),
        );

        $token = '1234-1234-1234-1234';
        $commandTester->execute(
            [
                '--key'  => $token,
                'command' => $command->getName(),
            ],
        );

        /** @var ApiToken $apiToken2 */
        $apiToken2 = $repository?->findOneBy(['key' => $token]);
        self::assertStringContainsString(
            sprintf('New api token generated: %s', $apiToken2->getKey()),
            $commandTester->getDisplay(),
        );

        $commandTester->execute(
            [
                '--key'  => $token,
                'command' => $command->getName(),
            ],
        );

        /** @var ApiToken $apiToken2 */
        $apiToken2 = $repository?->findOneBy(['key' => $token]);
        self::assertStringContainsString(
            sprintf('Api token already exists: %s', $apiToken2->getKey()),
            $commandTester->getDisplay(),
        );
        self::assertFalse($apiToken2->isSystem());
    }

    /**
     * @return void
     * @throws Exception
     */
    public function testExecuteSystem(): void
    {
        /** @var KernelInterface $kernel */
        $kernel        = self::$kernel;
        $command       = new Application($kernel)->get('api-token:create');
        $commandTester = new CommandTester($command);

        $commandTester->execute(['--key' => 'first-key', '--system' => TRUE, 'command' => $command->getName()]);
        $commandTester->execute(['--key' => 'second-key', '--system' => TRUE, 'command' => $command->getName()]);

        $this->dm->clear();
        $repository = $this->dm->getRepository(ApiToken::class);

        /** @var ApiToken $first */
        $first = $repository->findOneBy([ApiToken::KEY => 'first-key']);
        /** @var ApiToken $second */
        $second = $repository->findOneBy([ApiToken::KEY => 'second-key']);

        self::assertFalse($first->isSystem());
        self::assertTrue($second->isSystem());
        self::assertSame('second-key', $repository->findSystemToken()?->getKey());
    }

}
