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

    public function testRelativePathIsPushed(): void
    {
        $this->stack->push('/order');

        self::assertSame('/order', $this->stack->peek());
    }

    #[DataProvider('foreignUrlProvider')]
    public function testForeignUrlIsNotPushed(string $url): void
    {
        $this->stack->push('/order');
        $this->stack->push($url);

        self::assertSame('/order', $this->stack->peek());
    }

    public static function foreignUrlProvider(): iterable
    {
        yield 'other host' => ['https://evil.example/login'];
        yield 'subdomain' => ['https://evil.app.example.com/order'];
        yield 'host as prefix' => ['https://app.example.com.evil.example/order'];
        yield 'other scheme' => ['http://app.example.com/order'];
        yield 'other port' => ['https://app.example.com:8443/order'];
        yield 'protocol-relative' => ['//evil.example/login'];
        yield 'backslash' => ['/\\evil.example/login'];
        yield 'javascript' => ['javascript:alert(1)'];
    }

    public function testForeignUrlAlreadyInSessionIsIgnored(): void
    {
        $this->session->set(NavigationStack::SESSION_KEY, json_encode(['/order', 'https://evil.example/login']));

        self::assertSame('/order', $this->stack->peek());
        self::assertSame(['/order'], $this->stack->all());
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
        $this->session->set(NavigationStack::SESSION_KEY, json_encode(['/order', 'https://evil.example/login']));
        $request = Request::create('https://app.example.com/order/delete/1', 'POST');
        $request->setSession($this->session);

        self::assertSame('/order', NavigationStack::peekFrom($request));
    }
}
