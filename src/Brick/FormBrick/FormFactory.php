<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Brick\FormBrick;

use Lle\CruditBundle\Brick\AbstractBasicBrickFactory;
use Lle\CruditBundle\Brick\BrickResponse\FlashBrickResponse;
use Lle\CruditBundle\Brick\BrickResponse\RedirectBrickResponse;
use Lle\CruditBundle\Brick\BrickResponseCollector;
use Lle\CruditBundle\Contracts\BrickConfigInterface;
use Lle\CruditBundle\Dto\Action\EditAction;
use Lle\CruditBundle\Dto\BrickView;
use Lle\CruditBundle\Exception\CruditException;
use Lle\CruditBundle\Resolver\ResourceResolver;
use Lle\CruditBundle\Security\RoleGrantedTrait;
use Lle\CruditBundle\Service\NavigationStack;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

class FormFactory extends AbstractBasicBrickFactory
{
    use RoleGrantedTrait;

    /**
     * @param AuthorizationCheckerInterface|null $authorizationChecker without it (FormFactory created by hand),
     *                                                                 the form role is not checked, as before 1.23;
     *                                                                 deprecated, required in 2.0
     */
    public function __construct(
        ResourceResolver $resourceResolver,
        RequestStack $requestStack,
        protected FormFactoryInterface $formFactory,
        protected BrickResponseCollector $brickResponseCollector,
        protected UrlGeneratorInterface $urlGenerator,
        protected PropertyAccessorInterface $propertyAccessor,
        protected NavigationStack $navigationStack,
        ?AuthorizationCheckerInterface $authorizationChecker = null,
    ) {
        if ($authorizationChecker === null) {
            trigger_deprecation(
                '2lenet/crudit-bundle',
                '1.23',
                'Creating "%s" without an authorization checker is deprecated: no brick role is checked.'
                . ' The argument will be required in 2.0.',
                static::class,
            );
        }
        $this->authorizationChecker = $authorizationChecker;
        parent::__construct($resourceResolver, $requestStack);
    }

    public function support(BrickConfigInterface $brickConfigurator): bool
    {
        return get_class($brickConfigurator) === FormConfig::class;
    }

    public function buildView(BrickConfigInterface $brickConfigurator): BrickView
    {
        /** @var FormConfig $brickConfigurator */
        $resource = $this->getResource($brickConfigurator);

        $form = $this->generateForm($brickConfigurator, $resource);
        // checked with the resource, like the template of the form brick: a voter may only grant it for this resource;
        // a refused form is not handled nor saved (its template does not display it either)
        $locked = null;
        if ($this->isRoleGranted($brickConfigurator->getRole(), $resource)) {
            // A record that cannot be edited (canEdit(), as the button "Edit" and /edit/{id}): its form, on another
            // page (a tab, a page of the project), is shown disabled with the reason, and not saved
            $locked = $this->lockedReason($brickConfigurator, $resource);
            if ($locked === null) {
                $this->bindRequest($form, $brickConfigurator, $resource);
            }
        }
        $formView = $form->createView();
        if ($locked !== null) {
            $this->disable($formView);
        }
        /** @var FormConfig $brickConfigurator */
        $view = new BrickView($brickConfigurator);
        $view
            ->setTemplate($brickConfigurator->getTemplate() ?? '@LleCrudit/brick/form')
            ->setConfig($brickConfigurator->getConfig($this->getRequest()))
            ->setData([
                'title' => $brickConfigurator->getTitle(),
                'titleCss' => $brickConfigurator->getTitleCss(),
                'form' => $formView,
                'resource' => $resource,
                'options' => $brickConfigurator->getOptions(),
                'cancel_path' => $brickConfigurator->getCancelPath(),
                'default_path' => $brickConfigurator->getCrudConfig()->getPath(),
                'back_url' => $this->navigationStack->peek(),
                'css_class_columns_form' => $brickConfigurator->getCrudConfig()->getCssClassColumnsForm(),
                // null: it can be saved; else the reason of the record (domain of the CRUD), '' without one
                'locked' => $locked,
                'translation_domain' => $brickConfigurator->getCrudConfig()->getTranslationDomain(),
            ]);

        return $view;
    }

    /**
     * Why the record of the form cannot be edited (EditAction::lockedReasonOf()), null when it can. Only a form of
     * modification: the record of the route (an id), not a creation nor a form of a sublist (it creates a child).
     */
    private function lockedReason(FormConfig $brickConfig, object $resource): ?string
    {
        if (!$this->getRequest()->attributes->get('id') || $brickConfig->isSublist()) {
            return null;
        }

        return EditAction::lockedReasonOf($resource);
    }

    /** Every field disabled, also those of a form built by the project (getForm()), which takes no option */
    private function disable(FormView $view): void
    {
        $view->vars['disabled'] = true;
        foreach ($view->children as $child) {
            $this->disable($child);
        }
    }

    private function bindRequest(FormInterface $form, FormConfig $brickConfig, object $resource): void
    {
        $form->handleRequest($this->getRequest());
        if ($this->getRequest()->getMethod() === 'POST' && $form->isSubmitted()) {
            if ($form->isValid()) {
                if ($brickConfig->getDataSource()->save($resource)) {
                    $this->brickResponseCollector->add(
                        new FlashBrickResponse(FlashBrickResponse::SUCCESS, $brickConfig->getMessageSuccess())
                    );
                }

                // if the new entity is from a sublist, use parent entity id
                if ($brickConfig->isSublist() && $brickConfig->getAssocProperty()) {
                    $resource = $this->propertyAccessor->getValue($resource, $brickConfig->getAssocProperty());
                }

                $redirectPath = $this->getRedirectPath($brickConfig, $resource);
                $this->brickResponseCollector->add(new RedirectBrickResponse($redirectPath));
            } else {
                $this->addFlash(FlashBrickResponse::ERROR, $brickConfig->getMessageError());
            }
        }
    }

    private function generateForm(FormConfig $brickConfigurator, object $resource): FormInterface
    {
        if ($brickConfigurator->getForm() === null) {
            $formBuilder = $this->formFactory->createBuilder(
                FormType::class,
                $resource,
                ['allow_extra_fields' => true]
            );
            foreach ($brickConfigurator->getFields() as $field) {
                /** @phpstan-ignore-next-line */
                $formBuilder->add($field->getName(), $field->getType(), $field->getOptions());
            }

            return $formBuilder->getForm();
        } else {
            $form = $brickConfigurator->getCrudConfig()->getForm($resource);
            if ($form) {
                return $form;
            }

            /** @var class-string<FormTypeInterface<object>> $formu */
            $formu = $brickConfigurator->getForm();
            return $this->formFactory->create($formu, $resource);
        }
    }

    private function getResource(FormConfig $brickConfigurator): object
    {
        $datasource = $brickConfigurator->getCrudConfig()->getDatasource();

        $resource = null;
        if ($this->getRequest()->attributes->get('id')) {
            $resource = $datasource->get($this->getRequest()->attributes->get('id'));
        } else {
            $resource = $datasource->newInstance();
        }

        if ($resource === null) {
            throw new CruditException('Resource not found');
        }

        if ($brickConfigurator->isSublist()) {
            $subResource = $brickConfigurator->getDataSource()->newInstance();

            if ($brickConfigurator->getAssocProperty()) {
                $this->propertyAccessor->setValue(
                    $subResource,
                    $brickConfigurator->getAssocProperty(),
                    $resource
                );
            }

            $resource = $subResource;
        }

        return $resource;
    }

    private function addFlash(string $type, string $message): void
    {
        $request = $this->getRequest();

        if (method_exists($request->getSession(), "getFlashBag")) {
            $request->getSession()->getFlashBag()->add($type, $message);
        }
    }

    private function getRedirectPath(FormConfig $brickConfig, mixed $resource): string
    {
        if ($successRedirectPath = $brickConfig->getSuccessRedirectPath()) {
            return $this->urlGenerator->generate(
                $successRedirectPath->getRoute(),
                array_merge(
                    ['id' => $resource->getId()],
                    $successRedirectPath->getParams()
                )
            );
        }

        if ($afterEditPath = $brickConfig->getCrudConfig()->getAfterEditPath()) {
            return $this->urlGenerator->generate(
                $afterEditPath->getRoute(),
                array_merge(
                    ['id' => $resource->getId()],
                    $afterEditPath->getParams()
                )
            );
        }

        return $this->navigationStack->peek()
            ?? $this->urlGenerator->generate($brickConfig->getCrudConfig()->getPath()->getRoute());
    }
}
