<?php

declare(strict_types=1);

namespace App\Crudit\Config;

use App\Crudit\Datasource\ClientDatasource;
use App\Entity\Client;
use App\Entity\Intervention;
use App\Enum\Priority;
use App\Form\ClientBatchType;
use App\Form\ClientEditType;
use App\Form\ClientNotesType;
use App\Form\ClientType;
use App\Form\InterventionQuickType;
use App\Form\ReferredClientType;
use App\Security\AllowAllVoter;
use Lle\CruditBundle\Brick\FormBrick\FormConfig;
use Lle\CruditBundle\Brick\SublistBrick\SublistConfig;
use Lle\CruditBundle\Brick\TabBrick\Tab;
use Lle\CruditBundle\Brick\TagBrick\TagConfig;
use Lle\CruditBundle\Brick\TemplateBrick\TemplateConfig;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Crud\AbstractCrudConfig;
use Lle\CruditBundle\Dto\Action\DropdownAction;
use Lle\CruditBundle\Dto\Action\EditAction;
use Lle\CruditBundle\Dto\Action\ItemAction;
use Lle\CruditBundle\Dto\Action\ListAction;
use Lle\CruditBundle\Dto\Action\PrintAction;
use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Dto\Icon;
use Lle\CruditBundle\Dto\Path;
use Lle\CruditBundle\Field\ChoiceField;
use Lle\CruditBundle\Field\ColorField;
use Lle\CruditBundle\Field\MarkdownField;
use Lle\CruditBundle\Field\TelephoneField;
use Lle\CruditBundle\Field\WorkflowField;

/**
 * The clients. The actions show each kind of lot 3.1.a: primary, secondary, a DropdownAction, a print, the menu
 * "More" with a group, a modal without fields (About) and with fields (Send an e-mail), a confirmation, an action
 * refused by a right (shown, disabled: hide_if_disabled is false here), rules of the business (canDelete(),
 * setDisabledReason()), an action of the lines shown beside the edition (setDropdown(false)).
 */
class ClientCrudConfig extends AbstractCrudConfig
{
    public function __construct(ClientDatasource $datasource, private InterventionCrudConfig $interventions)
    {
        $this->datasource = $datasource;
    }

    /**
     * @return array<Field|Field[]>
     */
    public function getFields(string $key): array
    {
        $name = Field::new('name');
        $email = Field::new('email');
        $active = Field::new('active');
        $createdAt = Field::new('createdAt');
        $amount = Field::new('amount');
        $progress = Field::new('progress', 'progress');
        // Above max: danger by default (overMax)
        $budgetUsed = Field::new('budgetUsed', 'progress');
        $status = Field::new('status', ChoiceField::class, [
            'choices' => ['client.status.prospect' => 'prospect', 'client.status.customer' => 'customer', 'client.status.lost' => 'lost'],
            'tones' => ['customer' => 'success', 'lost' => 'danger'],
        ]);
        $notes = Field::new('notes', MarkdownField::class);
        $phone = Field::new('phone', TelephoneField::class);
        $website = Field::new('website', 'url');
        $color = Field::new('color', ColorField::class);
        $blocked = Field::new('blocked', 'bool', ['reverseColors' => true]);
        $tags = Field::new('tags', 'json');
        $referrer = Field::new('referrer');
        // A backed enum, and several values
        $priority = Field::new('priority', ChoiceField::class, [
            'choices' => ['client.priority.low' => Priority::Low, 'client.priority.high' => Priority::High],
            'tones' => ['high' => 'danger'],
        ]);
        $channels = Field::new('channels', ChoiceField::class, [
            'choices' => ['client.channel.email' => 'email', 'client.channel.phone' => 'phone'],
            'tones' => ['phone' => 'info'],
        ]);

        return match ($key) {
            CrudConfigInterface::INDEX => [
                $name, $email, $active, $createdAt, $amount, $progress, $status, $notes, $website, $tags,
            ],
            CrudConfigInterface::SHOW => [
                $name, $email, $active, $createdAt, $amount, $progress, $budgetUsed, $status, $notes, $phone, $website,
                $color, $blocked, $tags, $referrer, $priority, $channels,
            ],
            default => [],
        };
    }

    public function getListActions(): array
    {
        $actions = parent::getListActions();
        $actions['reports'] = DropdownAction::new('action.reports', [
            'group.sales' => [ListAction::new('action.report_month', $this->action('report-month'))],
            [ListAction::new('action.report_custom', $this->action('report-custom'))],
        ], Icon::new('file'));
        $actions['print'] = PrintAction::new();
        $actions['about'] = ListAction::new('action.about', $this->action('about'), Icon::new('info'))
            ->setModal('client/_about_modal.html.twig')
            ->setDropdown(true);
        $actions['archive'] = ListAction::new('action.archive_inactive', $this->action('archive'), Icon::new('delete'))
            ->setDropdown(true)
            ->setGroup('group.maintenance')
            ->setVariant('danger')
            ->setConfirmModal(true);
        // Lot 3.1.c: the batch actions of the SelectionBar: a link, a form in a dialog, a confirmation
        $actions['batch_export'] = ListAction::new('action.batch_export', Path::new('app_client_batch', ['action' => 'export']), Icon::new('download'))
            ->setIsBatch()
            ->setHideLabel(true);
        $actions['batch_custom'] = ListAction::new('action.batch_custom', Path::new('app_client_batch', ['action' => 'custom']), Icon::new('send'))
            ->setIsBatch()
            ->setTemplate('client/_batch_custom_button.html.twig');
        $actions['batch_status'] = ListAction::new('action.batch_status', Path::new('app_client_batch', ['action' => 'status']), Icon::new('edit'))
            ->setIsBatch()
            ->setForm(ClientBatchType::class);
        $actions['batch_message'] = ListAction::new('action.batch_message', Path::new('app_client_batch', ['action' => 'message']), Icon::new('send'))
            ->setIsBatch()
            ->setModal('client/_batch_message_modal.html.twig');
        $actions['batch_archive'] = ListAction::new('action.batch_archive', Path::new('app_client_batch', ['action' => 'archive']), Icon::new('delete'))
            ->setIsBatch()
            ->setVariant('danger')
            ->setConfirmModal(true);
        $actions['purge'] = ListAction::new('action.purge', $this->action('purge'))
            ->setDropdown(true)
            ->setGroup('group.maintenance')
            ->setRole('ROLE_NOBODY');

        return $actions;
    }

    public function getShowActions(): array
    {
        $actions = parent::getShowActions();
        $actions['email'] = ItemAction::new('action.send_email', $this->action('email'), Icon::new('email'))
            ->setModal('client/_email_modal.html.twig');
        $actions['deactivate'] = ItemAction::new('action.deactivate', $this->action('deactivate'))
            ->setDisabledReason(static fn (?object $client): ?string => $client instanceof Client && !$client->isActive() ? 'client.reason.inactive' : null);

        return $actions;
    }

    public function getItemActions(): array
    {
        $actions = parent::getItemActions();
        // A modal: the same action serves every row, each dialog must show its own client
        $actions['note'] = ItemAction::new('action.note', $this->getPath(CrudConfigInterface::SHOW))->setModal('modal/client_note.html.twig');
        // Shown in the line, beside the edition (a button at its label: no icon)
        $actions['deactivate'] = ItemAction::new('action.deactivate', $this->action('deactivate'))
            ->setDropdown(false)
            ->setDisabledReason(static fn (?object $client): ?string => $client instanceof Client && !$client->isActive() ? 'client.reason.inactive' : null);

        return $actions;
    }

    private function action(string $name): Path
    {
        return Path::new('app_client_action', ['action' => $name]);
    }

    protected function getFormType(string $pageKey): ?string
    {
        return $pageKey === CrudConfigInterface::EDIT ? ClientEditType::class : ClientType::class;
    }

    /**
     * The form to edit a client has a title: its sections are titles of level 3 under it.
     */
    public function getBrickConfigs(): array
    {
        $bricks = parent::getBrickConfigs();
        foreach ($bricks[CrudConfigInterface::EDIT] as $brick) {
            if ($brick instanceof FormConfig) {
                $brick->setTitle('client.form.title');
                // A title of the summary of the errors in the domain of the project (the key of Crudit has its own domain)
                $brick->setFlashMessageError('client.form.error');
            }
        }

        return $bricks;
    }

    /**
     * The tabs of the record (lot 3.3.b): a free content with a counter, a form (back to its tab once saved), a
     * sublist (the clients it referred: its pager and its sorting keep the tab), a tab with a role nobody has
     * (AllowAllVoter::NOBODY: not rendered).
     * Lot 3.3.c: the sublist of the referred clients with its total, the action "Edit", the link to the list filtered
     * on the client and the form to add one under it (the counter of the tab is its number of clients); the
     * interventions of the client, with a link to the page that creates one; the planning, a form under the sublist of
     * the interventions (another CRUD than the record: back to the client once added, not to the intervention).
     * Lot 3.3.e: the tags of the client (TagBrick), grouped, and the same without the role to change them.
     */
    public function getTabs(): array
    {
        return [
            'tab.tags' => Tab::new('tab.tags', [TemplateConfig::new(['template' => 'client/_tab_tags.html.twig'])])
                ->setCount(fn (Client $client): int => \count($client->getTags() ?? [])),
            'tab.notes' => FormConfig::new()
                ->setForm(ClientNotesType::class)
                ->setFlashMessageError('crudit.message.error')
                // The server alone checks the notes (a constraint Length): the form keeps `novalidate`, without the controller
                // of validation
                ->setClientValidation(false)
                ->setSuccessRedirectPath($this->getPath(CrudConfigInterface::SHOW)),
            'tab.referred' => Tab::new('tab.referred', [
                SublistConfig::new('referrer', $this)
                    ->setFields([Field::new('name'), Field::new('email')->setEditable(), Field::new('amount')])
                    ->setActions([EditAction::new('action.edit', $this->getPath(CrudConfigInterface::EDIT))])
                    ->setListLink(),
                FormConfig::new(['horizontalForm' => true])
                    ->setForm(ReferredClientType::class)
                    ->setSublist('referrer')
                    ->setTitle('client.form.add_referred'),
            ]),
            'tab.interventions' => Tab::new('tab.interventions', [
                // a sublist refused (its role): not shown, not counted
                SublistConfig::new('referrer', $this)
                    ->setFields([Field::new('name')])
                    ->setRole(AllowAllVoter::NOBODY),
                SublistConfig::new('client', $this->interventions)
                    ->setFields([Field::new('reference'), Field::new('status', WorkflowField::class)])
                    ->setAddPath($this->interventions->getPath(CrudConfigInterface::NEW), 'intervention.new'),
            ]),
            'tab.planning' => Tab::new('tab.planning', [
                SublistConfig::new('client', $this->interventions)
                    // editable here only, not in the CRUD of the interventions; not on a finished one
                    ->setFields([
                        Field::new('reference')->setEditable()->setEditableIf(
                            static fn (Intervention $intervention): bool => $intervention->getStatus() !== 'done',
                        ),
                        Field::new('technician'),
                    ]),
                FormConfig::new(['horizontalForm' => true])
                    ->setForm(InterventionQuickType::class)
                    ->setDataSource($this->interventions->getDatasource())
                    ->setSublist('client')
                    ->setTitle('client.form.plan_intervention'),
            ]),
            // Lot 3.3.e: the tags (grouped, one always refused), and the same without the role to change them (only the tags
            // of the client, as badges)
            'tab.labels' => Tab::new('tab.labels', [
                TagConfig::new($this->getDatasource(), 'app_client_label'),
                TagConfig::new($this->getDatasource(), 'app_client_label', AllowAllVoter::NOBODY)
                    ->setTitle('client.labels.read_only'),
            ])->setCount(fn (Client $client): int => $client->getLabels()->count()),
            'tab.accounting' => Tab::new('tab.accounting', [TemplateConfig::new(['template' => 'client/_tab_accounting.html.twig'])])
                ->setRole(AllowAllVoter::NOBODY),
        ];
    }

    /** The total of the sublist of the referred clients (lot 3.3.c). */
    public function getSublistTotalFields(): array
    {
        return [
            'amount' => ['type' => CrudConfigInterface::SUM, 'field' => Field::new('amount', 'currency')],
        ];
    }

    public function getRootRoute(): string
    {
        return 'app_client';
    }
}
