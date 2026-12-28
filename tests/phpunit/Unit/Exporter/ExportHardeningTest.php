<?php

namespace phpunit\Unit\Exporter;

use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Dto\FieldView;
use Lle\CruditBundle\Dto\ResourceView;
use Lle\CruditBundle\Exception\ExportLimitException;
use Lle\CruditBundle\Exporter\CsvExporter;
use Lle\CruditBundle\Exporter\ExcelExporter;
use Lle\CruditBundle\Exporter\Exporter;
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
            $this->resource('x', '-2+3'),
            $this->resource('x', "+cmd|' /C calc'!A0"),
            $this->resource('x', '=-12.5'),
            $this->resource('x', '-12.5'),
            $this->resource('x', '-1.0E-5'),
            $this->resource('x', '-12,50'),
            $this->resource('x', "-1\u{202F}234,50"),
            $this->resource('x', '+1 234,5 €'),
            $this->resource('x', '+33 1 23 45 67 89'),
            $this->resource('x', 'normal'),
        ];

        $path = (new CsvExporter($this->translator()))->export($resources, ExportParams::new()->setBom(false));
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        unlink($path);

        self::assertSame([
            '"\'=HYPERLINK(""http://evil"")"',
            '\'=1+1',
            '\'@SUM(A1)',
            '\'-2+3',
            '"\'+cmd|\' /C calc\'!A0"',
            '\'=-12.5',
            '-12.5',
            '-1.0E-5',
            '-12,50',
            "-1\u{202F}234,50",
            '"+1 234,5 €"',
            '"+33 1 23 45 67 89"',
            'normal',
        ], $lines);
    }

    public function testCsvNeutralizesAHeaderStartingWithATab(): void
    {
        // the values are trimmed, the headers are not
        $path = (new CsvExporter($this->translator()))->export([$this->resource("\t-12", 'v')], ExportParams::new()->setBom(false));
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        unlink($path);

        self::assertIsArray($lines);
        self::assertSame("\"'\t-12\"", $lines[0]);
    }

    public function testCsvDoesNotEscapeBackslashes(): void
    {
        $path = (new CsvExporter($this->translator()))->export(
            [$this->resource('c', 'a\\"b')],
            ExportParams::new()->setIncludeHeaders(false)->setBom(false)
        );
        $content = file_get_contents($path);
        unlink($path);

        self::assertSame("\"a\\\"\"b\"\n", $content);
    }

    public function testCsvRemovesItsFileWhenTheExportFails(): void
    {
        $exporter = new class ($this->translator()) extends CsvExporter {
            public ?string $path = null;

            protected function createTempPath(string $prefix): string
            {
                return $this->path = parent::createTempPath($prefix);
            }
        };
        $first = $this->resource('c', 1);
        $resources = (static function () use ($first) {
            yield $first;
            throw new \RuntimeException('failure');
        })();

        try {
            $exporter->export($resources, ExportParams::new());
            self::fail('The exception was swallowed.');
        } catch (\RuntimeException) {
            self::assertNotNull($exporter->path);
            self::assertFileDoesNotExist($exporter->path);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function formats(): iterable
    {
        yield 'csv' => [Exporter::CSV];
        yield 'xls' => [Exporter::EXCEL];
        yield 'pdf' => [Exporter::PDF];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('formats')]
    public function testExporterRefusesTooManyRowsForEveryFormat(string $format): void
    {
        $exporter = new Exporter([
            new CsvExporter($this->translator()),
            new ExcelExporter($this->translator()),
            new PdfExporter($this->translator()),
        ]);
        $resources = [$this->resource('c', 1), $this->resource('c', 2), $this->resource('c', 3)];

        $this->expectException(ExportLimitException::class);
        $exporter->export($resources, $format, ExportParams::new()->setMaxRows(2));
    }

    public function testMaxRowsIsAcceptedAtTheLimitAndZeroMeansNoLimit(): void
    {
        $exporter = new Exporter([new CsvExporter($this->translator())]);
        $resources = [$this->resource('c', 1), $this->resource('c', 2)];

        foreach ([2, 0] as $max) {
            $path = $exporter->export($resources, Exporter::CSV, ExportParams::new()->setMaxRows($max));
            self::assertFileExists($path);
            unlink($path);
        }
        self::assertSame(ExportParams::DEFAULT_MAX_ROWS, ExportParams::new()->getMaxRows());
        self::assertSame(0, ExportParams::new()->setMaxRows(-5)->getMaxRows());
    }

    public function testExcelRefusesMoreRowsThanTheFormatHeadersIncluded(): void
    {
        $exporter = new class ($this->translator()) extends ExcelExporter {
            protected function getMaxRowsOfFormat(): int
            {
                return 3;
            }
        };

        // 2 rows and the headers fit in 3 rows
        $path = $exporter->export([$this->resource('c', 1), $this->resource('c', 2)], ExportParams::new());
        unlink($path);

        $this->expectException(ExportLimitException::class);
        $exporter->export(
            [$this->resource('c', 1), $this->resource('c', 2), $this->resource('c', 3)],
            ExportParams::new()
        );
    }

    public function testExcelRefusesMoreColumnsThanTheFormat(): void
    {
        $exporter = new class ($this->translator()) extends ExcelExporter {
            protected function getMaxColumnsOfFormat(): int
            {
                return 1;
            }
        };
        $view = new FieldView(Field::new('c', 'string'), 'v');
        $view->setOptions([]);

        $this->expectException(ExportLimitException::class);
        $exporter->export([new ResourceView(1, new \stdClass(), [$view, $view])], ExportParams::new());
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
