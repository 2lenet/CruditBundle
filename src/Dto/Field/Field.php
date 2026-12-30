<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Dto\Field;

use Lle\CruditBundle\Dto\Path;
use Lle\CruditBundle\Field\DateField;
use Lle\CruditBundle\Field\DateTimeField;

class Field
{
    public const SORT_ASC = 'asc';

    public const SORT_DESC = 'desc';

    private const DATE_TYPES = [
        'date',
        'date_immutable',
        'datetime',
        'datetime_immutable',
        'datetimetz',
        'datetimetz_immutable',
        DateField::class,
        DateTimeField::class,
    ];

    private string $label;

    private string $name;

    private bool $sort = true;

    private ?Path $path;

    private string $linkId = 'id';

    private array $options;

    private ?string $type;

    private ?string $template = null;

    private int $ruptGroup = 0;

    private ?string $ruptDateFormat = null;

    private ?string $ruptDateDisplayFormat = null;

    private bool $ruptSubtotals = false;

    private bool $ruptSortPriority = false;

    private ?string $firstSortOrder = null;

    private bool $ruptHideFromList = true;

    private ?string $ruptNullLabel = null;

    private string $ruptCssClass = '';

    private ?string $role = null;

    private bool $editInPlace = false;

    private ?string $autocompleteUrl = null;

    private bool $multiple = false;

    private ?string $info = null;

    /** @var callable|null $editableIf */
    protected $editableIf = null;

    /** @var class-string|null $sublistOwner */
    private ?string $sublistOwner = null;

    public function __construct(string $name, ?string $type = null, array $options = [])
    {
        $this->name = $name;
        $this->label = 'field.' . strtolower(str_replace('.', '_', $name));
        $this->type = $type;
        $this->options = $options;
        $this->setOptions($options);
    }

    public static function new(string $name, ?string $type = null, array $options = []): self
    {
        return new self($name, $type, $options);
    }

    public function getOptions(): array
    {
        return $this->options;
    }

    public function setOptions(array $options): self
    {
        $this->label = $options['label'] ?? $this->label;
        $this->sort = $options['sort'] ?? $this->sort;
        $this->path = $options['path'] ?? $options['link_to'] ?? null;
        $this->template = (isset($options['template'])) ? $options['template'] : $this->template;
        unset($options['label']);
        unset($options['sort']);
        unset($options['path']);
        unset($options['template']);
        $this->options = array_merge($this->options, $options);

        return $this;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(string $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function getEditInPlace(): bool
    {
        return $this->editInPlace;
    }

    public function setEditInPlace(bool $editInPlace): self
    {
        $this->editInPlace = $editInPlace;

        return $this;
    }

    /**
     * The config of the CRUD that declares the sublist of this field, null outside of a sublist.
     *
     * @internal set by SublistFactory, signed by the cell (EditInPlaceExtension::scope())
     *
     * @return class-string|null
     */
    public function getSublistOwner(): ?string
    {
        return $this->sublistOwner;
    }

    /**
     * @internal
     *
     * @param class-string|null $sublistOwner
     */
    public function setSublistOwner(?string $sublistOwner): self
    {
        $this->sublistOwner = $sublistOwner;

        return $this;
    }

    public function getEditableIf(): ?callable
    {
        return $this->editableIf;
    }

    public function setEditableIf(?callable $editableIf): self
    {
        $this->editableIf = $editableIf;

        return $this;
    }

    /**
     * @param ?string $editRoute #Route
     */
    public function setEditable(?string $editRoute = null, ?string $role = null): self
    {
        if ($editRoute) {
            $this->options['edit_route'] = $editRoute;
        }

        if ($role) {
            $this->options['editRole'] = $role;
        }

        $this->editInPlace = true;

        return $this;
    }

    public function hasCascade(): bool
    {
        return \str_contains($this->getName(), '.');
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;
        $this->label = ($this->label) ? $this->name : $this->label;

        return $this;
    }

    public function getId(): string
    {
        return str_replace('.', '_', $this->getName());
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    public function isSortable(): bool
    {
        return $this->sort;
    }

    public function setSortable(bool $sort): self
    {
        $this->sort = $sort;

        return $this;
    }

    public function linkTo(Path $path, string $linkId = "id"): self
    {
        $this->path = $path;
        $this->linkId = $linkId;

        return $this;
    }

    public function getLinkId(): string
    {
        return $this->linkId;
    }

    public function getPath(): ?Path
    {
        return $this->path;
    }

    public function getTemplate(): ?string
    {
        return $this->template;
    }

    /**
     * @param ?string $template #Template
     */
    public function setTemplate(?string $template): self
    {
        $this->template = $template;

        return $this;
    }

    public function getRuptGroup(): int
    {
        return $this->ruptGroup;
    }

    public function setRuptGroup(int $ruptGroup): self
    {
        $this->ruptGroup = $ruptGroup;

        return $this;
    }

    public function getRuptDateFormat(): ?string
    {
        return $this->ruptDateFormat;
    }

    public function setRuptDateFormat(string $format): self
    {
        $this->ruptDateFormat = $format;

        return $this;
    }

    public function getRuptDateDisplayFormat(): ?string
    {
        return $this->ruptDateDisplayFormat;
    }

    public function setRuptDateDisplayFormat(string $format): self
    {
        $this->ruptDateDisplayFormat = $format;

        return $this;
    }

    public function isRuptHideFromList(): bool
    {
        return $this->ruptHideFromList;
    }

    public function setRuptHideFromList(bool $hide): self
    {
        $this->ruptHideFromList = $hide;

        return $this;
    }

    public function getRuptNullLabel(): ?string
    {
        return $this->ruptNullLabel;
    }

    public function setRuptNullLabel(string $label): self
    {
        $this->ruptNullLabel = $label;

        return $this;
    }

    public function getRuptCssClass(): string
    {
        return $this->ruptCssClass;
    }

    public function setRuptCssClass(string $cssClass): self
    {
        $this->ruptCssClass = $cssClass;

        return $this;
    }

    public function hasSubtotals(): bool
    {
        return $this->ruptSubtotals;
    }

    public function withSubtotals(): self
    {
        $this->ruptSubtotals = true;

        return $this;
    }

    public function isRuptSortPriority(): bool
    {
        return $this->ruptSortPriority;
    }

    public function withRuptSortPriority(): self
    {
        $this->ruptSortPriority = true;

        return $this;
    }

    /**
     * Sort order applied on the first click on the column header:
     * the most recent first for a date, ascending otherwise, unless forced with setFirstSortOrder().
     */
    public function getFirstSortOrder(): string
    {
        if ($this->firstSortOrder !== null) {
            return $this->firstSortOrder;
        }

        return in_array($this->type, self::DATE_TYPES, true) ? self::SORT_DESC : self::SORT_ASC;
    }

    public function setFirstSortOrder(string $order): self
    {
        $order = strtolower($order);
        if (!in_array($order, [self::SORT_ASC, self::SORT_DESC], true)) {
            throw new \InvalidArgumentException(sprintf('Invalid sort order "%s".', $order));
        }

        $this->firstSortOrder = $order;

        return $this;
    }

    public function getRole(): ?string
    {
        return $this->role;
    }

    public function setRole(?string $role): self
    {
        $this->role = $role;

        return $this;
    }

    public function getAutocompleteUrl(): ?string
    {
        return $this->autocompleteUrl;
    }

    public function setAutocompleteUrl(?string $autocompleteUrl): self
    {
        $this->autocompleteUrl = $autocompleteUrl;

        return $this;
    }

    public function getMultiple(): bool
    {
        return $this->multiple;
    }

    public function setMultiple(bool $multiple): self
    {
        $this->multiple = $multiple;

        return $this;
    }

    public function getInfo(): ?string
    {
        return $this->info;
    }

    public function setInfo(?string $info): self
    {
        $this->info = $info;

        return $this;
    }
}
