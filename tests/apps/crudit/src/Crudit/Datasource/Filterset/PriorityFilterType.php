<?php

declare(strict_types=1);

namespace App\Crudit\Datasource\Filterset;

use Lle\CruditBundle\Filter\FilterType\ChoiceFilterType;

/**
 * A choice filter with a template of the project (it extends the one of the bundle): drawn by _base_filter.html.twig, not
 * by the Filter:Field of the bar, its condition "is empty" must still disable and give back its list with search.
 */
class PriorityFilterType extends ChoiceFilterType
{
    public function getTemplate(): string
    {
        return 'filter/priority_filter.html.twig';
    }
}
