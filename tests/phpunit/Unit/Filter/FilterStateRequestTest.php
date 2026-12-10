<?php

declare(strict_types=1);

namespace phpunit\Unit\Filter;

use Lle\CruditBundle\Filter\FilterState;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class FilterStateRequestTest extends TestCase
{
    public function testDataIsReadFromTheRequestOfTheCall(): void
    {
        $requestStack = new RequestStack();
        $filterState = new FilterState([], $this->createMock(Security::class), $requestStack);

        // the service is built before any request: a worker reuses it for the next ones
        self::assertNull($filterState->getData('set', 'filter'));

        $requestStack->push($this->requestWithFilters(['set' => ['filter' => ['value' => 'a']]]));
        self::assertSame(['value' => 'a'], $filterState->getData('set', 'filter'));
    }

    private function requestWithFilters(array $filters): Request
    {
        $session = new Session(new MockArraySessionStorage());
        $session->set('crudit_filters', $filters);

        $request = new Request();
        $request->setSession($session);

        return $request;
    }
}
