<?php

declare(strict_types=1);

namespace App\EventListener;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * A flush at the end of the request of the preview of the status (lot 3.3.g PR 2), as a listener of a project may do
 * it (the last activity of the user…): the values typed, that the preview put in the element, must not be saved.
 */
#[AsEventListener(event: 'kernel.response')]
class FlushAfterPreviewListener
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function __invoke(ResponseEvent $event): void
    {
        if ($event->isMainRequest() && str_ends_with((string) $event->getRequest()->attributes->get('_route'), '_statuspreview')) {
            $this->em->flush();
        }
    }
}
