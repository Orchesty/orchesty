<?php declare(strict_types=1);

namespace PipesFrameworkTests\Integration\User\Listener;

use Exception;
use Hanaboso\PipesFramework\User\Listener\TokenHashListener;
use Hanaboso\UserBundle\Document\TmpUser;
use Hanaboso\UserBundle\Model\Token\TokenManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PipesFrameworkTests\DatabaseTestCaseAbstract;

/**
 * Class TokenHashListenerTest
 *
 * @package PipesFrameworkTests\Integration\User\Listener
 */
#[CoversClass(TokenHashListener::class)]
final class TokenHashListenerTest extends DatabaseTestCaseAbstract
{

    /**
     * @throws Exception
     */
    public function testTokensGetRandomHashes(): void
    {
        /** @var TokenManager $tokenManager */
        $tokenManager = self::getContainer()->get('hbpf.user.manager.token');
        $hashes       = [];

        for ($i = 0; $i < 3; $i++) {
            $user = new TmpUser();
            $user->setEmail(sprintf('user%d@example.com', $i));
            $this->pfd($user);

            $hash = $tokenManager->create($user)->getHash();

            self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $hash);
            // The stored token is found by the new hash
            self::assertSame($hash, $tokenManager->validate($hash)->getHash());
            $hashes[] = $hash;
        }

        self::assertCount(3, array_unique($hashes));
    }

}
