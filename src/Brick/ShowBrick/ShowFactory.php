<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Brick\ShowBrick;

use Lle\CruditBundle\Brick\AbstractBasicBrickFactory;
use Lle\CruditBundle\Contracts\BrickConfigInterface;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Dto\BrickView;
use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Dto\ResourceView;

class ShowFactory extends AbstractBasicBrickFactory
{
    public function support(BrickConfigInterface $brickConfigurator): bool
    {
        return (ShowConfig::class === get_class($brickConfigurator));
    }

    public function buildView(BrickConfigInterface $brickConfigurator): BrickView
    {
        $view = new BrickView($brickConfigurator);
        if ($brickConfigurator instanceof ShowConfig) {
            /** @var object $item */
            $item = $brickConfigurator->getDataSource()->get($this->getRequest()->attributes->get('id'));
            $data = [
                'resource' => $this->getResourceView($brickConfigurator),
                'auto_refresh' => $brickConfigurator->getCrudConfig()->getShowAutoRefresh(),
                'number_field_groups_opened' => $brickConfigurator->getCrudConfig()->getShowNumberFieldGroupsOpened(),
            ];
            // createdBy and the dates are not fields: they follow the role of a field of the same name, if any
            $denied = $this->resourceResolver->getDeniedFieldNames($this->getFieldsOfAllViews($brickConfigurator));
            if (method_exists($item, "getCreatedAt") && !in_array('createdAt', $denied, true)) {
                $data["createdAt"] = $item->getCreatedAt();
            }
            if (method_exists($item, "getCreatedBy") && !in_array('createdBy', $denied, true)) {
                $data["createdBy"] = $item->getCreatedBy();
            }
            if (method_exists($item, "getUpdatedAt") && !in_array('updatedAt', $denied, true)) {
                $data["updatedAt"] = $item->getUpdatedAt();
            }
            if (method_exists($item, "getUpdatedBy") && !in_array('updatedBy', $denied, true)) {
                $data["updatedBy"] = $item->getUpdatedBy();
            }
            $view
                ->setTemplate($brickConfigurator->getTemplate() ?? '@LleCrudit/brick/show_item')
                ->setConfig($brickConfigurator->getConfig($this->getRequest()))
                ->setData($data);
        }

        return $view;
    }

    /** @return Field[] */
    private function getFields(ShowConfig $brickConfigurator): array
    {
        return $brickConfigurator->getFields();
    }

    /** @return array<int, Field|Field[]> */
    private function getFieldsOfAllViews(ShowConfig $brickConfigurator): array
    {
        $crudConfig = $brickConfigurator->getCrudConfig();
        $fields = array_values($this->getFields($brickConfigurator));
        foreach ([CrudConfigInterface::SHOW, CrudConfigInterface::INDEX, CrudConfigInterface::EDIT] as $key) {
            $fields = array_merge($fields, array_values($crudConfig->getFields($key)));
        }

        return $fields;
    }

    private function getResourceView(ShowConfig $brickConfigurator): ?ResourceView
    {
        $resource = $brickConfigurator->getDataSource()->get($this->getRequest()->attributes->get('id'));
        if ($resource) {
            return $this->resourceResolver->resolve(
                $resource,
                $this->getFields($brickConfigurator),
                $brickConfigurator->getDataSource(),
                $brickConfigurator->getCrudConfig()
            );
        }

        return null;
    }
}
