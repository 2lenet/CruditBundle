<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Registry;

use Lle\CruditBundle\Contracts\LayoutElementInterface;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\MenuProviderInterface;
use Lle\CruditBundle\Dto\Layout\ExternalLinkElement;
use Lle\CruditBundle\Dto\Layout\LinkElement;
use Lle\CruditBundle\Provider\ConfigProvider;
use Lle\CruditBundle\Security\DefaultRoleGenerator;

class MenuRegistry
{
    private const CRUD_ROUTE_CONTEXTS = [
        CrudConfigInterface::INDEX,
        CrudConfigInterface::NEW,
        CrudConfigInterface::SHOW,
        CrudConfigInterface::EDIT,
        CrudConfigInterface::DELETE,
        CrudConfigInterface::EXPORT,
    ];

    private iterable $providers;

    private ?ConfigProvider $configProvider;

    public function __construct(iterable $providers, ?ConfigProvider $configProvider = null)
    {
        $this->providers = $providers;
        $this->configProvider = $configProvider;
    }

    /**
     * Default role of the links of the menu that have none: the role of the route of a crud
     * (ROLE_BOOK_INDEX for the list of the books), otherwise ROLE_MENU_<ID> (parent of a menu, other route).
     */
    private function applyDefaultRole(LayoutElementInterface $element): void
    {
        if (
            !($element instanceof LinkElement || $element instanceof ExternalLinkElement)
            || $element->hasRole()
            || !$element->getId()
        ) {
            return;
        }

        $route = $element instanceof LinkElement ? $element->getPath()?->getRoute() : null;
        $element->setRole(
            ($route ? $this->getCrudRouteRole($route) : null) ?? DefaultRoleGenerator::menu($element->getId())
        );
    }

    private function getCrudRouteRole(string $route): ?string
    {
        foreach ($this->configProvider?->getConfigurators() ?? [] as $config) {
            $root = $config->getRootRoute() . '_';
            if ($config->getRootRoute() && $config->getName() && str_starts_with($route, $root)) {
                $context = strtoupper(substr($route, strlen($root)));
                if (in_array($context, self::CRUD_ROUTE_CONTEXTS, true)) {
                    return DefaultRoleGenerator::route($config->getName(), $context);
                }
            }
        }

        return null;
    }

    /** @param LayoutElementInterface[] $entries */
    public function getElement(iterable $entries, string $id): ?LayoutElementInterface
    {
        foreach ($entries as $element) {
            if ($element->getId() === $id) {
                return $element;
            }
        }

        return null;
    }

    public function getElements(string $navid): array
    {
        $elements = [];
        foreach ($this->providers as $k => $provider) {
            if ($provider instanceof MenuProviderInterface) {
                $entries = $provider->getMenuEntry();
                foreach ($entries as $kk => $element) {
                    /** @var LayoutElementInterface $element */
                    $this->applyDefaultRole($element);
                    if ($element->getParent() !== null) {
                        $parent = $this->getElement($entries, $element->getParent());
                        if ($parent) {
                            $parent->addChild($element);
                        }
                    } else {
                        $elements[$element->getPriority() * 1000 + ($k * 100) + $kk] = $element;
                    }
                }
            }
        }
        ksort($elements);

        return $elements;
    }
}
