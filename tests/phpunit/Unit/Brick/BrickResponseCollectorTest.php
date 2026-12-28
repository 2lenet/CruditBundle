<?php

declare(strict_types=1);

namespace phpunit\Unit\Brick;

use Lle\CruditBundle\Brick\BrickResponseCollector;
use Lle\CruditBundle\Contracts\BrickResponseInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class BrickResponseCollectorTest extends TestCase
{
    public function testResetDropsTheResponsesOfAFailedRequest(): void
    {
        $leaked = $this->createMock(BrickResponseInterface::class);
        $leaked->expects(self::never())->method('handle');

        $collector = new BrickResponseCollector();
        $collector->add($leaked);

        // the request failed between add() and handle(), the kernel resets the services
        $collector->reset();

        $response = new Response('next user');
        self::assertSame($response, $collector->handle(new Request(), $response));
    }
}
