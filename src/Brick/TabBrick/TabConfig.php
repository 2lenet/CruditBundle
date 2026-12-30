<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Brick\TabBrick;

use Lle\CruditBundle\Brick\AbstractBrickConfig;
use Lle\CruditBundle\Brick\FormBrick\FormConfig;
use Lle\CruditBundle\Brick\SublistBrick\SublistConfig;
use Lle\CruditBundle\Contracts\BrickConfigInterface;

/**
 * The tabs of a record, under its sections: the tabs component of CruditUiBundle (ARIA pattern, the tab in the address,
 * ?tab=<id>). Each tab has an id, given from its label when not set ("tab.history" gives "history"), unique in the
 * brick.
 */
class TabConfig extends AbstractBrickConfig
{
    /** @var Tab[] */
    private array $tabs = [];

    public static function new(array $options = []): self
    {
        return new self($options);
    }

    public function __construct(array $options)
    {
        foreach ($options['tabs'] ?? [] as $tab) {
            $this->addTab($tab);
        }
    }

    /** @return Tab[] */
    public function getTabs(): array
    {
        return $this->tabs;
    }

    public function add(
        string $label,
        BrickConfigInterface $brickConfig,
        ?string $role = null,
        ?callable $displayIf = null,
        ?callable $displayIfByRequest = null,
        ?string $id = null,
        ?callable $count = null,
    ): self {
        return $this->adds($label, [$brickConfig], $role, $displayIf, $displayIfByRequest, $id, $count);
    }

    /** @param BrickConfigInterface[] $bricksConfig */
    public function adds(
        string $label,
        array $bricksConfig,
        ?string $role = null,
        ?callable $displayIf = null,
        ?callable $displayIfByRequest = null,
        ?string $id = null,
        ?callable $count = null,
    ): self {
        $tab = Tab::new($label, $bricksConfig)
            ->setRole($role)
            ->setDisplayIf($displayIf)
            ->setDisplayIfByRequest($displayIfByRequest)
            ->setId($id);
        // no count given: the counter of its first sublist (a Tab with setCount(null) for none)
        if (null !== $count) {
            $tab->setCount($count);
        }

        return $this->addTab($tab);
    }

    /**
     * Adds the tab with its id: the one given (refused if already taken), else the one of its label (`_2` after an id
     * already taken). Its forms and sublists, and those under its bricks, know their tab (back to it once saved, in the
     * action of the form, in the links of the sublist): a brick added to the Tab after this call does not. Those of a
     * TabConfig in the tab take the id of this one (the address has one ?tab=, read by both levels of tabs) and keep the
     * label of their own tab. A form of a sublist (FormConfig::setSublist(<property>)) of the tab goes
     * under the first sublist of the tab on that property (lot 3.3.c): bricks of the tab itself, as TabFactory renders
     * them.
     *
     * @throws \InvalidArgumentException if the id given is already taken
     */
    public function addTab(Tab $tab): self
    {
        $id = $tab->getId();
        if (null === $id) {
            $id = $this->uniqueId(self::idOf($tab->getLabel()));
        } elseif ($this->isTaken($id)) {
            throw new \InvalidArgumentException(\sprintf('The id "%s" of the tab "%s" is already the one of another tab: give it another one.', $id, $tab->getLabel()));
        }
        $tab->setId($id);
        $sublists = [];
        $forms = [];
        foreach ($tab->getBricks() as $brick) {
            if ($brick instanceof FormConfig) {
                $forms[] = $brick;
            } elseif ($brick instanceof SublistConfig) {
                $sublists[] = $brick;
            }
            foreach ([$brick, ...$brick->getChildren()] as $config) {
                if ($config instanceof FormConfig) {
                    $config->setTab($id);
                } elseif ($config instanceof SublistConfig) {
                    // a sublist of a nested TabConfig keeps the label of its own tab (its title), set by its addTab()
                    $config->setTab($id, $config->getTabLabel() ?? $tab->getLabel());
                }
            }
        }
        foreach ($forms as $form) {
            if (!$form->isSublist() || null === $form->getAssocProperty()) {
                continue;
            }
            foreach ($sublists as $sublist) {
                if (null === $sublist->getAddForm() && $sublist->getFieldname() === $form->getAssocProperty()) {
                    $sublist->setAddForm($form);
                    $form->setUnderSublist(true);
                    break;
                }
            }
        }
        $this->tabs[] = $tab;

        return $this;
    }

    /**
     * The id of a label: without "tab.", in lower case ASCII, any other character than a letter, a digit, _ or -
     * replaced by _ ("tab.history" gives "history", "Pièces jointes" gives "pieces_jointes").
     */
    public static function idOf(string $label): string
    {
        $label = preg_replace('/^tab\./', '', $label) ?? $label;
        $ascii = \Transliterator::create('Any-Latin; Latin-ASCII; Lower()')?->transliterate($label);
        $id = trim((string) preg_replace('/[^a-z0-9_-]+/', '_', \is_string($ascii) ? $ascii : strtolower($label)), '_');

        return '' === $id ? 'tab' : $id;
    }

    private function uniqueId(string $id): string
    {
        $unique = $id;
        for ($i = 2; $this->isTaken($unique); ++$i) {
            $unique = $id . '_' . $i;
        }

        return $unique;
    }

    private function isTaken(string $id): bool
    {
        return \in_array($id, array_map(static fn (Tab $tab): ?string => $tab->getId(), $this->tabs), true);
    }

    /**
     * Every brick of every tab, whatever the role of the tab: used to compute the brick ids.
     * Do not use it to decide what to build or display, BrickBuilder checks the roles of the tabs and bricks.
     */
    public function getChildren(): array
    {
        $brickConfigs = [];
        foreach ($this->tabs as $tab) {
            foreach ($tab->getBricks() as $brick) {
                $brickConfigs[] = $brick;
                foreach ($brick->getChildren() as $childBrick) {
                    $brickConfigs[] = $childBrick;
                }
            }
        }

        return $brickConfigs;
    }
}
