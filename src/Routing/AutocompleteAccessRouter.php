<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Routing;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\CacheWarmer\WarmableInterface;
use Symfony\Component\Routing\Matcher\RequestMatcherInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Notes in session the autocomplete routes whose URL was generated for the logged-in user,
 * so that the autocomplete action can be called from the pages that display it.
 */
class AutocompleteAccessRouter implements RouterInterface, RequestMatcherInterface, WarmableInterface
{
    public const string SESSION_KEY = 'crudit_autocomplete_routes';

    private const string ROUTE_SUFFIX = '_autocomplete';

    public function __construct(
        protected RouterInterface $router,
        protected RequestStack $requestStack,
        protected TokenStorageInterface $tokenStorage,
    ) {
    }

    public static function isNoted(Request $request, string $route): bool
    {
        if (!$request->hasSession()) {
            return false;
        }

        return in_array($route, (array)$request->getSession()->get(self::SESSION_KEY, []), true);
    }

    public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
    {
        $url = $this->router->generate($name, $parameters, $referenceType);

        if (str_ends_with($name, self::ROUTE_SUFFIX)) {
            $this->note($name);
        }

        return $url;
    }

    public function setContext(RequestContext $context): void
    {
        $this->router->setContext($context);
    }

    public function getContext(): RequestContext
    {
        return $this->router->getContext();
    }

    public function getRouteCollection(): RouteCollection
    {
        return $this->router->getRouteCollection();
    }

    public function match(string $pathinfo): array
    {
        return $this->router->match($pathinfo);
    }

    public function matchRequest(Request $request): array
    {
        if ($this->router instanceof RequestMatcherInterface) {
            return $this->router->matchRequest($request);
        }

        return $this->router->match($request->getPathInfo());
    }

    public function warmUp(string $cacheDir, ?string $buildDir = null): array
    {
        if ($this->router instanceof WarmableInterface) {
            return $this->router->warmUp($cacheDir, $buildDir);
        }

        return [];
    }

    private function note(string $route): void
    {
        // Only during an HTTP request of a logged-in user: not in commands, messages or e-mails.
        $request = $this->requestStack->getMainRequest();
        if ($request === null || !$request->hasSession() || $this->tokenStorage->getToken()?->getUser() === null) {
            return;
        }

        $session = $request->getSession();
        $routes = (array)$session->get(self::SESSION_KEY, []);
        if (!in_array($route, $routes, true)) {
            $routes[] = $route;
            $session->set(self::SESSION_KEY, $routes);
        }
    }
}
