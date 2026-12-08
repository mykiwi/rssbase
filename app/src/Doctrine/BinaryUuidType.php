<?php

declare(strict_types=1);

namespace App\Doctrine;

use Doctrine\DBAL\ParameterType;
use Symfony\Bridge\Doctrine\Types\AbstractUidType;
use Symfony\Component\Uid\Uuid;

/**
 * The type "uuid" of Symfony (its UuidType, which is final), bound as binary. On SQLite, Symfony stores a UUID as 16
 * bytes in a BLOB column, but binds the value as text, which SQLite never finds equal to a BLOB: the ORM did not find
 * an article by its id. RssBase runs on SQLite only, so the binding does not depend on the platform.
 *
 * Remove it once Symfony binds its binary UIDs as binary.
 *
 * @see https://github.com/symfony/symfony/issues/59937
 * @see https://github.com/symfony/symfony/issues/40580
 */
final class BinaryUuidType extends AbstractUidType
{
    #[\Override]
    protected function getUidClass(): string
    {
        return Uuid::class;
    }

    #[\Override]
    public function getBindingType(): ParameterType
    {
        return ParameterType::BINARY;
    }
}
