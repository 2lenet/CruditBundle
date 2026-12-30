<?php

namespace Lle\CruditBundle\Form\Type;

use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Vich\UploaderBundle\Form\Type\VichFileType;
use Vich\UploaderBundle\Handler\UploadHandler;
use Vich\UploaderBundle\Mapping\PropertyMappingFactory;
use Vich\UploaderBundle\Storage\StorageInterface;

/**
 * The file of VichUploaderBundle with the routes of the application: download_route (the link Download) and image_route
 * (the preview, for private files), generated with the id of the entity that holds the file (the entity of the page, or
 * its own for a line of a collection or a sub-form): its Doctrine identifier, whatever its name (id, uuid, code…), else
 * its property id for an object that Doctrine does not manage. Without id (a line not saved yet, a composite
 * identifier), no link from these routes, never the uri of the storage instead. Without image_route, the preview is the
 * uri of the storage. The variable filename is the stored name without the unique part added by the namer
 * ("plan-6b05….pdf" → "plan.pdf"), as in 1.x.
 */
class FileType extends VichFileType
{
    protected UrlGeneratorInterface $urlGenerator;

    protected ManagerRegistry $doctrine;

    public function __construct(
        UrlGeneratorInterface $urlGenerator,
        StorageInterface $storage,
        UploadHandler $handler,
        PropertyMappingFactory $factory,
        ManagerRegistry $doctrine,
        ?PropertyAccessorInterface $propertyAccessor = null,
    ) {
        parent::__construct($storage, $handler, $factory, $propertyAccessor);

        $this->urlGenerator = $urlGenerator;
        $this->doctrine = $doctrine;
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        parent::buildView($view, $form, $options);

        $object = $form->getParent()?->getData();
        if (!\is_object($object)) {
            return;
        }

        $id = $this->routeId($object);
        if (null !== $id && '' !== $id) {
            if ($options['download_route']) {
                $view->vars['download_uri'] = $this->urlGenerator->generate($options['download_route'], ['id' => $id]);
            }
            if ($options['image_route']) {
                $view->vars['image_uri'] = $this->urlGenerator->generate($options['image_route'], ['id' => $id]);
            }
        } elseif ($options['download_route']) {
            // Not the uri of the storage set by Vich: on a private mapping, it does not serve the file
            $view->vars['download_uri'] = null;
        }
        if (!$options['image_route']) {
            $view->vars['image_uri'] = $this->resolveUriOption(true, $object, $form);
        }

        // From the mapping, not from the uri of the storage (a signed url ends with a query string)
        $stored = $this->factory->fromField($object, $this->getFieldName($form))?->getFileName($object);
        if (\is_string($stored) && '' !== $stored) {
            $view->vars['filename'] = $this->cleanName($stored);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefault('required', false);
        $resolver->setDefault('allow_delete', false);
        $resolver->setDefault('download_route', null);
        $resolver->setDefault('image_route', null);
    }

    public function getName(): string
    {
        return 'crudit_file';
    }

    public function getBlockPrefix(): string
    {
        return 'crudit_file';
    }

    /**
     * The id given to the routes: the Doctrine identifier of the entity (one field, whatever its name), null for a
     * composite identifier or an object that is not a string (an association as identifier, without __toString());
     * for an object that Doctrine does not manage, its property id if it has one.
     */
    protected function routeId(object $object): mixed
    {
        $manager = $this->doctrine->getManagerForClass($object::class);
        if (null !== $manager) {
            $identifier = $manager->getClassMetadata($object::class)->getIdentifierValues($object);
            $id = 1 === \count($identifier) ? reset($identifier) : null;

            // An association as identifier gives an entity: a route parameter only if it is a string
            return \is_scalar($id) || $id instanceof \Stringable ? $id : null;
        }

        return $this->propertyAccessor->isReadable($object, 'id') ? $this->propertyAccessor->getValue($object, 'id') : null;
    }

    /**
     * The stored name without what follows its last "-" (the unique part of the namer), with its extension, as in 1.x.
     * A stored name with a "-" but without unique part (OrignameNamer: "rapport-final.pdf") loses its end too
     * ("rapport.pdf"): read only when the mapping does not keep the original name.
     */
    protected function cleanName(string $stored): string
    {
        $filename = basename($stored);
        $dash = strrpos($filename, '-');
        $dot = strrpos($filename, '.');
        if (false === $dash || 0 === $dash) {
            return $filename;
        }

        return substr($filename, 0, $dash) . (false === $dot || $dot < $dash ? '' : '.' . substr($filename, $dot + 1));
    }
}
