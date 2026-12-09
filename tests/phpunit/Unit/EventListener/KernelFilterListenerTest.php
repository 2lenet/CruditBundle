<?php

namespace phpunit\Unit\EventListener;

use Lle\CruditBundle\Contracts\FilterSetInterface;
use Lle\CruditBundle\EventListener\KernelFilterListener;
use Lle\CruditBundle\Filter\FilterState;
use Lle\CruditBundle\Filter\FilterType\StringFilterType;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

class KernelFilterListenerTest extends TestCase
{
    /**
     * A user logged in by "remember me" after closing the browser has no session cookie:
     * the default filters and the filters of the URL (shared link, bookmark) still apply.
     */
    public function testFiltersApplyWithoutSessionCookie(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $request = Request::create('https://app.example.com/order', 'GET', ['filter_order_name_value' => 'Smith']);
        $request->setSession($session);

        $this->handle($request);

        self::assertSame([
            'order' => [
                'status' => ['op' => 'eq', 'value' => 'open'],
                'name' => ['value' => 'Smith'],
            ],
        ], $session->get('crudit_filters'));
    }

    public function testSubRequestIsIgnored(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $request = Request::create('https://app.example.com/order', 'GET', ['filter_order_name_value' => 'Smith']);
        $request->setSession($session);

        $this->handle($request, HttpKernelInterface::SUB_REQUEST);

        self::assertFalse($session->has('crudit_filters'));
    }

    /**
     * Without session (none configured), the filters are not handled instead of throwing SessionNotFoundException.
     */
    public function testRequestWithoutSessionIsIgnored(): void
    {
        $request = Request::create('https://app.example.com/order', 'GET', ['filter_order_name_value' => 'Smith']);

        $this->handle($request);

        self::assertFalse($request->hasSession());
    }

    private function handle(Request $request, int $type = HttpKernelInterface::MAIN_REQUEST): void
    {
        $requestStack = new RequestStack();
        $requestStack->push($request);

        $filterState = new FilterState([$this->filterSet()], $this->createMock(Security::class), $requestStack);
        $listener = new KernelFilterListener($filterState);

        $event = new ControllerEvent(
            $this->createMock(HttpKernelInterface::class),
            fn() => null,
            $request,
            $type,
        );
        $listener->onKernelController($event);
    }

    private function filterSet(): FilterSetInterface
    {
        return new class implements FilterSetInterface {
            public function getFilters(): array
            {
                return [
                    StringFilterType::new('status')->setDefault(['op' => 'eq', 'value' => 'open']),
                    StringFilterType::new('name'),
                ];
            }

            public function getNumberDisplayed(): int
            {
                return 2;
            }

            public function getId(): string
            {
                return 'order';
            }
        };
    }
}
