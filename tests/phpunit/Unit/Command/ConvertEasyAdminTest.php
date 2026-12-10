<?php

namespace phpunit\Unit\Command;

use Lle\CruditBundle\Command\ConvertEasyAdmin;
use Lle\CruditBundle\Maker\MakeCrudit;
use Lle\CruditBundle\Service\EasyAdminConverter\Converter;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\MakerBundle\Doctrine\DoctrineHelper;
use Symfony\Bundle\MakerBundle\Generator;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\KernelInterface;

class ConvertEasyAdminTest extends TestCase
{
    private string $dir;

    private Filesystem $filesystem;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();
        $this->dir = sys_get_temp_dir() . '/crudit_convert_' . bin2hex(random_bytes(4));
        $this->filesystem->mkdir($this->dir . '/src/Controller/Crudit');
        $this->filesystem->mkdir($this->dir . '/src/Crudit/Config');
        $this->filesystem->dumpFile($this->dir . '/src/Controller/Crudit/OrderController.php', '');
        $this->filesystem->dumpFile($this->dir . '/src/Controller/HomeController.php', '');
        $this->filesystem->dumpFile($this->dir . '/src/Crudit/Config/OrderCrudConfig.php', '');
        $this->filesystem->dumpFile($this->dir . '/src/Crudit/Config/MineCrudConfig.php', '');
        // Hand-written, same name as the one make:form creates: not generated for this config
        $this->filesystem->dumpFile($this->dir . '/src/Form/OrderType.php', '');
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->dir);
    }

    private function tester(?string $yaml = "easy_admin:\n  entities:\n    - { class: App\\Entity\\Order }\n"): CommandTester
    {
        if ($yaml !== null) {
            $this->filesystem->dumpFile($this->dir . ConvertEasyAdmin::EASYADMIN_PATH . '/entities.yaml', $yaml);
        }

        $kernel = $this->createMock(KernelInterface::class);
        $kernel->method('getProjectDir')->willReturn($this->dir);
        $converter = $this->getMockBuilder(Converter::class)
            ->setConstructorArgs([
                $this->createMock(Generator::class),
                $this->createMock(MakeCrudit::class),
                $this->createMock(DoctrineHelper::class),
            ])
            ->onlyMethods(['convert'])
            ->getMock();
        $converter->method('convert')->willReturn([]);

        return new CommandTester(new ConvertEasyAdmin($kernel, $converter, $this->filesystem));
    }

    public function testDeleteOnlyRemovesGeneratedFilesAfterConfirmation(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['yes']);
        $tester->execute(['--delete' => true]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertFileDoesNotExist($this->dir . '/src/Controller/Crudit/OrderController.php');
        $this->assertFileDoesNotExist($this->dir . '/src/Crudit/Config/OrderCrudConfig.php');
        $this->assertFileExists($this->dir . '/src/Controller/HomeController.php');
        $this->assertFileExists($this->dir . '/src/Crudit/Config/MineCrudConfig.php');
        $this->assertFileExists($this->dir . '/src/Form/OrderType.php');
    }

    public function testDeleteDeclinedKeepsEverything(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['no']);
        $tester->execute(['--delete' => true]);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertFileExists($this->dir . '/src/Controller/Crudit/OrderController.php');
    }

    public function testNothingDeletedWithoutEasyAdminConfig(): void
    {
        $tester = $this->tester(null);
        $tester->setInputs(['yes']);
        $tester->execute(['--delete' => true]);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertFileExists($this->dir . '/src/Controller/Crudit/OrderController.php');
        $this->assertFileExists($this->dir . '/src/Crudit/Config/OrderCrudConfig.php');
    }

    public function testNothingDeletedWithoutEasyAdminKey(): void
    {
        $tester = $this->tester("other:\n  key: 1\n");
        $tester->setInputs(['yes']);
        $tester->execute(['--delete' => true]);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertFileExists($this->dir . '/src/Controller/Crudit/OrderController.php');
    }

    public function testShortEntitySyntaxIsRejected(): void
    {
        $tester = $this->tester("easy_admin:\n  entities:\n    Order: App\\Entity\\Order\n");
        $tester->execute(['--delete' => true]);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('short "Name: Class" syntax', $tester->getDisplay());
        $this->assertFileExists($this->dir . '/src/Controller/Crudit/OrderController.php');
    }

    public function testNoInteractionDeletesNothing(): void
    {
        $tester = $this->tester();
        $tester->execute(['--delete' => true], ['interactive' => false]);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertFileExists($this->dir . '/src/Controller/Crudit/OrderController.php');
    }

    public function testNoteWhenNothingToDelete(): void
    {
        $this->filesystem->remove([
            $this->dir . '/src/Controller/Crudit/OrderController.php',
            $this->dir . '/src/Crudit/Config/OrderCrudConfig.php',
        ]);
        $tester = $this->tester();
        $tester->execute(['--delete' => true]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('No generated file to delete.', $tester->getDisplay());
        $this->assertFileExists($this->dir . '/src/Form/OrderType.php');
    }
}
