<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Builder;

use Lle\CruditBundle\Contracts\BrickConfigInterface;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Dto\BrickView;
use Lle\CruditBundle\Exception\UnsupportedBrickConfigurationException;
use Lle\CruditBundle\Provider\BrickProvider;
use Symfony\Component\HttpFoundation\Request;

class BrickBuilder
{
    private BrickProvider $brickProvider;

    public function __construct(
        BrickProvider $brickProvider,
    ) {
        $this->brickProvider = $brickProvider;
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
        foreach (array_merge([$brickConfig], $brickConfig->getChildren()) as $k => $brick) {
            $brick->setCrudConfig($crudConfig);
            $brick->setPageKey($pageKey);
            $brick->setId(md5(get_class($crudConfig) . '-' . $pageKey . '-' . $position . '-' . $k));
        }
    }

    /** @return BrickView[] */
    public function build(CrudConfigInterface $crudConfig, string $pageKey): array
    {
        $bricks = [];
        foreach ($crudConfig->getBrickConfigs()[$pageKey] as $k => $brickConfig) {
            $this->prepare($crudConfig, $pageKey, $k, $brickConfig);
            $bricks[] = $this->buildBrick($crudConfig, $pageKey, $brickConfig);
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
                    return $this->buildBrick($crudConfig, $pageKey, $brickConfig);
                }
                foreach ($brickConfig->getChildren() as $brickChild) {
                    if ($brickChild->getId() === $id) {
                        return $this->buildBrick($crudConfig, $pageKey, $brickChild);
                    }
                }
            }
        }

        return null;
    }

    public function bindRequest(Request $request): void
    {
    }
}
