<?php

declare(strict_types=1);

namespace App\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\JsonType;

/**
 * The type "array" that DBAL 4 removed: the LogEntry of Gedmo Loggable maps its data with it (HistoryBrick, lot 3.3.d).
 * Written in JSON; read in JSON, or with unserialize() for the entries written by DBAL 3 (its type "array"), else the
 * history before DBAL 4 could not be read. The dates Gedmo puts in the JSON are read back as arrays: HistoryFactory
 * turns them into dates again; the old entries give \DateTime.
 */
class ArrayType extends JsonType
{
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): mixed
    {
        // null written by DBAL 3 (a deletion has no data)
        if ('N;' === $value) {
            return null;
        }
        if (is_string($value) && preg_match('/^a:\d+:\{/', $value)) {
            $data = @unserialize($value, ['allowed_classes' => [\DateTime::class, \DateTimeImmutable::class]]);
            if (is_array($data)) {
                return $data;
            }
        }

        return parent::convertToPHPValue($value, $platform);
    }
}
