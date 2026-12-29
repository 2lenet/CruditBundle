<?php

namespace phpunit\Unit\EventListener;

use Lle\CruditBundle\EventListener\KernelRequestListener;
use Lle\CruditBundle\Service\NavigationStack;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

class KernelRequestListenerTest extends TestCase
{
    public function testSameHostRefererIsPushed(): void
    {
        $session = $this->startedSession();

        $this->handle($this->request('https://app.example.com/order', $session));

        self::assertSame(['https://app.example.com/order'], $this->stack($session));
    }

    public function testForeignRefererIsNotPushed(): void
    {
        $session = $this->startedSession();

        $this->handle($this->request('https://evil.example/login', $session));

        self::assertSame([], $this->stack($session));
    }

    public function testSubRequestIsIgnored(): void
    {
        $session = $this->startedSession();

        $this->handle($this->request('https://app.example.com/order', $session), HttpKernelInterface::SUB_REQUEST);

        self::assertSame([], $this->stack($session));
    }

    /**
     * A visitor without session (public page): no session is started for the navigation stack.
     */
    public function testNoSessionIsStartedWithoutPreviousSession(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $request = $this->request('https://app.example.com/order', $session, previousSession: false);

        $this->handle($request);

        self::assertFalse($session->isStarted());
    }

    /**
     * Delete and workflow are links sent in POST: they go back to the page they were clicked on.
     */
    #[DataProvider('postRouteProvider')]
    public function testRefererOfPostIsPushedOnlyForDeleteAndWorkflow(string $route, array $expected): void
    {
        $session = $this->startedSession();
        $request = $this->request('https://app.example.com/order/show/1', $session);
        $request->setMethod('POST');
        $request->attributes->set('_route', $route);

        $this->handle($request);

        self::assertSame($expected, $this->stack($session));
    }

    public static function postRouteProvider(): iterable
    {
        yield 'delete' => ['app_crudit_orderline_delete', ['https://app.example.com/order/show/1']];
        yield 'workflow' => ['app_crudit_order_workflowtransition', ['https://app.example.com/order/show/1']];
        yield 'form' => ['app_crudit_order_edit', []];
    }

    private function startedSession(): Session
    {
        $session = new Session(new MockArraySessionStorage());
        $session->start();

        return $session;
    }

    private function request(string $referer, Session $session, bool $previousSession = true): Request
    {
        $cookies = $previousSession ? [$session->getName() => 'session-id'] : [];
        $request = Request::create('https://app.example.com/order/1', 'GET', [], $cookies, [], [
            'HTTP_REFERER' => $referer,
            'HTTP_SEC_FETCH_DEST' => 'document',
        ]);
        $request->setSession($session);

        return $request;
    }

    private function handle(Request $request, int $type = HttpKernelInterface::MAIN_REQUEST): void
    {
        $requestStack = new RequestStack();
        $requestStack->push($request);

        $listener = new KernelRequestListener(
            new ParameterBag(['lle_crudit.ignore_referer_routes' => []]),
            new NavigationStack($requestStack),
        );

        $listener->onKernelRequest(new RequestEvent($this->createMock(HttpKernelInterface::class), $request, $type));
    }

    /**
     * @return list<string>
     */
    private function stack(Session $session): array
    {
        return json_decode($session->get(NavigationStack::SESSION_KEY, '[]'), true);
    }
}
