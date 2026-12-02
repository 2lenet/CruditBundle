<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Brick\FormBrick;

use Lle\CruditBundle\Brick\AbstractBrickConfig;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Dto\Field\FormField;
use Lle\CruditBundle\Dto\Path;

class FormConfig extends AbstractBrickConfig
{
    private ?DatasourceInterface $datasource = null;

    private ?string $form = null;

    /** @var FormField[] */
    private array $fields = [];

    private ?Path $successRedirectPath = null;

    private string $messageSuccess;

    private string $messageError;

    protected ?Path $cancelPath = null;

    /**
     * For sublist forms.
     * assocField contains the name of the parent property
     */
    protected ?string $assocProperty = null;

    protected bool $sublist = false;

    protected ?string $title = null;

    /** Most fields on a line of this form (1 to 4), null: those of the CRUD (`getFormColumns()`) */
    protected ?int $columns = null;

    /** The tab of the record the form is in (set by TabConfig::addTab()): the form is sent to its tab and the redirect to the record comes back to it */
    private ?string $tab = null;

    public static function new(array $options = []): self
    {
        return new self($options);
    }

    public function __construct(array $options = [])
    {
        $this->options = $options;
        $this->form = $options['form'] ?? null;
    }

    public function setSuccessRedirectPath(?Path $path): self
    {
        $this->successRedirectPath = $path;

        return $this;
    }

    public function getSuccessRedirectPath(): ?Path
    {
        return $this->successRedirectPath;
    }

    public function setFlashMessageSuccess(string $message): self
    {
        $this->messageSuccess = $message;

        return $this;
    }

    public function setFlashMessageError(string $message): self
    {
        $this->messageError = $message;

        return $this;
    }

    public function getMessageError(): string
    {
        return $this->messageError ?? 'crudit.message.error';
    }

    public function getMessageSuccess(): string
    {
        return $this->messageSuccess ?? 'crudit.message.success';
    }

    public function getForm(?object $resource = null): ?string
    {
        return $this->form;
    }

    public function setForm(?string $form): self
    {
        $this->form = $form;

        return $this;
    }

    public function isSublist(): bool
    {
        return $this->sublist;
    }

    public function setSublist(?string $assocProperty): self
    {
        $this->sublist = true;
        $this->assocProperty = $assocProperty;

        return $this;
    }

    public function getAssocProperty(): ?string
    {
        return $this->assocProperty;
    }

    public function add(FormField $field): self
    {
        $this->fields[] = $field;

        return $this;
    }

    public function addAuto(array $fields): self
    {
        foreach ($fields as $field) {
            $this->fields[] = FormField::new($field);
        }

        return $this;
    }

    /** @return FormField[] */
    public function getFields(): array
    {
        return $this->fields;
    }

    public function setCrudConfig(CrudConfigInterface $crudConfig): self
    {
        parent::setCrudConfig($crudConfig);
        if ($this->datasource === null) {
            $this->setDatasource($crudConfig->getDatasource());
        }

        return $this;
    }

    public function setDatasource(DatasourceInterface $datasource): self
    {
        $this->datasource = $datasource;

        return $this;
    }

    public function getDatasource(): DatasourceInterface
    {
        /** @var DatasourceInterface $result */
        $result = $this->datasource;

        return $result;
    }

    public function getCancelPath(): ?Path
    {
        return $this->cancelPath;
    }

    public function setCancelPath(?Path $cancelPath): FormConfig
    {
        $this->cancelPath = $cancelPath;

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    /**
     * Most fields on a line of this form (1 to 4): fewer when the screen is narrow, 1 on a phone. Null: the number of
     * the CRUD (`CrudConfigInterface::getFormColumns()`, `lle_crudit.form_columns` by default).
     */
    public function setColumns(?int $columns): self
    {
        if ($columns !== null && ($columns < 1 || $columns > 4)) {
            throw new \InvalidArgumentException(sprintf('A form has 1 to 4 columns, %d given.', $columns));
        }
        $this->columns = $columns;

        return $this;
    }

    /**
     * @internal set by TabConfig::addTab()
     */
    public function setTab(?string $tab): self
    {
        $this->tab = $tab;

        return $this;
    }

    public function getTab(): ?string
    {
        return $this->tab;
    }

    public function getColumns(): ?int
    {
        return $this->columns;
    }

    public function setTitle(?string $title): self
    {
        $this->title = $title;

        return $this;
    }
}
