<?php declare(strict_types=1);

namespace Hanaboso\PipesFramework\User\Listener;

use Doctrine\ODM\MongoDB\Event\LifecycleEventArgs;
use Hanaboso\UserBundle\Document\Token;
use ReflectionProperty;

/**
 * Class TokenHashListener
 *
 * Gives every new account token (activation, invite, password reset) a random hash. The user bundle generates it from
 * the current time, so it could be guessed. Remove when the user bundle generates random hashes itself.
 *
 * @package Hanaboso\PipesFramework\User\Listener
 */
final class TokenHashListener
{

    /**
     * @param LifecycleEventArgs $args
     *
     * @return void
     */
    public function prePersist(LifecycleEventArgs $args): void
    {
        $token = $args->getDocument();

        if ($token instanceof Token) {
            (new ReflectionProperty(Token::class, 'hash'))->setValue($token, self::generate());
        }
    }

    /**
     * @return string
     */
    public static function generate(): string
    {
        return bin2hex(random_bytes(32));
    }

}
