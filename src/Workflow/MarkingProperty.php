<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Workflow;

use Symfony\Component\Workflow\MarkingStore\MethodMarkingStore;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * The property of the element where a workflow keeps its marking: the column of a state_machine (MethodMarkingStore
 * with one state). Null for another marking store, or for a workflow whose marking is several places. Symfony does
 * not expose it: read by reflection.
 */
final class MarkingProperty
{
    public static function of(WorkflowInterface $workflow): ?string
    {
        $store = $workflow->getMarkingStore();
        if (!$store instanceof MethodMarkingStore) {
            return null;
        }
        if ((new \ReflectionProperty(MethodMarkingStore::class, 'singleState'))->getValue($store) !== true) {
            return null;
        }

        /** @var string */
        return (new \ReflectionProperty(MethodMarkingStore::class, 'property'))->getValue($store);
    }
}
