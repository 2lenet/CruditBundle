<?php

declare(strict_types=1);

namespace Lle\CruditBundle\Brick\TagBrick;

use Lle\CruditBundle\Brick\AbstractBasicBrickFactory;
use Lle\CruditBundle\Contracts\BrickConfigInterface;
use Lle\CruditBundle\Dto\BrickView;
use Lle\CruditBundle\Exception\CruditException;
use Lle\CruditBundle\Resolver\ResourceResolver;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * The view of the tags of a record (lot 3.3.e). The datasource gives ['tags' => …, 'currentTags' => …] (getTags() or the
 * method of TagConfig): `tags` is a list of tags, or of groups (label => list of tags), or both; `currentTags` the tags
 * of the record. The view has groups [{label: ?string, tags: [{id, label, active, url}]}]: the tags without a group
 * make one group without a label, where the first of them is (a group under the key '' too). With the role editRole (or
 * without editRole, or an empty one): every tag, its address and the token; without it, only the tags of the record (the groups left empty are removed).
 */
class TagFactory extends AbstractBasicBrickFactory
{
    public function __construct(
        ResourceResolver $resourceResolver,
        RequestStack $requestStack,
        private AuthorizationCheckerInterface $authorizationChecker,
        private UrlGeneratorInterface $urlGenerator,
        private CsrfTokenManagerInterface $csrfTokenManager,
        private PropertyAccessorInterface $propertyAccessor,
    ) {
        parent::__construct($resourceResolver, $requestStack);
    }

    public function support(BrickConfigInterface $brickConfigurator): bool
    {
        return (TagConfig::class === get_class($brickConfigurator));
    }

    public function buildView(BrickConfigInterface $brickConfigurator): BrickView
    {
        $view = new BrickView($brickConfigurator);
        if ($brickConfigurator instanceof TagConfig) {
            $config = $brickConfigurator->getConfig($this->getRequest());
            $objectId = $this->getRequest()->attributes->get('id');
            $resource = $brickConfigurator->getDatasource()->get($objectId);
            if (!$resource) {
                throw new CruditException(
                    sprintf(
                        "Resource %s of class %s not found",
                        $this->getRequest()->attributes->get("id", "NO_ID"),
                        $brickConfigurator->getDatasource()->getClassName()
                    )
                );
            }

            $data = $brickConfigurator->getTagsMethod()
                ? $brickConfigurator->getDatasource()->{$brickConfigurator->getTagsMethod()}($resource)
                : $brickConfigurator->getDatasource()->getTags($resource);

            $editRole = $brickConfigurator->getEditRole();
            // No role (null, or '' as in 1.x): editable by everyone
            $editable = null === $editRole || '' === $editRole || $this->authorizationChecker->isGranted($editRole);

            $view
                ->setTemplate($brickConfigurator->getTemplate() ?? '@LleCrudit/brick/tag')
                ->setConfig($config)
                ->setData([
                    'resource' => $resource,
                    'groups' => $this->groups(
                        $data['tags'] ?? [],
                        $data['currentTags'] ?? [],
                        $editable,
                        $brickConfigurator->getEditRoute(),
                        $objectId,
                    ),
                    'editable' => $editable,
                    'token' => $editable ? $this->csrfTokenManager->getToken(TagConfig::TOKEN_ID)->getValue() : null,
                    'title' => $brickConfigurator->getTitle(),
                    'titleCss' => $brickConfigurator->getTitleCss(),
                ]);
        }

        return $view;
    }

    /**
     * @return list<array{label: ?string, tags: list<array{id: mixed, label: string, active: bool, url: ?string}>}>
     */
    private function groups(iterable $tags, iterable $currentTags, bool $editable, string $route, mixed $objectId): array
    {
        $current = is_array($currentTags) ? array_values($currentTags) : iterator_to_array($currentTags, false);
        $currentIds = array_map(fn (mixed $tag): string => (string) $this->idOf($tag), $current);

        // The tags without a group: one group without a label, where the first of them is
        $groups = [];
        $loose = [];
        $loosePosition = null;
        foreach ($tags as $key => $tag) {
            if (is_iterable($tag) && '' !== (string) $key) {
                $groups[] = ['label' => (string) $key, 'tags' => $this->tags($tag, $current, $currentIds, $editable, $route, $objectId)];
            } elseif (is_iterable($tag)) {
                // A group without a label (the key '', a tag without a category): its tags are without a group
                $loosePosition ??= \count($groups);
                foreach ($tag as $looseTag) {
                    $loose[] = $looseTag;
                }
            } else {
                $loosePosition ??= \count($groups);
                $loose[] = $tag;
            }
        }
        if (null !== $loosePosition) {
            $group = ['label' => null, 'tags' => $this->tags($loose, $current, $currentIds, $editable, $route, $objectId)];
            array_splice($groups, $loosePosition, 0, [$group]);
        }

        return array_values(array_filter($groups, static fn (array $group): bool => [] !== $group['tags']));
    }

    /**
     * @param array<mixed> $current
     * @param array<string> $currentIds
     *
     * @return list<array{id: mixed, label: string, active: bool, url: ?string}>
     */
    private function tags(iterable $tags, array $current, array $currentIds, bool $editable, string $route, mixed $objectId): array
    {
        $result = [];
        foreach ($tags as $tag) {
            $id = $this->idOf($tag);
            // The same object, else the same id (currentTags may hold other instances of the tag)
            $active = in_array($tag, $current, true) || (null !== $id && in_array((string) $id, $currentIds, true));
            if (!$editable && !$active) {
                continue;
            }
            $result[] = [
                'id' => $id,
                'label' => $tag instanceof \Stringable || is_scalar($tag) ? (string) $tag : (string) $id,
                'active' => $active,
                'url' => $editable ? $this->urlGenerator->generate($route, ['id' => $objectId, 'tag' => $id]) : null,
            ];
        }

        return $result;
    }

    private function idOf(mixed $tag): mixed
    {
        if (is_object($tag) && $this->propertyAccessor->isReadable($tag, 'id')) {
            return $this->propertyAccessor->getValue($tag, 'id');
        }

        return is_scalar($tag) ? $tag : null;
    }
}
