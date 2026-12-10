<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Security;

use Lle\CruditBundle\Brick\TabBrick\TabConfig;
use Lle\CruditBundle\Contracts\ActionInterface;
use Lle\CruditBundle\Contracts\BrickConfigInterface;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Dto\Action\DropdownAction;
use Lle\CruditBundle\Dto\Action\ListAction;

/**
 * Default role of the elements of a crud that have no role set with setRole().
 *
 * Nomenclature: ROLE_<CRUD>_<TYPE>_<NAME>, four parts at most. Every part is upper case and only keeps
 * letters and digits, so "tab.delivery_billing" gives DELIVERYBILLING and never adds a part to the role.
 *
 * - tab: ROLE_<CRUD>_TAB_<TAB>, e.g. ROLE_BOOK_TAB_INFOS
 * - brick of a tab: ROLE_<CRUD>_<BRICK TYPE>_<TAB>, e.g. ROLE_BOOK_SUBLIST_INFOS
 *
 * - action: ROLE_<CRUD>_ACTION_<ACTION>, e.g. ROLE_BOOK_ACTION_COPY for "action.book.copy" (the last part of the label)
 * - batch action: ROLE_<CRUD>_ACTIONBATCH_<ACTION>
 * - "back to the list" action: the role of the list, ROLE_<CRUD>_INDEX
 * - menu entry of a crud route: the role of the route, e.g. ROLE_BOOK_INDEX for "app_crudit_book_index"
 * - other menu entry, parent of a menu: ROLE_MENU_<ID>, e.g. ROLE_MENU_SETTINGS for "menu-settings"
 *
 * A role set with setRole() is never replaced.
 */
final class DefaultRoleGenerator
{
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
        return sprintf('ROLE_%s_TAB_%s', strtoupper($crudName), self::normalize($tabLabel));
    }

    public static function brick(string $crudName, BrickConfigInterface $brick, string $tabLabel): string
    {
        return sprintf(
            'ROLE_%s_%s_%s',
            strtoupper($crudName),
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
     * Sets the default role of the tabs and of the bricks of the tabs that have none.
     */
    public static function applyToTabConfig(string $crudName, TabConfig $tabConfig): TabConfig
    {
        foreach ($tabConfig->getTabs() as $tab) {
            if (!$tab->getRole()) {
                $tab->setRole(self::tab($crudName, $tab->getLabel()));
            }

            foreach ($tab->getBricks() as $brick) {
                if (!$brick->getRole()) {
                    $brick->setRole(self::brick($crudName, $brick, $tab->getLabel()));
                }
            }
        }

        return $tabConfig;
    }

    public static function action(string $crudName, ActionInterface $action): string
    {
        $crudName = strtoupper($crudName);

        if ($action->getLabel() === CrudConfigInterface::LABEL_ACTION_LIST) {
            return sprintf('ROLE_%s_%s', $crudName, CrudConfigInterface::INDEX);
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
     */
    public static function applyToActions(string $crudName, array $actions): void
    {
        foreach ($actions as $action) {
            if (is_array($action)) {
                self::applyToActions($crudName, $action);
            } elseif ($action instanceof DropdownAction) {
                self::applyToActions($crudName, $action->getActions());
            } elseif (!$action->getRole()) {
                $action->setRole(self::action($crudName, $action));
            }
        }
    }

    /** Role of a route of a crud, e.g. ROLE_BOOK_INDEX. */
    public static function route(string $crudName, string $context): string
    {
        return sprintf('ROLE_%s_%s', strtoupper($crudName), strtoupper($context));
    }

    /**
     * Role of a menu entry that is not a route of a crud (a parent of a menu...): ROLE_MENU_<ID>.
     * The "menu" prefix of the id is not repeated: "menu-settings" gives ROLE_MENU_SETTINGS.
     */
    public static function menu(string $id): string
    {
        return 'ROLE_MENU_' . self::normalize((string)preg_replace('/^menu[-_.]?(?=.)/i', '', $id));
    }
}
