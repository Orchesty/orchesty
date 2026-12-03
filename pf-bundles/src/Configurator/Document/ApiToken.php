<?php declare(strict_types=1);

namespace Hanaboso\PipesFramework\Configurator\Document;

use DateTime;
use Doctrine\ODM\MongoDB\Mapping\Annotations as ODM;
use Hanaboso\CommonsBundle\Database\Traits\Document\CreatedTrait;
use Hanaboso\CommonsBundle\Database\Traits\Document\IdTrait;
use Hanaboso\Utils\Date\DateTimeUtils;
use Hanaboso\Utils\Exception\DateTimeException;

/**
 * Class ApiToken
 *
 * @package Hanaboso\PipesFramework\Configurator\Document
 */
#[ODM\Document(repositoryClass: 'Hanaboso\PipesFramework\Configurator\Repository\ApiTokenRepository')]
#[ODM\UniqueIndex(keys: ['key' => 'desc'], name: 'UniqueKeyIndex')]
#[ODM\Index(keys: ['expireAt' => 'asc'], name: 'expireIndex', expireAfterSeconds: 0)]
class ApiToken
{

    use CreatedTrait;
    use IdTrait;

    public const string ID        = 'id';
    public const string CREATED   = 'created';
    public const string USER      = 'user';
    public const string KEY       = 'key';
    public const string EXPIRE_AT = 'expireAt';
    public const string SCOPES    = 'scopes';
    public const string SYSTEM    = 'system';
    public const string SDK       = 'sdk';

    // Not in ApiTokenScopesEnum, so the API and the CLI can't put it on a key
    public const string PULSE_INTERNAL_SCOPE = 'pulse:internal';

    /**
     * @var string
     */
    #[ODM\Field(type: 'string')]
    private string $user;

    /**
     * @var string
     */
    #[ODM\Field(type: 'string')]
    private string $key;

    /**
     * @var DateTime|null
     */
    #[ODM\Field(type: 'date')]
    private ?DateTime $expireAt = NULL;

    /**
     * @var string[]
     */
    #[ODM\Field(type: 'collection')]
    private array $scopes;

    /**
     * The instance's worker key (ORCHESTY_API_KEY): workers and bridges authenticate with it, so it can't be deleted
     *
     * @var bool
     */
    #[ODM\Field(type: 'bool')]
    private bool $system = FALSE;

    /**
     * ID of the worker (SDK) the key belongs to: a worker key is shown in the worker's env, not in the token list
     *
     * @var string|null
     */
    #[ODM\Field(type: 'string')]
    private ?string $sdk = NULL;

    /**
     * ApiToken constructor.
     *
     * @throws DateTimeException
     */
    public function __construct()
    {
        $this->created = DateTimeUtils::getUtcDateTime();
    }

    /**
     * @return string
     */
    public function getUser(): string
    {
        return $this->user;
    }

    /**
     * @param string $user
     *
     * @return ApiToken
     */
    public function setUser(string $user): self
    {
        $this->user = $user;

        return $this;
    }

    /**
     * @return string
     */
    public function getKey(): string
    {
        return $this->key;
    }

    /**
     * @param string $key
     *
     * @return ApiToken
     */
    public function setKey(string $key): self
    {
        $this->key = $key;

        return $this;
    }

    /**
     * @return DateTime|null
     */
    public function getExpireAt(): ?DateTime
    {
        return $this->expireAt;
    }

    /**
     * @param DateTime|null $expireAt
     *
     * @return ApiToken
     */
    public function setExpireAt(?DateTime $expireAt): self
    {
        $this->expireAt = $expireAt;

        return $this;
    }

    /**
     * @return mixed[]
     */
    public function getScopes(): array
    {
        return $this->scopes;
    }

    /**
     * @param mixed[] $scopes
     *
     * @return ApiToken
     */
    public function setScopes(array $scopes): self
    {
        $this->scopes = $scopes;

        return $this;
    }

    /**
     * @return bool
     */
    public function isSystem(): bool
    {
        return $this->system;
    }

    /**
     * @param bool $system
     *
     * @return ApiToken
     */
    public function setSystem(bool $system): self
    {
        $this->system = $system;

        return $this;
    }

    /**
     * @return string|null
     */
    public function getSdk(): ?string
    {
        return $this->sdk;
    }

    /**
     * @param string|null $sdk
     *
     * @return ApiToken
     */
    public function setSdk(?string $sdk): self
    {
        $this->sdk = $sdk;

        return $this;
    }

    /**
     * @return mixed[]
     */
    public function toArray(): array
    {
        return [
            self::CREATED   => $this->created->format(DateTimeUtils::DATE_TIME_UTC),
            self::EXPIRE_AT => $this->expireAt ? $this->expireAt->format(DateTimeUtils::DATE_TIME_UTC) : NULL,
            self::ID        => $this->id,
            self::KEY       => $this->key,
            self::SCOPES    => implode(',', $this->scopes),
            self::SYSTEM    => $this->system,
            self::USER      => $this->user,
        ];
    }

    /**
     * @param string $key
     *
     * @return string
     */
    public static function maskKey(string $key): string
    {
        return sprintf('****%s', substr($key, -4));
    }

}
