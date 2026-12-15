<?php

declare(strict_types=1);

namespace FinityLabs\FinProtector\Tests\Fixtures\Resolvers;

use FinityLabs\FinProtector\Contracts\BuildsPermissionKeys;
use FinityLabs\FinProtector\Data\Entity;
use FinityLabs\FinProtector\Registry\KeyBuilder;

/**
 * A host's key builder that names one ability itself and passes the rest
 * on to the package's own. It records every ability it is asked for.
 */
final class WrappingKeys implements BuildsPermissionKeys
{
    /** @var list<string> */
    public static array $asked = [];

    public function __construct(
        private readonly KeyBuilder $default,
    ) {}

    public function key(Entity $entity, string $ability): string
    {
        self::$asked[] = $ability;

        return $ability === 'deleteAny' ? 'purge:'.$ability : $this->default->key($entity, $ability);
    }
}
