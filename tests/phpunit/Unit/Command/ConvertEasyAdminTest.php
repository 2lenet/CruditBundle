<?php

namespace phpunit\Unit\Command;

use Lle\CruditBundle\Command\ConvertEasyAdmin;
use Lle\CruditBundle\Service\EasyAdminConverter\Converter;
use PHPUnit\Framework\TestCase;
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
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->dir);
    }

    private function tester(bool $withConfig = true): CommandTester
    {
        if ($withConfig) {
            $this->filesystem->dumpFile(
                $this->dir . ConvertEasyAdmin::EASYADMIN_PATH . '/entities.yaml',
                "easy_admin:\n  entities:\n    - { class: App\\Entity\\Order }\n",
            );
        }

        $kernel = $this->createMock(KernelInterface::class);
        $kernel->method('getProjectDir')->willReturn($this->dir);
        $converter = $this->createMock(Converter::class);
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
        $tester = $this->tester(false);
        $tester->setInputs(['yes']);
        $tester->execute(['--delete' => true]);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertFileExists($this->dir . '/src/Controller/Crudit/OrderController.php');
        $this->assertFileExists($this->dir . '/src/Crudit/Config/OrderCrudConfig.php');
    }
}
