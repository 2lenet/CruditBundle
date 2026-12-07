<?php

namespace Lle\CruditBundle\Twig;

use Doctrine\ORM\EntityManagerInterface;
use Lle\CruditBundle\Contracts\FilterTypeInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class RouteFilteredLinkExtension extends AbstractExtension
{
    public const MAX_FILTER_IDS = 100;

    private RouterInterface $router;
    private EntityManagerInterface $em;

    public function __construct(RouterInterface $router, EntityManagerInterface $em)
    {
        $this->router = $router;
        $this->em = $em;
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('crudit_route_filtered_link', [$this, 'getRouteFilteredLink']),
            new TwigFunction('entity_id_to_tomselect', [$this, 'getEntityIdToTomselect']),
            new TwigFunction('entity_ids_to_tomselect', [$this, 'getEntityIdsToTomselect']),
        ];
    }

    public function getRouteFilteredLink(string $entity, array $filters): string
    {
        $route = 'app_crudit_' . $entity . '_index';

        $parameters = [];
        foreach ($filters as $field => $filter) {
            $filterName = 'filter_' . $entity . '_' . $field;

            if (!array_key_exists('op', $filter)) {
                $parameters[$filterName . '_op'] = FilterTypeInterface::OPERATOR_EQUAL;
            }

            foreach ($filter as $key => $value) {
                $parameters[$filterName . '_' . $key] = $value;
            }
        }

        $parameters[$entity . '_offset'] = 0;

        return $this->router->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_PATH);
    }

    /**
     * Tom Select items of the entities selected in an entity filter.
     * The value comes from the URL or the session: only numeric ids are kept,
     * at most MAX_FILTER_IDS, read in one query; unknown ids are ignored.
     *
     * @return list<array{id: int, text: string}>
     */
    public function getEntityIdsToTomselect(mixed $value, string $class): array
    {
        if (!is_string($value) && !is_int($value)) {
            return [];
        }

        $ids = [];
        foreach (explode(',', (string)$value) as $id) {
            $id = trim($id);
            if (ctype_digit($id)) {
                $ids[(int)$id] = (int)$id;
            }
        }
        $ids = array_slice(array_values($ids), 0, self::MAX_FILTER_IDS);

        if (!$ids) {
            return [];
        }

        /** @var class-string $class */
        $entities = [];
        foreach ($this->em->getRepository($class)->findBy(['id' => $ids]) as $entity) {
            if (method_exists($entity, 'getId')) {
                $entities[$entity->getId()] = $entity;
            }
        }

        $items = [];
        foreach ($ids as $id) {
            if (isset($entities[$id])) {
                /** @var \Stringable $entity */
                $entity = $entities[$id];
                $items[] = [
                    'id' => $id,
                    'text' => (string)$entity,
                ];
            }
        }

        return $items;
    }

    public function getEntityIdToTomselect(int $id, string $class): array
    {
        /** @var class-string $class */
        /** @var \Stringable $item */
        $item = $this->em->find($class, $id);

        return [
            'id' => $id,
            'text' => (string)$item,
        ];
    }
}
