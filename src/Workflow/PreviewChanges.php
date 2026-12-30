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
 * nothing typed. The element and every element Doctrine manages that the preview changed (a line of a collection, the
 * element of a subform) are loaded again from the database (refresh(), their collections too); a new element typed is
 * attached to nothing any more, so it is not inserted. An element changed before the preview in the same request (the
 * last activity of the user…) keeps its change: it is not loaded again. Nothing is scheduled in the UnitOfWork to find
 * them (no computeChangeSets(), which would keep the changes for the flush).
 *
 * @internal
 */
class PreviewChanges
{
    public function __construct(private readonly ?ManagerRegistry $doctrine = null)
    {
    }

    /**
     * @template T
     *
     * @param callable(): T $preview
     *
     * @return T
     */
    public function run(object $resource, callable $preview): mixed
    {
        $manager = $this->doctrine?->getManagerForClass($resource::class);
        if (!$manager instanceof EntityManagerInterface) {
            return $preview();
        }

        $before = $this->changed($manager);
        try {
            return $preview();
        } finally {
            $this->discard($manager, $resource, $before);
        }
    }

    /**
     * @param \SplObjectStorage<object, null> $before
     */
    private function discard(EntityManagerInterface $manager, object $resource, \SplObjectStorage $before): void
    {
        $changed = $this->changed($manager);
        if ($manager->contains($resource)) {
            $changed->attach($resource);
        }
        foreach ($changed as $entity) {
            if ($before->contains($entity) && $entity !== $resource) {
                continue;
            }
            $this->keepOrphans($manager, $entity);
            // Deleted meanwhile: refresh() finds no row and changes nothing, without error; a flush updates no row
            $manager->refresh($entity);
        }
    }

    /**
     * @return \SplObjectStorage<object, null> the elements Doctrine manages that are changed
     */
    private function changed(EntityManagerInterface $manager): \SplObjectStorage
    {
        /** @var \SplObjectStorage<object, null> $changed */
        $changed = new \SplObjectStorage();
        foreach ($manager->getUnitOfWork()->getIdentityMap() as $entities) {
            foreach ($entities as $entity) {
                if ($this->isChanged($manager, $entity)) {
                    $changed->attach($entity);
                }
            }
        }

        return $changed;
    }

    /**
     * The elements its dirty collections lost are no longer orphans to remove.
     */
    private function keepOrphans(EntityManagerInterface $manager, object $entity): void
    {
        $metadata = $manager->getClassMetadata($entity::class);
        foreach ($metadata->getAssociationNames() as $association) {
            $value = $metadata->getFieldValue($entity, $association);
            if ($value instanceof PersistentCollection && $value->isDirty()) {
                foreach ($value->getDeleteDiff() as $removed) {
                    $manager->getUnitOfWork()->cancelOrphanRemoval($removed);
                }
            }
        }
    }

    /**
     * Its fields and its associations to one as Doctrine loaded them (getOriginalEntityData()), its collections not
     * dirty.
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
                $changed = $changed || $value->isDirty();
            } elseif ($value !== null) {
                // A collection put in its place
                $changed = true;
            }
        }

        return $changed;
    }
}
