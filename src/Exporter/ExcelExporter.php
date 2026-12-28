<?php

namespace Lle\CruditBundle\Exporter;

use Lle\CruditBundle\Dto\FieldView;
use Lle\CruditBundle\Dto\ResourceView;
use Lle\CruditBundle\Field\BooleanField;
use Lle\CruditBundle\Field\CurrencyField;
use Lle\CruditBundle\Field\DateField;
use Lle\CruditBundle\Field\DateTimeField;
use Lle\CruditBundle\Field\IntegerField;
use Lle\CruditBundle\Field\NumberField;
use Lle\CruditBundle\Exception\ExportLimitException;
use Lle\CruditBundle\Field\TextAreaField;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use Symfony\Contracts\Translation\TranslatorInterface;

class ExcelExporter extends AbstractExporter
{
    // limits of the .xls format
    private const XLS_MAX_ROWS = 65536;
    private const XLS_MAX_COLUMNS = 256;

    public function __construct(
        protected TranslatorInterface $translator,
    ) {
    }

    protected function getMaxRowsOfFormat(): int
    {
        return self::XLS_MAX_ROWS;
    }

    protected function getMaxColumnsOfFormat(): int
    {
        return self::XLS_MAX_COLUMNS;
    }

    public function getSupportedFormat(): string
    {
        return Exporter::EXCEL;
    }

    public function getContentType(): string
    {
        return 'application/vnd.ms-excel';
    }

    public function getFileExtension(): string
    {
        return '.xls';
    }

    public function export(iterable $resources, ExportParams $params, array $total = []): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $headersAdded = false;
        $row = 1;
        $rowCount = 0;

        // used to limit the width of large columns
        $largeColumns = [];

        /** @var ResourceView $resource */
        foreach ($resources as $resource) {
            if (++$rowCount + ($params->getIncludeHeaders() ? 1 : 0) > $this->getMaxRowsOfFormat()) {
                throw new ExportLimitException(sprintf(
                    'The Excel format (.xls) is limited to %d rows, headers included.',
                    $this->getMaxRowsOfFormat()
                ));
            }

            if ($rowCount === 1 && count($resource->getFields()) > $this->getMaxColumnsOfFormat()) {
                throw new ExportLimitException(sprintf(
                    'The Excel format (.xls) is limited to %d columns.',
                    $this->getMaxColumnsOfFormat()
                ));
            }

            if ($params->getIncludeHeaders() && !$headersAdded) {
                $headers = $this->getHeaders($resource->getFields());
                foreach ($headers as $j => $header) {
                    $cell = Coordinate::stringFromColumnIndex($j + 1) . $row;
                    // explicit string: a header starting with "=" must not become a formula
                    $sheet->setCellValueExplicit($cell, $header, DataType::TYPE_STRING);
                }
                $row++;
                $headersAdded = true;
            }

            /** @var FieldView $field */
            foreach ($resource->getFields() as $j => $field) {
                $column = Coordinate::stringFromColumnIndex($j + 1);
                $cell = $column . $row;

                if (
                    $field->getField()->getType() === TextAreaField::class
                    || $field->getField()->getType() === 'longtext'
                    || $field->getField()->getType() === 'text'
                ) {
                    // may be a large column, we fix its width.
                    $largeColumns[] = $column;
                }

                if (
                    $field->getField()->getType() === DateField::class
                    || $field->getField()->getType() === DateTimeField::class
                    || $field->getField()->getType() === 'date'
                    || $field->getField()->getType() === 'datetime'
                ) {
                    if ($field->getValue()) {
                        // Showing format
                        $format = $this->convertFormat($this->getDateFormat($field));
                        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode($format);

                        // Value format
                        if ($field->getRawValue() instanceof \DateTimeInterface) {
                            $value = $field->getRawValue()->format('Y-m-d H:i:s');
                        } else {
                            $value = $this->getValue($field);
                        }

                        $sheet->setCellValueExplicit(
                            $cell,
                            $value,
                            $this->getType($field)
                        );
                    }
                } else {
                    $sheet->setCellValueExplicit($cell, $this->getValue($field), $this->getType($field));
                }
            }

            $row++;
        }

        $largeColumns = array_unique($largeColumns);

        foreach ($sheet->getColumnIterator("A", $sheet->getHighestColumn()) as $column) {
            if (in_array($column->getColumnIndex(), $largeColumns)) {
                $sheet->getColumnDimension($column->getColumnIndex())->setWidth(80);
            } else {
                $sheet->getColumnDimension($column->getColumnIndex())->setAutoSize(true);
            }
        }

        $path = $this->createTempPath(Exporter::EXCEL);

        try {
            (new Xls($spreadsheet))->save($path);
        } catch (\Throwable $e) {
            // not left in the temporary folder
            @unlink($path);

            throw $e;
        }

        return $path;
    }

    protected function convertFormat(string $format): string
    {
        $pattern = [
            '/y/',
            '/Y/',
            '/m/',
            '/d/',
            '/H/',
            '/i/',
            '/s/',
        ];
        $remplacement = [
            'yyyy',
            'yyyy',
            'mm',
            'dd',
            'hh',
            'mm',
            'ss',
        ];

        return (string)preg_replace($pattern, $remplacement, $format);
    }

    protected function getHeaders(array $fields): array
    {
        $result = [];

        /** @var FieldView $field */
        foreach ($fields as $field) {
            $result[] = $this->translator->trans($field->getField()->getLabel());
        }

        return $result;
    }

    protected function getType(FieldView $field): string
    {
        if ($field->getRawValue() === null || $field->getRawValue() === "") {
            return DataType::TYPE_NULL;
        }

        return match ($field->getField()->getType()) {
            "bigint", "smallint", "float", "integer", NumberField::class, CurrencyField::class, IntegerField::class
            => DataType::TYPE_NUMERIC,
            "boolean", BooleanField::class
            => DataType::TYPE_BOOL,
            'date', 'datetime', DateField::class, DateTimeField::class
            => DataType::TYPE_ISO_DATE,
            default
            => DataType::TYPE_STRING,
        };
    }
}
