<?php

namespace phpunit\Unit\Exporter;

use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Dto\FieldView;
use Lle\CruditBundle\Dto\ResourceView;
use Lle\CruditBundle\Exception\ExportLimitException;
use Lle\CruditBundle\Exporter\CsvExporter;
use Lle\CruditBundle\Exporter\ExcelExporter;
use Lle\CruditBundle\Exporter\ExportParams;
use Lle\CruditBundle\Exporter\PdfExporter;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

class ExportHardeningTest extends TestCase
{
    private function translator(): TranslatorInterface
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn(string $id): string => $id);

        return $translator;
    }

    private function resource(string $label, mixed $value): ResourceView
    {
        $view = new FieldView(Field::new('c', 'string')->setLabel($label), $value);
        $view->setStringValue((string)$value);
        $view->setOptions([]);

        return new ResourceView(1, new \stdClass(), [$view]);
    }

    public function testCsvNeutralizesFormulasButKeepsNumbers(): void
    {
        $resources = [
            $this->resource('=HYPERLINK("http://evil")', '=1+1'),
            $this->resource('x', '@SUM(A1)'),
            $this->resource('x', '-12.5'),
            $this->resource('x', "+33 1 23 45 67 89"),
            $this->resource('x', 'normal'),
        ];

        $path = (new CsvExporter($this->translator()))->export($resources, ExportParams::new());
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        unlink($path);

        self::assertSame([
            '"\'=HYPERLINK(""http://evil"")"',
            '\'=1+1',
            '\'@SUM(A1)',
            '-12.5',
            '"\'+33 1 23 45 67 89"',
            'normal',
        ], $lines);
    }

    public function testCsvDoesNotEscapeBackslashes(): void
    {
        $path = (new CsvExporter($this->translator()))->export(
            [$this->resource('c', 'a\\"b')],
            ExportParams::new()->setIncludeHeaders(false)
        );
        $content = file_get_contents($path);
        unlink($path);

        self::assertSame("\"a\\\"\"b\"\n", $content);
    }

    public function testCsvRefusesTooManyRowsAndRemovesItsFile(): void
    {
        $before = glob(sys_get_temp_dir() . '/csv*') ?: [];
        $resources = [$this->resource('c', 1), $this->resource('c', 2), $this->resource('c', 3)];

        try {
            (new CsvExporter($this->translator()))->export($resources, ExportParams::new()->setMaxRows(2));
            self::fail('The limit was not applied.');
        } catch (ExportLimitException) {
            self::assertSame($before, glob(sys_get_temp_dir() . '/csv*') ?: []);
        }
    }

    public function testMaxRowsIsAcceptedAtTheLimitAndZeroMeansNoLimit(): void
    {
        $resources = [$this->resource('c', 1), $this->resource('c', 2)];
        $exporter = new CsvExporter($this->translator());

        foreach ([2, 0] as $max) {
            $path = $exporter->export($resources, ExportParams::new()->setMaxRows($max));
            self::assertFileExists($path);
            unlink($path);
        }
        self::assertSame(ExportParams::DEFAULT_MAX_ROWS, ExportParams::new()->getMaxRows());
        self::assertSame(0, ExportParams::new()->setMaxRows(-5)->getMaxRows());
    }

    public function testPdfAndExcelRefuseTooManyRows(): void
    {
        $resources = [$this->resource('c', 1), $this->resource('c', 2)];

        foreach ([new PdfExporter($this->translator()), new ExcelExporter($this->translator())] as $exporter) {
            try {
                $exporter->export($resources, ExportParams::new()->setMaxRows(1));
                self::fail($exporter::class . ': the limit was not applied.');
            } catch (ExportLimitException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testExcelHeaderStartingWithEqualIsNotAFormula(): void
    {
        $path = (new ExcelExporter($this->translator()))->export(
            [$this->resource('=1+1', 'v')],
            ExportParams::new()
        );
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
        unlink($path);

        self::assertSame('=1+1', $sheet->getCell('A1')->getValue());
        self::assertFalse($sheet->getCell('A1')->isFormula());
    }
}
