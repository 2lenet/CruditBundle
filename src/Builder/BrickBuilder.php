<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Builder;

use Lle\CruditBundle\Brick\FormBrick\FormConfig;
use Lle\CruditBundle\Brick\LinksBrick\LinksConfig;
use Lle\CruditBundle\Brick\ListBrick\ListConfig;
use Lle\CruditBundle\Brick\SublistBrick\SublistConfig;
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

    /**
     * @param AuthorizationCheckerInterface|null $authorizationChecker without it (BrickBuilder created by hand),
     *                                                                 no role is checked, as before 1.23;
     *                                                                 deprecated, required in 2.0
     */
    public function __construct(
        private readonly BrickProvider $brickProvider,
        ?AuthorizationCheckerInterface $authorizationChecker = null,
        private readonly ?ConfigProvider $configProvider = null,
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
    }

    /**
     * Role of a brick inside another one (tab...). The role of a form brick is checked by FormFactory
     * with the resource, like its template: a voter may only grant it for this resource.
     */
    public function isChildRoleGranted(BrickConfigInterface $brickConfig): bool
    {
        return get_class($brickConfig) === FormConfig::class || $this->isRoleGranted($brickConfig->getRole());
    }

    private function init(
        CrudConfigInterface $crudConfig,
        string $pageKey,
        int $position,
        BrickConfigInterface $brickConfig,
    ): void {
        // the tabs and bricks of the tabs have a default role, whatever the way the tab config is built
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
        $crudName = $brick instanceof SublistConfig ? $brick->getSubCrudConfig()->getName() : $crudConfig->getName();
        if (!$crudName) {
            return;
        }

        $configs = $this->configProvider?->getConfigurators() ?? [];
        if ($brick instanceof ListConfig) {
            DefaultRoleGenerator::applyToActions($crudName, $brick->getActions(), $configs);
            DefaultRoleGenerator::applyToActions($crudName, $brick->getBatchActions(), $configs);
        } elseif ($brick instanceof LinksConfig || $brick instanceof SublistConfig) {
            DefaultRoleGenerator::applyToActions($crudName, $brick->getActions(), $configs);
        }
    }

    /** @return BrickView[] */
    public function build(CrudConfigInterface $crudConfig, string $pageKey): array
    {
        $bricks = [];
        foreach ($crudConfig->getBrickConfigs()[$pageKey] as $k => $brickConfig) {
            $this->init($crudConfig, $pageKey, $k, $brickConfig);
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
                $this->init($crudConfig, $pageKey, $k, $brickConfig);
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
