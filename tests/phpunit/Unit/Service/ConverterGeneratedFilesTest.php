<?php

namespace phpunit\Unit\Service;

use Lle\CruditBundle\Service\EasyAdminConverter\Converter;
use PHPUnit\Framework\TestCase;

class ConverterGeneratedFilesTest extends TestCase
{
    private function converter(): Converter
    {
        // MakeCrudit is final and getGeneratedFiles() uses no dependency
        return (new \ReflectionClass(Converter::class))->newInstanceWithoutConstructor();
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
