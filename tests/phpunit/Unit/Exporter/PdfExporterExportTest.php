<?php

namespace phpunit\Unit\Exporter;

use Lle\CruditBundle\Dto\Field\Field;
use Lle\CruditBundle\Dto\FieldView;
use Lle\CruditBundle\Dto\ResourceView;
use Lle\CruditBundle\Exporter\ExportParams;
use Lle\CruditBundle\Exporter\Pdf\PdfWriter;
use Lle\CruditBundle\Exporter\PdfExporter;
use Lle\CruditBundle\Field\CurrencyField;
use Lle\CruditBundle\Field\IntegerField;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

class PdfExporterExportTest extends TestCase
{
    public function testExportWritesFormattedValuesAndTotals(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn(string $id): string => strtoupper($id));

        $quantity = Field::new('quantity', IntegerField::class);
        $amount = Field::new('amount', 'decimal');
        $resources = [new ResourceView(1, new \stdClass(), [
            $this->fieldView($quantity, 1234, '1234'),
            $this->fieldView($amount, '1234.5', '1234.5'),
        ])];
        $totals = [['field' => $this->fieldView($amount, '1234.5', '1234.5'), 'total' => 1234.5]];

        $exporter = new class ($translator) extends PdfExporter {
            protected function createWriter(array $pdfParams): PdfWriter
            {
                return new PdfWriter($pdfParams, false);
            }
        };
        $path = $exporter->export($resources, ExportParams::new(), $totals);
        $pdf = (string)file_get_contents($path);
        unlink($path);

        self::assertStringStartsWith('%PDF', $pdf);
        self::assertStringContainsString('(FIELD.QUANTITY)', $pdf);
        self::assertStringContainsString('(1.234)', $pdf);
        self::assertStringContainsString('(1.234,50)', $pdf);
        self::assertSame(2, substr_count($pdf, '(1.234,50)'));
    }

    public function testFalseBooleanIsWrittenAsNo(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn(string $id): string => $id);
        $paid = Field::new('paid', 'boolean');
        $resources = [
            new ResourceView(1, new \stdClass(), [$this->fieldView($paid, true, '1')]),
            new ResourceView(2, new \stdClass(), [$this->fieldView($paid, false, '')]),
            new ResourceView(3, new \stdClass(), [$this->fieldView($paid, null, '')]),
        ];
        $exporter = new class ($translator) extends PdfExporter {
            protected function createWriter(array $pdfParams): PdfWriter
            {
                return new PdfWriter($pdfParams, false);
            }
        };

        $path = $exporter->export($resources, ExportParams::new());
        $pdf = (string)file_get_contents($path);
        unlink($path);

        self::assertSame(1, substr_count($pdf, '(crudit.boolean.yes)'));
        self::assertSame(1, substr_count($pdf, '(crudit.boolean.no)'));
    }

    public function testCurrencyThousandsSeparatorIsPrintable(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn(string $id): string => $id);
        $amount = Field::new('amount', CurrencyField::class, ['locale' => 'fr_FR', 'currency' => 'EUR']);
        $resources = [new ResourceView(1, new \stdClass(), [$this->fieldView($amount, 2960, '2960')])];
        $exporter = new class ($translator) extends PdfExporter {
            protected function createWriter(array $pdfParams): PdfWriter
            {
                return new PdfWriter($pdfParams, false);
            }
        };

        $path = $exporter->export($resources, ExportParams::new());
        $pdf = (string)file_get_contents($path);
        unlink($path);

        // WinAnsi encoding of the core Helvetica font: 0xA0 = no-break space, 0x80 = euro sign
        self::assertStringContainsString("(2\xA0960,00\xA0\x80)", $pdf);
    }

    #[DataProvider('currencyTypes')]
    public function testCurrencyOfARowAndOfATotal(string $type): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn(string $id): string => $id);
        $amount = Field::new('amount', $type);
        // a row: the options resolved and the HTML of the template, as FieldResolver gives them
        $row = $this->fieldView($amount, '1234.50', '<div class="text-end me-3">1 234,50 €</div>');
        $row->setOptions(['locale' => 'fr_FR', 'currency' => 'EUR', 'property' => null]);
        // a total: the raw value and the options of the field only, as TraitCrudController::export() builds it
        $total = (new FieldView($amount, '2960.10'))->setOptions($amount->getOptions());
        $exporter = new class ($translator) extends PdfExporter {
            protected function createWriter(array $pdfParams): PdfWriter
            {
                return new PdfWriter($pdfParams, false);
            }
        };

        $locale = \Locale::getDefault();
        \Locale::setDefault('fr_FR');
        try {
            $path = $exporter->export(
                [new ResourceView(1, new \stdClass(), [$row])],
                ExportParams::new(),
                [['field' => $total, 'total' => '2960.10']]
            );
        } finally {
            \Locale::setDefault($locale);
        }
        $pdf = (string)file_get_contents($path);
        unlink($path);

        self::assertStringContainsString("(1\xA0234,50\xA0\x80)", $pdf);
        self::assertStringContainsString("(2\xA0960,10\xA0\x80)", $pdf);
    }

    public static function currencyTypes(): array
    {
        return ['text' => ['currency'], 'class' => [CurrencyField::class]];
    }

    private function fieldView(Field $field, mixed $raw, string $string): FieldView
    {
        $view = new FieldView($field, $raw);
        $view->setStringValue($string);
        $view->setOptions($field->getOptions());

        return $view;
    }
}
