<?php

namespace phpunit\Unit\Service;

use Lle\CruditBundle\Maker\MakeCrudit;
use Lle\CruditBundle\Service\EasyAdminConverter\Converter;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\MakerBundle\Doctrine\DoctrineHelper;
use Symfony\Bundle\MakerBundle\Generator;

class ConverterGeneratedFilesTest extends TestCase
{
    private function converter(): Converter
    {
        return new Converter(
            $this->createMock(Generator::class),
            $this->createMock(MakeCrudit::class),
            $this->createMock(DoctrineHelper::class),
        );
    }

    public function testFormAndFilterFilesFollowTheConfiguration(): void
    {
        $files = $this->converter()->getGeneratedFiles(['entities' => [
            ['class' => 'App\Entity\Order'],
        ]]);

        $this->assertContains('src/Controller/Crudit/OrderController.php', $files);
        $this->assertNotContains('src/Crudit/Datasource/Filterset/OrderFilterSet.php', $files);
        $this->assertNotContains('src/Form/OrderType.php', $files);
        $this->assertNotContains('src/Crudit/CrudMenu/MenuProvider.php', $files);
    }

    public function testFormFieldsGenerateASingleType(): void
    {
        $files = $this->converter()->getGeneratedFiles(['entities' => [
            ['class' => 'App\Entity\Order', 'filter' => [], 'form' => ['fields' => ['a']], 'edit' => ['fields' => ['a']]],
        ]]);

        $this->assertContains('src/Form/OrderType.php', $files);
        $this->assertNotContains('src/Form/EditOrderType.php', $files);
        $this->assertContains('src/Crudit/Datasource/Filterset/OrderFilterSet.php', $files);
    }

    public function testEditAndNewTypesAreIndependent(): void
    {
        $files = $this->converter()->getGeneratedFiles([
            'entities' => [['class' => 'App\Entity\Order', 'edit' => ['fields' => ['a']]]],
            'design' => ['menu' => []],
        ]);

        $this->assertContains('src/Form/EditOrderType.php', $files);
        $this->assertNotContains('src/Form/NewOrderType.php', $files);
        $this->assertNotContains('src/Form/OrderType.php', $files);
        $this->assertContains('src/Crudit/CrudMenu/MenuProvider.php', $files);
    }
}
