<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Security;

use Lle\CruditBundle\Brick\LinksBrick\LinksConfig;
use Lle\CruditBundle\Brick\ListBrick\ListConfig;
use Lle\CruditBundle\Brick\SublistBrick\SublistConfig;
use Lle\CruditBundle\Brick\TabBrick\TabConfig;
use Lle\CruditBundle\Contracts\ActionInterface;
use Lle\CruditBundle\Contracts\BrickConfigInterface;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Dto\Action\AbstractAction;
use Lle\CruditBundle\Dto\Action\DropdownAction;
use Lle\CruditBundle\Dto\Action\ListAction;
use Lle\CruditBundle\Dto\Path;

/**
 * Default role of the elements of a crud that have no role set with setRole().
 *
 * Nomenclature: ROLE_<CRUD>_<TYPE>_<NAME>, four parts at most. Every part is upper case and only keeps
 * letters and digits, so "tab.delivery_billing" gives DELIVERYBILLING and never adds a part to the role.
 *
 * - tab: no default role, it is displayed when one of its bricks is. ROLE_<CRUD>_TAB_<TAB> (e.g. ROLE_BOOK_TAB_INFOS)
 *   is only checked when set with setRole()
 * - brick of a tab: ROLE_<CRUD>_<BRICK TYPE>_<TAB>, e.g. ROLE_BOOK_SUBLIST_INFOS
 *
 * - action to the route of a crud (even another one): the role of the route, e.g. ROLE_AUTHOR_SHOW
 * - other action: ROLE_<CRUD>_ACTION_<ACTION>, e.g. ROLE_BOOK_ACTION_COPY for "action.book.copy"
 *   (<ACTION> is the last part of the label)
 * - batch action: ROLE_<CRUD>_ACTIONBATCH_<ACTION>
 * - "back to the list" action (setBack()): the role of the list, ROLE_<CRUD>_INDEX
 * - menu entry of a crud route: the role of the route, e.g. ROLE_BOOK_INDEX for "app_crudit_book_index"
 * - other menu entry: ROLE_MENU_<ID>, e.g. ROLE_MENU_SETTINGS for "menu-settings"
 * - parent of a menu (no route, has children): no role, it is displayed when one of its children is
 *
 * The crud name is used as returned by getName(), like the controllers and the standard actions do.
 * The label of an action should be a translation key ("action.book.copy"): the characters that are not letters or
 * digits are removed, so "Générer PDF" gives GNRERPDF and an empty label gives no name.
 *
 * A role set with setRole() is never replaced, nor is an action whose Path has a role (Path::setRole(), deprecated):
 * the templates require both roles.
 */
final class DefaultRoleGenerator
{
    /** Contexts of the routes of a crud: the route "app_crudit_book_show" is checked with ROLE_BOOK_SHOW. */
    private const CRUD_ROUTE_CONTEXTS = [
        CrudConfigInterface::INDEX,
        CrudConfigInterface::NEW,
        CrudConfigInterface::SHOW,
        CrudConfigInterface::EDIT,
        CrudConfigInterface::DELETE,
        CrudConfigInterface::EXPORT,
    ];

    private function __construct()
    {
    }

    /** Upper case, letters and digits only: "tab.delivery_billing" gives "DELIVERYBILLING". */
    public static function normalize(string $part): string
    {
        $part = (string)preg_replace('/^tab\./', '', $part);

        return strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', $part));
    }

    public static function tab(string $crudName, string $tabLabel): string
    {
        return sprintf('ROLE_%s_TAB_%s', $crudName, self::normalize($tabLabel));
    }

    public static function brick(string $crudName, BrickConfigInterface $brick, string $tabLabel): string
    {
        return sprintf(
            'ROLE_%s_%s_%s',
            $crudName,
            self::brickType($brick),
            self::normalize($tabLabel),
        );
    }

    /**
     * Type of a brick: the short name of its class without "Config" and "Brick",
     * e.g. SublistConfig gives SUBLIST and EntityFileBrickConfig gives ENTITYFILE.
     */
    public static function brickType(BrickConfigInterface $brick): string
    {
        $parts = explode('\\', get_class($brick));
        $name = (string)end($parts);
        $name = (string)preg_replace('/Config$/', '', $name);
        $name = (string)preg_replace('/Brick$/', '', $name);

        return strtoupper($name);
    }

    /**
     * Sets the default role of the bricks of the tabs that have none. A tab keeps no default role (like the parent
     * of a menu): it is displayed when one of its bricks is granted, see TabFactory.
     */
    public static function applyToTabConfig(string $crudName, TabConfig $tabConfig): TabConfig
    {
        foreach ($tabConfig->getTabs() as $tab) {
            foreach ($tab->getBricks() as $brick) {
                if (!$brick->getRole()) {
                    $brick->setRole(self::brick($crudName, $brick, $tab->getLabel()));
                }
            }
        }

        return $tabConfig;
    }

    /**
     * @param iterable<CrudConfigInterface> $configs the cruds of the application: an action to the route of a crud
     *                                               requires the role of this route, whatever the crud of the action
     */
    public static function action(string $crudName, ActionInterface $action, iterable $configs = []): string
    {
        $routeRole = self::crudRouteRole($configs, self::pathOf($action)?->getRoute());
        if ($routeRole) {
            return $routeRole;
        }

        if ($action->isBack()) {
            return self::route($crudName, CrudConfigInterface::INDEX);
        }

        $parts = explode('.', $action->getLabel());

        return sprintf(
            'ROLE_%s_%s_%s',
            $crudName,
            $action instanceof ListAction && $action->isBatch() ? 'ACTIONBATCH' : 'ACTION',
            self::normalize((string)end($parts)),
        );
    }

    /**
     * Sets the default role of the actions that have none. A dropdown keeps no role of its own
     * (it is displayed as long as one of its actions is), its actions get theirs.
     *
     * @param array<ActionInterface|ActionInterface[]> $actions the actions of a dropdown are grouped
     * @param iterable<CrudConfigInterface> $configs see action()
     */
    public static function applyToActions(string $crudName, array $actions, iterable $configs = []): void
    {
        foreach ($actions as $action) {
            if (is_array($action)) {
                self::applyToActions($crudName, $action, $configs);
            } elseif ($action instanceof DropdownAction) {
                self::applyToActions($crudName, $action->getActions(), $configs);
            } elseif (!$action->getRole() && !self::pathOf($action)?->getRole()) {
                $action->setRole(self::action($crudName, $action, $configs));
            }
        }
    }

    /** An action may have no path (a print action, a link with only an URL). */
    private static function pathOf(ActionInterface $action): ?Path
    {
        return $action instanceof AbstractAction && !$action->hasPath() ? null : $action->getPath();
    }

    /** Crud whose name is used for the roles of the actions of a brick: the crud of a sublist is its own. */
    public static function brickCrudName(CrudConfigInterface $crudConfig, BrickConfigInterface $brick): ?string
    {
        return $brick instanceof SublistConfig ? $brick->getSubCrudConfig()->getName() : $crudConfig->getName();
    }

    /**
     * Actions added to a brick (list, links, sublist), the batch actions of a list included.
     *
     * @return array<ActionInterface|ActionInterface[]>
     */
    public static function brickActions(BrickConfigInterface $brick): array
    {
        if ($brick instanceof ListConfig) {
            return array_merge($brick->getActions(), $brick->getBatchActions());
        }

        return $brick instanceof LinksConfig || $brick instanceof SublistConfig ? $brick->getActions() : [];
    }

    /**
     * Sets the default role of the actions added to a brick.
     *
     * @param iterable<CrudConfigInterface> $configs see action()
     */
    public static function applyToBrickActions(
        CrudConfigInterface $crudConfig,
        BrickConfigInterface $brick,
        iterable $configs = [],
    ): void {
        $crudName = self::brickCrudName($crudConfig, $brick);
        if ($crudName) {
            self::applyToActions($crudName, self::brickActions($brick), $configs);
        }
    }

    /**
     * Role of the route of a crud (ROLE_BOOK_INDEX for "app_crudit_book_index"), null for any other route.
     *
     * @param iterable<CrudConfigInterface> $configs
     */
    public static function crudRouteRole(iterable $configs, ?string $route): ?string
    {
        if (!$route) {
            return null;
        }

        foreach ($configs as $config) {
            $root = $config->getRootRoute() . '_';
            if ($config->getRootRoute() && $config->getName() && str_starts_with($route, $root)) {
                $context = strtoupper(substr($route, strlen($root)));
                if (in_array($context, self::CRUD_ROUTE_CONTEXTS, true)) {
                    return self::route($config->getName(), $context);
                }
            }
        }

        return null;
    }

    /** Role of a route of a crud, e.g. ROLE_BOOK_INDEX. */
    public static function route(string $crudName, string $context): string
    {
        return sprintf('ROLE_%s_%s', $crudName, strtoupper($context));
    }

    /**
     * Role of a menu entry that is not a route of a crud: ROLE_MENU_<ID>.
     * The "menu" prefix of the id is not repeated: "menu-settings" gives ROLE_MENU_SETTINGS.
     */
    public static function menu(string $id): string
    {
        return 'ROLE_MENU_' . self::normalize((string)preg_replace('/^menu[-_.](?=.)/i', '', $id));
    }
}
