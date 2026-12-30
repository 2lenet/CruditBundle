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
    private bool $underSublist = false;

    /** Sticky bar of actions: null, true except for a form added under a sublist (`horizontalForm`) */
    private ?bool $sticky = null;

    /** "Save and create a new item": null, offered when the record is created (see FormFactory) */
    private ?bool $saveAndNew = null;

    private ?string $saveAndNewLabel = null;

    /** The browser checks the HTML attributes of the fields before sending (controller form-validate) */
    private bool $clientValidation = true;

    /** Names the record in the dialog of leaving with unsaved changes ("the visit V-0412") */
    private ?string $subject = null;

    /** The form is the record itself (lot 3.3.g): see setRecord() */
    private bool $record = false;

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

    /** The project gave a message of error (setFlashMessageError()): it becomes the title of the summary of the errors */
    public function hasMessageError(): bool
    {
        return isset($this->messageError);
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

    /**
     * The form is the record itself (lot 3.3.g, CrudConfigInterface::SHOW_FORM): saved, the record is shown again with
     * the message of success (unless setSuccessRedirectPath()); "Discard changes" loads the record again in place of
     * Cancel; without changes, Discard and Save are disabled; Ctrl+S saves; no "Save and create another"; only the
     * sections of CrudConfigInterface::getShowFormSections().
     */
    public function setRecord(bool $record): self
    {
        $this->record = $record;

        return $this;
    }

    public function isRecord(): bool
    {
        return $this->record;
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

    /**
     * @internal set by TabConfig::addTab()
     */
    public function setUnderSublist(bool $underSublist): self
    {
        $this->underSublist = $underSublist;

        return $this;
    }

    public function isUnderSublist(): bool
    {
        return $this->underSublist;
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

    /**
     * The bar of the actions sticks to the bottom of the screen. Null (default): yes, except for a form added under a
     * sublist (option `horizontalForm`), whose buttons end the line.
     */
    public function setSticky(?bool $sticky): self
    {
        $this->sticky = $sticky;

        return $this;
    }

    public function isSticky(): bool
    {
        return $this->sticky ?? !($this->options['horizontalForm'] ?? false);
    }

    /**
     * The button "Save and create a new item" (redirects to the creation form of the CRUD). Null (default): offered
     * when a record is created, not when it is modified; false removes it from a screen. Never offered without the
     * creation page, nor without the right to create (FormFactory).
     */
    public function setSaveAndNew(?bool $saveAndNew): self
    {
        $this->saveAndNew = $saveAndNew;

        return $this;
    }

    public function getSaveAndNew(): ?bool
    {
        return $this->saveAndNew;
    }

    /**
     * The text of the button "Save and create a new item" ("Save and create another visit"). Null: `crudit.action.save_and_new`.
     */
    public function setSaveAndNewLabel(?string $label): self
    {
        $this->saveAndNewLabel = $label;

        return $this;
    }

    public function getSaveAndNewLabel(): ?string
    {
        return $this->saveAndNewLabel;
    }

    /**
     * The browser checks the HTML attributes of the fields (required, type, min, max, minlength, pattern…) before
     * sending, so a form that the server would refuse does not leave. false: the server alone checks. It always has the
     * last word.
     */
    public function setClientValidation(bool $clientValidation): self
    {
        $this->clientValidation = $clientValidation;

        return $this;
    }

    public function isClientValidation(): bool
    {
        return $this->clientValidation;
    }

    /**
     * What the changes are made to, for the dialog of leaving with unsaved changes ("the visit V-0412"). Null: the label
     * of the record when it has one, else a generic text.
     */
    public function setSubject(?string $subject): self
    {
        $this->subject = $subject;

        return $this;
    }

    public function getSubject(): ?string
    {
        return $this->subject;
    }
}
