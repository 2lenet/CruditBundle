<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Workflow;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\Proxy;

/**
 * The preview of the status (TraitCrudController::statusPreview()) fills the element with the values typed, never
 * validated nor saved: undone here, so that a flush later in the request (a listener, a handler of the project) saves
 * nothing typed. The element and every element Doctrine manages that the form changed (a line of a collection, the
 * element of a subform) are loaded again from the database (refresh(), their collections too); a new element typed is
 * attached to nothing any more, so it is not inserted. Nothing is scheduled in the UnitOfWork to find them (no
 * computeChangeSets(), which would keep the changes for the flush).
 *
 * @internal
 */
class PreviewChanges
{
    public function __construct(private readonly ?ManagerRegistry $doctrine = null)
    {
    }

    public function discard(object $resource): void
    {
        $manager = $this->doctrine?->getManagerForClass($resource::class);
        if (!$manager instanceof EntityManagerInterface) {
            return;
        }

        $changed = [];
        foreach ($manager->getUnitOfWork()->getIdentityMap() as $entities) {
            foreach ($entities as $entity) {
                if ($this->isChanged($manager, $entity)) {
                    $changed[] = $entity;
                }
            }
        }
        if ($manager->contains($resource) && !\in_array($resource, $changed, true)) {
            $changed[] = $resource;
        }
        foreach ($changed as $entity) {
            $manager->refresh($entity);
        }
    }

    /**
     * Its fields and its associations to one as Doctrine loaded them (getOriginalEntityData()), its collections not
     * dirty. The elements a dirty collection lost are no longer orphans to remove.
     */
    private function isChanged(EntityManagerInterface $manager, object $entity): bool
    {
        $unitOfWork = $manager->getUnitOfWork();
        // isUninitializedObject(): Doctrine ORM 2.16 and later (the bundle accepts 2.6)
        $uninitialized = method_exists($unitOfWork, 'isUninitializedObject') // @phpstan-ignore function.alreadyNarrowedType
            ? $unitOfWork->isUninitializedObject($entity)
            : $entity instanceof Proxy && !$entity->__isInitialized();
        if ($uninitialized) {
            // Never loaded: the form has not changed it (reading it would load it)
            return false;
        }

        $metadata = $manager->getClassMetadata($entity::class);
        $original = $unitOfWork->getOriginalEntityData($entity);
        $changed = false;
        foreach ($metadata->getFieldNames() as $field) {
            if (($original[$field] ?? null) !== $metadata->getFieldValue($entity, $field)) {
                $changed = true;
            }
        }
        foreach ($metadata->getAssociationNames() as $association) {
            $value = $metadata->getFieldValue($entity, $association);
            if (!$metadata->isCollectionValuedAssociation($association)) {
                $changed = $changed || ($original[$association] ?? null) !== $value;
            } elseif ($value instanceof PersistentCollection) {
                if ($value->isDirty()) {
                    foreach ($value->getDeleteDiff() as $removed) {
                        $unitOfWork->cancelOrphanRemoval($removed);
                    }
                    $changed = true;
                }
            } elseif ($value !== null) {
                // A collection put in its place
                $changed = true;
            }
        }

        return $changed;
    }
}
