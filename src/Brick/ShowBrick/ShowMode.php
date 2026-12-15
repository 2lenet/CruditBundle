<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Brick\ShowBrick;

use Lle\CruditBundle\Action\ActionResolver;
use Lle\CruditBundle\Action\ActionState;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * How a record is shown (lot 3.3.g): the form to edit it (CrudConfigInterface::getShowMode() 'form', the bricks of
 * SHOW_FORM), when the user may edit it; else it is read. The rules are those of "Edit" on the record:
 * - the role ROLE_<CRUD>_EDIT refused for the element: read, with the reason (whatever hideIfDisabled);
 * - the action "Edit" of getShowActions() disabled (setDisabledReason(), canEdit() of the element): read, with its
 *   reason; hidden (displayIf()): read, without reason, the action has no sense here;
 * - without an action "Edit" on the record, the role decides alone.
 */
class ShowMode
{
    /** @var \WeakMap<CrudConfigInterface, bool> whether a CRUD has the page SHOW_FORM: getBrickConfigs() builds every page */
    private \WeakMap $hasForm;

    public function __construct(
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly ActionResolver $actionResolver,
        private readonly RequestStack $requestStack,
    ) {
        $this->hasForm = new \WeakMap();
    }

    public function resolve(CrudConfigInterface $crudConfig, object $resource): ShowModeDecision
    {
        if (
            $crudConfig->getShowMode() !== CrudConfigInterface::SHOW_MODE_FORM
            || !($this->hasForm[$crudConfig] ??= isset($crudConfig->getBrickConfigs()[CrudConfigInterface::SHOW_FORM]))
        ) {
            return ShowModeDecision::read();
        }

        $role = sprintf('ROLE_%s_%s', $crudConfig->getName(), CrudConfigInterface::EDIT);
        if (!$this->authorizationChecker->isGranted($role, $resource)) {
            return ShowModeDecision::readOnly(ActionState::REASON_FORBIDDEN, 'LleCruditBundle');
        }

        $edit = $crudConfig->getShowActions()[CrudConfigInterface::ACTION_EDIT] ?? null;
        if ($edit !== null) {
            $state = $this->actionResolver->resolve($edit, $resource, $this->requestStack->getCurrentRequest());
            if (!$state->visible) {
                return ShowModeDecision::read();
            }
            if ($state->isDisabled()) {
                /** @var string $reason */
                $reason = $state->reason;

                return ShowModeDecision::readOnly($reason, $state->getReasonDomain());
            }
        }

        return ShowModeDecision::form();
    }
}
