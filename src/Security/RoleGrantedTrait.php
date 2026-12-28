<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Security;

use Lle\CruditBundle\Brick\FormBrick\FormConfig;
use Lle\CruditBundle\Contracts\BrickConfigInterface;

/**
 * For the classes that have an AuthorizationCheckerInterface in their property $authorizationChecker.
 */
trait RoleGrantedTrait
{
    public function isRoleGranted(?string $role, mixed $subject = null): bool
    {
        return $role === null || $role === '' || $this->authorizationChecker->isGranted($role, $subject);
    }

    /**
     * Role of a brick inside another one (tab...). The role of a form brick is checked by FormFactory
     * with the resource, like its template: a voter may only grant it for this resource.
     */
    public function isChildRoleGranted(BrickConfigInterface $brickConfig): bool
    {
        return get_class($brickConfig) === FormConfig::class || $this->isRoleGranted($brickConfig->getRole());
    }
}
