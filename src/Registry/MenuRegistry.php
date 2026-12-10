<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Registry;

use Lle\CruditBundle\Contracts\LayoutElementInterface;
use Lle\CruditBundle\Contracts\MenuProviderInterface;
use Lle\CruditBundle\Dto\Layout\ExternalLinkElement;
use Lle\CruditBundle\Dto\Layout\LinkElement;
use Lle\CruditBundle\Provider\ConfigProvider;
use Lle\CruditBundle\Security\DefaultRoleGenerator;

class MenuRegistry
{
    private iterable $providers;

    private ?ConfigProvider $configProvider;

    public function __construct(iterable $providers, ?ConfigProvider $configProvider = null)
    {
        $this->providers = $providers;
        $this->configProvider = $configProvider;
    }

    /**
     * Default role of the links of the menu that have none: the role of the route of a crud
     * (ROLE_BOOK_INDEX for the list of the books), otherwise ROLE_MENU_<ID>. A parent of a menu (no route, children)
     * has no role: the template displays it when one of its children is granted.
     *
     * @param string[] $parentIds ids of the entries that are the parent of another one
     */
    private function applyDefaultRole(LayoutElementInterface $element, array $parentIds = []): void
    {
        // links nested with LinkElement::add() do not go through the entries of the provider
        foreach ($element->getChildren() as $child) {
            $this->applyDefaultRole($child, $parentIds);
        }

        if (
            !($element instanceof LinkElement || $element instanceof ExternalLinkElement)
            || $element->hasRole()
            || !$element->getId()
        ) {
            return;
        }

        $route = $element instanceof LinkElement ? $element->getPath()?->getRoute() : null;
        if (!$route && ($element->getChildren() || in_array($element->getId(), $parentIds, true))) {
            return;
        }

        $element->setRole(
            DefaultRoleGenerator::crudRouteRole($this->configProvider?->getConfigurators() ?? [], $route)
            ?? DefaultRoleGenerator::menu($element->getId())
        );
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
                $parentIds = [];
                foreach ($entries as $entry) {
                    if ($entry->getParent() !== null) {
                        $parentIds[] = $entry->getParent();
                    }
                }
                foreach ($entries as $kk => $element) {
                    /** @var LayoutElementInterface $element */
                    $this->applyDefaultRole($element, $parentIds);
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
