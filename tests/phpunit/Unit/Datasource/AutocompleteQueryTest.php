<?php

namespace phpunit\Unit\Datasource;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Lle\CruditBundle\Datasource\AbstractDoctrineDatasource;
use phpunit\Unit\Filter\FilterType\Fixtures\Product;
use PHPUnit\Framework\TestCase;

class AutocompleteQueryTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        // test fixtures are not autoloaded
        foreach (glob(__DIR__ . '/../Filter/FilterType/Fixtures/*.php') ?: [] as $file) {
            require_once $file;
        }
    }

    public function testWildcardsAreEscaped(): void
    {
        $config = ORMSetup::createAttributeMetadataConfig([__DIR__ . '/../Filter/FilterType/Fixtures'], true);
        $config->enableNativeLazyObjects(true);
        $connection = DriverManager::getConnection(['driver' => 'pdo_mysql', 'serverVersion' => '8.0.0']);
        $em = new EntityManager($connection, $config, new EventManager());

        $datasource = new class extends AbstractDoctrineDatasource {
            public function __construct()
            {
            }

            public function getClassName(): string
            {
                return Product::class;
            }

            protected function getAutocompleteSearchFields(): array
            {
                return ['label'];
            }
        };

        $qb = $em->createQueryBuilder()->select('root')->from(Product::class, 'root');
        $qb = $datasource->initializeAutocompleteQueryBuilder($qb, '100% a_b c\\d');

        // ensures the generated DQL is valid
        $qb->getQuery()->getAST();

        self::assertStringContainsString("root.label LIKE :autocomplete_0_label ESCAPE '\\'", $qb->getDQL());
        self::assertSame('%100\\%%', $qb->getParameter('autocomplete_0_label')?->getValue());
        self::assertSame('%a\\_b%', $qb->getParameter('autocomplete_1_label')?->getValue());
        self::assertSame('%c\\\\d%', $qb->getParameter('autocomplete_2_label')?->getValue());
    }
}
