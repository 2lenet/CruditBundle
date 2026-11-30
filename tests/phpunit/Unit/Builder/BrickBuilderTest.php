<?php

namespace phpunit\Unit\Builder;

use Lle\CruditBundle\Brick\AbstractBrickConfig;
use Lle\CruditBundle\Brick\TabBrick\TabConfig;
use Lle\CruditBundle\Builder\BrickBuilder;
use Lle\CruditBundle\Contracts\BrickConfigInterface;
use Lle\CruditBundle\Contracts\BrickInterface;
use Lle\CruditBundle\Contracts\CrudConfigInterface;
use Lle\CruditBundle\Contracts\DatasourceInterface;
use Lle\CruditBundle\Crud\AbstractCrudConfig;
use Lle\CruditBundle\Dto\BrickView;
use Lle\CruditBundle\Provider\BrickProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The role of a brick is checked before the brick is built: a form brick handles and saves its form in buildView().
 */
class BrickBuilderTest extends TestCase
{
    public function testBricksAreBuiltOnlyWhenTheirRoleIsGranted(): void
    {
        $free = self::createBrickConfig(null);
        $granted = self::createBrickConfig('ROLE_GRANTED');
        $refused = self::createBrickConfig('ROLE_REFUSED');
        /** @var \ArrayObject<int, BrickConfigInterface> $built */
        $built = new \ArrayObject();
        $factory = self::createBrickFactory($built);
        $crudConfig = self::createCrudConfig(
            $this->createStub(DatasourceInterface::class),
            [CrudConfigInterface::SHOW => [$free, $granted, $refused]],
        );

        $views = self::createBrickBuilder($factory)->build($crudConfig, CrudConfigInterface::SHOW);

        self::assertSame([$free, $granted], $built->getArrayCopy());
        self::assertCount(2, $views);
    }

    public function testIsRoleGranted(): void
    {
        $brickBuilder = self::createBrickBuilder(self::createBrickFactory(new \ArrayObject()));

        self::assertTrue($brickBuilder->isRoleGranted(null));
        self::assertTrue($brickBuilder->isRoleGranted(''));
        self::assertTrue($brickBuilder->isRoleGranted('ROLE_GRANTED'));
        self::assertFalse($brickBuilder->isRoleGranted('ROLE_REFUSED'));
    }

    public static function createBrickBuilder(BrickInterface $factory): BrickBuilder
    {
        $authorizationChecker = new class implements AuthorizationCheckerInterface {
            public function isGranted(mixed $attribute, mixed $subject = null, mixed ...$args): bool
            {
                return $attribute === 'ROLE_GRANTED';
            }
        };

        return new BrickBuilder(new BrickProvider([$factory]), $authorizationChecker);
    }

    public static function createBrickConfig(?string $role): BrickConfigInterface
    {
        return (new class extends AbstractBrickConfig {
        })->setRole($role);
    }

    /**
     * Builds every brick that is not a tab and adds the built configs to $built.
     *
     * @param \ArrayObject<int, BrickConfigInterface> $built
     */
    public static function createBrickFactory(\ArrayObject $built): BrickInterface
    {
        return new class ($built) implements BrickInterface {
            /** @param \ArrayObject<int, BrickConfigInterface> $built */
            public function __construct(private readonly \ArrayObject $built)
            {
            }

            public function support(BrickConfigInterface $brickConfigurator): bool
            {
                return $brickConfigurator instanceof AbstractBrickConfig && !$brickConfigurator instanceof TabConfig;
            }

            public function buildView(BrickConfigInterface $brickConfigurator): BrickView
            {
                $this->built->append($brickConfigurator);

                return new BrickView($brickConfigurator);
            }

            public function getRequestParametersScop(): array
            {
                return [];
            }
        };
    }

    public static function createCrudConfig(DatasourceInterface $datasource, array $brickConfigs = []): CrudConfigInterface
    {
        return new class ($datasource, $brickConfigs) extends AbstractCrudConfig {
            public function __construct(DatasourceInterface $datasource, private readonly array $brickConfigs)
            {
                $this->datasource = $datasource;
            }

            public function getName(): string
            {
                return 'BOOK';
            }

            public function getFields(string $key): array
            {
                return [];
            }

            public function getRootRoute(): string
            {
                return 'app_crudit_book';
            }

            public function getBrickConfigs(): array
            {
                return $this->brickConfigs;
            }
        };
    }
}
