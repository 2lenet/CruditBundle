<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Brick\TabBrick;

use Lle\CruditBundle\Brick\AbstractBasicBrickFactory;
use Lle\CruditBundle\Brick\FormBrick\FormConfig;
use Lle\CruditBundle\Brick\SublistBrick\SublistConfig;
use Lle\CruditBundle\Builder\BrickBuilder;
use Lle\CruditBundle\Contracts\BrickConfigInterface;
use Lle\CruditBundle\Datasource\DatasourceParams;
use Lle\CruditBundle\Dto\BrickView;
use Lle\CruditBundle\Resolver\ResourceResolver;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The tabs of a record: only the tabs granted (their role, checked here: the bricks of a tab not granted are not built,
 * its form is not bound) and shown (displayIf, displayIfByRequest), each with its counter computed on the record (else the
 * number of elements of its first sublist granted). A form of a tab knows its tab from TabConfig::addTab(); a form of a sublist
 * (FormConfig::isUnderSublist()) is rendered by its sublist (`data.add_form`), not as a brick of the tab, and is not
 * built when its sublist is refused.
 */
class TabFactory extends AbstractBasicBrickFactory
{
    private BrickBuilder $brickBuilder;

    public function __construct(
        ResourceResolver $resourceResolver,
        RequestStack $requestStack,
        BrickBuilder $brickBuilder,
        private AuthorizationCheckerInterface $authorizationChecker,
    ) {
        $this->brickBuilder = $brickBuilder;
        parent::__construct($resourceResolver, $requestStack);
    }

    public function support(BrickConfigInterface $brickConfigurator): bool
    {
        return (TabConfig::class === get_class($brickConfigurator));
    }

    public function buildView(BrickConfigInterface $brickConfigurator): BrickView
    {
        $tabs = [];
        if ($brickConfigurator instanceof TabConfig) {
            $resource = $this->getResource($brickConfigurator);
            foreach ($brickConfigurator->getTabs() as $tab) {
                $role = $tab->getRole();
                if (
                    (null !== $role && !$this->authorizationChecker->isGranted($role))
                    || !$tab->isDisplayed($resource)
                    || !$tab->isDisplayedByRequest($this->getRequest())
                ) {
                    continue;
                }
                $id = (string) $tab->getId();
                $view = (new TabView($tab->getLabel(), $id))->setRole($role);
                $count = $tab->hasCount() ? $tab->getCount($resource) : null;
                $sublistViews = [];
                $formViews = [];
                // the form under a sublist refused is shown nowhere: not built, so not bound to a POST either
                $refusedForms = [];
                foreach ($tab->getBricks() as $brickConfig) {
                    if ($brickConfig instanceof SublistConfig && null !== $brickConfig->getAddForm() && !$this->isGranted($brickConfig)) {
                        $refusedForms[spl_object_id($brickConfig->getAddForm())] = true;
                    }
                }
                foreach ($tab->getBricks() as $brickConfig) {
                    if (isset($refusedForms[spl_object_id($brickConfig)])) {
                        continue;
                    }
                    $brickView = $this->brickBuilder->buildBrick(
                        $brickConfigurator->getCrudConfig(),
                        $brickConfigurator->getPageKey(),
                        $brickConfig
                    );
                    if ($brickConfig instanceof FormConfig && $brickConfig->isUnderSublist()) {
                        $formViews[spl_object_id($brickConfig)] = $brickView;
                        continue;
                    }
                    if ($brickConfig instanceof SublistConfig) {
                        $sublistViews[] = [$brickConfig, $brickView];
                    }
                    $view->add($brickView);
                }
                foreach ($sublistViews as [$sublist, $sublistView]) {
                    $form = $sublist->getAddForm();
                    if (null !== $form && isset($formViews[spl_object_id($form)])) {
                        $formView = $formViews[spl_object_id($form)];
                        // its title is the <h4> of the section of the sublist, not a title of the form
                        $formData = $formView->getData();
                        $formView->setData([...$formData, 'add_title' => $formData['title'] ?? null, 'title' => null, 'section_level' => 5]);
                        $sublistView->setData([...$sublistView->getData(), 'add_form' => $formView]);
                    }
                }
                if (!$tab->hasCount()) {
                    foreach ($sublistViews as [$sublist, $sublistView]) {
                        // a sublist refused is not shown (its template checks its role): not counted
                        if (!$this->isGranted($sublist)) {
                            continue;
                        }
                        $params = $sublistView->getConfig()['datasource_params'] ?? null;
                        $count = $params instanceof DatasourceParams ? $params->getCount() : null;
                        break;
                    }
                }
                $view->setCount($count);
                $tabs[] = $view;
            }
        }
        $view = new BrickView($brickConfigurator);
        $view
            ->setTemplate($brickConfigurator->getTemplate() ?? '@LleCrudit/brick/tab')
            ->setConfig(
                ['tabs' => $tabs, 'translation_domain' => $brickConfigurator->getCrudConfig()->getTranslationDomain()]
            )
            ->setData([]);

        return $view;
    }

    private function isGranted(SublistConfig $sublist): bool
    {
        $role = $sublist->getRole();

        return null === $role || $this->authorizationChecker->isGranted($role);
    }

    private function getResource(TabConfig $brickConfigurator): ?object
    {
        $datasource = $brickConfigurator->getCrudConfig()->getDatasource();

        $resource = null;
        if ($this->getRequest()->attributes->get('id')) {
            $resource = $datasource->get($this->getRequest()->attributes->get('id'));
        }

        return $resource;
    }
}
