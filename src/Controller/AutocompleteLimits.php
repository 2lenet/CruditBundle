<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Controller;

/**
 * Caps applied to the parameters of the autocomplete route (see TraitCrudController::autocomplete()).
 */
final class AutocompleteLimits
{
    public const int DEFAULT_LIMIT = 20;
    public const int MAX_LIMIT = 100;
    public const int MAX_OFFSET = 10000;
    public const int MAX_LENGTH = 255;
    public const int MAX_WORDS = 10;
}
