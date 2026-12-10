<?php

declare(strict_types=1);

namespace phpunit\Unit\Service;

use Lle\CruditBundle\Brick\BrickResponseCollector;
use Lle\CruditBundle\Filter\FilterState;
use Lle\CruditBundle\Service\GedmoTranslatableFieldManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The services that keep state during a request are reset by the kernel between two requests of a worker:
 * without the tag, nothing resets them and the unit tests of reset() would still pass.
 */
class KernelResetTagsTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function resettableServices(): array
    {
        return [
            'brick responses' => [BrickResponseCollector::class],
            'filters' => [FilterState::class],
            'gedmo locale' => [GedmoTranslatableFieldManager::class],
        ];
    }

    #[DataProvider('resettableServices')]
    public function testServiceIsTaggedKernelReset(string $class): void
    {
        $tags = [];
        foreach (glob(__DIR__ . '/../../../../src/Resources/config/*.yaml') ?: [] as $file) {
            $config = Yaml::parseFile($file, Yaml::PARSE_CUSTOM_TAGS);
            $tags = [...$tags, ...($config['services'][$class]['tags'] ?? [])];
        }

        self::assertContains(['name' => 'kernel.reset', 'method' => 'reset'], $tags);
    }
}
