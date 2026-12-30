<?php

namespace Lle\CruditBundle\Twig;

use Doctrine\ORM\EntityManagerInterface;
use Lle\CruditBundle\Builder\MenuBuilder;
use Lle\CruditBundle\Contracts\LayoutElementInterface;
use Lle\CruditBundle\Menu\ActiveMenuMatcher;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Workflow\Registry;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

class CruditExtension extends AbstractExtension
{
    public function __construct(
        private MenuBuilder $menuBuilder,
        private RouterInterface $router,
        private EntityManagerInterface $em,
        private ParameterBagInterface $parameterBag,
        private Registry $workflowRegistry,
        private ActiveMenuMatcher $activeMenuMatcher,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('crudit_menu_items', [$this, 'menuItems']),
            new TwigFunction('crudit_menu_active', [$this, 'menuIsActive']),
            new TwigFunction('crudit_add_connect_profile_link', [$this, 'addConnectProfileLink']),
            new TwigFunction('crudit_exit_impersonation_path', [$this, 'getExitImpersonationPath']),
            new TwigFunction('get_workflow_names', $this->getWorkflowNames(...))
        ];
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('json_decode', [$this, 'jsonDecode']),
            new TwigFilter("get_crudit_routename", [$this, "getCruditRoutename"]),
            new TwigFilter('get_crudit_routename_key_object', [$this, 'getCruditRouteNameForKeyByObject']),
            new TwigFilter('get_crudit_routename_key_field', [$this, 'getCruditRouteNameForKeyByField']),
            new TwigFilter('crudit_safe_url', self::safeUrl(...)),
        ];
    }

    /**
     * The URL if it can be a link: http or https with a host, trimmed. Null otherwise ("javascript:", "data:",
     * "//host", "www.example.com"...), so that a saved value cannot run a script when clicked.
     */
    public static function safeUrl(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $url = trim($value);
        if (preg_match('#^https?://#i', $url) !== 1) {
            return null;
        }

        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $url : null;
    }

    /** @return LayoutElementInterface[] the menu shown to the user (granted elements, no empty heading) */
    public function menuItems(string $navid): array
    {
        return $this->menuBuilder->build($navid);
    }

    public function menuIsActive(LayoutElementInterface $item, Request $request): bool
    {
        return $this->activeMenuMatcher->isActive($item, $request);
    }

    public function jsonDecode(string $value): mixed
    {
        return json_decode($value, true);
    }

    public function getCruditRoutename(object $value): ?string
    {
        $class = (new \ReflectionClass($value))->getShortName();

        $route = 'app_crudit_' . strtolower($class);

        try {
            $this->router->generate($route . '_index');
        } catch (RouteNotFoundException $e) {
            return null;
        }

        return $route . '_show';
    }

    public function getCruditRouteNameForKeyByObject(object $value, string $key, array $params = []): ?string
    {
        return $this->routeOfCrud((new \ReflectionClass($value))->getShortName(), $key, $params);
    }

    public function getCruditRouteNameForKeyByField(object $item, string $field, string $key): ?string
    {
        $metadata = $this->em->getClassMetadata(get_class($item));

        $association = $metadata->getAssociationMapping($field);
        $targetEntity = $association['targetEntity'];

        $entityParts = explode('\\', $targetEntity);

        return $this->routeOfCrud(end($entityParts), $key);
    }

    /**
     * The route `<key>` of the CRUD of an entity: app_crudit_<entity>_<key> (the name given by the generated controllers),
     * else, for the keys the editors ask (editdata, autocomplete), app_<entity>_<key> (a controller with the names of
     * Symfony). Null when none exists.
     */
    private function routeOfCrud(string $entity, string $key, array $params = []): ?string
    {
        $prefixes = in_array($key, ['editdata', 'autocomplete'], true) ? ['app_crudit_', 'app_'] : ['app_crudit_'];
        foreach ($prefixes as $prefix) {
            $route = $prefix . strtolower($entity) . '_' . $key;
            try {
                $this->router->generate($route, $params);

                return $route;
            } catch (RouteNotFoundException) {
                // the next name
            }
        }

        return null;
    }

    public function addConnectProfileLink(): bool
    {
        /** @var bool $result */
        $result = $this->parameterBag->get('lle_crudit.add_connect_profile_link');

        return $result;
    }

    public function getExitImpersonationPath(): string
    {
        /** @var string $result */
        $result = $this->parameterBag->get('lle_crudit.exit_impersonation_path');

        return $result;
    }

    public function getWorkflowNames(object $subject): array
    {
        $workflows = $this->workflowRegistry->all($subject);

        $result = [];
        foreach ($workflows as $workflow) {
            $result[] = $workflow->getName();
        }

        return $result;
    }
}
