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
use Lle\CruditBundle\Security\RoleGrantedTrait;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The tabs of a record: only the tabs granted (their role, checked here: the bricks of a tab not granted are not built,
 * its form is not bound) and shown (displayIf, displayIfByRequest); a tab without role is shown when one of its bricks
 * is granted (they have a default role, DefaultRoleGenerator). Each with its counter computed on the record (else the
 * number of elements of its first sublist granted). A brick refused by its role is not built. A form of a tab knows its tab from TabConfig::addTab(); a form of a sublist
 * (FormConfig::isUnderSublist()) is rendered by its sublist (`data.add_form`), not as a brick of the tab, and is not
 * built when its sublist is refused.
 */
class TabFactory extends AbstractBasicBrickFactory
{
    use RoleGrantedTrait;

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
                    !$this->isRoleGranted($role)
                    || !$tab->isDisplayed($resource)
                    || !$tab->isDisplayedByRequest($this->getRequest())
                ) {
                    continue;
                }
                $id = (string) $tab->getId();
                $view = (new TabView($tab->getLabel(), $id))->setRole($role);
                $sublistViews = [];
                $formViews = [];
                // the form under a sublist refused is shown nowhere: not built, so not bound to a POST either
                $refusedForms = [];
                foreach ($tab->getBricks() as $brickConfig) {
                    if ($brickConfig instanceof SublistConfig && null !== $brickConfig->getAddForm() && !$this->isRoleGranted($brickConfig->getRole())) {
                        $refusedForms[spl_object_id($brickConfig->getAddForm())] = true;
                    }
                }
                foreach ($tab->getBricks() as $brickConfig) {
                    // a refused brick is not built: no query for its list (the role of a form: FormFactory, with the record)
                    if (isset($refusedForms[spl_object_id($brickConfig)]) || !$this->isChildRoleGranted($brickConfig)) {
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
                    // a form refused for this record (its role is checked by FormFactory) shows nothing
                    if (!$brickConfig instanceof FormConfig || $this->isRoleGranted($brickConfig->getRole(), $brickView->getData()['resource'] ?? $resource)) {
                        $view->add($brickView);
                    }
                }
                // a tab without role is shown when one of its bricks is, like the parent of a menu
                if (!$role && $tab->getBricks() && !$view->getViews()) {
                    continue;
                }
                $count = $tab->hasCount() ? $tab->getCount($resource) : null;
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
                    foreach ($sublistViews as [, $sublistView]) {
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
