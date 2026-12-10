<?php

namespace Lle\CruditBundle\Exporter;

use Doctrine\Common\Collections\Collection;
use Lle\CruditBundle\Contracts\ExporterInterface;
use Lle\CruditBundle\Dto\FieldView;
use Lle\CruditBundle\Exception\ExportLimitException;
use Lle\CruditBundle\Field\CurrencyField;
use Lle\CruditBundle\Field\DoctrineEntityField;

abstract class AbstractExporter implements ExporterInterface
{
    /**
     * Neutralizes a text that a spreadsheet would run as a formula (CSV injection): a text starting with
     * =, +, -, @, a tab or a carriage return is prefixed with an apostrophe. A number (-12.5) is left as is.
     */
    protected function neutralizeFormula(string $value): string
    {
        if ($value === '' || !str_contains("=+-@\t\r", $value[0]) || is_numeric($value)) {
            return $value;
        }

        return "'" . $value;
    }

    /**
     * @param int $count the number of rows counted so far, this one included
     * @param int|null $formatLimit own limit of the format, if any
     */
    protected function assertRowLimit(int $count, ExportParams $params, ?int $formatLimit = null): void
    {
        $limit = $params->getMaxRows();
        if ($formatLimit !== null) {
            $limit = $limit > 0 ? min($limit, $formatLimit) : $formatLimit;
        }

        if ($limit > 0 && $count > $limit) {
            throw new ExportLimitException(sprintf('The export has more than %d rows.', $limit));
        }
    }

    protected function getValue(FieldView $field): string
    {
        if ($field->getField()->getTemplate()) {
            $result = $field->getValue();
        } else {
            switch ($field->getField()->getType()) {
                case "date":
                case "datetime":
                    $format = $field->getOptions()["format"];
                    if ($field->getRawValue()) {
                        $result = $field->getRawValue()->format($format);
                    } else {
                        $result = "";
                    }
                    break;
                case "decimal":
                    $result = $field->getValue();
                    break;
                case DoctrineEntityField::class:
                    if ($field->getRawValue() instanceof Collection) {
                        $result = $field->getRawValue()->count();
                    } else {
                        $result = (string)$field->getRawValue();
                    }
                    break;
                case CurrencyField::class:
                    $result = $field->getRawValue();
                    if ($field->getOptions()['isInt'] ?? false) {
                        $result /= 100;
                    }
                    break;
                default:
                    $result = $field->getRawValue();
            }
        }

        return trim((string)$result);
    }
}
