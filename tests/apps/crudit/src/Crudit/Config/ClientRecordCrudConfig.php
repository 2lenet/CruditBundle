<?php

declare(strict_types=1);

namespace App\Crudit\Config;

use App\Entity\Client;
use Lle\CruditBundle\Brick\FormBrick\FormConfig;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Dto\Action\AbstractAction;

/**
 * The record of a client that is its own form (lot 3.3.g), on /client-record: the clients in mode form, with the
 * sections Identity and Contact of the edit form (Details and the section of ClientEditType are left out), then the
 * tabs of the clients. A blocked client is locked (the reason of "Edit"); an inactive one cannot be edited
 * (AllowAllVoter::RECORD_EDIT): both are read, with the reason. Its edit page offers "Save and create a new item"
 * (setSaveAndNew(true)), to whom may create (ROLE_CLIENTRECORD_NEW, refused to bob by AllowAllVoter).
 */
class ClientRecordCrudConfig extends ClientCrudConfig
{
    public function getShowMode(): string
    {
        return CrudConfigInterface::SHOW_MODE_FORM;
    }

    public function getShowFormSections(): array
    {
        return ['identity', 'contact'];
    }

    public function getShowActions(): array
    {
        $actions = parent::getShowActions();
        $edit = $actions[CrudConfigInterface::ACTION_EDIT];
        \assert($edit instanceof AbstractAction);
        $edit->setDisabledReason(static fn (?object $client): ?string => $client instanceof Client && $client->getBlocked() ? 'client.reason.locked' : null);

        return $actions;
    }

    public function getRootRoute(): string
    {
        return 'app_clientrecord';
    }

    public function getBrickConfigs(): array
    {
        $bricks = parent::getBrickConfigs();
        foreach ($bricks[CrudConfigInterface::EDIT] ?? [] as $brick) {
            if ($brick instanceof FormConfig) {
                $brick->setSaveAndNew(true);
            }
        }

        return $bricks;
    }
}
