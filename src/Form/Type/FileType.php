<?php

namespace Lle\CruditBundle\Form\Type;

use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Vich\UploaderBundle\Form\Type\VichFileType;
use Vich\UploaderBundle\Handler\UploadHandler;
use Vich\UploaderBundle\Mapping\PropertyMappingFactory;
use Vich\UploaderBundle\Storage\StorageInterface;

class FileType extends VichFileType
{
    protected UrlGeneratorInterface $urlGenerator;
    protected RequestStack $requestStack;

    public function __construct(
        UrlGeneratorInterface $urlGenerator,
        StorageInterface $storage,
        UploadHandler $handler,
        PropertyMappingFactory $factory,
        RequestStack $requestStack,
        ?PropertyAccessorInterface $propertyAccessor = null,
    ) {
        parent::__construct($storage, $handler, $factory, $propertyAccessor);

        $this->urlGenerator = $urlGenerator;
        $this->requestStack = $requestStack;
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        parent::buildView($view, $form, $options);

        $request = $this->requestStack->getMainRequest();
        if ($form->getParent()?->getData() && $request && $request->attributes->has('id')) {
            if ($options['download_route']) {
                $url = $this->urlGenerator->generate(
                    $options['download_route'],
                    ['id' => $request->attributes->get("id")]
                );
                $view->vars['download_uri'] = $url;
            }

            /** @var string $filePath */
            $filePath = $this->resolveUriOption(true, $form->getParent()->getData(), $form);

            if ($options['image_route']) {
                $url = $this->urlGenerator->generate(
                    $options['image_route'],
                    ['id' => $request->attributes->get('id')]
                );
                $view->vars['image_uri'] = $url;
            } else {
                $view->vars['image_uri'] = $filePath;
            }

            if ($filePath) {
                $filename = substr((string)$filePath, strrpos((string)$filePath, '/') + 1);

                /** @var int $pos */
                $pos = strrpos($filename, '-');

                $filename = substr($filename, 0, $pos) . '.' . substr(
                    $filename,
                    strrpos($filename, '.') + 1,
                );
                $view->vars['filename'] = $filename;
            }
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
}
