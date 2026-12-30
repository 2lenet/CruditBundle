<?php

namespace phpunit\Unit\Service;

use Lle\CruditBundle\Service\NavigationStack;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class NavigationStackTest extends TestCase
{
    private const ORDER = 'https://app.example.com/order';

    private Session $session;

    private NavigationStack $stack;

    protected function setUp(): void
    {
        $this->session = new Session(new MockArraySessionStorage());

        $request = Request::create('https://app.example.com/order/1');
        $request->setSession($this->session);
        $requestStack = new RequestStack();
        $requestStack->push($request);

        $this->stack = new NavigationStack($requestStack);
    }

    public function testSameHostUrlIsPushed(): void
    {
        $this->stack->push('https://app.example.com/order');

        self::assertSame('https://app.example.com/order', $this->stack->peek());
    }

    /**
     * The scheme and port are not compared: behind a TLS proxy without trusted_proxies,
     * Symfony sees http on port 80 while the browser sends an https referer.
     */
    #[DataProvider('sameHostUrlProvider')]
    public function testSameHostUrlOfAnotherSchemeOrPortIsPushed(string $url): void
    {
        $this->stack->push($url);

        self::assertSame($url, $this->stack->peek());
    }

    public static function sameHostUrlProvider(): iterable
    {
        yield 'other scheme' => ['http://app.example.com/order'];
        yield 'other port' => ['https://app.example.com:8443/order'];
        yield 'upper case host' => ['https://APP.example.com/order'];
        yield 'query' => ['https://app.example.com?page=2'];
        yield 'host only' => ['https://app.example.com'];
    }

    #[DataProvider('foreignUrlProvider')]
    public function testForeignUrlIsNotPushed(string $url): void
    {
        $this->stack->push(self::ORDER);
        $this->stack->push($url);

        self::assertSame(self::ORDER, $this->stack->peek());
    }

    public static function foreignUrlProvider(): iterable
    {
        yield 'other host' => ['https://evil.example/login'];
        yield 'subdomain' => ['https://evil.app.example.com/order'];
        yield 'host as prefix' => ['https://app.example.com.evil.example/order'];
        yield 'host as user' => ['https://app.example.com@evil.example/order'];
        yield 'relative path' => ['/order'];
        yield 'protocol-relative' => ['//evil.example/login'];
        yield 'backslash' => ['/\\evil.example/login'];
        yield 'tab, read as protocol-relative by browsers' => ["/\t/evil.example/login"];
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'other protocol' => ['ftp://app.example.com/order'];
    }

    /**
     * A request without host (no Host header nor SERVER_NAME): "https:///evil.example" is read by browsers
     * as "https://evil.example".
     */
    public function testUrlIsNotPushedWithoutHost(): void
    {
        $request = new Request();
        $request->setSession($this->session);
        $requestStack = new RequestStack();
        $requestStack->push($request);
        $stack = new NavigationStack($requestStack);

        $stack->push('https:///evil.example/login');

        self::assertSame([], $stack->all());
    }

    public function testForeignOrRelativeUrlAlreadyInSessionIsIgnored(): void
    {
        $this->session->set(
            NavigationStack::SESSION_KEY,
            json_encode([self::ORDER, '/order', 'https://evil.example/login']),
        );

        self::assertSame(self::ORDER, $this->stack->peek());
        self::assertSame([self::ORDER], $this->stack->all());
    }

    #[DataProvider('invalidSessionProvider')]
    public function testInvalidSessionValueIsEmpty(mixed $value): void
    {
        $this->session->set(NavigationStack::SESSION_KEY, $value);

        self::assertSame([], $this->stack->all());
        self::assertNull($this->stack->peek());
    }

    public static function invalidSessionProvider(): iterable
    {
        yield 'json scalar' => ['"https://app.example.com/order"'];
        yield 'json object' => ['{"a": "/order"}'];
        yield 'not json' => ['/order'];
        yield 'not a string' => [['/order']];
    }

    public function testPeekFromReadsTheSessionOfTheRequest(): void
    {
        $this->session->set(
            NavigationStack::SESSION_KEY,
            json_encode([self::ORDER, '/order', 'https://evil.example/login']),
        );
        $request = Request::create('https://app.example.com/order/delete/1', 'POST');
        $request->setSession($this->session);

        self::assertSame(self::ORDER, NavigationStack::peekFrom($request));
    }
}
