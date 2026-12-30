<?php

declare(strict_types=1);

namespace App\Controller;

use App\Crudit\Config\ClientRecordCrudConfig;
use Lle\CruditBundle\Controller\AbstractCrudController;
use Lle\CruditBundle\Controller\TraitCrudController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The record of a client that is its own form (lot 3.3.g).
 */
#[Route('/client-record')]
class ClientRecordController extends AbstractCrudController
{
    use TraitCrudController;

    public function __construct(ClientRecordCrudConfig $config)
    {
        $this->config = $config;
    }
}
