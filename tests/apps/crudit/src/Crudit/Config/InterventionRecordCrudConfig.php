<?php

declare(strict_types=1);

namespace App\Crudit\Config;

use App\Entity\Intervention;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Dto\Action\AbstractAction;

/**
 * The record of an intervention that is its own form (lot 3.3.g), on /intervention-record, with its workflow: a done or
 * cancelled intervention is locked (the reason of "Edit"). A transition that locks it, or opens it again, loads the
 * page again (the record read, or the form).
 */
class InterventionRecordCrudConfig extends InterventionCrudConfig
{
    public function getShowMode(): string
    {
        return CrudConfigInterface::SHOW_MODE_FORM;
    }

    public function getShowActions(): array
    {
        $actions = parent::getShowActions();
        $edit = $actions[CrudConfigInterface::ACTION_EDIT];
        \assert($edit instanceof AbstractAction);
        $edit->setDisabledReason(static fn (?object $intervention): ?string => $intervention instanceof Intervention
            && \in_array($intervention->getStatus(), ['done', 'cancelled'], true) ? 'intervention.reason.closed' : null);

        return $actions;
    }

    public function getRootRoute(): string
    {
        return 'app_interventionrecord';
    }
}
