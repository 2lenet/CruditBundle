<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Intervention;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

/**
 * The guard of "plan" (lot 3.4.c; a listener since lot 3.3.g PR 2): an intervention is planned with a technician. A
 * listener, not the expression of `guard:`, to give the reason that the status of the record in its form says
 * (RecordStatus: "Assign a technician first.").
 */
#[AsEventListener(event: 'workflow.intervention.guard.plan')]
class TechnicianGuardListener
{
    public function __invoke(GuardEvent $event): void
    {
        $subject = $event->getSubject();
        if ($subject instanceof Intervention && ($subject->getTechnician() ?? '') === '') {
            $event->addTransitionBlocker(new TransitionBlocker('intervention.guard.technician', 'technician'));
        }
    }
}
