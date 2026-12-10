<?php

declare(strict_types=1);

namespace App\Doctrine;

use Doctrine\DBAL\Types\JsonType;

/**
 * The type "array" that DBAL 4 removed, in JSON: the LogEntry of Gedmo Loggable maps its data with it (HistoryBrick,
 * lot 3.3.d). The dates Gedmo puts in it are read back as arrays: HistoryFactory turns them into dates again.
 */
class ArrayType extends JsonType
{
}
