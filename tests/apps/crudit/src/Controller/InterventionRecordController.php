<?php

declare(strict_types=1);

namespace App\Controller;

use App\Crudit\Config\InterventionRecordCrudConfig;
use Lle\CruditBundle\Controller\AbstractCrudController;
use Lle\CruditBundle\Controller\TraitCrudController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The record of an intervention that is its own form, with its workflow (lot 3.3.g).
 */
#[Route('/intervention-record')]
class InterventionRecordController extends AbstractCrudController
{
    use TraitCrudController;

    public function __construct(InterventionRecordCrudConfig $config)
    {
        $this->config = $config;
    }
}
