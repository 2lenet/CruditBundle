<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Service;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class NavigationStack
{
    public const SESSION_KEY = 'lle_crudit_referers';
    private const MAX_SIZE = 20;

    public function __construct(
        protected RequestStack $requestStack,
    ) {
    }

    public function push(string $url): void
    {
        $request = $this->requestStack->getMainRequest();
        if ($request === null || !self::isSameHost($url, $request)) {
            return;
        }

        $stack = $this->all();

        if (!empty($stack) && end($stack) === $url) {
            return;
        }

        $stack[] = $url;

        while (count($stack) > self::MAX_SIZE) {
            array_shift($stack);
        }

        $this->save($stack);
    }

    /**
     * Removes the last entry if it matches $url (back-navigation scenario).
     * Returns true if an entry was removed.
     */
    public function removeIfLast(string $url): bool
    {
        $stack = $this->all();

        if (!empty($stack) && end($stack) === $url) {
            array_pop($stack);
            $this->save($stack);

            return true;
        }

        return false;
    }

    public function peek(): ?string
    {
        $stack = $this->all();

        return !empty($stack) ? end($stack) : null;
    }

    /**
     * @return list<string>
     */
    public function all(): array
    {
        $request = $this->requestStack->getMainRequest();

        return $request === null ? [] : self::read($request);
    }

    /**
     * The last page of the stack, read from the session of $request (for a controller without the service).
     */
    public static function peekFrom(Request $request): ?string
    {
        $stack = self::read($request);

        return !empty($stack) ? end($stack) : null;
    }

    /**
     * The stack in session, without the entries of another host (sessions filled before this check)
     * nor a value that is not a list of strings.
     *
     * @return list<string>
     */
    private static function read(Request $request): array
    {
        if (!$request->hasSession()) {
            return [];
        }

        $value = $request->getSession()->get(self::SESSION_KEY, '[]');
        $stack = is_string($value) ? json_decode($value, true) : null;
        if (!is_array($stack) || !array_is_list($stack)) {
            return [];
        }

        return array_values(array_filter(
            $stack,
            fn(mixed $url) => is_string($url) && self::isSameHost($url, $request)
        ));
    }

    /**
     * An absolute http(s) URL of the host of $request. The referer is always absolute, so a path is refused.
     * The scheme and port are not compared: behind a TLS proxy without trusted_proxies, Symfony sees
     * "http://host:80" while the browser sends "https://host". The host must be followed by a port, "/", "?",
     * "#" or the end, so that "https://host.evil.example" or "https://host@evil.example" are refused.
     */
    private static function isSameHost(string $url, Request $request): bool
    {
        // Without host, the pattern would accept "https:///evil.example", read as "https://evil.example".
        if ($request->getHost() === '') {
            return false;
        }

        $pattern = '~^https?://' . preg_quote($request->getHost(), '~') . '(:\d+)?([/?#]|\z)~i';

        return preg_match($pattern, $url) === 1;
    }

    /**
     * @param list<string> $stack
     */
    private function save(array $stack): void
    {
        $request = $this->requestStack->getMainRequest();
        if ($request === null || !$request->hasSession()) {
            return;
        }

        $request->getSession()->set(self::SESSION_KEY, json_encode($stack));
    }
}
