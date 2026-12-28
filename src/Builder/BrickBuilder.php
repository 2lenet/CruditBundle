<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Builder;

use Lle\CruditBundle\Brick\TabBrick\TabConfig;
use Lle\CruditBundle\Contracts\BrickConfigInterface;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Dto\BrickView;
use Lle\CruditBundle\Exception\UnsupportedBrickConfigurationException;
use Lle\CruditBundle\Provider\BrickProvider;
use Lle\CruditBundle\Provider\ConfigProvider;
use Lle\CruditBundle\Security\DefaultRoleGenerator;
use Lle\CruditBundle\Security\RoleGrantedTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

class BrickBuilder
{
    use RoleGrantedTrait;

    public function __construct(
        private readonly BrickProvider $brickProvider,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly ?ConfigProvider $configProvider = null,
    ) {
    }

    /**
     * A brick of a page made ready to be built: its CRUD, its page and its id (and those of its children), the id from
     * its position in the page. Also used by the preview of the status (TraitCrudController::statusPreview()), which
     * builds the form of the record alone, with the same id.
     */
    public function prepare(
        CrudConfigInterface $crudConfig,
        string $pageKey,
        int $position,
        BrickConfigInterface $brickConfig,
    ): void {
        // the bricks of the tabs have a default role (a tab has none), whatever the way the tab config is built
        if ($brickConfig instanceof TabConfig && $crudConfig->getName()) {
            DefaultRoleGenerator::applyToTabConfig($crudConfig->getName(), $brickConfig);
        }

        foreach (array_merge([$brickConfig], $brickConfig->getChildren()) as $k => $brick) {
            $this->applyDefaultActionRoles($crudConfig, $brick);
            $brick->setCrudConfig($crudConfig);
            $brick->setPageKey($pageKey);
            $brick->setId(md5(get_class($crudConfig) . '-' . $pageKey . '-' . $position . '-' . $k));
        }
    }

    /** The actions of a brick without role get a default role (the role of the crud of a sublist is its own). */
    private function applyDefaultActionRoles(CrudConfigInterface $crudConfig, BrickConfigInterface $brick): void
    {
        DefaultRoleGenerator::applyToBrickActions(
            $crudConfig,
            $brick,
            $this->configProvider?->getConfigurators() ?? [],
        );
    }

    /** @return BrickView[] */
    public function build(CrudConfigInterface $crudConfig, string $pageKey): array
    {
        $bricks = [];
        foreach ($crudConfig->getBrickConfigs()[$pageKey] as $k => $brickConfig) {
            $this->prepare($crudConfig, $pageKey, $k, $brickConfig);
            if ($this->isRoleGranted($brickConfig->getRole())) {
                $bricks[] = $this->buildBrick($crudConfig, $pageKey, $brickConfig);
            }
        }

        return $bricks;
    }

    public function buildBrick(
        CrudConfigInterface $crudConfig,
        string $pageKey,
        BrickConfigInterface $brickConfig,
    ): BrickView {
        $brickFactory = $this->brickProvider->getBrick($brickConfig);
        if ($brickFactory) {
            return $brickFactory->buildView($brickConfig);
        } else {
            throw new UnsupportedBrickConfigurationException(get_class($brickConfig));
        }
    }

    public function getView(CrudConfigInterface $crudConfig, string $id): ?BrickView
    {
        foreach ($crudConfig->getBrickConfigs() as $pageKey => $page) {
            foreach ($page as $k => $brickConfig) {
                $this->prepare($crudConfig, $pageKey, $k, $brickConfig);
                if ($brickConfig->getId() === $id) {
                    return $this->isRoleGranted($brickConfig->getRole())
                        ? $this->buildBrick($crudConfig, $pageKey, $brickConfig)
                        : null;
                }
                foreach ($brickConfig->getChildren() as $brickChild) {
                    if ($brickChild->getId() === $id) {
                        $granted = $this->isRoleGranted($brickConfig->getRole())
                            && in_array($brickChild, $this->getGrantedChildren($brickConfig), true);

                        return $granted ? $this->buildBrick($crudConfig, $pageKey, $brickChild) : null;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Children of a brick the user may see: the role of each tab and of each brick on the way is checked.
     *
     * @return BrickConfigInterface[]
     */
    private function getGrantedChildren(BrickConfigInterface $brickConfig): array
    {
        if ($brickConfig instanceof TabConfig) {
            $bricks = [];
            foreach ($brickConfig->getTabs() as $tab) {
                if ($this->isRoleGranted($tab->getRole())) {
                    $bricks = array_merge($bricks, $tab->getBricks());
                }
            }
        } else {
            $bricks = $brickConfig->getChildren();
        }

        $children = [];
        foreach ($bricks as $brick) {
            if ($this->isChildRoleGranted($brick)) {
                $children = array_merge($children, [$brick], $this->getGrantedChildren($brick));
            }
        }

        return $children;
    }

    public function bindRequest(Request $request): void
    {
    }
}
