<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Security;

use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

trait RoleGrantedTrait
{
    protected ?AuthorizationCheckerInterface $authorizationChecker = null;

    public function isRoleGranted(?string $role, mixed $subject = null): bool
    {
        return $role === null
            || $role === ''
            || $this->authorizationChecker === null
            || $this->authorizationChecker->isGranted($role, $subject);
    }
}
