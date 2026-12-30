<?php

declare(strict_types=1);

namespace phpunit\Unit\Brick;

use Lle\CruditBundle\Brick\TagBrick\TagConfig;
use Lle\CruditBundle\Brick\TagBrick\TagFactory;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Resolver\ResourceResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * The view of the tags of a record (lot 3.3.e): the groups of the datasource, the tags without a group together, the
 * state of each tag (the same object or the same id), its address; without the role, the tags of the record only.
 */
class TagFactoryTest extends TestCase
{
    public function testTheGroupsTheStateAndTheAddressOfEachTag(): void
    {
        [$lift, $scaffold, $night, $key] = [new TagStub(1, 'Lift'), new TagStub(2, 'Scaffold'), new TagStub(3, 'Night work'), new TagStub(4, 'Key holder')];
        $data = $this->build(
            ['Equipment' => [$lift, $scaffold], $key, 'Site' => [$night]],
            // Another instance of "Night work": the same id
            [$lift, new TagStub(3, 'Night work')],
            [],
        );

        self::assertTrue($data['editable']);
        self::assertSame('token-of-crudit_tag', $data['token']);
        self::assertSame(['Equipment', null, 'Site'], array_column($data['groups'], 'label'), 'the tags without a group where the first of them is');
        self::assertSame(
            [['Lift', true], ['Scaffold', false]],
            array_map(static fn (array $tag): array => [$tag['label'], $tag['active']], $data['groups'][0]['tags']),
        );
        self::assertTrue($data['groups'][2]['tags'][0]['active'], 'the same id');
        self::assertFalse($data['groups'][1]['tags'][0]['active']);
        self::assertSame('/tag/12/4', $data['groups'][1]['tags'][0]['url']);
        self::assertSame(4, $data['groups'][1]['tags'][0]['id']);
    }

    public function testWithoutTheRoleOnlyTheTagsOfTheRecord(): void
    {
        $lift = new TagStub(1, 'Lift');
        $data = $this->build(['Equipment' => [$lift, new TagStub(2, 'Scaffold')], 'Site' => [new TagStub(3, 'Night work')]], [$lift], [], 'ROLE_TAG');

        self::assertFalse($data['editable']);
        self::assertNull($data['token']);
        self::assertSame(['Equipment'], array_column($data['groups'], 'label'), 'a group without a tag of the record is removed');
        self::assertSame([['id' => 1, 'label' => 'Lift', 'active' => true, 'url' => null]], $data['groups'][0]['tags']);

        self::assertTrue($this->build([$lift], [], ['ROLE_TAG'], 'ROLE_TAG')['editable'], 'with the role');
    }

    public function testTheKeyEmptyIsWithoutAGroup(): void
    {
        // $groups[(string) $tag->getCategory()][] = $tag: a tag without a category is under the key ''
        [$lift, $key, $night] = [new TagStub(1, 'Lift'), new TagStub(4, 'Key holder'), new TagStub(3, 'Night work')];
        $data = $this->build(['Equipment' => [$lift], '' => [$key], 'Site' => [$night], new TagStub(5, 'Urgent')], [], []);

        self::assertSame(['Equipment', null, 'Site'], array_column($data['groups'], 'label'), 'no group with an empty label');
        self::assertSame(['Key holder', 'Urgent'], array_column($data['groups'][1]['tags'], 'label'), 'with the other tags without a group');
    }

    public function testAnEmptyRoleIsNoRole(): void
    {
        // As in 1.x (editRole and not is_granted(editRole)): '' is no role, everybody edits
        $data = $this->build([new TagStub(1, 'Lift')], [], [], '');

        self::assertTrue($data['editable']);
        self::assertSame('/tag/12/1', $data['groups'][0]['tags'][0]['url']);
    }

    public function testNoTagAndCollections(): void
    {
        self::assertSame([], $this->build([], [], [])['groups']);
        $lift = new TagStub(1, 'Lift');
        // currentTags may be any iterable (a Collection of Doctrine)
        $data = $this->build([$lift], new \ArrayIterator([$lift]), []);
        self::assertTrue($data['groups'][0]['tags'][0]['active']);
    }

    /**
     * @param list<string> $roles
     *
     * @return array<string, mixed>
     */
    private function build(array $tags, iterable $currentTags, array $roles, ?string $editRole = null): array
    {
        $datasource = $this->createStub(DatasourceInterface::class);
        $datasource->method('get')->willReturn(new \stdClass());
        $datasource->method('getTags')->willReturn(['tags' => $tags, 'currentTags' => $currentTags]);

        $request = new Request();
        $request->attributes->set('id', 12);
        $requestStack = new RequestStack();
        $requestStack->push($request);

        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static fn (mixed $role): bool => \in_array($role, $roles, true));
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturnCallback(static fn (string $route, array $parameters): string => sprintf('/tag/%s/%s', $parameters['id'], $parameters['tag']));
        $csrf = $this->createStub(CsrfTokenManagerInterface::class);
        $csrf->method('getToken')->willReturnCallback(static fn (string $id): CsrfToken => new CsrfToken($id, 'token-of-' . $id));

        $factory = new TagFactory($this->createStub(ResourceResolver::class), $requestStack, $checker, $router, $csrf, PropertyAccess::createPropertyAccessor());

        $config = TagConfig::new($datasource, 'app_tag', $editRole);
        $config->setCrudConfig($this->createStub(CrudConfigInterface::class));
        $config->setId('tags');

        return $factory->buildView($config)->getData();
    }
}

class TagStub
{
    public function __construct(private int $id, private string $name)
    {
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
